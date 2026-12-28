<script setup>
import { ref, watch } from 'vue';
import { AlertCircle, Bluetooth, CheckCircle2, Printer } from 'lucide-vue-next';
import { BaseBadge, BaseButton, BaseModal } from '../UI';
import {
    connectPrinter,
    disconnectPrinter,
    getPreferredPaperWidth,
    getPrinterState,
    isBluetoothSupported,
    printTestPage,
    setPreferredPaperWidth,
} from '../../utils/thermalPrinter';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    storeName: {
        type: String,
        default: 'POS Kios',
    },
});

const emit = defineEmits(['update:open', 'status-change']);

const supported = isBluetoothSupported();
const state = ref(getPrinterState());
const paperWidth = ref(getPreferredPaperWidth());
const busy = ref(false);
const message = ref('');
const errorMessage = ref('');

function syncState() {
    state.value = getPrinterState();
    emit('status-change', state.value);
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            message.value = '';
            errorMessage.value = '';
            paperWidth.value = getPreferredPaperWidth();
            syncState();
        }
    },
);

function selectWidth(width) {
    paperWidth.value = setPreferredPaperWidth(width);
    syncState();
}

async function handleConnect() {
    busy.value = true;
    message.value = '';
    errorMessage.value = '';

    try {
        await connectPrinter();
        syncState();
        message.value = `Printer "${state.value.deviceName || 'Bluetooth'}" terhubung.`;
    } catch (error) {
        errorMessage.value = error?.message || 'Gagal menghubungkan printer Bluetooth.';
    } finally {
        busy.value = false;
    }
}

function handleDisconnect() {
    disconnectPrinter();
    syncState();
    message.value = 'Koneksi printer diputus.';
    errorMessage.value = '';
}

async function handleTestPrint() {
    busy.value = true;
    message.value = '';
    errorMessage.value = '';

    try {
        await printTestPage({ storeName: props.storeName, paperWidth: paperWidth.value });
        syncState();
        message.value = `Uji cetak ${paperWidth.value}mm terkirim ke printer.`;
    } catch (error) {
        errorMessage.value = error?.message || 'Gagal mencetak halaman uji.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <BaseModal
        :open="open"
        title="Printer Thermal Bluetooth"
        description="Atur koneksi Web Bluetooth dan lebar kertas struk ESC/POS."
        size="sm"
        @update:open="(val) => emit('update:open', val)"
    >
        <div class="space-y-4">
            <div
                v-if="!supported"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2.5 text-[12px] text-amber-800"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-[#D97706]" :stroke-width="1.5" aria-hidden="true" />
                <span>Browser ini belum mendukung Web Bluetooth. Gunakan Chrome pada perangkat Android untuk mencetak langsung.</span>
            </div>

            <div class="flex items-center justify-between rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5">
                <div class="flex items-center gap-2">
                    <Bluetooth class="h-4 w-4 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                    <span class="text-[13px] font-medium text-[#0F172A]">
                        {{ state.connected ? (state.deviceName || 'Printer Thermal') : 'Belum terhubung' }}
                    </span>
                </div>
                <BaseBadge :variant="state.connected ? 'success' : 'neutral'" dot>
                    {{ state.connected ? 'Aktif' : 'Terputus' }}
                </BaseBadge>
            </div>

            <div class="space-y-1.5">
                <p class="text-[13px] font-medium text-[#0F172A]">Ukuran Kertas</p>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        type="button"
                        :class="[
                            'min-h-[44px] rounded-lg border text-[13px] font-medium',
                            paperWidth === 58
                                ? 'border-[#2563EB] bg-blue-50 text-blue-800'
                                : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                        ]"
                        @click="selectWidth(58)"
                    >
                        58mm (32 kol)
                    </button>
                    <button
                        type="button"
                        :class="[
                            'min-h-[44px] rounded-lg border text-[13px] font-medium',
                            paperWidth === 80
                                ? 'border-[#2563EB] bg-blue-50 text-blue-800'
                                : 'border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50',
                        ]"
                        @click="selectWidth(80)"
                    >
                        80mm (48 kol)
                    </button>
                </div>
            </div>

            <div
                v-if="message"
                role="status"
                class="flex items-start gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-[12px] text-emerald-800"
            >
                <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-[#059669]" :stroke-width="1.5" aria-hidden="true" />
                <span>{{ message }}</span>
            </div>

            <div
                v-if="errorMessage"
                role="alert"
                class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[12px] text-red-800"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                <span>{{ errorMessage }}</span>
            </div>

            <div class="flex flex-col gap-2">
                <BaseButton
                    variant="primary"
                    block
                    class="min-h-[44px]"
                    :disabled="!supported"
                    :loading="busy"
                    @click="handleConnect"
                >
                    <Bluetooth class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    <span>{{ state.connected ? 'Ganti Printer' : 'Hubungkan Printer' }}</span>
                </BaseButton>

                <div class="grid grid-cols-2 gap-2">
                    <BaseButton
                        variant="outline"
                        class="min-h-[44px]"
                        :disabled="!supported || busy"
                        @click="handleTestPrint"
                    >
                        <Printer class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                        <span>Uji Cetak</span>
                    </BaseButton>

                    <BaseButton
                        variant="outline"
                        class="min-h-[44px]"
                        :disabled="!state.connected || busy"
                        @click="handleDisconnect"
                    >
                        <span>Putuskan</span>
                    </BaseButton>
                </div>
            </div>
        </div>

        <template #footer>
            <BaseButton variant="outline" @click="emit('update:open', false)">
                Tutup
            </BaseButton>
        </template>
    </BaseModal>
</template>
