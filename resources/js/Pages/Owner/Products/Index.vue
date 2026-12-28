<script setup>
import { nextTick, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertCircle, Pencil, Plus, ScanBarcode, Search, Trash2, X } from 'lucide-vue-next';
import DashboardLayout from '../../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseInput, BaseModal, BaseTable } from '../../../Components/UI';
import BarcodeScannerModal from '../../../Components/POS/BarcodeScannerModal.vue';
import { formatRupiah } from '../../../utils/rupiah';

const props = defineProps({
    products: {
        type: Object,
        required: true,
    },
    categories: {
        type: Array,
        default: () => [],
    },
    suppliers: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', category_id: '', stock_status: '' }),
    },
});

const search = ref(props.filters.search || '');
const categoryId = ref(props.filters.category_id || '');
const stockStatus = ref(props.filters.stock_status || '');

const formModalOpen = ref(false);
const deleteModalOpen = ref(false);
const scannerModalOpen = ref(false);
const scannerTarget = ref('quick_create');
const scannerUnitIndex = ref(-1);
const barcodeNotice = ref('');
const barcodeWarning = ref('');
const lookupLoading = ref(false);
const editingProduct = ref(null);
const deletingProduct = ref(null);

let searchTimer = null;

const columns = [
    { key: 'name', label: 'Produk' },
    { key: 'category_name', label: 'Kategori' },
    { key: 'units', label: 'Satuan' },
    { key: 'stock', label: 'Stok', align: 'right', numeric: true },
    { key: 'status', label: 'Status' },
    { key: 'cost_price', label: 'HPP', align: 'right', numeric: true },
    { key: 'retail_price', label: 'Eceran', align: 'right', numeric: true },
    { key: 'wholesale_price', label: 'Grosir', align: 'right', numeric: true },
    { key: 'actions', label: 'Aksi', align: 'right' },
];

const form = useForm({
    name: '',
    sku: '',
    barcode: '',
    category_id: '',
    supplier_id: '',
    base_unit: 'pcs',
    initial_stock: 0,
    min_stock: 10,
    cost_price: 0,
    retail_price: 0,
    wholesale_price: '',
    wholesale_min_qty: '',
    is_active: true,
    units: [],
});

const deleteForm = useForm({});

