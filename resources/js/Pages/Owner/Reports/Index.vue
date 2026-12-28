<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import DashboardLayout from '../../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseTable } from '../../../Components/UI';
import { formatRupiah } from '../../../utils/rupiah';

const props = defineProps({
    summary: {
        type: Object,
        required: true,
    },
    paymentBreakdown: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Object,
        required: true,
    },
    shifts: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ start_date: '', end_date: '', payment_method: '' }),
    },
});

const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const paymentMethod = ref(props.filters.payment_method || '');

const paymentColumns = [
    { key: 'label', label: 'Metode Pembayaran' },
    { key: 'transactions', label: 'Transaksi', align: 'right', numeric: true },
    { key: 'total', label: 'Total Penjualan', align: 'right', numeric: true },
    { key: 'percentage', label: 'Porsi', align: 'right', numeric: true },
];

const transactionColumns = [
    { key: 'invoice_number', label: 'No. Nota' },
    { key: 'transacted_at', label: 'Waktu' },
    { key: 'cashier_name', label: 'Kasir' },
    { key: 'customer_name', label: 'Pelanggan' },
    { key: 'payment_method', label: 'Metode' },
    { key: 'total_discount', label: 'Diskon', align: 'right', numeric: true },
    { key: 'total_amount', label: 'Total', align: 'right', numeric: true },
    { key: 'status', label: 'Status' },
];

const shiftColumns = [
    { key: 'shift_code', label: 'Kode Shift' },
    { key: 'cashier_name', label: 'Kasir' },
    { key: 'opened_at', label: 'Buka' },
    { key: 'closed_at', label: 'Tutup' },
    { key: 'opening_cash', label: 'Modal Awal', align: 'right', numeric: true },
    { key: 'expected_cash', label: 'Kas Sistem', align: 'right', numeric: true },
    { key: 'actual_cash', label: 'Kas Aktual', align: 'right', numeric: true },
    { key: 'cash_difference', label: 'Selisih', align: 'right', numeric: true },
    { key: 'status', label: 'Status' },
];

