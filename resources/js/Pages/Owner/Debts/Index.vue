<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Search, X } from 'lucide-vue-next';
import DashboardLayout from '../../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseInput, BaseModal, BaseTable } from '../../../Components/UI';
import { formatRupiah } from '../../../utils/rupiah';

const props = defineProps({
    customers: {
        type: Object,
        required: true,
    },
    summary: {
        type: Object,
        required: true,
    },
    recentPayments: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({ search: '', only_debtors: true }),
    },
});

const search = ref(props.filters.search || '');
const onlyDebtors = ref(Boolean(props.filters.only_debtors));
const paymentModalOpen = ref(false);
const selectedCustomer = ref(null);

let searchTimer = null;

const customerColumns = [
    { key: 'name', label: 'Pelanggan' },
    { key: 'phone', label: 'Kontak' },
    { key: 'kasbon_count', label: 'Nota Kasbon', align: 'right', numeric: true },
    { key: 'credit_limit', label: 'Batas Kredit', align: 'right', numeric: true },
    { key: 'debt_balance', label: 'Sisa Utang', align: 'right', numeric: true },
    { key: 'actions', label: 'Aksi', align: 'right' },
];

const paymentColumns = [
    { key: 'paid_at', label: 'Waktu' },
    { key: 'payment_number', label: 'No. Bayar' },
    { key: 'customer_name', label: 'Pelanggan' },
    { key: 'invoice_number', label: 'Nota Terkait' },
    { key: 'payment_method', label: 'Metode' },
    { key: 'amount', label: 'Nominal', align: 'right', numeric: true },
    { key: 'balance_after', label: 'Sisa Setelah Bayar', align: 'right', numeric: true },
];

const payForm = useForm({
    amount: '',
    payment_method: 'tunai',
    transaction_id: '',
    notes: '',
});

const remainingAfterPayment = computed(() => {
    const balance = Number(selectedCustomer.value?.debt_balance || 0);
    const paid = Number(payForm.amount || 0);
    return Math.max(0, Math.round((balance - paid) * 100) / 100);
});

