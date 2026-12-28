<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { BaseBadge, BaseButton, BaseInput, BaseModal } from '../UI';
import { formatRupiah } from '../../utils/rupiah';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    activeShift: {
        type: Object,
        default: null,
    },
});

const emit = defineEmits(['update:open']);

const activeTab = ref('cash');

const openForm = useForm({
    opening_cash: 0,
    notes: '',
});

const cashForm = useForm({
    type: 'out',
    amount: '',
    category: 'operasional',
    description: '',
});

const closeForm = useForm({
    actual_cash: '',
    notes: '',
});

const expectedCash = computed(() => Number(props.activeShift?.expected_cash || 0));

const cashDifference = computed(() => {
    if (closeForm.actual_cash === '' || closeForm.actual_cash === null) {
        return null;
    }

    return Math.round((Number(closeForm.actual_cash || 0) - expectedCash.value) * 100) / 100;
});

watch(
    () => props.open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        openForm.clearErrors();
        cashForm.clearErrors();
        closeForm.clearErrors();

        if (props.activeShift) {
            activeTab.value = 'cash';
            closeForm.actual_cash = String(expectedCash.value);
        }
    },
);

function submitOpenShift() {
    openForm.transform((data) => ({
        opening_cash: Number(data.opening_cash || 0),
        notes: data.notes || null,
    })).post('/pos/shift/open', {
        preserveScroll: true,
        onSuccess: () => {
            openForm.reset();
            emit('update:open', false);
        },
    });
}

function submitCashMovement() {
    cashForm.transform((data) => ({
        type: data.type,
        amount: Number(data.amount || 0),
        category: data.category || 'operasional',
        description: data.description,
    })).post('/pos/shift/cash-movement', {
        preserveScroll: true,
        onSuccess: () => {
            cashForm.reset('amount', 'description');
        },
    });
}

function submitCloseShift() {
    closeForm.transform((data) => ({
        actual_cash: Number(data.actual_cash || 0),
        notes: data.notes || null,
    })).post('/pos/shift/close', {
        preserveScroll: true,
        onSuccess: () => {
            closeForm.reset();
            emit('update:open', false);
        },
    });
}
</script>

