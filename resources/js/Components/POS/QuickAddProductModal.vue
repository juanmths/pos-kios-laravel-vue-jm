<script setup>
import { nextTick, reactive, ref, useId, watch } from 'vue';
import {
    AlertCircle,
    ChevronDown,
    ChevronUp,
    ScanBarcode,
    WifiOff,
} from 'lucide-vue-next';
import { BaseButton, BaseInput, BaseModal } from '../UI';
import BarcodeScannerModal from './BarcodeScannerModal.vue';
import { formatRupiah } from '../../utils/rupiah';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    categories: {
        type: Array,
        default: () => [],
    },
    initialBarcode: {
        type: String,
        default: '',
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
    showAddToCartOption: {
        type: Boolean,
        default: true,
    },
    defaultAddToCart: {
        type: Boolean,
        default: false,
    },
    autoOpenScanner: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:open', 'created', 'use-existing']);

const formId = `quick-product-form-${useId()}`;
const nameInputId = `quick-product-name-${useId()}`;
const categorySelectId = `quick-product-cat-${useId()}`;

const scannerOpen = ref(false);
const lookupLoading = ref(false);
const existingProduct = ref(null);
const skuTouched = ref(false);
const showAdvanced = ref(false);
const addToCart = ref(false);
const processing = ref(false);
const submitError = ref('');
const errors = ref({});

const form = reactive({
    barcode: '',
    name: '',
    sku: '',
    category_id: '',
    base_unit: 'pcs',
    retail_price: '',
    cost_price: 0,
    initial_stock: 1,
    min_stock: 5,
    wholesale_price: '',
    wholesale_min_qty: '',
});

function clearErrors() {
    errors.value = {};
    submitError.value = '';
}

function resetForm(barcode = '') {
    clearErrors();
    existingProduct.value = null;
    skuTouched.value = false;
    showAdvanced.value = false;
    addToCart.value = props.showAddToCartOption && props.defaultAddToCart;

    form.barcode = barcode;
    form.name = '';
    form.sku = '';
    form.category_id = '';
    form.base_unit = 'pcs';
    form.retail_price = '';
    form.cost_price = 0;
    form.initial_stock = 1;
    form.min_stock = 5;
    form.wholesale_price = '';
    form.wholesale_min_qty = '';
}

function focusNameInput() {
    nextTick(() => {
        const element = document.getElementById(nameInputId);
        element?.focus?.();
    });
}

async function lookupBarcode(rawCode) {
    const code = String(rawCode || '').trim();
    if (!code) {
        existingProduct.value = null;
        return;
    }

    form.barcode = code;
    delete errors.value.barcode;

    if (!props.isOnline) {
        focusNameInput();
        return;
    }

    lookupLoading.value = true;
    existingProduct.value = null;

    try {
        const response = await window.axios.get('/products/lookup-barcode', {
            params: { barcode: code },
            headers: { Accept: 'application/json' },
        });

        const data = response.data || {};
        if (data.found && data.pos_product) {
            existingProduct.value = data.pos_product;
        } else {
            if (!skuTouched.value && data.suggested_sku) {
                form.sku = data.suggested_sku;
            }
            focusNameInput();
        }
    } catch {
        // Tetap izinkan pengguna mengisi data secara manual jika pengecekan gagal.
        focusNameInput();
    } finally {
        lookupLoading.value = false;
    }
}

function onBarcodeScanned(code) {
    lookupBarcode(code);
}

function onUseExisting() {
    if (!existingProduct.value) {
        return;
    }

    emit('use-existing', existingProduct.value);
    emit('update:open', false);
}

function normalizeNullableNumber(value) {
    return value === '' || value === null || value === undefined ? null : Number(value);
}

async function submit() {
    if (!props.isOnline || processing.value) {
        return;
    }

    clearErrors();
    processing.value = true;

    const payload = {
        name: form.name.trim(),
        sku: form.sku.trim() || null,
        barcode: form.barcode.trim() || null,
        category_id: form.category_id ? Number(form.category_id) : null,
        base_unit: form.base_unit.trim() || 'pcs',
        retail_price: Number(form.retail_price || 0),
        cost_price: Number(form.cost_price || 0),
        initial_stock: Number(form.initial_stock || 0),
        min_stock: Number(form.min_stock || 0),
        wholesale_price: normalizeNullableNumber(form.wholesale_price),
        wholesale_min_qty: normalizeNullableNumber(form.wholesale_min_qty),
    };

    try {
        const response = await window.axios.post('/pos/products', payload, {
            headers: { Accept: 'application/json' },
        });

        emit('created', {
            product: response.data.product,
            message: response.data.message,
            addToCart: props.showAddToCartOption && addToCart.value,
        });
        emit('update:open', false);
    } catch (error) {
        const status = error?.response?.status;
        if (status === 422 && error.response?.data?.errors) {
            const rawErrors = error.response.data.errors;
            const mapped = {};
            for (const [key, messages] of Object.entries(rawErrors)) {
                mapped[key] = Array.isArray(messages) ? messages[0] : String(messages);
            }
            errors.value = mapped;

            if (mapped.min_stock || mapped.wholesale_price || mapped.wholesale_min_qty) {
                showAdvanced.value = true;
            }
        } else if (status === 403) {
            submitError.value = 'Anda tidak memiliki izin untuk menambah produk. Hubungi admin atau pemilik.';
        } else if (error?.response?.data?.message) {
            submitError.value = String(error.response.data.message);
        } else {
            submitError.value = 'Gagal menyimpan produk. Periksa koneksi jaringan lalu coba lagi.';
        }
    } finally {
        processing.value = false;
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (!isOpen) {
            scannerOpen.value = false;
            return;
        }

        const initial = String(props.initialBarcode || '').trim();
        resetForm(initial);

        if (initial) {
            await lookupBarcode(initial);
        } else if (props.autoOpenScanner) {
            await nextTick();
            scannerOpen.value = true;
        } else {
            focusNameInput();
        }
    },
);
</script>

<template>
    <BaseModal
        :open="open"
        title="Tambah Produk Cepat"
        description="Scan barcode barang atau ketik manual agar langsung tersimpan."
        size="md"
        @update:open="(value) => emit('update:open', value)"
    >
        <form :id="formId" class="space-y-4" @submit.prevent="submit">
            <div
                v-if="!isOnline"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-[12px] text-amber-800"
            >
                <WifiOff class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" :stroke-width="1.5" aria-hidden="true" />
                <span>Mode offline aktif. Hubungkan perangkat ke internet untuk menyimpan produk baru.</span>
            </div>

            <div
                v-if="submitError"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-[12px] text-red-800"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                <span>{{ submitError }}</span>
            </div>

            <!-- Baris Barcode + Tombol Scan -->
            <div class="flex items-end gap-2">
                <div class="min-w-0 flex-1">
                    <BaseInput
                        v-model="form.barcode"
                        label="Barcode Barang"
                        placeholder="Scan atau ketik barcode"
                        :error="errors.barcode"
                        autocomplete="off"
                        @keydown.enter.prevent="lookupBarcode(form.barcode)"
                    />
                </div>
                <BaseButton
                    type="button"
                    variant="outline"
                    class="min-h-[40px] shrink-0 px-3"
                    :loading="lookupLoading"
                    @click="scannerOpen = true"
                >
                    <ScanBarcode class="h-4 w-4 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                    <span>Scan</span>
                </BaseButton>
            </div>

            <!-- Notifikasi Barcode Sudah Terdaftar -->
            <div
                v-if="existingProduct"
                role="status"
                class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5 text-[12px] text-blue-900"
            >
                <p class="font-semibold">Barcode sudah terdaftar</p>
                <p class="mt-0.5">
                    {{ existingProduct.name }} ({{ existingProduct.sku }})
                    <span class="pos-num font-medium">
                        - {{ formatRupiah(existingProduct.retail_price) }}
                    </span>
                </p>
                <div v-if="showAddToCartOption" class="mt-2">
                    <BaseButton
                        type="button"
                        variant="primary"
                        size="sm"
                        @click="onUseExisting"
                    >
                        Tambah ke Keranjang
                    </BaseButton>
                </div>
            </div>

            <!-- Data Utama Produk -->
            <BaseInput
                :id="nameInputId"
                v-model="form.name"
                label="Nama Produk"
                placeholder="Contoh: Indomie Goreng 85g"
                :error="errors.name"
                required
            />

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="space-y-1.5">
                    <label :for="categorySelectId" class="block text-[13px] font-medium text-[#0F172A]">
                        Kategori
                    </label>
                    <select
                        :id="categorySelectId"
                        v-model="form.category_id"
                        class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Tanpa kategori</option>
                        <option
                            v-for="category in categories"
                            :key="category.id"
                            :value="String(category.id)"
                        >
                            {{ category.name }}
                        </option>
                    </select>
                    <p v-if="errors.category_id" class="text-[12px] text-[#DC2626]">
                        {{ errors.category_id }}
                    </p>
                </div>

                <BaseInput
                    v-model="form.base_unit"
                    label="Satuan Dasar"
                    placeholder="pcs"
                    :error="errors.base_unit"
                    required
                />
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <BaseInput
                    v-model="form.retail_price"
                    label="Harga Eceran"
                    type="number"
                    step="any"
                    min="0"
                    prefix="Rp"
                    numeric
                    placeholder="0"
                    :error="errors.retail_price"
                    required
                />

                <BaseInput
                    v-model="form.cost_price"
                    label="Harga Modal (HPP)"
                    type="number"
                    step="any"
                    min="0"
                    prefix="Rp"
                    numeric
                    placeholder="0"
                    :error="errors.cost_price"
                />

                <BaseInput
                    v-model="form.initial_stock"
                    label="Stok Awal"
                    type="number"
                    step="any"
                    min="0"
                    numeric
                    placeholder="0"
                    :error="errors.initial_stock"
                />
            </div>

            <BaseInput
                v-model="form.sku"
                label="SKU (Opsional)"
                placeholder="Dibuat otomatis jika dikosongkan"
                :error="errors.sku"
                @update:model-value="skuTouched = true"
            />

            <!-- Opsi Tambahan -->
            <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC]">
                <button
                    type="button"
                    class="flex w-full items-center justify-between px-3 py-2.5 text-left text-[13px] font-medium text-[#0F172A] hover:bg-slate-100/70"
                    :aria-expanded="showAdvanced ? 'true' : 'false'"
                    @click="showAdvanced = !showAdvanced"
                >
                    <span>Opsi Tambahan (Stok Minimum &amp; Grosir)</span>
                    <ChevronUp v-if="showAdvanced" class="h-4 w-4 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                    <ChevronDown v-else class="h-4 w-4 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                </button>

                <div v-if="showAdvanced" class="grid grid-cols-1 gap-3 border-t border-[#E2E8F0] p-3 sm:grid-cols-3">
                    <BaseInput
                        v-model="form.min_stock"
                        label="Batas Min. Stok"
                        type="number"
                        step="any"
                        min="0"
                        numeric
                        :error="errors.min_stock"
                    />
                    <BaseInput
                        v-model="form.wholesale_price"
                        label="Harga Grosir"
                        type="number"
                        step="any"
                        min="0"
                        prefix="Rp"
                        numeric
                        placeholder="Opsional"
                        :error="errors.wholesale_price"
                    />
                    <BaseInput
                        v-model="form.wholesale_min_qty"
                        label="Min. Qty Grosir"
                        type="number"
                        step="any"
                        min="0.001"
                        numeric
                        placeholder="Misal: 10"
                        :error="errors.wholesale_min_qty"
                    />
                </div>
            </div>

            <label
                v-if="showAddToCartOption"
                class="flex items-center gap-2 text-[13px] text-[#0F172A]"
            >
                <input
                    v-model="addToCart"
                    type="checkbox"
                    class="h-4 w-4 rounded border-[#E2E8F0] accent-[#2563EB]"
                >
                <span>Langsung masukkan ke keranjang setelah disimpan</span>
            </label>
        </form>

        <template #footer>
            <BaseButton variant="outline" @click="emit('update:open', false)">
                Batal
            </BaseButton>
            <BaseButton
                type="submit"
                :form="formId"
                variant="primary"
                :loading="processing"
                :disabled="!isOnline || Boolean(existingProduct)"
            >
                Simpan Produk
            </BaseButton>
        </template>
    </BaseModal>

    <BarcodeScannerModal
        v-model:open="scannerOpen"
        title="Scan Barcode Produk Baru"
        description="Arahkan kamera ke barcode barang untuk mengisi kode otomatis."
        manual-submit-label="Gunakan"
        elevated
        @decoded="onBarcodeScanned"
    />
</template>
