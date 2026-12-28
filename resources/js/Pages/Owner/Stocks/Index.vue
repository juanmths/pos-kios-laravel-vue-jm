<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDownToLine, ClipboardCheck, Search, X } from 'lucide-vue-next';
import DashboardLayout from '../../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseInput, BaseModal, BaseTable } from '../../../Components/UI';
import { formatRupiah } from '../../../utils/rupiah';

const props = defineProps({
    movements: {
        type: Object,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
    suppliers: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', type: '', product_id: '' }),
    },
    preselectedProductId: {
        type: Number,
        default: null,
    },
});

const search = ref(props.filters.search || '');
const typeFilter = ref(props.filters.type || '');
const productFilter = ref(props.filters.product_id || '');

const restockModalOpen = ref(false);
const opnameModalOpen = ref(false);

let searchTimer = null;

const columns = [
    { key: 'moved_at', label: 'Waktu' },
    { key: 'type', label: 'Jenis' },
    { key: 'product_name', label: 'Produk' },
    { key: 'quantity', label: 'Mutasi', align: 'right', numeric: true },
    { key: 'stock_change', label: 'Stok (Sebelum / Sesudah)', align: 'right', numeric: true },
    { key: 'unit_cost', label: 'HPP Satuan', align: 'right', numeric: true },
    { key: 'user_name', label: 'Oleh' },
    { key: 'notes', label: 'Catatan' },
];

const restockForm = useForm({
    product_id: '',
    supplier_id: '',
    unit: '',
    quantity: 1,
    unit_cost: '',
    notes: '',
});

const opnameForm = useForm({
    product_id: '',
    unit: '',
    actual_quantity: 0,
    notes: '',
});

function findProduct(id) {
    return props.products.find((product) => String(product.id) === String(id)) ?? null;
}

const restockProduct = computed(() => findProduct(restockForm.product_id));
const opnameProduct = computed(() => findProduct(opnameForm.product_id));

const restockUnitInfo = computed(() => {
    const product = restockProduct.value;
    if (!product) {
        return null;
    }

    return product.units.find((unit) => unit.unit_name === restockForm.unit) ?? product.units[0] ?? null;
});

const opnameUnitInfo = computed(() => {
    const product = opnameProduct.value;
    if (!product) {
        return null;
    }

    return product.units.find((unit) => unit.unit_name === opnameForm.unit) ?? product.units[0] ?? null;
});

const restockBasePreview = computed(() => {
    const factor = Number(restockUnitInfo.value?.conversion_factor || 1);
    const qty = Number(restockForm.quantity || 0);
    return Math.round(qty * factor * 1000) / 1000;
});

const opnameSystemInUnit = computed(() => {
    if (!opnameProduct.value) {
        return 0;
    }

    const factor = Number(opnameUnitInfo.value?.conversion_factor || 1);
    return Math.round((Number(opnameProduct.value.stock) / factor) * 1000) / 1000;
});

const opnameDifferenceBase = computed(() => {
    if (!opnameProduct.value) {
        return 0;
    }

    const factor = Number(opnameUnitInfo.value?.conversion_factor || 1);
    const actualBase = Number(opnameForm.actual_quantity || 0) * factor;
    return Math.round((actualBase - Number(opnameProduct.value.stock)) * 1000) / 1000;
});

watch(
    () => restockForm.product_id,
    (productId) => {
        const product = findProduct(productId);
        if (!product) {
            return;
        }

        const baseUnit = product.units.find((u) => u.is_base) ?? product.units[0];
        restockForm.unit = baseUnit ? baseUnit.unit_name : product.base_unit;
        restockForm.unit_cost = baseUnit ? baseUnit.cost_price : product.cost_price;
        restockForm.supplier_id = product.supplier_id ? String(product.supplier_id) : '';
    },
);

watch(
    () => restockForm.unit,
    (unitName) => {
        const product = restockProduct.value;
        const unit = product?.units.find((u) => u.unit_name === unitName);
        if (unit) {
            restockForm.unit_cost = unit.cost_price;
        }
    },
);

watch(
    () => opnameForm.product_id,
    (productId) => {
        const product = findProduct(productId);
        if (!product) {
            return;
        }

        const baseUnit = product.units.find((u) => u.is_base) ?? product.units[0];
        opnameForm.unit = baseUnit ? baseUnit.unit_name : product.base_unit;
        opnameForm.actual_quantity = Number(product.stock);
    },
);

