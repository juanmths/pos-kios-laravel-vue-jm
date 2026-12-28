<script setup>
import { computed, ref, watch } from 'vue';
import { AlertCircle, Banknote, BookOpen, CreditCard, QrCode } from 'lucide-vue-next';
import { BaseButton, BaseInput, BaseModal } from '../UI';
import { formatRupiah } from '../../utils/rupiah';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    total: {
        type: Number,
        required: true,
    },
    customers: {
        type: Array,
        default: () => [],
    },
    processing: {
        type: Boolean,
        default: false,
    },
    errorMessage: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:open', 'submit']);

const paymentMethod = ref('tunai');
const paidAmount = ref('');
const customerId = ref('');
const notes = ref('');

const methods = [
    { id: 'tunai', label: 'Tunai', icon: Banknote },
    { id: 'qris', label: 'QRIS', icon: QrCode },
    { id: 'transfer', label: 'Transfer', icon: CreditCard },
    { id: 'kasbon', label: 'Kasbon', icon: BookOpen },
];

const quickAmounts = [10000, 20000, 50000, 100000];

const selectedCustomer = computed(() =>
    props.customers.find((customer) => String(customer.id) === String(customerId.value)) ?? null,
);

const paidNumeric = computed(() => Math.max(0, Number(paidAmount.value || 0)));

const changeAmount = computed(() =>
    Math.round((paidNumeric.value - props.total) * 100) / 100,
);

const debtAmount = computed(() =>
    paymentMethod.value === 'kasbon'
        ? Math.max(0, Math.round((props.total - paidNumeric.value) * 100) / 100)
        : 0,
);

const exceedsCreditLimit = computed(() => {
    if (paymentMethod.value !== 'kasbon' || !selectedCustomer.value) {
        return false;
    }

    const limit = Number(selectedCustomer.value.credit_limit || 0);
    if (limit <= 0) {
        return false;
    }

    return Number(selectedCustomer.value.debt_balance || 0) + debtAmount.value > limit;
});

const canSubmit = computed(() => {
    if (props.processing || props.total < 0) {
        return false;
    }

    if (paymentMethod.value === 'kasbon') {
        return Boolean(customerId.value) && !exceedsCreditLimit.value;
    }

    return paidNumeric.value >= props.total;
});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        paymentMethod.value = 'tunai';
        paidAmount.value = String(props.total);
        customerId.value = '';
        notes.value = '';
    },
);

watch(paymentMethod, (method) => {
    if (method === 'kasbon') {
        paidAmount.value = '0';
    } else {
        paidAmount.value = String(props.total);
    }
});

function setExactCash() {
    paidAmount.value = String(props.total);
}

function setQuickCash(amount) {
    paidAmount.value = String(amount);
}

function submitPayment() {
    if (!canSubmit.value) {
        return;
    }

    emit('submit', {
        payment_method: paymentMethod.value,
        customer_id: customerId.value ? Number(customerId.value) : null,
        paid_amount: paidNumeric.value,
        notes: notes.value || null,
    });
}
</script>

