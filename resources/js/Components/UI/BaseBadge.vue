<script setup>
import { computed } from 'vue';

const props = defineProps({
    variant: {
        type: String,
        default: 'neutral',
        validator: (value) => ['neutral', 'success', 'danger', 'warning', 'info'].includes(value),
    },
    size: {
        type: String,
        default: 'sm',
        validator: (value) => ['sm', 'md'].includes(value),
    },
    dot: {
        type: Boolean,
        default: false,
    },
    numeric: {
        type: Boolean,
        default: false,
    },
});

const variantClasses = {
    neutral: 'bg-slate-100 text-slate-700 border-slate-200',
    success: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    danger: 'bg-red-50 text-red-700 border-red-200',
    warning: 'bg-amber-50 text-amber-700 border-amber-200',
    info: 'bg-blue-50 text-blue-700 border-blue-200',
};

const dotClasses = {
    neutral: 'bg-slate-500',
    success: 'bg-[#059669]',
    danger: 'bg-[#DC2626]',
    warning: 'bg-[#D97706]',
    info: 'bg-[#2563EB]',
};

const sizeClasses = {
    sm: 'px-2 py-0.5 text-[12px]',
    md: 'px-2.5 py-1 text-[13px]',
};

const classes = computed(() => [
    'inline-flex shrink-0 items-center gap-1.5 rounded-md border font-medium leading-4 whitespace-nowrap',
    variantClasses[props.variant],
    sizeClasses[props.size],
    props.numeric ? 'tabular-nums' : '',
]);
</script>

<template>
    <span :class="classes">
        <span
            v-if="dot"
            :class="['h-1.5 w-1.5 shrink-0 rounded-sm', dotClasses[variant]]"
            aria-hidden="true"
        />
        <slot />
    </span>
</template>