function applyFilters() {
    router.get(
        '/stocks',
        {
            search: search.value || undefined,
            type: typeFilter.value || undefined,
            product_id: productFilter.value || undefined,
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

watch([typeFilter, productFilter], applyFilters);

function resetFilters() {
    search.value = '';
    typeFilter.value = '';
    productFilter.value = '';
    applyFilters();
}

function movementBadgeVariant(type) {
    if (type === 'purchase' || type === 'return') {
        return 'success';
    }

    if (type === 'sale') {
        return 'info';
    }

    return 'warning';
}

function openRestockModal(productId = '') {
    restockForm.reset();
    restockForm.clearErrors();
    restockForm.quantity = 1;
    if (productId) {
        restockForm.product_id = String(productId);
    }
    restockModalOpen.value = true;
}

function openOpnameModal() {
    opnameForm.reset();
    opnameForm.clearErrors();
    opnameForm.actual_quantity = 0;
    opnameModalOpen.value = true;
}

function submitRestock() {
    restockForm.transform((data) => ({
        product_id: Number(data.product_id),
        supplier_id: data.supplier_id ? Number(data.supplier_id) : null,
        unit: data.unit || null,
        quantity: Number(data.quantity),
        unit_cost: data.unit_cost === '' ? null : Number(data.unit_cost),
        notes: data.notes || null,
    })).post('/stocks/restock', {
        preserveScroll: true,
        onSuccess: () => {
            restockModalOpen.value = false;
        },
    });
}

function submitOpname() {
    opnameForm.transform((data) => ({
        product_id: Number(data.product_id),
        unit: data.unit || null,
        actual_quantity: Number(data.actual_quantity),
        notes: data.notes,
    })).post('/stocks/opname', {
        preserveScroll: true,
        onSuccess: () => {
            opnameModalOpen.value = false;
        },
    });
}

onMounted(() => {
    if (typeof window === 'undefined') {
        return;
    }

    const params = new URLSearchParams(window.location.search);
    if (params.get('open_restock') === '1' && props.preselectedProductId) {
        openRestockModal(props.preselectedProductId);
    }
});
</script>

<template>
    <Head title="Manajemen Stok" />

    <DashboardLayout
        title="Manajemen Stok"
        subtitle="Riwayat mutasi stok, kulakan dari supplier, dan stok opname"
    >
        <template #actions>
            <BaseButton variant="outline" size="sm" @click="openOpnameModal">
                <ClipboardCheck class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Stok Opname</span>
            </BaseButton>
            <BaseButton variant="primary" size="sm" @click="openRestockModal()">
                <ArrowDownToLine class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Catat Kulakan</span>
            </BaseButton>
        </template>

        <BaseTable
            dense
            :columns="columns"
            :rows="movements.data"
            empty-title="Belum ada riwayat mutasi stok"
            empty-description="Mutasi akan tercatat otomatis saat transaksi, kulakan, atau stok opname."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="w-full sm:w-64">
                            <BaseInput
                                v-model="search"
                                type="search"
                                placeholder="Cari produk, SKU, atau catatan..."
                                aria-label="Cari mutasi stok"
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

                        <select
                            v-model="typeFilter"
                            aria-label="Filter jenis mutasi"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Semua jenis</option>
                            <option value="purchase">Kulakan</option>
                            <option value="sale">Penjualan</option>
                            <option value="adjustment">Stok Opname</option>
                            <option value="return">Retur</option>
                        </select>

                        <select
                            v-model="productFilter"
                            aria-label="Filter produk"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Semua produk</option>
                            <option v-for="product in products" :key="product.id" :value="String(product.id)">
                                {{ product.name }}
                            </option>
                        </select>

                        <BaseButton
                            v-if="search || typeFilter || productFilter"
                            variant="ghost"
                            size="sm"
                            @click="resetFilters"
                        >
                            Reset
                        </BaseButton>
                    </div>

                    <p class="pos-num shrink-0 text-[12px] text-[#64748B]">
                        {{ movements.total }} mutasi
                    </p>
                </div>
            </template>

            <template #cell-moved_at="{ value }">
                <span class="pos-num whitespace-nowrap text-[#64748B]">{{ value }}</span>
            </template>

            <template #cell-type="{ row }">
                <BaseBadge :variant="movementBadgeVariant(row.type)">
                    {{ row.type_label }}
                </BaseBadge>
            </template>

            <template #cell-product_name="{ row }">
                <div>
                    <p class="font-medium text-[#0F172A]">{{ row.product_name }}</p>
                    <p class="text-[11px] text-[#64748B]">{{ row.product_sku }}</p>
                </div>
            </template>

            <template #cell-quantity="{ row }">
                <p
                    :class="[
                        'font-semibold',
                        row.quantity >= 0 ? 'text-emerald-700' : 'text-[#DC2626]',
                    ]"
                >
                    {{ row.quantity > 0 ? '+' : '' }}{{ Number(row.quantity) }} {{ row.unit_name }}
                </p>
                <p v-if="row.conversion_factor > 1" class="text-[11px] text-[#64748B]">
                    ({{ row.base_quantity > 0 ? '+' : '' }}{{ Number(row.base_quantity) }} {{ row.base_unit }})
                </p>
            </template>

            <template #cell-stock_change="{ row }">
                <span class="text-[#64748B]">{{ Number(row.stock_before) }}</span>
                <span class="mx-1 text-[#64748B]">/</span>
                <span class="font-medium text-[#0F172A]">{{ Number(row.stock_after) }} {{ row.base_unit }}</span>
            </template>

            <template #cell-unit_cost="{ value }">
                <span class="text-[#64748B]">{{ value !== null ? formatRupiah(value) : '-' }}</span>
            </template>

            <template #cell-notes="{ value }">
                <span class="line-clamp-2 max-w-[220px] text-[12px] text-[#64748B]">{{ value }}</span>
            </template>

            <template v-if="movements.last_page > 1" #footer>
                <div class="flex items-center justify-between gap-3">
                    <p class="pos-num">
                        Menampilkan {{ movements.from || 0 }}-{{ movements.to || 0 }} dari {{ movements.total }} data
                    </p>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, idx) in movements.links" :key="idx">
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

        <!-- Modal Catat Barang Masuk / Kulakan -->
        <BaseModal
            v-model:open="restockModalOpen"
            title="Catat Barang Masuk (Kulakan)"
            description="Stok produk otomatis bertambah sesuai konversi satuan dan tercatat ke riwayat mutasi."
            size="md"
        >
            <form id="restock-form" class="space-y-4" @submit.prevent="submitRestock">
                <div class="space-y-1.5">
                    <label for="restock-product" class="block text-[13px] font-medium text-[#0F172A]">
                        Produk <span class="text-[#DC2626]">*</span>
                    </label>
                    <select
                        id="restock-product"
                        v-model="restockForm.product_id"
                        required
                        class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Pilih produk</option>
                        <option v-for="product in products" :key="product.id" :value="String(product.id)">
                            {{ product.name }} (stok: {{ Number(product.stock) }} {{ product.base_unit }})
                        </option>
                    </select>
                    <p v-if="restockForm.errors.product_id" class="text-[12px] text-[#DC2626]">
                        {{ restockForm.errors.product_id }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="restock-supplier" class="block text-[13px] font-medium text-[#0F172A]">Supplier</label>
                        <select
                            id="restock-supplier"
                            v-model="restockForm.supplier_id"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Pilih supplier (opsional)</option>
                            <option v-for="supplier in suppliers" :key="supplier.id" :value="String(supplier.id)">
                                {{ supplier.name }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label for="restock-unit" class="block text-[13px] font-medium text-[#0F172A]">Satuan</label>
                        <select
                            id="restock-unit"
                            v-model="restockForm.unit"
                            :disabled="!restockProduct"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 disabled:bg-slate-50"
                        >
                            <option
                                v-for="unit in restockProduct?.units || []"
                                :key="unit.unit_name"
                                :value="unit.unit_name"
                            >
                                {{ unit.unit_name }} (isi {{ Number(unit.conversion_factor) }} {{ restockProduct?.base_unit }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <BaseInput
                        v-model="restockForm.quantity"
                        label="Jumlah Masuk"
                        type="number"
                        step="any"
                        min="0.001"
                        numeric
                        :error="restockForm.errors.quantity"
                        required
                    />
                    <BaseInput
                        v-model="restockForm.unit_cost"
                        label="HPP per Satuan"
                        type="number"
                        step="any"
                        min="0"
                        prefix="Rp"
                        numeric
                        :error="restockForm.errors.unit_cost"
                    />
                </div>

                <div
                    v-if="restockProduct"
                    class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-[12px] text-blue-800"
                >
                    Stok dasar bertambah
                    <span class="pos-num font-semibold">+{{ restockBasePreview }} {{ restockProduct.base_unit }}</span>
                    (dari <span class="pos-num">{{ Number(restockProduct.stock) }}</span>
                    menjadi <span class="pos-num font-semibold">{{ Number(restockProduct.stock) + restockBasePreview }} {{ restockProduct.base_unit }}</span>).
                </div>

                <BaseInput
                    v-model="restockForm.notes"
                    label="Catatan"
                    placeholder="Misal: Nomor faktur atau keterangan kulakan"
                    :error="restockForm.errors.notes"
                />
            </form>

            <template #footer>
                <BaseButton variant="outline" @click="restockModalOpen = false">Batal</BaseButton>
                <BaseButton type="submit" form="restock-form" variant="primary" :loading="restockForm.processing">
                    Simpan Kulakan
                </BaseButton>
            </template>
        </BaseModal>

        <!-- Modal Stok Opname -->
        <BaseModal
            v-model:open="opnameModalOpen"
            title="Stok Opname"
            description="Sesuaikan stok sistem dengan hasil hitung fisik di toko."
            size="md"
        >
            <form id="opname-form" class="space-y-4" @submit.prevent="submitOpname">
                <div class="space-y-1.5">
                    <label for="opname-product" class="block text-[13px] font-medium text-[#0F172A]">
                        Produk <span class="text-[#DC2626]">*</span>
                    </label>
                    <select
                        id="opname-product"
                        v-model="opnameForm.product_id"
                        required
                        class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Pilih produk</option>
                        <option v-for="product in products" :key="product.id" :value="String(product.id)">
                            {{ product.name }} (sistem: {{ Number(product.stock) }} {{ product.base_unit }})
                        </option>
                    </select>
                    <p v-if="opnameForm.errors.product_id" class="text-[12px] text-[#DC2626]">
                        {{ opnameForm.errors.product_id }}
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="opname-unit" class="block text-[13px] font-medium text-[#0F172A]">Satuan Hitung</label>
                        <select
                            id="opname-unit"
                            v-model="opnameForm.unit"
                            :disabled="!opnameProduct"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 disabled:bg-slate-50"
                        >
                            <option
                                v-for="unit in opnameProduct?.units || []"
                                :key="unit.unit_name"
                                :value="unit.unit_name"
                            >
                                {{ unit.unit_name }} (isi {{ Number(unit.conversion_factor) }} {{ opnameProduct?.base_unit }})
                            </option>
                        </select>
                    </div>

                    <BaseInput
                        v-model="opnameForm.actual_quantity"
                        label="Stok Fisik Aktual"
                        type="number"
                        step="any"
                        min="0"
                        numeric
                        :error="opnameForm.errors.actual_quantity"
                        required
                    />
                </div>

                <div
                    v-if="opnameProduct"
                    class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2 text-[12px] text-[#0F172A]"
                >
                    Stok sistem saat ini:
                    <span class="pos-num font-semibold">{{ opnameSystemInUnit }} {{ opnameForm.unit }}</span>.
                    Selisih:
                    <span
                        :class="[
                            'pos-num font-semibold',
                            opnameDifferenceBase < 0
                                ? 'text-[#DC2626]'
                                : opnameDifferenceBase > 0
                                    ? 'text-emerald-700'
                                    : 'text-[#64748B]',
                        ]"
                    >
                        {{ opnameDifferenceBase > 0 ? '+' : '' }}{{ opnameDifferenceBase }} {{ opnameProduct.base_unit }}
                    </span>.
                </div>

                <BaseInput
                    v-model="opnameForm.notes"
                    label="Alasan Penyesuaian"
                    placeholder="Contoh: Barang rusak atau selisih hitung rak"
                    :error="opnameForm.errors.notes"
                    required
                />
            </form>

            <template #footer>
                <BaseButton variant="outline" @click="opnameModalOpen = false">Batal</BaseButton>
                <BaseButton type="submit" form="opname-form" variant="primary" :loading="opnameForm.processing">
                    Simpan Penyesuaian
                </BaseButton>
            </template>
        </BaseModal>
    </DashboardLayout>
</template>