<template>
    <BaseModal
        :open="open"
        title="Pembayaran"
        description="Pilih metode pembayaran dan konfirmasi nominal."
        size="lg"
        @update:open="(val) => emit('update:open', val)"
    >
        <div class="space-y-4">
            <!-- Total Tagihan -->
            <div class="flex items-center justify-between rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-4 py-3">
                <span class="text-[13px] font-medium text-[#64748B]">Total Tagihan</span>
                <span class="pos-num text-[24px] font-bold leading-none text-[#0F172A]">
                    {{ formatRupiah(total) }}
                </span>
            </div>

            <!-- Error Server -->
            <div
                v-if="errorMessage"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-[13px] text-red-800"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                <span>{{ errorMessage }}</span>
            </div>

            <!-- Pilihan Metode Pembayaran -->
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <button
                    v-for="method in methods"
                    :key="method.id"
                    type="button"
                    :class="[
                        'flex min-h-[48px] items-center justify-center gap-2 rounded-lg border px-3 text-[13px] font-semibold transition-colors duration-150',
                        paymentMethod === method.id
                            ? method.id === 'kasbon'
                                ? 'border-[#DC2626] bg-red-50 text-red-700'
                                : 'border-[#2563EB] bg-blue-50 text-blue-700'
                            : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                    ]"
                    @click="paymentMethod = method.id"
                >
                    <component :is="method.icon" class="h-4 w-4 shrink-0" :stroke-width="1.5" aria-hidden="true" />
                    <span>{{ method.label }}</span>
                </button>
            </div>

            <!-- Panel Tunai -->
            <div v-if="paymentMethod === 'tunai'" class="space-y-3">
                <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                    <button
                        type="button"
                        class="min-h-[48px] rounded-lg border border-[#2563EB] bg-blue-50 px-2 text-[12px] font-semibold text-blue-800 active:scale-[0.98]"
                        @click="setExactCash"
                    >
                        Uang Pas
                    </button>
                    <button
                        v-for="amount in quickAmounts"
                        :key="amount"
                        type="button"
                        class="pos-num min-h-[48px] rounded-lg border border-[#E2E8F0] bg-white px-2 text-[12px] font-semibold text-[#0F172A] hover:bg-slate-50 active:scale-[0.98]"
                        @click="setQuickCash(amount)"
                    >
                        {{ formatRupiah(amount) }}
                    </button>
                </div>

                <BaseInput
                    v-model="paidAmount"
                    label="Uang Diterima"
                    type="number"
                    min="0"
                    step="any"
                    prefix="Rp"
                    numeric
                    placeholder="0"
                    required
                />

                <div
                    :class="[
                        'flex items-center justify-between rounded-lg border px-4 py-3',
                        changeAmount >= 0
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                            : 'border-red-200 bg-red-50 text-red-800',
                    ]"
                >
                    <span class="text-[13px] font-medium">
                        {{ changeAmount >= 0 ? 'Kembalian' : 'Kurang Bayar' }}
                    </span>
                    <span class="pos-num text-[22px] font-bold leading-none">
                        {{ formatRupiah(Math.abs(changeAmount)) }}
                    </span>
                </div>
            </div>

            <!-- Panel QRIS / Transfer -->
            <div
                v-else-if="paymentMethod === 'qris' || paymentMethod === 'transfer'"
                class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-[13px] text-blue-800"
            >
                Pastikan pembayaran {{ paymentMethod === 'qris' ? 'QRIS' : 'Transfer Bank' }} sebesar
                <span class="pos-num font-bold">{{ formatRupiah(total) }}</span>
                sudah masuk sebelum menyelesaikan transaksi.
            </div>

            <!-- Panel Kasbon -->
            <div v-else-if="paymentMethod === 'kasbon'" class="space-y-3">
                <div class="space-y-1.5">
                    <label for="pos-customer" class="block text-[13px] font-medium text-[#0F172A]">
                        Pelanggan <span class="text-[#DC2626]">*</span>
                    </label>
                    <select
                        id="pos-customer"
                        v-model="customerId"
                        required
                        class="h-11 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                    >
                        <option value="">Pilih pelanggan kasbon</option>
                        <option
                            v-for="customer in customers"
                            :key="customer.id"
                            :value="String(customer.id)"
                        >
                            {{ customer.name }} (utang: {{ formatRupiah(customer.debt_balance) }})
                        </option>
                    </select>
                </div>

                <BaseInput
                    v-model="paidAmount"
                    label="Bayar Awal / DP (Opsional)"
                    type="number"
                    min="0"
                    step="any"
                    prefix="Rp"
                    numeric
                    placeholder="0"
                />

                <div
                    :class="[
                        'rounded-lg border px-4 py-3 text-[13px]',
                        exceedsCreditLimit
                            ? 'border-red-200 bg-red-50 text-red-800'
                            : 'border-amber-200 bg-amber-50 text-amber-800',
                    ]"
                >
                    <div class="flex items-center justify-between">
                        <span>Masuk Buku Kasbon</span>
                        <span class="pos-num text-[18px] font-bold">{{ formatRupiah(debtAmount) }}</span>
                    </div>
                    <p v-if="exceedsCreditLimit" class="mt-1 text-[12px] font-medium text-[#DC2626]">
                        Total utang melebihi batas kredit pelanggan ({{ formatRupiah(selectedCustomer?.credit_limit) }}).
                    </p>
                </div>
            </div>

            <BaseInput
                v-model="notes"
                label="Catatan Nota (Opsional)"
                placeholder="Misal: Titip di warung sebelah"
            />
        </div>

        <template #footer>
            <BaseButton variant="outline" class="min-h-[48px]" @click="emit('update:open', false)">
                Batal
            </BaseButton>
            <BaseButton
                variant="primary"
                class="min-h-[48px] px-5 text-[14px] font-semibold"
                :disabled="!canSubmit"
                :loading="processing"
                @click="submitPayment"
            >
                Selesaikan Pembayaran
            </BaseButton>
        </template>
    </BaseModal>
</template>
