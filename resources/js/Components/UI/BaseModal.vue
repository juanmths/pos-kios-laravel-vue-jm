<script>
const openModalStack = [];
</script>

<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { X } from 'lucide-vue-next';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
    description: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md', 'lg', 'xl'].includes(value),
    },
    closeable: {
        type: Boolean,
        default: true,
    },
    elevated: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['update:open', 'close']);

const titleId = `modal-title-${useId()}`;
const panelRef = ref(null);
let previousActiveElement = null;

const sizeClasses = {
    sm: 'max-w-sm',
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};

function pushToStack() {
    if (!openModalStack.includes(titleId)) {
        openModalStack.push(titleId);
    }
}

function removeFromStack() {
    const index = openModalStack.indexOf(titleId);
    if (index !== -1) {
        openModalStack.splice(index, 1);
    }
}

function close() {
    if (!props.closeable) {
        return;
    }

    emit('update:open', false);
    emit('close');
}

function handleKeydown(event) {
    if (event.key !== 'Escape' || !props.open) {
        return;
    }

    if (openModalStack[openModalStack.length - 1] !== titleId) {
        return;
    }

    close();
}

watch(
    () => props.open,
    async (isOpen) => {
        if (typeof window === 'undefined') {
            return;
        }

        if (isOpen) {
            previousActiveElement = document.activeElement;
            pushToStack();
            document.body.style.overflow = 'hidden';
            document.addEventListener('keydown', handleKeydown);
            await nextTick();
            panelRef.value?.focus();
        } else {
            removeFromStack();
            document.removeEventListener('keydown', handleKeydown);
            if (openModalStack.length === 0) {
                document.body.style.overflow = '';
            }
            previousActiveElement?.focus?.();
            previousActiveElement = null;
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        removeFromStack();
        document.removeEventListener('keydown', handleKeydown);
        if (openModalStack.length === 0) {
            document.body.style.overflow = '';
        }
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition-opacity duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition-opacity duration-120 ease-[cubic-bezier(0.23,1,0.32,1)]"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                :class="[
                    'fixed inset-0 flex items-center justify-center p-4',
                    elevated ? 'z-[60]' : 'z-50',
                ]"
            >
                <div
                    class="fixed inset-0 bg-slate-900/40"
                    aria-hidden="true"
                    @click="close"
                />

                <div
                    ref="panelRef"
                    role="dialog"
                    aria-modal="true"
                    :aria-labelledby="title ? titleId : undefined"
                    tabindex="-1"
                    :class="[
                        'relative z-10 flex max-h-[90vh] w-full flex-col overflow-hidden rounded-lg border border-[#E2E8F0] bg-white outline-none',
                        sizeClasses[size],
                    ]"
                >
                    <header
                        v-if="title || closeable"
                        class="flex items-start justify-between gap-4 border-b border-[#E2E8F0] px-5 py-3.5"
                    >
                        <div class="min-w-0">
                            <h2
                                v-if="title"
                                :id="titleId"
                                class="text-[15px] font-semibold text-[#0F172A]"
                            >
                                {{ title }}
                            </h2>
                            <p
                                v-if="description"
                                class="mt-0.5 text-[12px] text-[#64748B]"
                            >
                                {{ description }}
                            </p>
                        </div>

                        <button
                            v-if="closeable"
                            type="button"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-[#64748B] transition-colors duration-150 hover:bg-slate-100 hover:text-[#0F172A]"
                            aria-label="Tutup dialog"
                            @click="close"
                        >
                            <X class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                        </button>
                    </header>

                    <div class="overflow-y-auto px-5 py-4 text-[13px] text-[#0F172A]">
                        <slot />
                    </div>

                    <footer
                        v-if="$slots.footer"
                        class="flex items-center justify-end gap-2 border-t border-[#E2E8F0] bg-[#F8FAFC] px-5 py-3"
                    >
                        <slot name="footer" />
                    </footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
