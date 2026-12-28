<script setup>
import { Minus, Pause, ShoppingCart, Trash2, Plus } from 'lucide-vue-next';
import { BaseBadge, BaseButton, BaseInput } from '../UI';
import { formatRupiah } from '../../utils/rupiah';

defineProps({
    items: {
        type: Array,
        required: true,
    },
    subtotal: {
        type: Number,
        required: true,
    },
    discountAmount: {
        type: [Number, String],
        default: 0,
    },
    total: {
        type: Number,
        required: true,
    },
    shiftOpen: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits([
    'update-qty',
    'update-unit',
    'remove-item',
    'update:discountAmount',
    'hold',
    'clear',
    'pay',
]);

function handleQtyInput(index, value) {
    const parsed = Number(value);
    if (!Number.isFinite(parsed)) {
        return;
    }

    emit('update-qty', index, parsed);
}
</script>

<template>
    <div class="flex h-full min-h-0 flex-col bg-white">
        <!-- List Item Keranjang -->
        <div class="min-h-0 flex-1 overflow-y-auto px-3 py-3">
            <div
                v-if="!items.length"
                class="flex h-full min-h-[180px] flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-[#E2E8F0] bg-[#F8FAFC] px-4 text-center"
            >
                <ShoppingCart class="h-6 w-6 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                <p class="text-[13px] font-medium text-[#0F172A]">Keranjang kosong</p>
                <p class="text-[12px] text-[#64748B]">Ketuk produk atau scan barcode untuk menambahkan barang.</p>
            </div>

            <ul v-else class="space-y-2.5">
                <li
                    v-for="(item, index) in items"
                    :key="`${item.product_id}-${item.unit_name}`"
                    class="rounded-lg border border-[#E2E8F0] bg-white p-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-[13px] font-semibold text-[#0F172A]">
                                {{ item.product_name }}
                            </p>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                <span class="pos-num text-[12px] text-[#64748B]">
                                    {{ formatRupiah(item.unit_price) }} / {{ item.unit_name }}
                                </span>
                                <BaseBadge v-if="item.is_wholesale" variant="success" size="sm">
                                    Grosir
                                </BaseBadge>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-[#64748B] hover:bg-red-50 hover:text-[#DC2626]"
                            :aria-label="`Hapus ${item.product_name}`"
                            @click="emit('remove-item', index)"
                        >
                            <Trash2 class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="mt-2.5 flex items-center justify-between gap-2">
                        <!-- Selector Satuan -->
                        <select
                            v-if="item.available_units.length > 1"
                            :value="item.unit_name"
                            :aria-label="`Satuan untuk ${item.product_name}`"
                            class="h-11 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-2 text-[13px] font-medium text-[#0F172A] focus:border-[#2563EB] focus:outline-none"
                            @change="emit('update-unit', index, $event.target.value)"
                        >
                            <option
                                v-for="unit in item.available_units"
                                :key="unit.unit_name"
                                :value="unit.unit_name"
                            >
                                {{ unit.unit_name }}
                            </option>
                        </select>
                        <span
                            v-else
                            class="inline-flex h-11 items-center rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-2.5 text-[12px] font-medium text-[#64748B]"
                        >
                            {{ item.unit_name }}
                        </span>

                        <!-- Stepper Qty Touch Friendly -->
                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] active:scale-[0.97]"
                                :aria-label="`Kurangi qty ${item.product_name}`"
                                @click="emit('update-qty', index, Number(item.quantity) - 1)"
                            >
                                <Minus class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                            </button>

                            <input
                                type="number"
                                min="1"
                                step="any"
                                :value="item.quantity"
                                :aria-label="`Jumlah ${item.product_name}`"
                                class="pos-num h-11 w-14 rounded-lg border border-[#E2E8F0] bg-white text-center text-[14px] font-semibold text-[#0F172A] focus:border-[#2563EB] focus:outline-none"
                                @change="handleQtyInput(index, $event.target.value)"
                            >

                            <button
                                type="button"
                                class="inline-flex h-11 w-11 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] active:scale-[0.97]"
                                :aria-label="`Tambah qty ${item.product_name}`"
                                @click="emit('update-qty', index, Number(item.quantity) + 1)"
                            >
                                <Plus class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>

                    <div class="mt-2 flex items-center justify-between border-t border-slate-100 pt-1.5 text-[12px]">
                        <span class="pos-num text-[#64748B]">
                            Potong {{ Number(item.base_quantity) }} {{ item.base_unit }}
                        </span>
                        <span class="pos-num text-[13px] font-semibold text-[#0F172A]">
                            {{ formatRupiah(item.subtotal) }}
                        </span>
                    </div>
                </li>
            </ul>
        </div>

        <!-- Ringkasan & Aksi Bawah -->
        <div class="shrink-0 space-y-2.5 border-t border-[#E2E8F0] bg-[#F8FAFC] px-3 py-3">
            <div class="flex items-center justify-between text-[13px]">
                <span class="text-[#64748B]">Subtotal</span>
                <span class="pos-num font-medium text-[#0F172A]">{{ formatRupiah(subtotal) }}</span>
            </div>

            <div class="flex items-center justify-between gap-3">
                <span class="shrink-0 text-[13px] text-[#64748B]">Diskon Nota</span>
                <div class="w-36">
                    <BaseInput
                        :model-value="discountAmount"
                        type="number"
                        min="0"
                        step="any"
                        prefix="Rp"
                        numeric
                        aria-label="Diskon nota"
                        placeholder="0"
                        @update:model-value="(val) => emit('update:discountAmount', val)"
                    />
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-[#E2E8F0] pt-2">
                <span class="text-[14px] font-semibold text-[#0F172A]">Total</span>
                <span class="pos-num text-[22px] font-bold leading-none text-[#0F172A]">
                    {{ formatRupiah(total) }}
                </span>
            </div>

            <div class="flex items-center gap-2 pt-1">
                <BaseButton
                    variant="outline"
                    class="min-h-[48px] shrink-0 px-3"
                    :disabled="!items.length"
                    title="Tahan transaksi sebagai draft"
                    @click="emit('hold')"
                >
                    <Pause class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    <span>Tahan</span>
                </BaseButton>

                <button
                    type="button"
                    class="inline-flex min-h-[48px] w-12 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#64748B] hover:bg-red-50 hover:text-[#DC2626] disabled:opacity-40"
                    :disabled="!items.length"
                    aria-label="Kosongkan keranjang"
                    title="Kosongkan keranjang"
                    @click="emit('clear')"
                >
                    <Trash2 class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                </button>

                <BaseButton
                    variant="primary"
                    class="min-h-[48px] flex-1 text-[14px] font-semibold"
                    :disabled="!items.length"
                    @click="emit('pay')"
                >
                    {{ shiftOpen ? 'Bayar' : 'Buka Shift & Bayar' }}
                </BaseButton>
            </div>
        </div>
    </div>
</template>
