<script setup>
import { AlertCircle, Inbox } from 'lucide-vue-next';
import BaseButton from './BaseButton.vue';

const props = defineProps({
    columns: {
        type: Array,
        required: true,
    },
    rows: {
        type: Array,
        default: () => [],
    },
    rowKey: {
        type: String,
        default: 'id',
    },
    loading: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    emptyTitle: {
        type: String,
        default: 'Belum ada data',
    },
    emptyDescription: {
        type: String,
        default: 'Data yang sesuai akan ditampilkan di sini.',
    },
    clickable: {
        type: Boolean,
        default: false,
    },
    dense: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['row-click', 'retry']);

function getAlignmentClass(column) {
    if (column.align === 'right') {
        return 'text-right';
    }

    if (column.align === 'center') {
        return 'text-center';
    }

    return 'text-left';
}

function isNumericColumn(column) {
    return Boolean(column.numeric || column.align === 'right');
}

function getRowId(row, index) {
    return row?.[props.rowKey] ?? index;
}
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-[#E2E8F0] bg-white">
        <div
            v-if="$slots.toolbar"
            class="border-b border-[#E2E8F0] px-4 py-3"
        >
            <slot name="toolbar" />
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full border-collapse text-left">
                <thead class="border-b border-[#E2E8F0] bg-[#F8FAFC]">
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            :style="column.width ? { width: column.width } : undefined"
                            :class="[
                                dense ? 'px-3 py-2.5' : 'px-4 py-2.5',
                                'text-[12px] font-medium whitespace-nowrap text-[#64748B]',
                                getAlignmentClass(column),
                                isNumericColumn(column) ? 'tabular-nums' : '',
                            ]"
                        >
                            {{ column.label }}
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-slate-100 text-[13px] text-[#0F172A]">
                    <template v-if="loading">
                        <tr aria-live="polite">
                            <td :colspan="columns.length" class="px-4 py-2 text-[12px] text-[#64748B]">
                                Memuat data...
                            </td>
                        </tr>
                        <tr v-for="placeholder in 4" :key="`loading-${placeholder}`" aria-hidden="true">
                            <td
                                v-for="column in columns"
                                :key="`loading-${placeholder}-${column.key}`"
                                class="px-4 py-3"
                            >
                                <div class="h-3.5 w-3/4 rounded bg-slate-100" />
                            </td>
                        </tr>
                    </template>

                    <tr v-else-if="error">
                        <td :colspan="columns.length" class="px-4 py-8 text-center">
                            <div class="mx-auto flex max-w-sm flex-col items-center gap-2">
                                <AlertCircle class="h-5 w-5 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                                <p class="text-[13px] font-medium text-[#0F172A]">Gagal memuat data</p>
                                <p class="text-[12px] text-[#64748B]">{{ error }}</p>
                                <BaseButton
                                    variant="outline"
                                    size="sm"
                                    class="mt-1"
                                    @click="emit('retry')"
                                >
                                    Coba lagi
                                </BaseButton>
                            </div>
                        </td>
                    </tr>

                    <tr v-else-if="!rows.length">
                        <td :colspan="columns.length" class="px-4 py-10 text-center">
                            <slot name="empty">
                                <div class="mx-auto flex max-w-sm flex-col items-center gap-1.5">
                                    <Inbox class="h-5 w-5 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                                    <p class="text-[13px] font-medium text-[#0F172A]">{{ emptyTitle }}</p>
                                    <p class="text-[12px] text-[#64748B]">{{ emptyDescription }}</p>
                                </div>
                            </slot>
                        </td>
                    </tr>

                    <tr
                        v-for="(row, index) in rows"
                        v-else
                        :key="getRowId(row, index)"
                        :class="[
                            'transition-colors duration-100 hover:bg-[#F8FAFC]',
                            clickable ? 'cursor-pointer' : '',
                        ]"
                        @click="clickable ? emit('row-click', row) : undefined"
                    >
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            :class="[
                                dense ? 'px-3 py-2.5' : 'px-4 py-2.5',
                                'align-middle',
                                getAlignmentClass(column),
                                isNumericColumn(column) ? 'tabular-nums' : '',
                            ]"
                        >
                            <slot
                                :name="`cell-${column.key}`"
                                :row="row"
                                :value="row[column.key]"
                                :index="index"
                            >
                                {{ row[column.key] }}
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="$slots.footer"
            class="border-t border-[#E2E8F0] bg-[#F8FAFC] px-4 py-2.5 text-[12px] text-[#64748B]"
        >
            <slot name="footer" />
        </div>
    </div>
</template>
