<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Loader2 } from 'lucide-vue-next';

const props = defineProps({
    variant: {
        type: String,
        default: 'primary',
        validator: (value) => ['primary', 'secondary', 'outline', 'danger', 'ghost'].includes(value),
    },
    size: {
        type: String,
        default: 'md',
        validator: (value) => ['sm', 'md', 'lg'].includes(value),
    },
    type: {
        type: String,
        default: 'button',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    block: {
        type: Boolean,
        default: false,
    },
    href: {
        type: String,
        default: null,
    },
});

const variantClasses = {
    primary: 'bg-pos-primary text-white border border-transparent hover:bg-pos-primary-hover',
    secondary: 'bg-slate-100 text-[#0F172A] border border-[#E2E8F0] hover:bg-slate-200/80',
    outline: 'bg-white text-[#0F172A] border border-[#E2E8F0] hover:bg-slate-50 hover:border-slate-300',
    danger: 'bg-[#DC2626] text-white border border-transparent hover:bg-red-700',
    ghost: 'bg-transparent text-[#64748B] border border-transparent hover:bg-slate-100 hover:text-[#0F172A]',
};

const sizeClasses = {
    sm: 'h-8 px-2.5 text-[13px] gap-1.5',
    md: 'h-9 px-3.5 text-[13px] gap-2',
    lg: 'h-10 px-4 text-[14px] gap-2',
};

const isDisabled = computed(() => props.disabled || props.loading);

const classes = computed(() => [
    'inline-flex shrink-0 items-center justify-center rounded-lg font-medium whitespace-nowrap select-none',
    'transition-[background-color,border-color,color,transform] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]',
    'active:scale-[0.98] disabled:opacity-50 disabled:active:scale-100',
    variantClasses[props.variant],
    sizeClasses[props.size],
    props.block ? 'w-full' : '',
    isDisabled.value && props.href ? 'pointer-events-none opacity-50' : '',
]);
</script>

<template>
    <Link
        v-if="href"
        :href="href"
        :class="classes"
        :aria-disabled="isDisabled ? 'true' : undefined"
        :tabindex="isDisabled ? -1 : undefined"
    >
        <Loader2
            v-if="loading"
            class="h-4 w-4 animate-spin"
            :stroke-width="1.5"
            aria-hidden="true"
        />
        <slot />
    </Link>

    <button
        v-else
        :type="type"
        :class="classes"
        :disabled="isDisabled"
        :aria-busy="loading ? 'true' : undefined"
    >
        <Loader2
            v-if="loading"
            class="h-4 w-4 animate-spin"
            :stroke-width="1.5"
            aria-hidden="true"
        />
        <slot />
    </button>
</template>