function applyFilters() {
    router.get(
        '/products',
        {
            search: search.value || undefined,
            category_id: categoryId.value || undefined,
            stock_status: stockStatus.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
});

watch([categoryId, stockStatus], applyFilters);

function resetFilters() {
    search.value = '';
    categoryId.value = '';
    stockStatus.value = '';
    applyFilters();
}

function getStockStatus(product) {
    if (Number(product.stock) <= 0) {
        return { label: 'Habis', variant: 'danger' };
    }

    if (Number(product.stock) <= Number(product.min_stock)) {
        return { label: 'Menipis', variant: 'warning' };
    }

    return { label: 'Aman', variant: 'success' };
}

function conversionUnitCount(product) {
    return (product.units || []).filter((unit) => !unit.is_base).length;
}

function openCreateModal() {
    editingProduct.value = null;
    barcodeNotice.value = '';
    barcodeWarning.value = '';
    form.reset();
    form.clearErrors();
    form.base_unit = 'pcs';
    form.initial_stock = 0;
    form.min_stock = 10;
    form.cost_price = 0;
    form.retail_price = 0;
    form.wholesale_price = '';
    form.wholesale_min_qty = '';
    form.is_active = true;
    form.units = [];
    formModalOpen.value = true;
}

function openScannerFor(target, unitIndex = -1) {
    scannerTarget.value = target;
    scannerUnitIndex.value = unitIndex;
    scannerModalOpen.value = true;
}

function focusProductNameInput() {
    nextTick(() => {
        document.getElementById('product-name-input')?.focus?.();
    });
}

async function lookupBarcodeApi(code) {
    const response = await window.axios.get('/products/lookup-barcode', {
        params: { barcode: code },
        headers: { Accept: 'application/json' },
    });

    return response.data || { found: false };
}

async function checkBaseBarcode(rawCode = null) {
    const code = String(rawCode ?? form.barcode ?? '').trim();
    barcodeWarning.value = '';
    barcodeNotice.value = '';

    if (!code) {
        return;
    }

    form.barcode = code;
    lookupLoading.value = true;

    try {
        const data = await lookupBarcodeApi(code);

        if (data.found && data.product) {
            if (!editingProduct.value || data.product.id !== editingProduct.value.id) {
                barcodeWarning.value = `Barcode sudah terdaftar pada produk "${data.product.name}" (${data.product.sku}).`;
            }
        } else {
            if (!editingProduct.value && !form.sku && data.suggested_sku) {
                form.sku = data.suggested_sku;
            }
            focusProductNameInput();
        }
    } catch {
        focusProductNameInput();
    } finally {
        lookupLoading.value = false;
    }
}

async function onScannerDecoded(code) {
    const trimmed = String(code || '').trim();
    if (!trimmed) {
        return;
    }

    if (scannerTarget.value === 'search') {
        search.value = trimmed;
        applyFilters();
        return;
    }

    if (scannerTarget.value === 'base') {
        await checkBaseBarcode(trimmed);
        return;
    }

    if (scannerTarget.value === 'unit' && scannerUnitIndex.value >= 0 && form.units[scannerUnitIndex.value]) {
        form.units[scannerUnitIndex.value].barcode = trimmed;
        return;
    }

    // Mode 'quick_create': cari apakah barcode sudah ada, lalu buka edit atau tambah baru.
    lookupLoading.value = true;
    try {
        const data = await lookupBarcodeApi(trimmed);
        if (data.found && data.product) {
            openEditModal(data.product);
            barcodeNotice.value = 'Barcode sudah terdaftar pada produk ini. Anda dapat langsung memperbarui datanya.';
        } else {
            openCreateModal();
            form.barcode = trimmed;
            if (data.suggested_sku) {
                form.sku = data.suggested_sku;
            }
            focusProductNameInput();
        }
    } catch {
        openCreateModal();
        form.barcode = trimmed;
        focusProductNameInput();
    } finally {
        lookupLoading.value = false;
    }
}

function openEditModal(product) {
    editingProduct.value = product;
    barcodeNotice.value = '';
    barcodeWarning.value = '';
    form.clearErrors();
    form.name = product.name;
    form.sku = product.sku;
    form.barcode = product.barcode || '';
    form.category_id = product.category_id ? String(product.category_id) : '';
    form.supplier_id = product.supplier_id ? String(product.supplier_id) : '';
    form.base_unit = product.base_unit;
    form.initial_stock = 0;
    form.min_stock = product.min_stock;
    form.cost_price = product.cost_price;
    form.retail_price = product.retail_price;
    form.wholesale_price = product.wholesale_price !== null ? product.wholesale_price : '';
    form.wholesale_min_qty = product.wholesale_min_qty !== null ? product.wholesale_min_qty : '';
    form.is_active = Boolean(product.is_active);
    form.units = (product.units || [])
        .filter((unit) => !unit.is_base)
        .map((unit) => ({
            id: unit.id,
            unit_name: unit.unit_name,
            conversion_factor: unit.conversion_factor,
            barcode: unit.barcode || '',
            cost_price: unit.cost_price,
            retail_price: unit.retail_price,
            wholesale_price: unit.wholesale_price !== null ? unit.wholesale_price : '',
            wholesale_min_qty: unit.wholesale_min_qty !== null ? unit.wholesale_min_qty : '',
        }));
    formModalOpen.value = true;
}

function addUnitRow() {
    form.units.push({
        id: null,
        unit_name: '',
        conversion_factor: 1,
        barcode: '',
        cost_price: 0,
        retail_price: 0,
        wholesale_price: '',
        wholesale_min_qty: '',
    });
}

function removeUnitRow(index) {
    form.units.splice(index, 1);
}

function normalizeNullableNumber(value) {
    return value === '' || value === null || value === undefined ? null : Number(value);
}

function submitProduct() {
    form.transform((data) => ({
        ...data,
        category_id: data.category_id ? Number(data.category_id) : null,
        supplier_id: data.supplier_id ? Number(data.supplier_id) : null,
        barcode: data.barcode || null,
        initial_stock: Number(data.initial_stock || 0),
        min_stock: Number(data.min_stock || 0),
        cost_price: Number(data.cost_price || 0),
        retail_price: Number(data.retail_price || 0),
        wholesale_price: normalizeNullableNumber(data.wholesale_price),
        wholesale_min_qty: normalizeNullableNumber(data.wholesale_min_qty),
        units: data.units.map((unit) => ({
            id: unit.id || undefined,
            unit_name: unit.unit_name,
            conversion_factor: Number(unit.conversion_factor || 0),
            barcode: unit.barcode || null,
            cost_price: Number(unit.cost_price || 0),
            retail_price: Number(unit.retail_price || 0),
            wholesale_price: normalizeNullableNumber(unit.wholesale_price),
            wholesale_min_qty: normalizeNullableNumber(unit.wholesale_min_qty),
        })),
    }));

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formModalOpen.value = false;
            editingProduct.value = null;
        },
    };

    if (editingProduct.value) {
        form.put(`/products/${editingProduct.value.id}`, options);
    } else {
        form.post('/products', options);
    }
}

