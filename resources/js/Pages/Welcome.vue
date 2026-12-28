<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Search, X } from 'lucide-vue-next';
import DashboardLayout from '../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseInput, BaseModal, BaseTable } from '../Components/UI';
import { formatRupiah } from '../utils/rupiah';

const props = defineProps({
    canAccessDashboard: {
        type: Boolean,
        default: false,
    },
    summary: {
        type: Object,
        required: true,
    },
    products: {
        type: Array,
        default: () => [],
    },
});

const searchQuery = ref('');
const selectedProduct = ref(null);
const detailModalOpen = ref(false);

const columns = [
    { key: 'name', label: 'Produk' },
    { key: 'stock', label: 'Stok Dasar', align: 'right', numeric: true },
    { key: 'status', label: 'Status' },
    { key: 'cost_price', label: 'HPP', align: 'right', numeric: true },
    { key: 'retail_price', label: 'Eceran', align: 'right', numeric: true },
    { key: 'wholesale_price', label: 'Grosir', align: 'right', numeric: true },
    { key: 'actions', label: 'Aksi', align: 'right' },
];

const unitColumns = [
    { key: 'unit_name', label: 'Satuan' },
    { key: 'conversion_factor', label: 'Isi Dasar', align: 'right', numeric: true },
    { key: 'cost_price', label: 'HPP', align: 'right', numeric: true },
    { key: 'retail_price', label: 'Eceran', align: 'right', numeric: true },
    { key: 'wholesale_price', label: 'Grosir', align: 'right', numeric: true },
];

const filteredProducts = computed(() => {
    const keyword = searchQuery.value.trim().toLowerCase();

    if (!keyword) {
        return props.products;
    }

    return props.products.filter((product) =>
        [product.name, product.sku, product.category]
            .filter(Boolean)
            .some((field) => field.toLowerCase().includes(keyword)),
    );
});

function getStockStatus(product) {
    if (Number(product.stock) <= 0) {
        return { label: 'Habis', variant: 'danger' };
    }

    if (Number(product.stock) <= Number(product.min_stock)) {
        return { label: 'Menipis', variant: 'warning' };
    }

    return { label: 'Aman', variant: 'success' };
}

function openDetail(product) {
    selectedProduct.value = product;
    detailModalOpen.value = true;
}

function resetSearch() {
    searchQuery.value = '';
}
</script>

