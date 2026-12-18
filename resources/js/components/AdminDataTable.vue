<script setup lang="ts" generic="T extends Record<string, unknown>">
import { ArrowDown, ArrowUp, ArrowUpDown, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from '@/lib/i18n';

export type DataTableColumn = {
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'center' | 'right';
    class?: string;
};

const props = withDefaults(
    defineProps<{
        columns: DataTableColumn[];
        rows: T[];
        rowKey?: string;
        searchable?: boolean;
        searchPlaceholder?: string;
        emptyMessage?: string;
        loading?: boolean;
    }>(),
    {
        rowKey: 'id',
        searchable: true,
        searchPlaceholder: undefined,
        emptyMessage: undefined,
        loading: false,
    },
);

const { t } = useI18n();
const searchQuery = ref('');
const sortKey = ref<string | null>(null);
const sortDirection = ref<'asc' | 'desc'>('asc');

const toggleSort = (column: DataTableColumn): void => {
    if (!column.sortable) {
        return;
    }

    if (sortKey.value === column.key) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
        return;
    }

    sortKey.value = column.key;
    sortDirection.value = 'asc';
};

const processedRows = computed<T[]>(() => {
    let result = [...props.rows];

    if (props.searchable && searchQuery.value.trim() !== '') {
        const needle = searchQuery.value.trim().toLowerCase();
        result = result.filter((row) =>
            props.columns.some((col) => {
                const val = row[col.key];
                return (
                    val !== null &&
                    val !== undefined &&
                    String(val).toLowerCase().includes(needle)
                );
            }),
        );
    }

    if (sortKey.value) {
        const key = sortKey.value;
        const dir = sortDirection.value === 'asc' ? 1 : -1;
        result.sort((a, b) => {
            const va = a[key];
            const vb = b[key];

            if (va === vb) {
                return 0;
            }
            if (va === null || va === undefined) {
                return 1;
            }
            if (vb === null || vb === undefined) {
                return -1;
            }

            if (typeof va === 'number' && typeof vb === 'number') {
                return (va - vb) * dir;
            }

            return String(va).localeCompare(String(vb)) * dir;
        });
    }

    return result;
});

const alignClass = (align?: 'left' | 'center' | 'right'): string => {
    if (align === 'right') {
        return 'text-right';
    }
    if (align === 'center') {
        return 'text-center';
    }
    return 'text-left';
};
</script>

<template>
    <div
        class="overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm"
    >
        <div
            v-if="searchable || $slots.toolbar"
            class="flex flex-col justify-between gap-3 border-b border-border bg-muted/20 p-4 sm:flex-row sm:items-center"
        >
            <div v-if="searchable" class="relative max-w-sm flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    v-model="searchQuery"
                    type="search"
                    class="h-9 w-full rounded-lg border border-input bg-background pr-3 pl-9 text-sm text-foreground placeholder:text-muted-foreground focus:ring-2 focus:ring-primary/30 focus:outline-none"
                    :placeholder="
                        searchPlaceholder ?? t('admin.table.search_placeholder')
                    "
                />
            </div>
            <div v-if="$slots.toolbar" class="flex flex-wrap items-center gap-2">
                <slot name="toolbar" />
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-sm">
                <thead class="border-b border-border bg-muted/40 text-xs">
                    <tr>
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            scope="col"
                            class="px-4 py-3 font-bold tracking-wide text-muted-foreground uppercase"
                            :class="[alignClass(col.align), col.class]"
                        >
                            <button
                                v-if="col.sortable"
                                type="button"
                                class="inline-flex items-center gap-1.5 hover:text-foreground"
                                @click="toggleSort(col)"
                            >
                                <span>{{ col.label }}</span>
                                <ArrowUp
                                    v-if="
                                        sortKey === col.key &&
                                        sortDirection === 'asc'
                                    "
                                    class="size-3.5 text-primary"
                                />
                                <ArrowDown
                                    v-else-if="
                                        sortKey === col.key &&
                                        sortDirection === 'desc'
                                    "
                                    class="size-3.5 text-primary"
                                />
                                <ArrowUpDown
                                    v-else
                                    class="size-3.5 opacity-50"
                                />
                            </button>
                            <span v-else>{{ col.label }}</span>
                        </th>
                        <th
                            v-if="$slots.actions"
                            scope="col"
                            class="px-4 py-3 text-right font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            {{ t('admin.table.actions') }}
                        </th>
                    </tr>
                </thead>

                <tbody v-if="loading" class="divide-y divide-border">
                    <tr v-for="n in 4" :key="n">
                        <td
                            :colspan="columns.length + ($slots.actions ? 1 : 0)"
                            class="px-4 py-4"
                        >
                            <div
                                class="h-4 w-full animate-pulse rounded bg-muted"
                            />
                        </td>
                    </tr>
                </tbody>

                <tbody
                    v-else-if="processedRows.length"
                    class="divide-y divide-border"
                >
                    <tr
                        v-for="(row, index) in processedRows"
                        :key="String(row[rowKey] ?? index)"
                        class="transition-colors hover:bg-muted/30"
                    >
                        <td
                            v-for="col in columns"
                            :key="col.key"
                            class="px-4 py-3.5 align-middle"
                            :class="[alignClass(col.align), col.class]"
                        >
                            <slot
                                :name="`cell-${col.key}`"
                                :row="row"
                                :value="row[col.key]"
                            >
                                {{ row[col.key] ?? '—' }}
                            </slot>
                        </td>
                        <td
                            v-if="$slots.actions"
                            class="px-4 py-3.5 text-right align-middle whitespace-nowrap"
                        >
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <slot name="actions" :row="row" />
                            </div>
                        </td>
                    </tr>
                </tbody>

                <tbody v-else>
                    <tr>
                        <td
                            :colspan="columns.length + ($slots.actions ? 1 : 0)"
                            class="px-6 py-12 text-center text-muted-foreground"
                        >
                            <slot name="empty">
                                <p class="text-sm font-medium">
                                    {{
                                        emptyMessage ?? t('admin.table.empty')
                                    }}
                                </p>
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