function openDeleteModal(product) {
    deletingProduct.value = product;
    deleteModalOpen.value = true;
}

function confirmDelete() {
    if (!deletingProduct.value) {
        return;
    }

    deleteForm.delete(`/products/${deletingProduct.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteModalOpen.value = false;
            deletingProduct.value = null;
        },
    });
}
</script>

<template>
    <Head title="Produk & Satuan" />

    <DashboardLayout
        title="Produk & Satuan"
        subtitle="Kelola master produk, konversi multi-satuan, HPP, eceran, dan grosir"
    >
        <template #actions>
            <BaseButton variant="outline" size="sm" @click="openScannerFor('quick_create')">
                <ScanBarcode class="h-4 w-4 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                <span>Scan &amp; Tambah</span>
            </BaseButton>
            <BaseButton variant="primary" size="sm" @click="openCreateModal">
                <Plus class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Tambah Produk</span>
            </BaseButton>
        </template>

        <BaseTable
            dense
            :columns="columns"
            :rows="products.data"
            empty-title="Tidak ada produk ditemukan"
            empty-description="Tambahkan produk baru atau ubah kata kunci dan filter pencarian."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="flex w-full items-center gap-1.5 sm:w-72">
                            <div class="min-w-0 flex-1">
                                <BaseInput
                                    v-model="search"
                                    type="search"
                                    placeholder="Cari nama, SKU, atau barcode..."
                                    aria-label="Cari produk"
                                >
                                    <template #leading>
                                        <Search class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                    </template>
                                    <template v-if="search" #trailing>
                                        <button
                                            type="button"
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-md text-[#64748B] hover:bg-slate-100 hover:text-[#0F172A]"
                                            aria-label="Hapus pencarian"
                                            @click="search = ''"
                                        >
                                            <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                                        </button>
                                    </template>
                                </BaseInput>
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#2563EB] hover:bg-slate-50"
                                aria-label="Scan barcode untuk mencari produk"
                                title="Scan barcode untuk mencari"
                                @click="openScannerFor('search')"
                            >
                                <ScanBarcode class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                            </button>
                        </div>

                        <select
                            v-model="categoryId"
                            aria-label="Filter kategori"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Semua kategori</option>
                            <option
                                v-for="category in categories"
                                :key="category.id"
                                :value="String(category.id)"
                            >
                                {{ category.name }}
                            </option>
                        </select>

                        <select
                            v-model="stockStatus"
                            aria-label="Filter status stok"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Semua status stok</option>
                            <option value="safe">Aman</option>
                            <option value="low">Menipis</option>
                            <option value="out">Habis</option>
                        </select>

                        <BaseButton
                            v-if="search || categoryId || stockStatus"
                            variant="ghost"
                            size="sm"
                            @click="resetFilters"
                        >
                            Reset
                        </BaseButton>
                    </div>

                    <p class="pos-num shrink-0 text-[12px] text-[#64748B]">
                        {{ products.total }} produk
                    </p>
                </div>
            </template>

            <template #cell-name="{ row }">
                <div>
                    <p class="font-medium text-[#0F172A]">{{ row.name }}</p>
                    <p class="text-[11px] text-[#64748B]">
                        {{ row.sku }}<span v-if="row.barcode"> · {{ row.barcode }}</span>
                    </p>
                </div>
            </template>

            <template #cell-category_name="{ value }">
                <span class="text-[#64748B]">{{ value }}</span>
            </template>

            <template #cell-units="{ row }">
                <div class="flex items-center gap-1.5">
                    <span class="text-[#0F172A]">{{ row.base_unit }}</span>
                    <BaseBadge v-if="conversionUnitCount(row) > 0" variant="info" numeric>
                        +{{ conversionUnitCount(row) }}
                    </BaseBadge>
                </div>
            </template>

            <template #cell-stock="{ row }">
                <span class="font-medium text-[#0F172A]">{{ Number(row.stock) }}</span>
                <span class="ml-1 text-[12px] text-[#64748B]">{{ row.base_unit }}</span>
            </template>

            <template #cell-status="{ row }">
                <BaseBadge :variant="getStockStatus(row).variant" dot>
                    {{ getStockStatus(row).label }}
                </BaseBadge>
            </template>

            <template #cell-cost_price="{ value }">
                <span class="text-[#64748B]">{{ formatRupiah(value) }}</span>
            </template>

            <template #cell-retail_price="{ value }">
                <span class="font-medium text-[#0F172A]">{{ formatRupiah(value) }}</span>
            </template>

            <template #cell-wholesale_price="{ row }">
                <template v-if="row.wholesale_price !== null">
                    <span class="font-medium text-blue-700">{{ formatRupiah(row.wholesale_price) }}</span>
                    <span class="ml-1 text-[11px] text-[#64748B]">(min {{ Number(row.wholesale_min_qty) }})</span>
                </template>
                <span v-else class="text-[#64748B]">-</span>
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50"
                        :aria-label="`Edit ${row.name}`"
                        title="Edit"
                        @click="openEditModal(row)"
                    >
                        <Pencil class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#DC2626] hover:bg-red-50"
                        :aria-label="`Hapus ${row.name}`"
                        title="Hapus"
                        @click="openDeleteModal(row)"
                    >
                        <Trash2 class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>
            </template>

            <template v-if="products.last_page > 1" #footer>
                <div class="flex items-center justify-between gap-3">
                    <p class="pos-num">
                        Menampilkan {{ products.from || 0 }}-{{ products.to || 0 }} dari {{ products.total }} data
                    </p>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, idx) in products.links" :key="idx">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                preserve-scroll
                                preserve-state
                                :class="[
                                    'pos-num inline-flex h-7 min-w-7 items-center justify-center rounded-md border px-2 text-[12px] font-medium',
                                    link.active
                                        ? 'border-[#2563EB] bg-[#2563EB] text-white'
                                        : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                                ]"
                            >
                                <span v-html="link.label" />
                            </Link>
                        </template>
                    </div>
                </div>
            </template>
        </BaseTable>

        <!-- Modal Tambah / Edit Produk -->
        <BaseModal
            v-model:open="formModalOpen"
            :title="editingProduct ? `Edit Produk: ${editingProduct.name}` : 'Tambah Produk Baru'"
            description="Atur satuan dasar, harga eceran/grosir, serta satuan konversi tambahan."
            size="xl"
        >
            <form id="product-form" class="space-y-5" @submit.prevent="submitProduct">
                <div
                    v-if="barcodeNotice"
                    role="status"
                    class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-[12px] text-blue-900"
                >
                    {{ barcodeNotice }}
                </div>

                <div
                    v-if="barcodeWarning"
                    role="alert"
                    class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[12px] text-amber-900"
                >
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" :stroke-width="1.5" aria-hidden="true" />
                    <span>{{ barcodeWarning }}</span>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <BaseInput
                            id="product-name-input"
                            v-model="form.name"
                            label="Nama Produk"
                            placeholder="Contoh: Indomie Goreng"
                            :error="form.errors.name"
                            required
                        />
                    </div>
                    <BaseInput
                        v-model="form.sku"
                        label="SKU"
                        :placeholder="editingProduct ? 'PRD-001' : 'Otomatis jika kosong'"
                        :error="form.errors.sku"
                        :required="Boolean(editingProduct)"
                    />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="space-y-1.5">
                        <label for="prod-category" class="block text-[13px] font-medium text-[#0F172A]">Kategori</label>
                        <select
                            id="prod-category"
                            v-model="form.category_id"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Tanpa kategori</option>
                            <option v-for="category in categories" :key="category.id" :value="String(category.id)">
                                {{ category.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.category_id" class="text-[12px] text-[#DC2626]">{{ form.errors.category_id }}</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="prod-supplier" class="block text-[13px] font-medium text-[#0F172A]">Supplier Utama</label>
                        <select
                            id="prod-supplier"
                            v-model="form.supplier_id"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Tanpa supplier</option>
                            <option v-for="supplier in suppliers" :key="supplier.id" :value="String(supplier.id)">
                                {{ supplier.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.supplier_id" class="text-[12px] text-[#DC2626]">{{ form.errors.supplier_id }}</p>
                    </div>

                    <div class="flex items-end gap-1.5">
                        <div class="min-w-0 flex-1">
                            <BaseInput
                                v-model="form.barcode"
                                label="Barcode Satuan Dasar"
                                placeholder="Scan atau ketik"
                                :error="form.errors.barcode"
                                autocomplete="off"
                                @keydown.enter.prevent="checkBaseBarcode()"
                            />
                        </div>
                        <BaseButton
                            type="button"
                            variant="outline"
                            size="md"
                            class="shrink-0 px-2.5"
                            :loading="lookupLoading"
                            title="Scan barcode dengan kamera"
                            @click="openScannerFor('base')"
                        >
                            <ScanBarcode class="h-4 w-4 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                            <span>Scan</span>
                        </BaseButton>
                    </div>
                </div>

                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-3.5">
                    <h3 class="mb-3 text-[13px] font-semibold text-[#0F172A]">Satuan Dasar &amp; Harga</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <BaseInput
                            v-model="form.base_unit"
                            label="Satuan Dasar"
                            placeholder="pcs"
                            :error="form.errors.base_unit"
                            required
                        />
                        <BaseInput
                            v-if="!editingProduct"
                            v-model="form.initial_stock"
                            label="Stok Awal"
                            type="number"
                            step="any"
                            min="0"
                            numeric
                            :error="form.errors.initial_stock"
                        />
                        <BaseInput
                            v-model="form.min_stock"
                            label="Batas Min."
                            type="number"
                            step="any"
                            min="0"
                            numeric
                            :error="form.errors.min_stock"
                            required
                        />
                        <BaseInput
                            v-model="form.cost_price"
                            label="HPP"
                            type="number"
                            step="any"
                            min="0"
                            prefix="Rp"
                            numeric
                            :error="form.errors.cost_price"
                            required
                        />
                        <BaseInput
                            v-model="form.retail_price"
                            label="Harga Eceran"
                            type="number"
                            step="any"
                            min="0"
                            prefix="Rp"
                            numeric
                            :error="form.errors.retail_price"
                            required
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
                            :error="form.errors.wholesale_price"
                        />
                        <BaseInput
                            v-model="form.wholesale_min_qty"
                            label="Min. Qty Grosir"
                            type="number"
                            step="any"
                            min="0"
                            numeric
                            placeholder="Misal: 10"
                            :error="form.errors.wholesale_min_qty"
                        />
                    </div>
                </div>

                <!-- Input Dinamis Satuan Konversi -->
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-[13px] font-semibold text-[#0F172A]">Satuan Konversi (Opsional)</h3>
                            <p class="text-[12px] text-[#64748B]">
                                Contoh: 1 dus = 40 {{ form.base_unit || 'pcs' }}
                            </p>
                        </div>
                        <BaseButton variant="outline" size="sm" @click="addUnitRow">
                            <Plus class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                            <span>Tambah Satuan</span>
                        </BaseButton>
                    </div>

                    <div
                        v-if="!form.units.length"
                        class="rounded-lg border border-dashed border-[#E2E8F0] px-4 py-4 text-center text-[12px] text-[#64748B]"
                    >
                        Belum ada satuan konversi. Klik "Tambah Satuan" jika produk dijual dalam dus, renceng, atau karung.
                    </div>

                    <div
                        v-for="(unit, idx) in form.units"
                        :key="unit.id || `new-${idx}`"
                        class="rounded-lg border border-[#E2E8F0] bg-white p-3"
                    >
                        <div class="mb-2 flex items-center justify-between">
                            <p class="text-[12px] font-medium text-[#64748B]">
                                Satuan konversi #{{ idx + 1 }}
                                <span v-if="unit.unit_name && unit.conversion_factor" class="pos-num text-[#0F172A]">
                                    (1 {{ unit.unit_name }} = {{ unit.conversion_factor }} {{ form.base_unit || 'pcs' }})
                                </span>
                            </p>
                            <button
                                type="button"
                                class="inline-flex h-7 items-center gap-1 rounded-md px-2 text-[12px] text-[#DC2626] hover:bg-red-50"
                                @click="removeUnitRow(idx)"
                            >
                                <Trash2 class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                                <span>Hapus</span>
                            </button>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-7">
                            <BaseInput
                                v-model="unit.unit_name"
                                label="Nama Satuan"
                                placeholder="dus"
                                :error="form.errors[`units.${idx}.unit_name`]"
                                required
                            />
                            <BaseInput
                                v-model="unit.conversion_factor"
                                label="Isi Dasar"
                                type="number"
                                step="any"
                                min="0.001"
                                numeric
                                :error="form.errors[`units.${idx}.conversion_factor`]"
                                required
                            />
                            <div class="flex items-end gap-1">
                                <div class="min-w-0 flex-1">
                                    <BaseInput
                                        v-model="unit.barcode"
                                        label="Barcode"
                                        placeholder="Opsional"
                                        :error="form.errors[`units.${idx}.barcode`]"
                                    />
                                </div>
                                <button
                                    type="button"
                                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#2563EB] hover:bg-slate-50"
                                    :aria-label="`Scan barcode satuan ${idx + 1}`"
                                    title="Scan barcode satuan"
                                    @click="openScannerFor('unit', idx)"
                                >
                                    <ScanBarcode class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                </button>
                            </div>
                            <BaseInput
                                v-model="unit.cost_price"
                                label="HPP"
                                type="number"
                                step="any"
                                min="0"
                                numeric
                                :error="form.errors[`units.${idx}.cost_price`]"
                                required
                            />
                            <BaseInput
                                v-model="unit.retail_price"
                                label="Eceran"
                                type="number"
                                step="any"
                                min="0"
                                numeric
                                :error="form.errors[`units.${idx}.retail_price`]"
                                required
                            />
                            <BaseInput
                                v-model="unit.wholesale_price"
                                label="Grosir"
                                type="number"
                                step="any"
                                min="0"
                                numeric
                                placeholder="Opsional"
                                :error="form.errors[`units.${idx}.wholesale_price`]"
                            />
                            <BaseInput
                                v-model="unit.wholesale_min_qty"
                                label="Min. Grosir"
                                type="number"
                                step="any"
                                min="0.001"
                                numeric
                                placeholder="Opsional"
                                :error="form.errors[`units.${idx}.wholesale_min_qty`]"
                            />
                        </div>
                    </div>
                </div>
            </form>

            <template #footer>
                <BaseButton variant="outline" @click="formModalOpen = false">
                    Batal
                </BaseButton>
                <BaseButton
                    type="submit"
                    form="product-form"
                    variant="primary"
                    :loading="form.processing"
                >
                    {{ editingProduct ? 'Simpan Perubahan' : 'Simpan Produk' }}
                </BaseButton>
            </template>
        </BaseModal>

        <!-- Modal Konfirmasi Hapus -->
        <BaseModal
            v-model:open="deleteModalOpen"
            title="Hapus Produk"
            size="sm"
        >
            <p class="text-[13px] text-[#0F172A]">
                Produk <span class="font-semibold">{{ deletingProduct?.name }}</span> akan dinonaktifkan dari daftar master produk. Riwayat transaksi lama tetap tersimpan.
            </p>

            <template #footer>
                <BaseButton variant="outline" @click="deleteModalOpen = false">
                    Batal
                </BaseButton>
                <BaseButton variant="danger" :loading="deleteForm.processing" @click="confirmDelete">
                    Hapus Produk
                </BaseButton>
            </template>
        </BaseModal>

        <BarcodeScannerModal
            v-model:open="scannerModalOpen"
            :title="scannerTarget === 'search' ? 'Scan Barcode untuk Cari' : 'Scan Barcode Produk'"
            description="Arahkan kamera ke barcode barang."
            :manual-submit-label="scannerTarget === 'search' ? 'Cari' : 'Gunakan'"
            elevated
            @decoded="onScannerDecoded"
        />
    </DashboardLayout>
</template>
