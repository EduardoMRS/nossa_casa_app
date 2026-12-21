<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ExternalLink,
    Package,
    PackageCheck,
    Pencil,
    Plus,
    ShoppingBag,
    Tag,
    Trash2,
    Truck,
    XCircle,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import AdminDataTable from '@/components/AdminDataTable.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type ProductItem = {
    id: string;
    name: string;
    slug: string;
    description: string | null;
    price: number;
    promotional_price: number | null;
    promotion_active: boolean;
    effective_price: number;
    stock_quantity: number;
    reserved_quantity: number;
    available_stock: number;
    max_per_document: number | null;
    variants: string[];
    images: string[];
    is_active: boolean;
};

type OrderItem = {
    id: string;
    order_number: string;
    customer_name: string;
    customer_email: string;
    customer_document: string | null;
    status: string;
    subtotal_amount: number;
    discount_amount: number;
    total_amount: number;
    is_full_exemption: boolean;
    discount_summary: {
        coupon_code?: string;
        nominal_discount?: number;
        effective_percentage?: number;
        is_full_exemption?: boolean;
    } | null;
    payment_provider: string | null;
    payment_method: string | null;
    tracking_code?: string | null;
    tracking_url?: string | null;
    shipped_at?: string | null;
    created_at: string | null;
    items: Array<{
        product_name: string;
        variant_label: string | null;
        quantity: number;
        unit_price: number;
        total_price: number;
    }>;
};

type SalesSummary = {
    total_orders: number;
    paid_orders: number;
    reserved_orders: number;
    shipped_orders: number;
    net_revenue: number;
};

const props = defineProps<{
    products: ProductItem[];
    orders: OrderItem[];
    salesSummary?: SalesSummary;
}>();

const { t } = useI18n();
const { confirm } = useConfirmDialog();
const activeTab = ref<'products' | 'orders'>('products');
const modalOpen = ref(false);
const trackingModalOpen = ref(false);
const trackingOrder = ref<OrderItem | null>(null);
const trackingForm = useForm({
    status: 'shipped' as 'paid' | 'preparing' | 'shipped' | 'fulfilled' | 'cancelled',
    tracking_code: '',
    tracking_url: '',
});
const editingId = ref<string | null>(null);
const variantsInput = ref('');

const form = useForm({
    name: '',
    description: '',
    price: 0,
    promotional_price: null as number | null,
    promotion_active: false,
    stock_quantity: 0,
    max_per_document: null as number | null,
    variants: [] as string[],
    is_active: true,
});

const productColumns = computed(() => [
    { key: 'name', label: t('store.admin.name') },
    { key: 'price', label: t('store.admin.price') },
    { key: 'stock', label: t('store.admin.available_stock') },
    { key: 'status', label: t('store.admin.status') },
]);

