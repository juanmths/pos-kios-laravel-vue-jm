<script setup>
import { RefreshCw, Trash2 } from 'lucide-vue-next';
import { BaseBadge, BaseButton, BaseModal } from '../UI';
import { formatRupiah } from '../../utils/rupiah';

defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    items: {
        type: Array,
        default: () => [],
    },
    syncing: {
        type: Boolean,
        default: false,
    },
    isOnline: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['update:open', 'sync', 'remove']);

function formatTime(iso) {
    try {
        return new Date(iso).toLocaleString('id-ID', {
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return '-';
    }
}
</script>

<template>
    <BaseModal
        :open="open"
        title="Antrean Transaksi Offline"
        description="Transaksi yang tersimpan di perangkat (IndexedDB) menunggu dikirim ke server."
        size="md"
        @update:open="(val) => emit('update:open', val)"
    >
        <div
            v-if="!items.length"
            class="rounded-lg border border-dashed border-[#E2E8F0] bg-[#F8FAFC] px-4 py-8 text-center text-[13px] text-[#64748B]"
        >
            Seluruh transaksi sudah tersinkronisasi dengan server.
        </div>

        <ul v-else class="space-y-2.5">
            <li
                v-for="item in items"
                :key="item.id"
                class="rounded-lg border border-[#E2E8F0] bg-white px-3.5 py-3"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <p class="pos-num text-[14px] font-semibold text-[#0F172A]">
                                {{ formatRupiah(item.receipt?.total_amount || 0) }}
                            </p>
                            <BaseBadge :variant="item.status === 'failed' ? 'danger' : 'warning'">
                                {{ item.status === 'failed' ? 'Gagal' : 'Menunggu' }}
                            </BaseBadge>
                        </div>
                        <p class="pos-num mt-0.5 text-[11px] text-[#64748B]">
                            {{ item.receipt?.invoice_number || item.client_uuid.slice(0, 8) }} · {{ formatTime(item.created_at) }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] text-[#DC2626] hover:bg-red-50"
                        aria-label="Hapus dari antrean"
                        @click="emit('remove', item.id)"
                    >
                        <Trash2 class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>

                <p
                    v-if="item.error"
                    class="mt-2 rounded-md border border-red-200 bg-red-50 px-2.5 py-1.5 text-[12px] text-red-700"
                >
                    {{ item.error }}
                </p>
            </li>
        </ul>

        <template #footer>
            <BaseButton variant="outline" @click="emit('update:open', false)">
                Tutup
            </BaseButton>
            <BaseButton
                variant="primary"
                :disabled="!items.length || !isOnline"
                :loading="syncing"
                @click="emit('sync')"
            >
                <RefreshCw class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Sinkronkan Sekarang</span>
            </BaseButton>
        </template>
    </BaseModal>
</template>
