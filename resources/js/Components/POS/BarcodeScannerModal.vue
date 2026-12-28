<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { Html5Qrcode } from 'html5-qrcode';
import { AlertCircle, Camera, RefreshCw } from 'lucide-vue-next';
import { BaseButton, BaseInput, BaseModal } from '../UI';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: 'Scan Barcode Kamera',
    },
    description: {
        type: String,
        default: 'Arahkan kamera belakang HP ke barcode produk.',
    },
    manualSubmitLabel: {
        type: String,
        default: 'Cari',
    },
    manualPlaceholder: {
        type: String,
        default: 'Ketik atau scan barcode lalu tekan Enter',
    },
    elevated: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['update:open', 'decoded']);

const readerId = `barcode-reader-${useId()}`;
const errorMessage = ref('');
const isStarting = ref(false);
const manualCode = ref('');
let scanner = null;
let hasDecoded = false;
let startToken = 0;

function createScannerInstance(elementId) {
    try {
        return new Html5Qrcode(elementId, {
            experimentalFeatures: {
                useBarCodeDetectorIfSupported: true,
            },
        });
    } catch {
        return new Html5Qrcode(elementId);
    }
}

async function stopScanner() {
    const activeScanner = scanner;
    scanner = null;

    if (!activeScanner) {
        return;
    }

    try {
        if (activeScanner.isScanning) {
            await activeScanner.stop();
        }
        await activeScanner.clear();
    } catch {
        // Abaikan error saat stream kamera sudah ditutup oleh browser.
    }
}

async function startScanner() {
    const currentToken = ++startToken;
    errorMessage.value = '';
    hasDecoded = false;
    isStarting.value = true;

    await stopScanner();
    await nextTick();

    if (currentToken !== startToken || !props.open) {
        isStarting.value = false;
        return;
    }

    if (!document.getElementById(readerId)) {
        isStarting.value = false;
        return;
    }

    const instance = createScannerInstance(readerId);
    scanner = instance;

    try {
        await instance.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: (viewfinderWidth, viewfinderHeight) => ({
                    width: Math.min(260, Math.floor(viewfinderWidth * 0.85)),
                    height: Math.min(130, Math.floor(viewfinderHeight * 0.5)),
                }),
                aspectRatio: 1.5,
            },
            async (decodedText) => {
                if (hasDecoded || !decodedText || currentToken !== startToken) {
                    return;
                }

                hasDecoded = true;
                await stopScanner();
                emit('decoded', String(decodedText).trim());
                emit('update:open', false);
            },
            () => {
                // Abaikan kegagalan deteksi per frame.
            },
        );

        if (currentToken !== startToken || !props.open) {
            await stopScanner();
        }
    } catch (error) {
        if (currentToken !== startToken) {
            return;
        }

        const message = String(error?.message || '');
        if (message.toLowerCase().includes('permission') || message.toLowerCase().includes('denied')) {
            errorMessage.value = 'Izin kamera ditolak. Aktifkan izin kamera pada browser atau aplikasi untuk memindai barcode.';
        } else {
            errorMessage.value = 'Kamera tidak tersedia atau tidak dapat diakses. Gunakan scanner fisik atau ketik barcode di bawah.';
        }
        await stopScanner();
    } finally {
        if (currentToken === startToken) {
            isStarting.value = false;
        }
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
            startToken++;
            isStarting.value = false;
            await stopScanner();
        }
    },
);

onBeforeUnmount(() => {
    startToken++;
    stopScanner();
});
</script>

<template>
    <BaseModal
        :open="open"
        :title="title"
        :description="description"
        size="md"
        :elevated="elevated"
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
                    :placeholder="manualPlaceholder"
                />
                <BaseButton type="submit" variant="secondary" size="md" class="min-h-[36px] shrink-0">
                    {{ manualSubmitLabel }}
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