const orderColumns = computed(() => [
    { key: 'order_number', label: t('store.admin.order_number') },
    { key: 'customer', label: t('store.admin.customer') },
    { key: 'amounts', label: t('store.admin.amounts') },
    { key: 'status', label: t('store.admin.status') },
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
    variantsInput.value = '';
    modalOpen.value = true;
};

const openEdit = (item: ProductItem): void => {
    editingId.value = item.id;
    form.name = item.name;
    form.description = item.description ?? '';
    form.price = item.price;
    form.promotional_price = item.promotional_price;
    form.promotion_active = item.promotion_active;
    form.stock_quantity = item.stock_quantity;
    form.max_per_document = item.max_per_document;
    form.is_active = item.is_active;
    variantsInput.value = (item.variants ?? []).join(', ');
    modalOpen.value = true;
};

const submitProduct = (): void => {
    form.variants = variantsInput.value
        .split(',')
        .map((v) => v.trim())
        .filter(Boolean);

    if (editingId.value) {
        form.put(`/dashboard/store/products/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
    } else {
        form.post('/dashboard/store/products', {
            preserveScroll: true,
            onSuccess: () => {
                modalOpen.value = false;
            },
        });
    }
};

const removeProduct = async (item: ProductItem): Promise<void> => {
    const ok = await confirm({
        title: t('store.admin.delete_confirm'),
        message: item.name,
        intent: 'danger',
    });
    if (!ok) {
        return;
    }
    router.delete(`/dashboard/store/products/${item.id}`, {
        preserveScroll: true,
    });
};

const setOrderStatus = (
    order: OrderItem,
    status: 'paid' | 'preparing' | 'shipped' | 'fulfilled' | 'cancelled',
): void => {
    router.put(
        `/dashboard/store/orders/${order.id}/status`,
        { status },
        { preserveScroll: true },
    );
};

const openTrackingModal = (order: OrderItem): void => {
    trackingOrder.value = order;
    trackingForm.status = 'shipped';
    trackingForm.tracking_code = order.tracking_code ?? '';
    trackingForm.tracking_url = order.tracking_url ?? '';
    trackingModalOpen.value = true;
};

const submitTracking = (): void => {
    if (!trackingOrder.value) {
        return;
    }
    trackingForm.put(`/dashboard/store/orders/${trackingOrder.value.id}/status`, {
        preserveScroll: true,
        onSuccess: () => {
            trackingModalOpen.value = false;
        },
    });
};
</script>

<template>
    <div class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <Head :title="t('store.admin.title')" />

        <AdminPageHeader
            :kicker="t('store.admin.kicker')"
            :title="t('store.admin.title')"
            :description="t('store.admin.description')"
        >
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90"
                    @click="openCreate"
                >
                    <Plus class="size-4" />
                    {{ t('store.admin.new_product') }}
                </button>
            </template>
        </AdminPageHeader>

        <div class="flex flex-wrap gap-2">
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition"
                :class="
                    activeTab === 'products'
                        ? 'bg-primary text-primary-foreground'
                        : 'border border-border bg-card text-foreground hover:bg-muted'
                "
                @click="activeTab = 'products'"
            >
                <Package class="size-4" />
                {{ t('store.admin.tab_products') }} ({{ props.products.length }})
            </button>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition"
                :class="
                    activeTab === 'orders'
                        ? 'bg-primary text-primary-foreground'
                        : 'border border-border bg-card text-foreground hover:bg-muted'
                "
                @click="activeTab = 'orders'"
            >
                <ShoppingBag class="size-4" />
                {{ t('store.admin.tab_orders') }} ({{ props.orders.length }})
            </button>
        </div>

        <AdminDataTable
            v-if="activeTab === 'products'"
            :columns="productColumns"
            :rows="props.products"
            :empty-text="t('store.admin.no_products')"
        >
            <template #cell-name="{ row }">
                <div>
                    <p class="font-bold">{{ (row as ProductItem).name }}</p>
                    <p
                        v-if="(row as ProductItem).max_per_document"
                        class="text-xs text-muted-foreground"
                    >
                        {{
                            t('store.max_per_doc', {
                                limit: (row as ProductItem).max_per_document ?? 0,
                            })
                        }}
                    </p>
                </div>
            </template>
            <template #cell-price="{ row }">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span class="font-bold">{{
                        formatMoney((row as ProductItem).effective_price)
                    }}</span>
                    <span
                        v-if="
                            (row as ProductItem).promotion_active &&
                            (row as ProductItem).promotional_price !== null
                        "
                        class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800"
                    >
                        <Tag class="size-3" />
                        {{ t('store.promo_badge') }}
                    </span>
                </div>
            </template>
            <template #cell-stock="{ row }">
                <span class="text-sm font-semibold">
                    {{ (row as ProductItem).available_stock }} /
                    {{ (row as ProductItem).stock_quantity }}
                </span>
                <span
                    v-if="(row as ProductItem).reserved_quantity > 0"
                    class="ml-1 text-xs text-amber-600"
                >
                    ({{ t('store.admin.reserved_stock') }}:
                    {{ (row as ProductItem).reserved_quantity }})
                </span>
            </template>
            <template #cell-status="{ row }">
                <span
                    class="rounded-full px-2.5 py-0.5 text-xs font-bold"
                    :class="
                        (row as ProductItem).is_active
                            ? 'bg-emerald-100 text-emerald-700'
                            : 'bg-slate-200 text-slate-600'
                    "
                >
                    {{ (row as ProductItem).is_active ? 'ON' : 'OFF' }}
                </span>
            </template>
            <template #actions="{ row }">
                <div class="flex items-center justify-end gap-1.5">
                    <button
                        type="button"
                        class="rounded-lg border border-border p-2 hover:bg-muted"
                        :title="t('store.admin.edit_product')"
                        @click="openEdit(row as ProductItem)"
                    >
                        <Pencil class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-rose-200 p-2 text-rose-600 hover:bg-rose-50"
                        :title="t('store.admin.delete_confirm')"
                        @click="removeProduct(row as ProductItem)"
                    >
                        <Trash2 class="size-4" />
                    </button>
                </div>
            </template>
        </AdminDataTable>

        <div v-else class="space-y-4">
            <section
                v-if="props.salesSummary"
                data-test="store-sales-summary"
                class="grid grid-cols-2 gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:grid-cols-4"
            >
                <div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('store.admin.sales_total_orders') }}
                    </p>
                    <p class="text-xl font-black">
                        {{ props.salesSummary.total_orders }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('store.admin.sales_paid') }}
                    </p>
                    <p class="text-xl font-black text-emerald-600">
                        {{ props.salesSummary.paid_orders }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('store.admin.sales_reserved') }}
                    </p>
                    <p class="text-xl font-black text-amber-600">
                        {{ props.salesSummary.reserved_orders }}
                    </p>
                </div>
                <div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('store.admin.sales_revenue') }}
                    </p>
                    <p class="text-xl font-black">
                        {{ formatMoney(props.salesSummary.net_revenue) }}
                    </p>
                </div>
            </section>

            <AdminDataTable
                :columns="orderColumns"
                :rows="props.orders"
                :empty-text="t('store.admin.no_orders')"
            >
                <template #cell-order_number="{ row }">
                    <p class="font-mono text-xs font-bold">
                        {{ (row as OrderItem).order_number }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{
                            (row as OrderItem).items
                                .map((i) => `${i.quantity}x ${i.product_name}`)
                                .join(', ')
                        }}
                    </p>
                    <div
                        v-if="(row as OrderItem).tracking_code"
                        class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-indigo-600"
                    >
                        <span>{{ (row as OrderItem).tracking_code }}</span>
                        <a
                            v-if="(row as OrderItem).tracking_url"
                            :href="(row as OrderItem).tracking_url ?? undefined"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-0.5 underline"
                        >
                            <ExternalLink class="size-3" />
                        </a>
                    </div>
                </template>
                <template #cell-customer="{ row }">
                    <p class="font-semibold">
                        {{ (row as OrderItem).customer_name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ (row as OrderItem).customer_email }}
                    </p>
                </template>
                <template #cell-amounts="{ row }">
                    <div class="space-y-0.5 text-xs">
                        <p class="font-bold">
                            {{ formatMoney((row as OrderItem).total_amount) }}
                        </p>
                        <p
                            v-if="(row as OrderItem).is_full_exemption"
                            class="font-bold text-emerald-600"
                        >
                            {{ t('store.full_exemption_badge') }}
                        </p>
                        <p
                            v-else-if="(row as OrderItem).discount_amount > 0"
                            class="text-muted-foreground"
                        >
                            -{{ formatMoney((row as OrderItem).discount_amount) }}
                            ({{
                                (row as OrderItem).discount_summary
                                    ?.effective_percentage ?? 0
                            }}%)
                        </p>
                    </div>
                </template>
                <template #cell-status="{ row }">
                    <span
                        class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-bold uppercase dark:bg-slate-800"
                    >
                        {{ (row as OrderItem).status }}
                    </span>
                </template>
                <template #actions="{ row }">
                    <div class="flex flex-wrap items-center justify-end gap-1">
                        <button
                            v-if="
                                ['reserved', 'pending_payment'].includes(
                                    (row as OrderItem).status,
                                )
                            "
                            type="button"
                            class="rounded-lg bg-emerald-600 p-1.5 text-white hover:opacity-90"
                            :title="t('store.admin.mark_paid')"
                            @click="setOrderStatus(row as OrderItem, 'paid')"
                        >
                            <CheckCircle2 class="size-4" />
                        </button>
                        <button
                            v-if="
                                ['paid', 'reserved'].includes(
                                    (row as OrderItem).status,
                                )
                            "
                            type="button"
                            class="rounded-lg bg-amber-600 p-1.5 text-white hover:opacity-90"
                            :title="t('store.admin.mark_preparing')"
                            @click="setOrderStatus(row as OrderItem, 'preparing')"
                        >
                            <Package class="size-4" />
                        </button>
                        <button
                            v-if="
                                ['paid', 'preparing', 'shipped'].includes(
                                    (row as OrderItem).status,
                                )
                            "
                            type="button"
                            class="rounded-lg bg-indigo-600 p-1.5 text-white hover:opacity-90"
                            :title="t('store.admin.ship_order')"
                            @click="openTrackingModal(row as OrderItem)"
                        >
                            <Truck class="size-4" />
                        </button>
                        <button
                            v-if="
                                ['paid', 'preparing', 'shipped'].includes(
                                    (row as OrderItem).status,
                                )
                            "
                            type="button"
                            class="rounded-lg bg-teal-600 p-1.5 text-white hover:opacity-90"
                            :title="t('store.admin.mark_fulfilled')"
                            @click="setOrderStatus(row as OrderItem, 'fulfilled')"
                        >
                            <PackageCheck class="size-4" />
                        </button>
                        <button
                            v-if="
                                !['cancelled', 'expired'].includes(
                                    (row as OrderItem).status,
                                )
                            "
                            type="button"
                            class="rounded-lg bg-rose-600 p-1.5 text-white hover:opacity-90"
                            :title="t('store.admin.cancel_order')"
                            @click="setOrderStatus(row as OrderItem, 'cancelled')"
                        >
                            <XCircle class="size-4" />
                        </button>
                    </div>
                </template>
            </AdminDataTable>
        </div>

        <AppModal
            v-model:open="trackingModalOpen"
            :title="t('store.admin.tracking_modal_title')"
            size="md"
        >
            <form class="space-y-4" @submit.prevent="submitTracking">
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.tracking_code') }}
                    <input
                        v-model="trackingForm.tracking_code"
                        class="h-10 rounded-lg border border-input bg-background px-3 font-mono text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.tracking_url') }}
                    <input
                        v-model="trackingForm.tracking_url"
                        type="url"
                        placeholder="https://..."
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="trackingForm.processing"
                        class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                    >
                        {{ t('store.admin.save_tracking') }}
                    </button>
                </div>
            </form>
        </AppModal>

        <AppModal
            v-model:open="modalOpen"
            :title="
                editingId
                    ? t('store.admin.edit_product')
                    : t('store.admin.new_product')
            "
            size="lg"
        >
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submitProduct">
                <label class="grid gap-1 text-xs font-bold sm:col-span-2">
                    {{ t('store.admin.name') }}
                    <input
                        v-model="form.name"
                        required
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold sm:col-span-2">
                    {{ t('store.admin.description_field') }}
                    <textarea
                        v-model="form.description"
                        rows="3"
                        class="rounded-lg border border-input bg-background px-3 py-2 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.price') }}
                    <input
                        v-model.number="form.price"
                        type="number"
                        step="0.01"
                        min="0"
                        required
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.promotional_price') }}
                    <input
                        v-model.number="form.promotional_price"
                        type="number"
                        step="0.01"
                        min="0"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2 text-xs font-bold sm:col-span-2">
                    <input
                        v-model="form.promotion_active"
                        type="checkbox"
                        class="size-4 rounded"
                    />
                    {{ t('store.admin.promotion_active') }}
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.stock_quantity') }}
                    <input
                        v-model.number="form.stock_quantity"
                        type="number"
                        min="0"
                        required
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.admin.max_per_document') }}
                    <input
                        v-model.number="form.max_per_document"
                        type="number"
                        min="1"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold sm:col-span-2">
                    {{ t('store.admin.variants') }}
                    <input
                        v-model="variantsInput"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="flex items-center gap-2 text-xs font-bold sm:col-span-2">
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="size-4 rounded"
                    />
                    {{ t('store.admin.is_active') }}
                </label>
                <div class="flex justify-end sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                    >
                        {{ t('store.admin.save_product') }}
                    </button>
                </div>
            </form>
        </AppModal>
    </div>
</template>
