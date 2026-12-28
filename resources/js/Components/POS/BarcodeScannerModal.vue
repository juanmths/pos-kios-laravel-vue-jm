<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Html5Qrcode } from 'html5-qrcode';
import { AlertCircle, Camera, RefreshCw } from 'lucide-vue-next';
import { BaseButton, BaseInput, BaseModal } from '../UI';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:open', 'decoded']);

const readerId = 'pos-barcode-reader';
const errorMessage = ref('');
const isStarting = ref(false);
const manualCode = ref('');
let scanner = null;
let hasDecoded = false;

async function stopScanner() {
    if (!scanner) {
        return;
    }

    try {
        if (scanner.isScanning) {
            await scanner.stop();
        }
        await scanner.clear();
    } catch {
        // Ignore teardown errors when camera stream is already released.
    } finally {
        scanner = null;
    }
}

async function startScanner() {
    errorMessage.value = '';
    hasDecoded = false;
    isStarting.value = true;

    await stopScanner();
    await nextTick();

    if (!document.getElementById(readerId)) {
        isStarting.value = false;
        return;
    }

    try {
        scanner = new Html5Qrcode(readerId);
        await scanner.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: { width: 240, height: 140 },
                aspectRatio: 1.5,
            },
            async (decodedText) => {
                if (hasDecoded || !decodedText) {
                    return;
                }

                hasDecoded = true;
                await stopScanner();
                emit('decoded', String(decodedText).trim());
                emit('update:open', false);
            },
            () => {
                // Ignore per-frame decode misses.
            },
        );
    } catch (error) {
        const message = String(error?.message || '');
        if (message.toLowerCase().includes('permission') || message.toLowerCase().includes('denied')) {
            errorMessage.value = 'Izin kamera ditolak. Aktifkan izin kamera pada browser HP untuk memindai barcode.';
        } else {
            errorMessage.value = 'Kamera tidak tersedia atau tidak dapat diakses. Gunakan scanner fisik atau ketik barcode di bawah.';
        }
    } finally {
        isStarting.value = false;
    }
}

function submitManualCode() {
    const trimmed = manualCode.value.trim();
    if (!trimmed) {
        return;
    }

    emit('decoded', trimmed);
    manualCode.value = '';
    emit('update:open', false);
}

function handleOpenUpdate(value) {
    emit('update:open', value);
}

watch(
    () => props.open,
    async (isOpen) => {
        if (typeof window === 'undefined') {
            return;
        }

        if (isOpen) {
            manualCode.value = '';
            await startScanner();
        } else {
            await stopScanner();
        }
    },
);

onBeforeUnmount(() => {
    stopScanner();
});
</script>

<template>
    <BaseModal
        :open="open"
        title="Scan Barcode Kamera"
        description="Arahkan kamera belakang HP ke barcode produk."
        size="md"
        @update:open="handleOpenUpdate"
    >
        <div class="space-y-4">
            <div class="overflow-hidden rounded-lg border border-[#E2E8F0] bg-slate-900">
                <div
                    :id="readerId"
                    class="min-h-[220px] w-full"
                />
            </div>

            <p v-if="isStarting" class="flex items-center gap-2 text-[12px] text-[#64748B]">
                <Camera class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Membuka kamera...</span>
            </p>

            <div
                v-if="errorMessage"
                role="alert"
                class="flex flex-col gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-[12px] text-red-800"
            >
                <div class="flex items-start gap-2">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                    <span>{{ errorMessage }}</span>
                </div>
                <div>
                    <BaseButton variant="outline" size="sm" @click="startScanner">
                        <RefreshCw class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                        <span>Coba lagi</span>
                    </BaseButton>
                </div>
            </div>

            <form class="flex items-end gap-2 border-t border-[#E2E8F0] pt-3" @submit.prevent="submitManualCode">
                <BaseInput
                    v-model="manualCode"
                    label="Input Barcode Manual"
                    placeholder="Ketik angka barcode lalu tekan Enter"
                />
                <BaseButton type="submit" variant="secondary" size="md" class="min-h-[36px] shrink-0">
                    Cari
                </BaseButton>
            </form>
        </div>

        <template #footer>
            <BaseButton variant="outline" @click="emit('update:open', false)">
                Tutup
            </BaseButton>
        </template>
    </BaseModal>
</template>
