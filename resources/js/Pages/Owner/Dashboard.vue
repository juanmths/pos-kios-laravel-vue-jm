<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { CheckCircle2, Plus, ScanBarcode, X } from 'lucide-vue-next';
import DashboardLayout from '../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseTable } from '../../Components/UI';
import QuickAddProductModal from '../../Components/POS/QuickAddProductModal.vue';
import { formatRupiah } from '../../utils/rupiah';

const props = defineProps({
    metrics: {
        type: Object,
        required: true,
    },
    dailySales: {
        type: Array,
        default: () => [],
    },
    topProducts: {
        type: Array,
        default: () => [],
    },
    lowStockProducts: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
});

const quickAddOpen = ref(false);
const quickAddAutoScan = ref(false);
const quickAddNotice = ref('');

function openQuickAdd(autoScan = false) {
    quickAddAutoScan.value = autoScan;
    quickAddOpen.value = true;
}

function onQuickProductCreated({ product }) {
    quickAddNotice.value = `Produk "${product.name}" berhasil disimpan.`;
    router.reload({
        only: ['metrics', 'lowStockProducts'],
        preserveScroll: true,
    });
}

const selectedDayIndex = ref(props.dailySales.length > 0 ? props.dailySales.length - 1 : -1);

const maxRevenue = computed(() =>
    props.dailySales.reduce((max, item) => Math.max(max, Number(item.revenue || 0)), 0),
);

const totalWeekRevenue = computed(() =>
    props.dailySales.reduce((sum, item) => sum + Number(item.revenue || 0), 0),
);

const selectedDay = computed(() =>
    selectedDayIndex.value >= 0 ? props.dailySales[selectedDayIndex.value] ?? null : null,
);

function barHeightPercent(revenue) {
    if (maxRevenue.value <= 0 || Number(revenue) <= 0) {
        return 0;
    }

    return Math.max(4, Math.round((Number(revenue) / maxRevenue.value) * 100));
}

const topProductColumns = [
    { key: 'product_name', label: 'Produk' },
    { key: 'total_base_qty', label: 'Qty Terjual', align: 'right', numeric: true },
    { key: 'total_revenue', label: 'Total Omzet', align: 'right', numeric: true },
];

const lowStockColumns = [
    { key: 'name', label: 'Produk' },
    { key: 'stock', label: 'Stok', align: 'right', numeric: true },
    { key: 'status', label: 'Status' },
    { key: 'action', label: 'Aksi', align: 'right' },
];
</script>