<template>
    <BaseModal
        :open="open"
        :title="activeShift ? `Shift Aktif: ${activeShift.shift_code}` : 'Buka Shift Kasir'"
        :description="activeShift ? `Dibuka pukul ${activeShift.opened_at} WIT` : 'Masukkan modal awal di laci kasir sebelum memulai transaksi.'"
        size="md"
        @update:open="(val) => emit('update:open', val)"
    >
        <!-- Form Buka Shift -->
        <form v-if="!activeShift" id="open-shift-form" class="space-y-4" @submit.prevent="submitOpenShift">
            <BaseInput
                v-model="openForm.opening_cash"
                label="Modal Awal Laci"
                type="number"
                step="any"
                min="0"
                prefix="Rp"
                numeric
                placeholder="0"
                :error="openForm.errors.opening_cash"
                required
            />

            <BaseInput
                v-model="openForm.notes"
                label="Catatan (Opsional)"
                placeholder="Misal: Shift pagi kios"
                :error="openForm.errors.notes"
            />
        </form>

        <!-- Panel Shift Aktif -->
        <div v-else class="space-y-4">
            <div class="grid grid-cols-2 gap-2.5">
                <div class="rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5">
                    <p class="text-[11px] font-medium text-[#64748B]">Modal Awal</p>
                    <p class="pos-num mt-0.5 text-[15px] font-semibold text-[#0F172A]">
                        {{ formatRupiah(activeShift.opening_cash) }}
                    </p>
                </div>
                <div class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2.5">
                    <p class="text-[11px] font-medium text-blue-700">Kas Sistem Saat Ini</p>
                    <p class="pos-num mt-0.5 text-[15px] font-semibold text-blue-800">
                        {{ formatRupiah(expectedCash) }}
                    </p>
                </div>
            </div>

            <!-- Tabs -->
            <div class="grid grid-cols-2 gap-1 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] p-1">
                <button
                    type="button"
                    :class="[
                        'min-h-[40px] rounded-md text-[13px] font-medium transition-colors duration-150',
                        activeTab === 'cash'
                            ? 'border border-[#E2E8F0] bg-white text-[#0F172A]'
                            : 'text-[#64748B] hover:text-[#0F172A]',
                    ]"
                    @click="activeTab = 'cash'"
                >
                    Kas Masuk / Keluar
                </button>
                <button
                    type="button"
                    :class="[
                        'min-h-[40px] rounded-md text-[13px] font-medium transition-colors duration-150',
                        activeTab === 'close'
                            ? 'border border-[#E2E8F0] bg-white text-[#0F172A]'
                            : 'text-[#64748B] hover:text-[#0F172A]',
                    ]"
                    @click="activeTab = 'close'"
                >
                    Tutup Kasir
                </button>
            </div>

            <!-- Tab Kas Masuk / Keluar -->
            <div v-if="activeTab === 'cash'" class="space-y-4">
                <form id="cash-movement-form" class="space-y-3" @submit.prevent="submitCashMovement">
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            :class="[
                                'min-h-[44px] rounded-lg border text-[13px] font-medium',
                                cashForm.type === 'out'
                                    ? 'border-[#DC2626] bg-red-50 text-red-700'
                                    : 'border-[#E2E8F0] bg-white text-[#64748B]',
                            ]"
                            @click="cashForm.type = 'out'"
                        >
                            Kas Keluar
                        </button>
                        <button
                            type="button"
                            :class="[
                                'min-h-[44px] rounded-lg border text-[13px] font-medium',
                                cashForm.type === 'in'
                                    ? 'border-[#059669] bg-emerald-50 text-emerald-700'
                                    : 'border-[#E2E8F0] bg-white text-[#64748B]',
                            ]"
                            @click="cashForm.type = 'in'"
                        >
                            Kas Masuk
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <BaseInput
                            v-model="cashForm.amount"
                            label="Nominal"
                            type="number"
                            step="any"
                            min="1"
                            prefix="Rp"
                            numeric
                            placeholder="0"
                            :error="cashForm.errors.amount"
                            required
                        />

                        <div class="space-y-1.5">
                            <label for="cash-category" class="block text-[13px] font-medium text-[#0F172A]">
                                Kategori
                            </label>
                            <select
                                id="cash-category"
                                v-model="cashForm.category"
                                class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            >
                                <option value="operasional">Operasional</option>
                                <option value="modal_tambahan">Modal Tambahan</option>
                                <option value="setoran_owner">Setoran Owner</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                    </div>

                    <BaseInput
                        v-model="cashForm.description"
                        label="Keterangan"
                        placeholder="Contoh: Beli plastik kresek atau tambah receh"
                        :error="cashForm.errors.description"
                        required
                    />

                    <BaseButton
                        type="submit"
                        variant="primary"
                        size="md"
                        block
                        class="min-h-[44px]"
                        :loading="cashForm.processing"
                    >
                        Simpan {{ cashForm.type === 'in' ? 'Kas Masuk' : 'Kas Keluar' }}
                    </BaseButton>
                </form>

                <div v-if="activeShift.cash_movements?.length" class="border-t border-[#E2E8F0] pt-3">
                    <p class="mb-2 text-[12px] font-semibold text-[#0F172A]">Mutasi Shift Ini</p>
                    <ul class="max-h-40 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-[#E2E8F0]">
                        <li
                            v-for="item in activeShift.cash_movements"
                            :key="item.id"
                            class="flex items-center justify-between gap-2 px-3 py-2 text-[12px]"
                        >
                            <div class="min-w-0">
                                <p class="truncate font-medium text-[#0F172A]">{{ item.description }}</p>
                                <p class="pos-num text-[11px] text-[#64748B]">{{ item.recorded_at }} · {{ item.type_label }}</p>
                            </div>
                            <span
                                :class="[
                                    'pos-num shrink-0 font-semibold',
                                    item.type === 'in' ? 'text-emerald-700' : 'text-[#DC2626]',
                                ]"
                            >
                                {{ item.type === 'in' ? '+' : '-' }}{{ formatRupiah(item.amount) }}
                            </span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Tab Tutup Kasir -->
            <form v-else id="close-shift-form" class="space-y-3" @submit.prevent="submitCloseShift">
                <BaseInput
                    v-model="closeForm.actual_cash"
                    label="Kas Fisik Aktual di Laci"
                    type="number"
                    step="any"
                    min="0"
                    prefix="Rp"
                    numeric
                    :error="closeForm.errors.actual_cash"
                    required
                />

                <div
                    v-if="cashDifference !== null"
                    :class="[
                        'flex items-center justify-between rounded-lg border px-3 py-2.5 text-[13px]',
                        cashDifference < 0
                            ? 'border-red-200 bg-red-50 text-red-800'
                            : cashDifference > 0
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                : 'border-[#E2E8F0] bg-[#F8FAFC] text-[#0F172A]',
                    ]"
                >
                    <span>Selisih Setoran</span>
                    <span class="pos-num font-semibold">{{ formatRupiah(cashDifference) }}</span>
                </div>

                <BaseInput
                    v-model="closeForm.notes"
                    label="Catatan Tutup Shift"
                    placeholder="Opsional"
                    :error="closeForm.errors.notes"
                />

                <BaseButton
                    type="submit"
                    variant="danger"
                    size="md"
                    block
                    class="min-h-[48px]"
                    :loading="closeForm.processing"
                >
                    Tutup Shift Kasir
                </BaseButton>
            </form>
        </div>

        <template #footer>
            <BaseButton variant="outline" @click="emit('update:open', false)">
                Tutup
            </BaseButton>
            <BaseButton
                v-if="!activeShift"
                type="submit"
                form="open-shift-form"
                variant="primary"
                class="min-h-[44px]"
                :loading="openForm.processing"
            >
                Buka Shift Sekarang
            </BaseButton>
        </template>
    </BaseModal>
</template>