function applyFilters() {
    router.get(
        '/debts',
        {
            search: search.value || undefined,
            only_debtors: onlyDebtors.value ? '1' : '0',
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

watch(onlyDebtors, applyFilters);

function openPayModal(customer) {
    selectedCustomer.value = customer;
    payForm.reset();
    payForm.clearErrors();
    payForm.payment_method = 'tunai';
    payForm.amount = '';
    payForm.transaction_id = customer.recent_invoices?.[0]?.id ? String(customer.recent_invoices[0].id) : '';
    paymentModalOpen.value = true;
}

function setFullPayment() {
    if (selectedCustomer.value) {
        payForm.amount = String(selectedCustomer.value.debt_balance);
    }
}

function submitPayment() {
    if (!selectedCustomer.value) {
        return;
    }

    payForm.transform((data) => ({
        amount: Number(data.amount || 0),
        payment_method: data.payment_method,
        transaction_id: data.transaction_id ? Number(data.transaction_id) : null,
        notes: data.notes || null,
    })).post(`/debts/${selectedCustomer.value.id}/pay`, {
        preserveScroll: true,
        onSuccess: () => {
            paymentModalOpen.value = false;
            selectedCustomer.value = null;
        },
    });
}
</script>

<template>
    <Head title="Buku Kasbon" />

    <DashboardLayout
        title="Buku Kasbon"
        subtitle="Daftar pelanggan berutang dan pencatatan cicilan maupun pelunasan"
    >
        <!-- Ringkasan Piutang -->
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Total Piutang Aktif</p>
                <p
                    :class="[
                        'pos-num mt-0.5 text-[20px] font-semibold leading-tight',
                        summary.total_debt > 0 ? 'text-[#DC2626]' : 'text-[#0F172A]',
                    ]"
                >
                    {{ formatRupiah(summary.total_debt) }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Pelanggan Berutang</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.debtor_count }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Pembayaran Hari Ini</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-emerald-700">
                    {{ formatRupiah(summary.today_payments_total) }}
                </p>
            </div>
        </section>

        <!-- Daftar Pelanggan -->
        <section aria-label="Daftar kasbon pelanggan">
            <BaseTable
                dense
                :columns="customerColumns"
                :rows="customers.data"
                empty-title="Tidak ada pelanggan berutang"
                empty-description="Seluruh kasbon pelanggan saat ini sudah lunas."
            >
                <template #toolbar>
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                            <div class="w-full sm:w-64">
                                <BaseInput
                                    v-model="search"
                                    type="search"
                                    placeholder="Cari nama, kode, atau telepon..."
                                    aria-label="Cari pelanggan"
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

                            <label class="inline-flex items-center gap-2 text-[13px] text-[#0F172A]">
                                <input
                                    v-model="onlyDebtors"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-[#E2E8F0] accent-[#2563EB]"
                                >
                                <span>Hanya yang memiliki utang</span>
                            </label>
                        </div>

                        <p class="pos-num text-[12px] text-[#64748B]">{{ customers.total }} pelanggan</p>
                    </div>
                </template>

                <template #cell-name="{ row }">
                    <div>
                        <p class="font-medium text-[#0F172A]">{{ row.name }}</p>
                        <p class="text-[11px] text-[#64748B]">{{ row.code }} · {{ row.address }}</p>
                    </div>
                </template>

                <template #cell-phone="{ value }">
                    <span class="pos-num text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-credit_limit="{ value }">
                    <span class="text-[#64748B]">{{ value > 0 ? formatRupiah(value) : 'Tanpa batas' }}</span>
                </template>

                <template #cell-debt_balance="{ value }">
                    <span :class="['font-semibold', value > 0 ? 'text-[#DC2626]' : 'text-emerald-700']">
                        {{ formatRupiah(value) }}
                    </span>
                </template>

                <template #cell-actions="{ row }">
                    <div class="flex justify-end">
                        <BaseButton
                            v-if="row.debt_balance > 0"
                            variant="primary"
                            size="sm"
                            @click="openPayModal(row)"
                        >
                            Catat Bayar
                        </BaseButton>
                        <BaseBadge v-else variant="success">Lunas</BaseBadge>
                    </div>
                </template>

                <template v-if="customers.last_page > 1" #footer>
                    <div class="flex items-center justify-between gap-3">
                        <p class="pos-num">
                            Menampilkan {{ customers.from || 0 }}-{{ customers.to || 0 }} dari {{ customers.total }} data
                        </p>
                        <div class="flex items-center gap-1">
                            <template v-for="(link, idx) in customers.links" :key="idx">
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

        <!-- Riwayat Pembayaran Kasbon -->
        <section aria-label="Riwayat pembayaran kasbon terbaru">
            <BaseTable
                dense
                :columns="paymentColumns"
                :rows="recentPayments"
                empty-title="Belum ada pembayaran kasbon"
                empty-description="Riwayat cicilan atau pelunasan kasbon akan tampil di sini."
            >
                <template #toolbar>
                    <h2 class="text-[14px] font-semibold text-[#0F172A]">Riwayat Pembayaran Terbaru</h2>
                </template>

                <template #cell-paid_at="{ value }">
                    <span class="pos-num whitespace-nowrap text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-payment_number="{ value }">
                    <span class="pos-num font-medium text-[#0F172A]">{{ value }}</span>
                </template>

                <template #cell-invoice_number="{ value }">
                    <span class="pos-num text-[#64748B]">{{ value }}</span>
                </template>

                <template #cell-payment_method="{ value }">
                    <BaseBadge variant="info">{{ value }}</BaseBadge>
                </template>

                <template #cell-amount="{ value }">
                    <span class="font-semibold text-emerald-700">{{ formatRupiah(value) }}</span>
                </template>

                <template #cell-balance_after="{ value }">
                    <span class="text-[#0F172A]">{{ formatRupiah(value) }}</span>
                </template>
            </BaseTable>
        </section>

        <!-- Modal Catat Pembayaran Cicilan / Lunas -->
        <BaseModal
            v-model:open="paymentModalOpen"
            :title="`Catat Pembayaran Kasbon: ${selectedCustomer?.name || ''}`"
            description="Masukkan nominal cicilan atau tekan Bayar Lunas untuk melunasi seluruh sisa utang."
            size="md"
        >
            <form v-if="selectedCustomer" id="debt-pay-form" class="space-y-4" @submit.prevent="submitPayment">
                <div class="flex items-center justify-between rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5">
                    <div>
                        <p class="text-[12px] text-red-700">Sisa Utang Saat Ini</p>
                        <p class="pos-num text-[18px] font-semibold text-[#DC2626]">
                            {{ formatRupiah(selectedCustomer.debt_balance) }}
                        </p>
                    </div>
                    <BaseButton variant="outline" size="sm" @click="setFullPayment">
                        Bayar Lunas
                    </BaseButton>
                </div>

                <BaseInput
                    v-model="payForm.amount"
                    label="Nominal Pembayaran"
                    type="number"
                    step="any"
                    min="1"
                    prefix="Rp"
                    numeric
                    placeholder="0"
                    :error="payForm.errors.amount"
                    required
                />

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="debt-method" class="block text-[13px] font-medium text-[#0F172A]">
                            Metode Pembayaran
                        </label>
                        <select
                            id="debt-method"
                            v-model="payForm.payment_method"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="tunai">Tunai</option>
                            <option value="qris">QRIS</option>
                            <option value="transfer">Transfer Bank</option>
                        </select>
                        <p v-if="payForm.errors.payment_method" class="text-[12px] text-[#DC2626]">
                            {{ payForm.errors.payment_method }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="debt-invoice" class="block text-[13px] font-medium text-[#0F172A]">
                            Nota Terkait (Opsional)
                        </label>
                        <select
                            id="debt-invoice"
                            v-model="payForm.transaction_id"
                            class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                        >
                            <option value="">Pembayaran umum</option>
                            <option
                                v-for="invoice in selectedCustomer.recent_invoices || []"
                                :key="invoice.id"
                                :value="String(invoice.id)"
                            >
                                {{ invoice.invoice_number }} ({{ formatRupiah(invoice.debt_amount) }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2 text-[12px] text-[#0F172A]">
                    Estimasi sisa utang setelah pembayaran:
                    <span class="pos-num font-semibold text-[#0F172A]">
                        {{ formatRupiah(remainingAfterPayment) }}
                    </span>
                </div>

                <BaseInput
                    v-model="payForm.notes"
                    label="Catatan"
                    placeholder="Contoh: Cicilan minggu ke-2"
                    :error="payForm.errors.notes"
                />
            </form>

            <template #footer>
                <BaseButton variant="outline" @click="paymentModalOpen = false">Batal</BaseButton>
                <BaseButton type="submit" form="debt-pay-form" variant="primary" :loading="payForm.processing">
                    Simpan Pembayaran
                </BaseButton>
            </template>
        </BaseModal>
    </DashboardLayout>
</template>
