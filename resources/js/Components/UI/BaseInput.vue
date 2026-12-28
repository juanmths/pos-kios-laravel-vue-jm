<script setup>
import { computed, useId } from 'vue';
import { AlertCircle } from 'lucide-vue-next';

defineOptions({
    inheritAttrs: false,
});

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: '',
    },
    id: {
        type: String,
        default: '',
    },
    label: {
        type: String,
        default: '',
    },
    type: {
        type: String,
        default: 'text',
    },
    placeholder: {
        type: String,
        default: '',
    },
    hint: {
        type: String,
        default: '',
    },
    error: {
        type: String,
        default: '',
    },
    prefix: {
        type: String,
        default: '',
    },
    suffix: {
        type: String,
        default: '',
    },
    numeric: {
        type: Boolean,
        default: false,
    },
    required: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    readonly: {
        type: Boolean,
        default: false,
    },
    autocomplete: {
        type: String,
        default: undefined,
    },
});

const emit = defineEmits(['update:modelValue']);

const generatedId = useId();
const inputId = computed(() => props.id || `input-${generatedId}`);
const descriptionId = computed(() => (props.error || props.hint ? `${inputId.value}-desc` : undefined));
const isNumeric = computed(() => props.numeric || props.type === 'number');

function onInput(event) {
    emit('update:modelValue', event.target.value);
}
</script>

<template>
    <div class="w-full space-y-1.5">
        <label
            v-if="label"
            :for="inputId"
            class="block text-[13px] font-medium text-[#0F172A]"
        >
            {{ label }}
            <span v-if="required" class="ml-0.5 text-[#DC2626]" aria-hidden="true">*</span>
        </label>

        <div
            :class="[
                'flex h-9 w-full items-center rounded-lg border bg-white transition-[border-color,box-shadow] duration-150',
                error
                    ? 'border-[#DC2626] focus-within:border-[#DC2626] focus-within:ring-2 focus-within:ring-[#DC2626]/20'
                    : 'border-[#E2E8F0] focus-within:border-pos-primary focus-within:ring-2 focus-within:ring-pos-primary/20',
                disabled ? 'bg-slate-50 opacity-70' : '',
            ]"
        >
            <div v-if="$slots.leading" class="flex shrink-0 items-center pl-2.5 text-[#64748B]">
                <slot name="leading" />
            </div>

            <span
                v-else-if="prefix"
                class="shrink-0 pl-3 text-[13px] font-medium text-[#64748B] select-none"
            >
                {{ prefix }}
            </span>

            <input
                v-bind="$attrs"
                :id="inputId"
                :type="type"
                :value="modelValue"
                :placeholder="placeholder"
                :required="required"
                :disabled="disabled"
                :readonly="readonly"
                :autocomplete="autocomplete"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="descriptionId"
                :class="[
                    'h-full w-full min-w-0 bg-transparent px-3 text-[13px] text-[#0F172A] placeholder:text-[#64748B] focus:outline-none disabled:cursor-not-allowed',
                    $slots.leading || prefix ? 'pl-2' : '',
                    $slots.trailing || suffix ? 'pr-2' : '',
                    isNumeric ? 'tabular-nums' : '',
                ]"
                @input="onInput"
            >

            <span
                v-if="suffix"
                class="shrink-0 pr-3 text-[13px] text-[#64748B] select-none"
            >
                {{ suffix }}
            </span>

            <div v-if="$slots.trailing" class="flex shrink-0 items-center pr-2 text-[#64748B]">
                <slot name="trailing" />
            </div>
        </div>

        <p
            v-if="error"
            :id="descriptionId"
            role="alert"
            class="flex items-start gap-1.5 text-[12px] text-[#DC2626]"
        >
            <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0" :stroke-width="1.5" aria-hidden="true" />
            <span>{{ error }}</span>
        </p>

        <p
            v-else-if="hint"
            :id="descriptionId"
            class="text-[12px] text-[#64748B]"
        >
            {{ hint }}
        </p>
    </div>
</template>
