<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    CheckCircle2,
    ExternalLink,
    Minus,
    Plus,
    ShoppingBag,
    ShoppingCart,
    Tag,
    TicketPercent,
} from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import AppModal from '@/components/AppModal.vue';
import PublicHeader from '@/components/PublicHeader.vue';
import { useI18n } from '@/lib/i18n';

type StoreProduct = {
    id: string;
    name: string;
    slug: string;
    description: string | null;
    price: number;
    promotional_price: number | null;
    promotion_active: boolean;
    effective_price: number;
    available_stock: number;
    max_per_document: number | null;
    variants: string[];
    images: string[];
};

type GatewayOption = {
    provider: string;
    label: string;
    supported_methods: string[];
};

type CartEntry = {
    product: StoreProduct;
    quantity: number;
    variant_label: string | null;
};

type CouponResult = {
    code: string;
    discount_amount: number;
    final_amount: number;
    effective_percentage: number;
    is_full_exemption: boolean;
};

type CheckoutOrderResponse = {
    order: {
        order_number: string;
        status: string;
        subtotal_amount: number;
        discount_amount: number;
        total_amount: number;
        is_full_exemption: boolean;
    };
    payment: {
        checkout_url: string | null;
        pix_qr_code: string | null;
        boleto_url: string | null;
    } | null;
};

const props = defineProps<{
    church: { id: string; name: string };
    products: StoreProduct[];
    gateways: GatewayOption[];
}>();

const { locale, t } = useI18n();
const hasOnlinePayment = computed(() => props.gateways.length > 0);

const cart = ref<CartEntry[]>([]);
const selectedVariants = ref<Record<string, string>>({});
const cartOpen = ref(false);
const customerName = ref('');
const customerEmail = ref('');
const customerPhone = ref('');
const customerDocument = ref('');
const couponInput = ref('');
const appliedCoupon = ref<CouponResult | null>(null);
const couponError = ref('');
const paymentProvider = ref(props.gateways[0]?.provider ?? '');
const paymentMethod = ref<'pix' | 'card' | 'boleto'>('pix');
const submitting = ref(false);
const checkoutError = ref('');
const completedOrder = ref<CheckoutOrderResponse | null>(null);

const formatMoney = (value: number): string =>
    new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    }).format(value);

const totalItems = computed(() =>
    cart.value.reduce((acc, item) => acc + item.quantity, 0),
);

const subtotal = computed(() =>
    Number(
        cart.value
            .reduce(
                (acc, item) => acc + item.product.effective_price * item.quantity,
                0,
            )
            .toFixed(2),
    ),
);

const discountAmount = computed(() => appliedCoupon.value?.discount_amount ?? 0);
const finalTotal = computed(() =>
    appliedCoupon.value ? appliedCoupon.value.final_amount : subtotal.value,
);

const addToCart = (product: StoreProduct): void => {
    const variant =
        product.variants.length > 0
            ? (selectedVariants.value[product.id] ?? product.variants[0])
            : null;
    const existing = cart.value.find(
        (item) =>
            item.product.id === product.id && item.variant_label === variant,
    );
    if (existing) {
        if (existing.quantity < product.available_stock) {
            existing.quantity += 1;
        }
    } else if (product.available_stock > 0) {
        cart.value.push({ product, quantity: 1, variant_label: variant });
    }
    appliedCoupon.value = null;
};

const updateQty = (entry: CartEntry, delta: number): void => {
    const next = entry.quantity + delta;
    if (next <= 0) {
        cart.value = cart.value.filter((item) => item !== entry);
    } else if (next <= entry.product.available_stock) {
        entry.quantity = next;
    }
    appliedCoupon.value = null;
};

const applyCoupon = async (): Promise<void> => {
    couponError.value = '';
    appliedCoupon.value = null;
    if (!couponInput.value.trim()) {
        return;
    }

    try {
        const { data } = await axios.post<CouponResult>('/api/coupons/validate', {
            code: couponInput.value.trim(),
            scope: 'store',
            amount: subtotal.value,
            customer_document: customerDocument.value || null,
        });
        appliedCoupon.value = data;
    } catch (err: unknown) {
        const msg =
            (err as { response?: { data?: { message?: string } } })?.response
                ?.data?.message ?? '';
        couponError.value = msg;
    }
};

