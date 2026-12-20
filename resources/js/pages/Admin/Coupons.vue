<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, TicketPercent, Trash2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type CouponRow = {
    id: string;
    code: string;
    description: string | null;
    scope: 'both' | 'store' | 'events';
    discount_type: 'percentage' | 'fixed' | 'free';
    discount_value: number;
    max_uses: number | null;
    max_uses_per_user: number | null;
    used_count: number;
    starts_at: string | null;
    expires_at: string | null;
    is_active: boolean;
    total_discount_granted: number;
    full_exemptions_count: number;
};

const props = defineProps<{
    coupons: CouponRow[];
}>();

const { t } = useI18n();
const { confirm } = useConfirmDialog();
const modalOpen = ref(false);
const editingId = ref<string | null>(null);

const form = useForm({
    code: '',
    description: '',
    scope: 'both' as 'both' | 'store' | 'events',
    discount_type: 'percentage' as 'percentage' | 'fixed' | 'free',
    discount_value: 10,
    max_uses: null as number | null,
    max_uses_per_user: null as number | null,
    starts_at: '',
    expires_at: '',
    is_active: true,
});

const columns = computed(() => [
    { key: 'code', label: t('store.coupons.code') },
    { key: 'scope', label: t('store.coupons.scope') },
    { key: 'discount', label: t('store.coupons.discount_type') },
    { key: 'uses', label: t('store.coupons.uses') },
    { key: 'accounting', label: t('store.coupons.accounting') },
]);

const formatMoney = (value: number): string =>
    new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    }).format(value);

const openCreate = (): void => {
    editingId.value = null;
    form.reset();
    form.is_active = true;
    modalOpen.value = true;
};

const openEdit = (coupon: CouponRow): void => {
    editingId.value = coupon.id;
    form.code = coupon.code;
    form.description = coupon.description ?? '';
    form.scope = coupon.scope;
    form.discount_type = coupon.discount_type;
    form.discount_value = coupon.discount_value;
    form.max_uses = coupon.max_uses;
    form.max_uses_per_user = coupon.max_uses_per_user;
    form.starts_at = coupon.starts_at ? coupon.starts_at.slice(0, 16) : '';
    form.expires_at = coupon.expires_at ? coupon.expires_at.slice(0, 16) : '';
    form.is_active = coupon.is_active;
    modalOpen.value = true;
};