<template>
    <Head title="Ringkasan" />

    <DashboardLayout
        title="Ringkasan Kios"
        subtitle="Status data awal dan komponen antarmuka POS Kios"
    >
        <template #actions>
            <BaseButton
                v-if="canAccessDashboard"
                href="/dashboard"
                variant="primary"
                size="sm"
            >
                Buka Dashboard
            </BaseButton>
            <BaseButton
                v-else
                href="/login"
                variant="primary"
                size="sm"
            >
                Masuk
            </BaseButton>
        </template>
        <!-- Strip ringkasan padat -->
        <section
            aria-label="Ringkasan angka kios"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Kategori</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.categories }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Produk Aktif</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.products }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Shift Dibuka</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.open_shifts }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Total Kasbon</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#DC2626]">
                    {{ formatRupiah(summary.total_debt) }}
                </p>
            </div>
        </section>

        <!-- Tabel master produk dengan pencarian dan modal multi-satuan -->
        <section aria-label="Daftar produk contoh">
            <BaseTable
                :columns="columns"
                :rows="filteredProducts"
                :empty-title="searchQuery ? 'Produk tidak ditemukan' : 'Belum ada data produk'"
                :empty-description="
                    searchQuery
                        ? 'Ubah kata kunci pencarian untuk melihat produk lain.'
                        : 'Jalankan seeder untuk mengisi data produk kios contoh.'
                "
            >
                <template #toolbar>
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-[14px] font-semibold text-[#0F172A]">Daftar Produk</h2>
                            <p class="text-[12px] text-[#64748B]">
                                Menampilkan <span class="pos-num font-medium text-[#0F172A]">{{ filteredProducts.length }}</span>
                                dari <span class="pos-num">{{ products.length }}</span> produk terdaftar
                            </p>
                        </div>

                        <div class="flex w-full items-center gap-2 sm:w-72">
                            <BaseInput
                                v-model="searchQuery"
                                type="search"
                                placeholder="Cari nama, SKU, atau kategori..."
                                aria-label="Cari produk"
                            >
                                <template #leading>
                                    <Search class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                </template>
                                <template v-if="searchQuery" #trailing>
                                    <button
                                        type="button"
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-md text-[#64748B] hover:bg-slate-100 hover:text-[#0F172A]"
                                        aria-label="Hapus pencarian"
                                        @click="resetSearch"
                                    >
                                        <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                                    </button>
                                </template>
                            </BaseInput>
                        </div>
                    </div>
                </template>

                <template #cell-name="{ row }">
                    <div>
                        <p class="font-medium text-[#0F172A]">{{ row.name }}</p>
                        <p class="text-[12px] text-[#64748B]">{{ row.sku }} · {{ row.category }}</p>
                    </div>
                </template>

                <template #cell-stock="{ row }">
                    <span class="font-medium text-[#0F172A]">{{ Number(row.stock) }}</span>
                    <span class="ml-1 text-[#64748B]">{{ row.base_unit }}</span>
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
                        <span class="ml-1 text-[12px] text-[#64748B]">(min {{ Number(row.wholesale_min_qty) }})</span>
                    </template>
                    <span v-else class="text-[#64748B]">-</span>
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end">
                        <BaseButton
                            variant="outline"
                            size="sm"
                            @click="openDetail(row)"
                        >
                            Detail
                        </BaseButton>
                    </div>
                </template>

                <template v-if="searchQuery" #empty>
                    <div class="mx-auto flex max-w-sm flex-col items-center gap-2">
                        <p class="text-[13px] font-medium text-[#0F172A]">Produk tidak ditemukan</p>
                        <p class="text-[12px] text-[#64748B]">
                            Tidak ada produk yang cocok dengan "{{ searchQuery }}".
                        </p>
                        <BaseButton variant="outline" size="sm" @click="resetSearch">
                            Reset pencarian
                        </BaseButton>
                    </div>
                </template>
            </BaseTable>
        </section>

        <!-- Modal Detail Multi-Satuan -->
        <BaseModal
            v-model:open="detailModalOpen"
            :title="selectedProduct?.name || 'Detail Produk'"
            :description="selectedProduct ? `${selectedProduct.sku} · ${selectedProduct.category}` : ''"
            size="lg"
        >
            <div v-if="selectedProduct" class="space-y-4">
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5">
                        <p class="text-[12px] text-[#64748B]">Stok Saat Ini</p>
                        <p class="pos-num mt-0.5 text-[14px] font-semibold text-[#0F172A]">
                            {{ Number(selectedProduct.stock) }} {{ selectedProduct.base_unit }}
                        </p>
                    </div>
                    <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5">
                        <p class="text-[12px] text-[#64748B]">Batas Minimum</p>
                        <p class="pos-num mt-0.5 text-[14px] font-semibold text-[#0F172A]">
                            {{ Number(selectedProduct.min_stock) }} {{ selectedProduct.base_unit }}
                        </p>
                    </div>
                    <div class="col-span-2 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5 sm:col-span-1">
                        <p class="text-[12px] text-[#64748B]">Status Stok</p>
                        <div class="mt-1">
                            <BaseBadge :variant="getStockStatus(selectedProduct).variant" dot>
                                {{ getStockStatus(selectedProduct).label }}
                            </BaseBadge>
                        </div>
                    </div>
                </div>

                <div>
                    <h3 class="mb-2 text-[13px] font-semibold text-[#0F172A]">Konversi Satuan &amp; Harga</h3>
                    <BaseTable
                        :columns="unitColumns"
                        :rows="selectedProduct.units || []"
                        empty-title="Belum ada satuan tambahan"
                        empty-description="Produk ini hanya memakai satuan dasar."
                    >
                        <template #cell-unit_name="{ row }">
                            <div class="flex items-center gap-2">
                                <span class="font-medium text-[#0F172A]">{{ row.unit_name }}</span>
                                <BaseBadge v-if="row.is_base" variant="info" size="sm">Dasar</BaseBadge>
                            </div>
                        </template>

                        <template #cell-conversion_factor="{ value }">
                            <span>{{ Number(value) }} {{ selectedProduct.base_unit }}</span>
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
                                <span class="ml-1 text-[12px] text-[#64748B]">(min {{ Number(row.wholesale_min_qty) }})</span>
                            </template>
                            <span v-else class="text-[#64748B]">-</span>
                        </template>
                    </BaseTable>
                </div>
            </div>

            <template #footer>
                <BaseButton variant="outline" @click="detailModalOpen = false">
                    Tutup
                </BaseButton>
            </template>
        </BaseModal>
    </DashboardLayout>
</template>