function applyFilter() {
    router.get(
        '/reports',
        {
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
            payment_method: paymentMethod.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function toDateString(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function applyPreset(preset) {
    const now = new Date();
    endDate.value = toDateString(now);

    if (preset === 'today') {
        startDate.value = toDateString(now);
    } else if (preset === 'week') {
        const weekAgo = new Date(now);
        weekAgo.setDate(now.getDate() - 6);
        startDate.value = toDateString(weekAgo);
    } else if (preset === 'month') {
        const monthStart = new Date(now.getFullYear(), now.getMonth(), 1);
        startDate.value = toDateString(monthStart);
    }

    applyFilter();
}

function methodBadgeVariant(method) {
    if (method === 'tunai') {
        return 'success';
    }

    if (method === 'kasbon') {
        return 'danger';
    }

    return 'info';
}
</script>

<template>
    <Head title="Laporan" />

    <DashboardLayout
        title="Laporan"
        subtitle="Penjualan per periode, metode pembayaran, dan rekap shift kasir"
    >
        <!-- Bar Filter Periode -->
        <section class="pos-surface px-4 py-3">
            <form
                class="flex flex-col gap-2.5 lg:flex-row lg:items-end lg:justify-between"
                @submit.prevent="applyFilter"
            >
                <div class="flex flex-wrap items-end gap-2.5">
                    <div class="space-y-1">
                        <label for="report-start" class="block text-[12px] font-medium text-[#64748B]">
                            Dari Tanggal
                        </label>
                        <input
                            id="report-start"
                            v-model="startDate"
                            type="date"
                            class="pos-num h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                    </div>

                    <div class="space-y-1">
                        <label for="report-end" class="block text-[12px] font-medium text-[#64748B]">
                            Sampai Tanggal
                        </label>
                        <input
                            id="report-end"
                            v-model="endDate"
                            type="date"
                            class="pos-num h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                    </div>

                    <div class="space-y-1">
                        <label for="report-method" class="block text-[12px] font-medium text-[#64748B]">
                            Metode Pembayaran
                        </label>
                        <select
                            id="report-method"
                            v-model="paymentMethod"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Semua metode</option>
                            <option value="tunai">Tunai</option>
                            <option value="qris">QRIS</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="kasbon">Kasbon</option>
                        </select>
                    </div>

                    <BaseButton type="submit" variant="primary" size="md">
                        Terapkan
                    </BaseButton>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    <BaseButton variant="outline" size="sm" @click="applyPreset('today')">Hari Ini</BaseButton>
                    <BaseButton variant="outline" size="sm" @click="applyPreset('week')">7 Hari</BaseButton>
                    <BaseButton variant="outline" size="sm" @click="applyPreset('month')">Bulan Ini</BaseButton>
                </div>
            </form>
        </section>

        <!-- 4 Kartu Ringkasan Periode -->
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Total Omzet</p>
                <p class="pos-num mt-0.5 text-[18px] font-semibold leading-tight text-[#0F172A] sm:text-[20px]">
                    {{ formatRupiah(summary.revenue) }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[12px] font-medium text-[#64748B]">Laba Kotor</p>
                    <span class="pos-num text-[11px] text-[#64748B]">{{ summary.gross_margin_percent }}%</span>
                </div>
                <p
                    :class="[
                        'pos-num mt-0.5 text-[18px] font-semibold leading-tight sm:text-[20px]',
                        summary.gross_profit < 0 ? 'text-[#DC2626]' : 'text-emerald-700',
                    ]"
                >
                    {{ formatRupiah(summary.gross_profit) }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Total Diskon</p>
                <p class="pos-num mt-0.5 text-[18px] font-semibold leading-tight text-[#0F172A] sm:text-[20px]">
                    {{ formatRupiah(summary.total_discount) }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Jumlah Transaksi</p>
                <p class="pos-num mt-0.5 text-[18px] font-semibold leading-tight text-[#0F172A] sm:text-[20px]">
                    {{ summary.transaction_count }}
                </p>
            </div>
        </section>

        <!-- Rekap Per Metode Pembayaran -->
        <section aria-label="Rekap per metode pembayaran">
            <BaseTable
                dense
                :columns="paymentColumns"
                :rows="paymentBreakdown"
                row-key="method"
            >
                <template #toolbar>
                    <h2 class="text-[14px] font-semibold text-[#0F172A]">Rekap Per Metode Pembayaran</h2>
                </template>

                <template #cell-label="{ row }">
                    <BaseBadge :variant="methodBadgeVariant(row.method)">
                        {{ row.label }}
                    </BaseBadge>
                </template>

                <template #cell-total="{ value }">
                    <span class="font-medium text-[#0F172A]">{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-percentage="{ value }">
                    <span class="text-[#64748B]">{{ value }}%</span>
                </template>
            </BaseTable>
        </section>

        <!-- Daftar Transaksi Penjualan -->
        <section aria-label="Daftar transaksi penjualan">
            <BaseTable
                dense
                :columns="transactionColumns"
                :rows="transactions.data"
                empty-title="Tidak ada transaksi pada periode ini"
                empty-description="Ubah rentang tanggal atau filter metode pembayaran untuk melihat transaksi lain."
            >
                <template #toolbar>
                    <div class="flex items-center justify-between">
                        <h2 class="text-[14px] font-semibold text-[#0F172A]">Daftar Transaksi Penjualan</h2>
                        <span class="pos-num text-[12px] text-[#64748B]">{{ transactions.total }} nota</span>
                    </div>
                </template>

                <template #cell-invoice_number="{ value }">
                    <span class="pos-num font-medium text-[#0F172A]">{{ value }}</span>
                </template>

                <template #cell-transacted_at="{ value }">
                    <span class="pos-num whitespace-nowrap text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-payment_method="{ row }">
                    <BaseBadge :variant="methodBadgeVariant(row.payment_method)">
                        {{ row.payment_label }}
                    </BaseBadge>
                </template>

                <template #cell-total_discount="{ value }">
                    <span class="text-[#64748B]">{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-total_amount="{ value }">
                    <span class="font-semibold text-[#0F172A]">{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-status="{ row }">
                    <BaseBadge :variant="row.status === 'completed' ? 'success' : 'warning'" dot>
                        {{ row.status_label }}
                    </BaseBadge>
                </template>

                <template v-if="transactions.last_page > 1" #footer>
                    <div class="flex items-center justify-between gap-3">
                        <p class="pos-num">
                            Menampilkan {{ transactions.from || 0 }}-{{ transactions.to || 0 }} dari {{ transactions.total }} data
                        </p>
                        <div class="flex items-center gap-1">
                            <template v-for="(link, idx) in transactions.links" :key="idx">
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
        </section>

        <!-- Rekap Shift Kasir -->
        <section aria-label="Rekap shift kasir">
            <BaseTable
                dense
                :columns="shiftColumns"
                :rows="shifts"
                empty-title="Belum ada shift kasir pada periode ini"
                empty-description="Data buka dan tutup kasir akan ditampilkan di sini."
            >
                <template #toolbar>
                    <h2 class="text-[14px] font-semibold text-[#0F172A]">Rekap Shift Kasir</h2>
                </template>

                <template #cell-shift_code="{ value }">
                    <span class="pos-num font-medium text-[#0F172A]">{{ value }}</span>
                </template>

                <template #cell-opened_at="{ value }">
                    <span class="pos-num whitespace-nowrap text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-closed_at="{ value }">
                    <span class="pos-num whitespace-nowrap text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-opening_cash="{ value }">
                    <span>{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-expected_cash="{ value }">
                    <span class="font-medium">{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-actual_cash="{ value }">
                    <span>{{ value !== null ? formatRupiah(value) : '-' }}</span>
                </template>

                <template #cell-cash_difference="{ value }">
                    <span
                        v-if="value !== null"
                        :class="[
                            'font-semibold',
                            value < 0 ? 'text-[#DC2626]' : value > 0 ? 'text-emerald-700' : 'text-[#64748B]',
                        ]"
                    >
                        {{ formatRupiah(value) }}
                    </span>
                    <span v-else class="text-[#64748B]">-</span>
                </template>

                <template #cell-status="{ row }">
                    <BaseBadge :variant="row.status === 'open' ? 'info' : 'neutral'" dot>
                        {{ row.status_label }}
                    </BaseBadge>
                </template>
            </BaseTable>
        </section>
    </DashboardLayout>
</template>