const submit = (): void => {
    if (editingId.value) {
        form.put(`/dashboard/coupons/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
    } else {
        form.post('/dashboard/coupons', {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
    }
};

const removeCoupon = async (coupon: CouponRow): Promise<void> => {
    const ok = await confirm({
        title: t('store.coupons.delete_confirm'),
        message: coupon.code,
        intent: 'danger',
    });
    if (!ok) {
        return;
    }
    router.delete(`/dashboard/coupons/${coupon.id}`, { preserveScroll: true });
};
</script>

<template>
    <div class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <Head :title="t('store.coupons.title')" />

        <AdminPageHeader
            :kicker="t('store.coupons.kicker')"
            :title="t('store.coupons.title')"
            :description="t('store.coupons.description')"
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    {{ t('store.coupons.new_coupon') }}
                </button>
            </template>
        </AdminPageHeader>

        <AdminDataTable
            :columns="columns"
            :rows="props.coupons"
            :empty-text="t('store.coupons.empty')"
        >
            <template #cell-code="{ row }">
                <div class="flex items-center gap-2">
                    <TicketPercent class="size-4 text-indigo-600" />
                    <div>
                        <p class="font-mono font-bold">
                            {{ (row as CouponRow).code }}
                        </p>
                        <p
                            v-if="(row as CouponRow).description"
                            class="text-xs text-muted-foreground"
                        >
                            {{ (row as CouponRow).description }}
                        </p>
                    </div>
                </div>
            </template>
            <template #cell-scope="{ row }">
                <span class="text-xs font-semibold">
                    {{ t(`store.coupons.scope_${(row as CouponRow).scope}`) }}
                </span>
            </template>
            <template #cell-discount="{ row }">
                <span
                    v-if="(row as CouponRow).discount_type === 'free'"
                    class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-bold text-emerald-700"
                >
                    100% ({{ t('store.coupons.type_free') }})
                </span>
                <span
                    v-else-if="(row as CouponRow).discount_type === 'percentage'"
                    class="font-bold"
                >
                    {{ (row as CouponRow).discount_value }}%
                </span>
                <span v-else class="font-bold">
                    {{ formatMoney((row as CouponRow).discount_value) }}
                </span>
            </template>
            <template #cell-uses="{ row }">
                <span class="text-sm font-semibold">
                    {{ (row as CouponRow).used_count }}
                    <template v-if="(row as CouponRow).max_uses">
                        / {{ (row as CouponRow).max_uses }}
                    </template>
                </span>
            </template>
            <template #cell-accounting="{ row }">
                <div class="text-xs">
                    <p class="font-bold">
                        {{
                            formatMoney(
                                (row as CouponRow).total_discount_granted,
                            )
                        }}
                    </p>
                    <p
                        v-if="(row as CouponRow).full_exemptions_count > 0"
                        class="text-emerald-600"
                    >
                        {{
                            t('store.coupons.exemptions_count', {
                                count: (row as CouponRow).full_exemptions_count,
                            })
                        }}
                    </p>
                </div>
            </template>
            <template #actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <button
                        type="button"
                        class="rounded-lg border border-border p-2 hover:bg-muted"
                        :title="t('store.coupons.edit_coupon')"
                        @click="openEdit(row as CouponRow)"
                    >
                        <Pencil class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-rose-200 p-2 text-rose-600 hover:bg-rose-50"
                        :title="t('store.coupons.delete_confirm')"
                        @click="removeCoupon(row as CouponRow)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </template>
        </AdminDataTable>

        <AppModal
            v-model:open="modalOpen"
            :title="
                editingId
                    ? t('store.coupons.edit_coupon')
                    : t('store.coupons.new_coupon')
            "
            size="lg"
        >
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.code') }}
                    <input
                        v-model="form.code"
                        required
                        class="h-10 rounded-lg border border-input bg-background px-3 font-mono text-sm uppercase"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.scope') }}
                    <select
                        v-model="form.scope"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option value="both">
                            {{ t('store.coupons.scope_both') }}
                        </option>
                        <option value="store">
                            {{ t('store.coupons.scope_store') }}
                        </option>
                        <option value="events">
                            {{ t('store.coupons.scope_events') }}
                        </option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-bold sm:col-span-2">
                    {{ t('store.coupons.description_field') }}
                    <input
                        v-model="form.description"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.discount_type') }}
                    <select
                        v-model="form.discount_type"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option value="percentage">
                            {{ t('store.coupons.type_percentage') }}
                        </option>
                        <option value="fixed">
                            {{ t('store.coupons.type_fixed') }}
                        </option>
                        <option value="free">
                            {{ t('store.coupons.type_free') }}
                        </option>
                    </select>
                </label>
                <label
                    v-if="form.discount_type !== 'free'"
                    class="grid gap-1 text-xs font-bold"
                >
                    {{ t('store.coupons.discount_value') }}
                    <input
                        v-model.number="form.discount_value"
                        type="number"
                        step="0.01"
                        min="0"
                        :max="form.discount_type === 'percentage' ? 100 : 999999"
                        required
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.max_uses') }}
                    <input
                        v-model.number="form.max_uses"
                        type="number"
                        min="1"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.max_uses_per_user') }}
                    <input
                        v-model.number="form.max_uses_per_user"
                        type="number"
                        min="1"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.starts_at') }}
                    <input
                        v-model="form.starts_at"
                        type="datetime-local"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.coupons.expires_at') }}
                    <input
                        v-model="form.expires_at"
                        type="datetime-local"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2 text-xs font-bold sm:col-span-2">
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="size-4 rounded"
                    />
                    {{ t('store.coupons.is_active') }}
                </label>
                <div class="flex justify-end sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                    >
                        {{ t('store.coupons.save_coupon') }}
                    </button>
                </div>
            </form>
        </AppModal>
    </div>
</template>