const submitCheckout = async (): Promise<void> => {
    checkoutError.value = '';
    submitting.value = true;

    try {
        const { data } = await axios.post<CheckoutOrderResponse>(
            `/${locale.value}/store/checkout`,
            {
                customer_name: customerName.value,
                customer_email: customerEmail.value,
                customer_phone: customerPhone.value || null,
                customer_document: customerDocument.value || null,
                coupon_code: appliedCoupon.value?.code ?? null,
                payment_provider: paymentProvider.value || null,
                payment_method: paymentMethod.value,
                items: cart.value.map((entry) => ({
                    product_id: entry.product.id,
                    quantity: entry.quantity,
                    variant_label: entry.variant_label,
                })),
            },
        );
        completedOrder.value = data;
        cart.value = [];
        appliedCoupon.value = null;
        couponInput.value = '';
    } catch (err: unknown) {
        checkoutError.value =
            (err as { response?: { data?: { message?: string } } })?.response
                ?.data?.message ?? '';
    } finally {
        submitting.value = false;
    }
};
</script>

<template>
    <div
        class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <Head :title="t('store.title')" />
        <PublicHeader active="store" />

        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
            <header
                class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-6 dark:border-slate-800"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="grid size-12 place-items-center rounded-2xl bg-[var(--church-primary,#4f46e5)] text-white shadow-sm"
                    >
                        <ShoppingBag class="size-6" />
                    </span>
                    <div>
                        <h1 class="text-2xl font-black sm:text-3xl">
                            {{ t('store.title') }}
                        </h1>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            {{ t('store.subtitle') }}
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    data-test="store-cart-button"
                    class="inline-flex items-center gap-2 rounded-xl bg-[var(--church-primary,#4f46e5)] px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:brightness-110"
                    @click="
                        completedOrder = null;
                        cartOpen = true;
                    "
                >
                    <ShoppingCart class="size-4" />
                    {{ t('store.cart_button', { count: totalItems }) }}
                </button>
            </header>

            <p
                v-if="!hasOnlinePayment && props.products.length"
                data-test="store-reservation-only-banner"
                class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"
            >
                {{ t('store.reservation_only_notice') }}
            </p>

            <p
                v-if="!props.products.length"
                class="mt-10 rounded-2xl border border-dashed border-slate-300 bg-white p-12 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900"
            >
                {{ t('store.empty') }}
            </p>

            <section
                v-else
                class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3"
            >
                <article
                    v-for="product in props.products"
                    :key="product.id"
                    data-test="store-product-card"
                    class="flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-indigo-200 hover:shadow-md dark:border-slate-800 dark:bg-slate-900"
                >
                    <div class="flex items-start justify-between gap-2">
                        <h2 class="text-lg font-extrabold">
                            {{ product.name }}
                        </h2>
                        <span
                            v-if="
                                product.promotion_active &&
                                product.promotional_price !== null
                            "
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-[11px] font-bold text-amber-800"
                        >
                            <Tag class="size-3" />
                            {{ t('store.promo_badge') }}
                        </span>
                    </div>

                    <p
                        v-if="product.description"
                        class="mt-2 flex-1 text-sm text-slate-600 dark:text-slate-300"
                    >
                        {{ product.description }}
                    </p>

                    <div class="mt-4 flex items-baseline gap-2">
                        <span
                            class="text-2xl font-black text-[var(--church-primary,#4f46e5)]"
                        >
                            {{ formatMoney(product.effective_price) }}
                        </span>
                        <span
                            v-if="
                                product.promotion_active &&
                                product.promotional_price !== null
                            "
                            class="text-sm text-slate-400 line-through"
                        >
                            {{ formatMoney(product.price) }}
                        </span>
                    </div>

                    <div class="mt-2 flex flex-wrap gap-2 text-xs text-slate-500">
                        <span
                            :class="
                                product.available_stock > 0
                                    ? 'text-emerald-600 font-semibold'
                                    : 'text-rose-600 font-semibold'
                            "
                        >
                            {{
                                product.available_stock > 0
                                    ? t('store.in_stock', {
                                          count: product.available_stock,
                                      })
                                    : t('store.out_of_stock')
                            }}
                        </span>
                        <span v-if="product.max_per_document">
                            ·
                            {{
                                t('store.max_per_doc', {
                                    limit: product.max_per_document,
                                })
                            }}
                        </span>
                    </div>

                    <div
                        v-if="product.variants.length"
                        class="mt-3 flex flex-wrap gap-1.5"
                    >
                        <button
                            v-for="variant in product.variants"
                            :key="variant"
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-xs font-bold transition"
                            :class="
                                (selectedVariants[product.id] ??
                                    product.variants[0]) === variant
                                    ? 'border-[var(--church-primary,#4f46e5)] bg-indigo-50 text-indigo-700'
                                    : 'border-slate-200 text-slate-600'
                            "
                            @click="selectedVariants[product.id] = variant"
                        >
                            {{ variant }}
                        </button>
                    </div>

                    <button
                        type="button"
                        :disabled="product.available_stock <= 0"
                        class="mt-4 inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl bg-[var(--church-primary,#4f46e5)] text-sm font-bold text-white transition hover:brightness-110 disabled:opacity-40"
                        @click="addToCart(product)"
                    >
                        <Plus class="size-4" />
                        {{ t('store.add_to_cart') }}
                    </button>
                </article>
            </section>
        </main>

        <AppModal
            v-model:open="cartOpen"
            :title="t('store.cart_title')"
            size="lg"
        >
            <div v-if="completedOrder" class="space-y-4 text-center">
                <CheckCircle2 class="mx-auto size-12 text-emerald-600" />
                <h3 class="text-lg font-black">
                    {{ t('store.order_success_title') }}
                </h3>
                <p class="font-mono text-sm font-bold text-indigo-600">
                    {{
                        t('store.order_success_number', {
                            number: completedOrder.order.order_number,
                        })
                    }}
                </p>
                <p
                    v-if="completedOrder.order.is_full_exemption"
                    class="rounded-xl bg-emerald-50 p-3 text-sm font-bold text-emerald-700"
                >
                    {{ t('store.order_success_exemption') }}
                </p>
                <p v-else class="text-sm text-slate-600">
                    {{ t('store.order_success_reserved') }}
                </p>

                <a
                    v-if="completedOrder.payment?.checkout_url"
                    :href="completedOrder.payment.checkout_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white"
                >
                    <ExternalLink class="size-4" />
                    {{ t('store.open_payment_link') }}
                </a>

                <div
                    v-if="completedOrder.payment?.pix_qr_code"
                    class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-left"
                >
                    <p class="text-xs font-bold text-slate-500">
                        {{ t('store.pix_code_label') }}
                    </p>
                    <p class="mt-1 break-all font-mono text-xs">
                        {{ completedOrder.payment.pix_qr_code }}
                    </p>
                </div>
            </div>

            <p
                v-else-if="!cart.length"
                class="py-8 text-center text-sm text-slate-500"
            >
                {{ t('store.cart_empty') }}
            </p>

            <form
                v-else
                class="space-y-4"
                @submit.prevent="submitCheckout"
            >
                <div class="space-y-2">
                    <div
                        v-for="entry in cart"
                        :key="`${entry.product.id}-${entry.variant_label}`"
                        class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold">
                                {{ entry.product.name }}
                                <span
                                    v-if="entry.variant_label"
                                    class="text-xs font-normal text-slate-500"
                                >
                                    ({{ entry.variant_label }})
                                </span>
                            </p>
                            <p class="text-xs text-slate-500">
                                {{ formatMoney(entry.product.effective_price) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                class="rounded-lg border p-1"
                                @click="updateQty(entry, -1)"
                            >
                                <Minus class="size-3.5" />
                            </button>
                            <span class="w-6 text-center text-sm font-bold">
                                {{ entry.quantity }}
                            </span>
                            <button
                                type="button"
                                class="rounded-lg border p-1"
                                @click="updateQty(entry, 1)"
                            >
                                <Plus class="size-3.5" />
                            </button>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.customer_name') }}
                        <input
                            v-model="customerName"
                            required
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        />
                    </label>
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.customer_email') }}
                        <input
                            v-model="customerEmail"
                            type="email"
                            required
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        />
                    </label>
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.customer_phone') }}
                        <input
                            v-model="customerPhone"
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        />
                    </label>
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.customer_document') }}
                        <input
                            v-model="customerDocument"
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        />
                    </label>
                </div>

                <div class="flex flex-wrap items-end gap-2">
                    <label class="grid flex-1 gap-1 text-xs font-bold">
                        {{ t('store.coupon_code') }}
                        <input
                            v-model="couponInput"
                            class="h-10 rounded-lg border border-input bg-background px-3 font-mono text-sm uppercase"
                        />
                    </label>
                    <button
                        type="button"
                        class="inline-flex h-10 items-center gap-1.5 rounded-lg border border-indigo-300 bg-indigo-50 px-3.5 text-xs font-bold text-indigo-700"
                        @click="applyCoupon"
                    >
                        <TicketPercent class="size-4" />
                        {{ t('store.apply_coupon') }}
                    </button>
                </div>
                <p v-if="couponError" class="text-xs font-semibold text-rose-600">
                    {{ couponError }}
                </p>

                <div
                    v-if="finalTotal > 0 && hasOnlinePayment"
                    class="grid gap-3 sm:grid-cols-2"
                >
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.payment_gateway') }}
                        <select
                            v-model="paymentProvider"
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        >
                            <option
                                v-for="gw in props.gateways"
                                :key="gw.provider"
                                :value="gw.provider"
                            >
                                {{ gw.label }}
                            </option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-bold">
                        {{ t('store.payment_method') }}
                        <select
                            v-model="paymentMethod"
                            class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                        >
                            <option value="pix">
                                {{ t('store.method_pix') }}
                            </option>
                            <option value="card">
                                {{ t('store.method_card') }}
                            </option>
                            <option value="boleto">
                                {{ t('store.method_boleto') }}
                            </option>
                        </select>
                    </label>
                </div>
                <p
                    v-else-if="finalTotal > 0"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900"
                >
                    {{ t('store.reservation_only_notice') }}
                </p>

                <div
                    class="space-y-1.5 rounded-xl bg-slate-100 p-3.5 text-sm dark:bg-slate-800/60"
                >
                    <div class="flex justify-between">
                        <span>{{ t('store.subtotal') }}</span>
                        <span class="font-semibold">{{
                            formatMoney(subtotal)
                        }}</span>
                    </div>
                    <div
                        v-if="appliedCoupon"
                        class="flex justify-between text-emerald-700 dark:text-emerald-400"
                    >
                        <span>
                            {{
                                t('store.discount_line', {
                                    percent: appliedCoupon.effective_percentage,
                                })
                            }}
                        </span>
                        <span class="font-bold">
                            -{{ formatMoney(discountAmount) }}
                        </span>
                    </div>
                    <div
                        v-if="appliedCoupon?.is_full_exemption"
                        class="rounded-lg bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-800"
                    >
                        {{ t('store.full_exemption_badge') }}
                    </div>
                    <div
                        class="flex justify-between border-t border-slate-200 pt-2 text-base font-black dark:border-slate-700"
                    >
                        <span>{{ t('store.total') }}</span>
                        <span>{{ formatMoney(finalTotal) }}</span>
                    </div>
                </div>

                <p
                    v-if="checkoutError"
                    class="text-xs font-semibold text-rose-600"
                >
                    {{ checkoutError }}
                </p>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="inline-flex h-11 w-full items-center justify-center rounded-xl bg-[var(--church-primary,#4f46e5)] text-sm font-bold text-white transition hover:brightness-110 disabled:opacity-50"
                >
                    {{
                        submitting
                            ? t('store.checkout_processing')
                            : hasOnlinePayment
                              ? t('store.checkout_submit')
                              : t('store.reserve_submit')
                    }}
                </button>
            </form>
        </AppModal>
    </div>
</template>