<template>
    <Head title="Overview" />

    <DashboardLayout
        title="Overview"
        subtitle="Ringkasan penjualan, laba kotor, stok menipis, dan kasbon aktif"
    >
        <template #actions>
            <BaseButton variant="outline" size="sm" @click="openQuickAdd(true)">
                <ScanBarcode class="h-4 w-4 text-[#2563EB]" :stroke-width="1.5" aria-hidden="true" />
                <span>Scan Produk</span>
            </BaseButton>
            <BaseButton variant="primary" size="sm" @click="openQuickAdd(false)">
                <Plus class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Tambah Produk</span>
            </BaseButton>
        </template>

        <div
            v-if="quickAddNotice"
            role="status"
            class="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-[13px] text-emerald-800"
        >
            <div class="flex items-center gap-2">
                <CheckCircle2 class="h-4 w-4 shrink-0 text-[#059669]" :stroke-width="1.5" aria-hidden="true" />
                <span>{{ quickAddNotice }}</span>
            </div>
            <button
                type="button"
                class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-emerald-700 hover:bg-emerald-100"
                aria-label="Tutup pemberitahuan"
                @click="quickAddNotice = ''"
            >
                <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
            </button>
        </div>

        <!-- 4 Kartu Metrik Ringkas -->
        <section
            aria-label="Metrik utama hari ini"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Omzet Hari Ini</p>
                <p class="pos-num mt-0.5 text-[18px] font-semibold leading-tight text-[#0F172A] sm:text-[20px]">
                    {{ formatRupiah(metrics.today_revenue) }}
                </p>
            </div>

            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Laba Kotor</p>
                <p
                    :class="[
                        'pos-num mt-0.5 text-[18px] font-semibold leading-tight sm:text-[20px]',
                        metrics.today_gross_profit < 0 ? 'text-[#DC2626]' : 'text-emerald-700',
                    ]"
                >
                    {{ formatRupiah(metrics.today_gross_profit) }}
                </p>
            </div>

            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Jumlah Transaksi</p>
                <p class="pos-num mt-0.5 text-[18px] font-semibold leading-tight text-[#0F172A] sm:text-[20px]">
                    {{ metrics.today_transactions }}
                </p>
            </div>

            <div class="pos-surface px-4 py-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[12px] font-medium text-[#64748B]">Total Piutang Aktif</p>
                    <span class="pos-num text-[11px] text-[#64748B]">{{ metrics.debtor_count }} plg</span>
                </div>
                <p
                    :class="[
                        'pos-num mt-0.5 text-[18px] font-semibold leading-tight sm:text-[20px]',
                        metrics.total_debt > 0 ? 'text-[#DC2626]' : 'text-[#0F172A]',
                    ]"
                >
                    {{ formatRupiah(metrics.total_debt) }}
                </p>
            </div>
        </section>

        <!-- Grafik Batang Penjualan 7 Hari Terakhir -->
        <section
            aria-label="Penjualan 7 hari terakhir"
            class="pos-surface px-4 py-3.5"
        >
            <div class="mb-3 flex flex-col gap-1 border-b border-[#E2E8F0] pb-2.5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-[14px] font-semibold text-[#0F172A]">Penjualan 7 Hari Terakhir</h2>
                    <p class="text-[12px] text-[#64748B]">
                        Total periode:
                        <span class="pos-num font-medium text-[#0F172A]">{{ formatRupiah(totalWeekRevenue) }}</span>
                    </p>
                </div>

                <div
                    v-if="selectedDay"
                    class="flex items-center gap-3 text-[12px] text-[#64748B]"
                >
                    <span class="font-medium text-[#0F172A]">{{ selectedDay.label }}</span>
                    <span class="pos-num font-semibold text-blue-700">{{ formatRupiah(selectedDay.revenue) }}</span>
                    <span class="pos-num">{{ selectedDay.transactions }} transaksi</span>
                </div>
            </div>

            <div
                v-if="maxRevenue > 0"
                class="grid h-44 grid-cols-7 items-end gap-2 pt-3 sm:gap-3"
                role="list"
            >
                <button
                    v-for="(item, index) in dailySales"
                    :key="item.date"
                    type="button"
                    role="listitem"
                    class="group flex h-full flex-col items-center justify-end gap-1.5 rounded-lg px-1 py-1 text-center focus-visible:outline-2 focus-visible:outline-[#2563EB]"
                    @click="selectedDayIndex = index"
                    @mouseenter="selectedDayIndex = index"
                >
                    <span class="pos-num hidden text-[11px] text-[#64748B] sm:block">
                        {{ item.revenue > 0 ? Math.round(item.revenue / 1000) + 'rb' : '0' }}
                    </span>

                    <div class="flex h-28 w-full items-end justify-center border-b border-[#E2E8F0]">
                        <div
                            :style="{ height: `${barHeightPercent(item.revenue)}%` }"
                            :class="[
                                'w-full max-w-[44px] rounded-t-md transition-[background-color,height] duration-150',
                                selectedDayIndex === index
                                    ? 'bg-[#1D4ED8]'
                                    : item.revenue > 0
                                        ? 'bg-[#2563EB] group-hover:bg-[#1D4ED8]'
                                        : 'bg-slate-200',
                            ]"
                        />
                    </div>

                    <span
                        :class="[
                            'pos-num text-[11px] leading-tight whitespace-nowrap',
                            selectedDayIndex === index ? 'font-semibold text-[#0F172A]' : 'text-[#64748B]',
                        ]"
                    >
                        {{ item.label }}
                    </span>
                </button>
            </div>

            <div
                v-else
                class="flex h-36 items-center justify-center rounded-lg border border-dashed border-[#E2E8F0] bg-[#F8FAFC] px-4 text-center text-[13px] text-[#64748B]"
            >
                Belum ada transaksi penjualan dalam 7 hari terakhir.
            </div>
        </section>

        <!-- Produk Terlaris & Peringatan Stok Menipis -->
        <section class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <BaseTable
                    dense
                    :columns="topProductColumns"
                    :rows="topProducts"
                    row-key="product_id"
                    empty-title="Belum ada penjualan produk"
                    empty-description="Data produk terlaris muncul setelah ada transaksi 30 hari terakhir."
                >
                    <template #toolbar>
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-[14px] font-semibold text-[#0F172A]">Produk Terlaris</h2>
                                <p class="text-[12px] text-[#64748B]">Akumulasi 30 hari terakhir berdasarkan omzet</p>
                            </div>
                            <BaseButton href="/reports" variant="outline" size="sm">
                                Laporan
                            </BaseButton>
                        </div>
                    </template>

                    <template #cell-product_name="{ value }">
                        <span class="font-medium text-[#0F172A]">{{ value }}</span>
                    </template>

                    <template #cell-total_base_qty="{ row }">
                        <span class="font-medium text-[#0F172A]">{{ Number(row.total_base_qty) }}</span>
                        <span class="ml-1 text-[#64748B]">{{ row.base_unit }}</span>
                    </template>

                    <template #cell-total_revenue="{ value }">
                        <span class="font-medium text-[#0F172A]">{{ formatRupiah(value) }}</span>
                    </template>
                </BaseTable>
            </div>

            <div class="lg:col-span-5">
                <BaseTable
                    dense
                    :columns="lowStockColumns"
                    :rows="lowStockProducts"
                    empty-title="Semua stok aman"
                    empty-description="Tidak ada produk yang berada di bawah batas minimum."
                >
                    <template #toolbar>
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-[14px] font-semibold text-[#0F172A]">Peringatan Stok Menipis</h2>
                                <p class="text-[12px] text-[#64748B]">Produk dengan stok pada atau di bawah minimum</p>
                            </div>
                            <BaseButton href="/stocks" variant="outline" size="sm">
                                Stok
                            </BaseButton>
                        </div>
                    </template>

                    <template #cell-name="{ row }">
                        <div>
                            <p class="font-medium text-[#0F172A]">{{ row.name }}</p>
                            <p class="text-[11px] text-[#64748B]">{{ row.sku }}</p>
                        </div>
                    </template>

                    <template #cell-stock="{ row }">
                        <span class="font-medium text-[#0F172A]">{{ Number(row.stock) }}</span>
                        <span class="ml-1 text-[12px] text-[#64748B]">{{ row.base_unit }}</span>
                    </template>

                    <template #cell-status="{ row }">
                        <BaseBadge :variant="Number(row.stock) <= 0 ? 'danger' : 'warning'" dot>
                            {{ Number(row.stock) <= 0 ? 'Habis' : 'Menipis' }}
                        </BaseBadge>
                    </template>

                    <template #cell-action="{ row }">
                        <div class="flex justify-end">
                            <BaseButton
                                :href="`/stocks?product_id=${row.id}&open_restock=1`"
                                variant="outline"
                                size="sm"
                            >
                                Restok
                            </BaseButton>
                        </div>
                    </template>
                </BaseTable>
            </div>
        </section>

        <QuickAddProductModal
            v-model:open="quickAddOpen"
            :categories="categories"
            :show-add-to-cart-option="false"
            :auto-open-scanner="quickAddAutoScan"
            @created="onQuickProductCreated"
        />
    </DashboardLayout>
</template>
