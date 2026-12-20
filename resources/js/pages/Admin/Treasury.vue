<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CreditCard, Download, ShieldCheck, Trash2, Wallet } from '@lucide/vue';
import { ref } from 'vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type Settings = {
    pix_key_type: string | null;
    pix_key: string | null;
    bank_name: string | null;
    bank_account: string | null;
    account_holder: string | null;
    instructions: string | null;
    accepts_contributions: boolean;
};
type Report = {
    month: string;
    tithe_total: string;
    offering_total: string;
    total: string;
    count: number;
};
type GatewayRow = {
    id: string;
    provider: 'stripe' | 'paypal' | 'asaas' | 'pagseguro';
    label: string | null;
    is_active: boolean;
    is_sandbox: boolean;
    supported_methods: string[];
    has_credentials: boolean;
    webhook_url: string;
};

const props = defineProps<{
    churchId?: string;
    settings: Settings;
    gateways?: GatewayRow[];
    report: Report;
}>();

const { t } = useI18n();
const { confirm } = useConfirmDialog();

const form = useForm({
    pix_key_type: props.settings.pix_key_type ?? '',
    pix_key: props.settings.pix_key ?? '',
    bank_name: props.settings.bank_name ?? '',
    bank_account: props.settings.bank_account ?? '',
    account_holder: props.settings.account_holder ?? '',
    instructions: props.settings.instructions ?? '',
    accepts_contributions: props.settings.accepts_contributions,
});

const gatewayForm = useForm({
    provider: 'stripe' as 'stripe' | 'paypal' | 'asaas' | 'pagseguro',
    label: 'Stripe',
    is_active: true,
    is_sandbox: true,
    supported_methods: ['card', 'pix'] as string[],
    credentials: {
        secret_key: '',
        api_key: '',
        token: '',
        client_id: '',
        client_secret: '',
        webhook_secret: '',
    },
});

const exportMonth = ref(props.report.month);

const save = (): void => {
    form.put('/dashboard/treasury', { preserveScroll: true });
};

const saveGateway = (): void => {
    gatewayForm.post('/dashboard/treasury/gateways', {
        preserveScroll: true,
        onSuccess: () => {
            gatewayForm.credentials = {
                secret_key: '',
                api_key: '',
                token: '',
                client_id: '',
                client_secret: '',
                webhook_secret: '',
            };
        },
    });
};

const editGateway = (gw: GatewayRow): void => {
    gatewayForm.provider = gw.provider;
    gatewayForm.label = gw.label ?? gw.provider.toUpperCase();
    gatewayForm.is_active = gw.is_active;
    gatewayForm.is_sandbox = gw.is_sandbox;
    gatewayForm.supported_methods = [...(gw.supported_methods ?? ['pix', 'card'])];
};

const removeGateway = async (gw: GatewayRow): Promise<void> => {
    const ok = await confirm({
        title: t('store.gateways.remove_confirm'),
        message: gw.label ?? gw.provider,
        intent: 'danger',
    });
    if (!ok) {
        return;
    }
    router.delete(`/dashboard/treasury/gateways/${gw.id}`, {
        preserveScroll: true,
    });
};

const exportCsv = (): void => {
    window.location.href = `/dashboard/treasury/export?month=${encodeURIComponent(exportMonth.value)}`;
};
</script>

<template>
    <Head :title="t('admin.treasury.title')" />
    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.treasury.kicker')"
            :title="t('admin.treasury.title')"
            :description="t('admin.treasury.description')"
        />

        <section
            class="grid grid-cols-2 gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:grid-cols-4 sm:gap-4 sm:p-5"
        >
            <div>
                <p class="text-xs text-muted-foreground">
                    {{ t('admin.treasury.tithes') }}
                </p>
                <p class="text-xl font-black">{{ report.tithe_total }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    {{ t('admin.treasury.offerings') }}
                </p>
                <p class="text-xl font-black">{{ report.offering_total }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    {{ t('admin.treasury.total') }}
                </p>
                <p class="text-xl font-black">{{ report.total }}</p>
            </div>
            <div>
                <p class="text-xs text-muted-foreground">
                    {{ t('admin.treasury.count') }}
                </p>
                <p class="text-xl font-black">{{ report.count }}</p>
            </div>
        </section>

        <section
            class="flex flex-wrap items-end gap-3 rounded-2xl border border-border bg-card p-5 shadow-sm"
        >
            <label class="text-xs font-bold text-foreground"
                >{{ t('admin.treasury.month') }}
                <input
                    v-model="exportMonth"
                    type="month"
                    class="mt-1 block rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
            /></label>
            <button
                class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground transition-opacity hover:opacity-90"
                @click="exportCsv"
            >
                <Download class="size-4" />{{ t('admin.treasury.export') }}
            </button>
        </section>

        <section class="rounded-2xl border border-border bg-card p-5 shadow-sm">
            <div class="mb-4 flex items-center gap-2 font-black">
                <Wallet class="size-5 text-indigo-600" />{{
                    t('admin.treasury.title')
                }}
            </div>
            <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.treasury.pix_key_type') }}
                    <input
                        v-model="form.pix_key_type"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.treasury.pix_key') }}
                    <input
                        v-model="form.pix_key"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.treasury.bank_name') }}
                    <input
                        v-model="form.bank_name"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.treasury.bank_account') }}
                    <input
                        v-model="form.bank_account"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <label class="block text-xs font-bold text-foreground"
                    >{{ t('admin.treasury.account_holder') }}
                    <input
                        v-model="form.account_holder"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                /></label>
                <label
                    class="flex items-center gap-2 text-xs font-bold text-foreground sm:col-span-2 cursor-pointer"
                >
                    <input
                        v-model="form.accepts_contributions"
                        type="checkbox"
                        class="h-4 w-4 rounded border-input text-primary focus:ring-primary"
                    />
                    {{ t('admin.treasury.accepts') }}
                </label>
                <label class="block text-xs font-bold text-foreground sm:col-span-2"
                    >{{ t('admin.treasury.instructions') }}
                    <textarea
                        v-model="form.instructions"
                        rows="3"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors placeholder:text-muted-foreground focus-visible:outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]"
                    ></textarea>
                </label>
                <div class="sm:col-span-2">
                    <button
                        :disabled="form.processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground disabled:opacity-50"
                    >
                        {{ t('admin.treasury.save') }}
                    </button>
                </div>
            </form>
        </section>

        <section
            class="space-y-4 rounded-2xl border border-border bg-card p-5 shadow-sm"
            data-test="payment-gateways-section"
        >
            <div>
                <h2 class="flex items-center gap-2 text-base font-black">
                    <CreditCard class="size-5 text-indigo-600" />
                    {{ t('store.gateways.title') }}
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    {{ t('store.gateways.description') }}
                </p>
            </div>

            <div
                v-if="props.gateways?.length"
                class="grid gap-3 sm:grid-cols-2"
            >
                <div
                    v-for="gw in props.gateways"
                    :key="gw.id"
                    class="flex flex-col justify-between gap-2 rounded-xl border border-border p-3.5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="font-bold">
                                {{ gw.label || gw.provider.toUpperCase() }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ gw.provider }} ·
                                {{ gw.is_sandbox ? 'Sandbox' : 'Live' }}
                            </p>
                        </div>
                        <span
                            class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                            :class="
                                gw.is_active
                                    ? 'bg-emerald-100 text-emerald-700'
                                    : 'bg-slate-200 text-slate-600'
                            "
                        >
                            {{ gw.is_active ? 'ON' : 'OFF' }}
                        </span>
                    </div>
                    <p
                        v-if="gw.has_credentials"
                        class="flex items-center gap-1 text-xs text-emerald-600"
                    >
                        <ShieldCheck class="size-3.5" />
                        {{ t('store.gateways.credentials_saved') }}
                    </p>
                    <p class="break-all font-mono text-[11px] text-muted-foreground">
                        {{ t('store.gateways.webhook_url') }}:
                        {{ gw.webhook_url }}
                    </p>
                    <div class="flex items-center gap-2 pt-1">
                        <button
                            type="button"
                            class="rounded-lg border border-border px-2.5 py-1 text-xs font-bold hover:bg-muted"
                            @click="editGateway(gw)"
                        >
                            {{ t('store.gateways.save') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-2.5 py-1 text-xs font-bold text-rose-600 hover:bg-rose-50"
                            @click="removeGateway(gw)"
                        >
                            <Trash2 class="size-3.5" />
                            {{ t('store.gateways.remove') }}
                        </button>
                    </div>
                </div>
            </div>

            <form
                class="grid gap-3 border-t border-border pt-4 sm:grid-cols-2"
                @submit.prevent="saveGateway"
            >
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.gateways.provider') }}
                    <select
                        v-model="gatewayForm.provider"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    >
                        <option value="stripe">Stripe</option>
                        <option value="paypal">PayPal</option>
                        <option value="asaas">Asaas</option>
                        <option value="pagseguro">PagSeguro</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.gateways.label') }}
                    <input
                        v-model="gatewayForm.label"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label
                    v-if="gatewayForm.provider === 'paypal'"
                    class="grid gap-1 text-xs font-bold"
                >
                    {{ t('store.gateways.client_id') }}
                    <input
                        v-model="gatewayForm.credentials.client_id"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.gateways.secret_key') }}
                    <input
                        v-if="gatewayForm.provider === 'stripe'"
                        v-model="gatewayForm.credentials.secret_key"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                    <input
                        v-else-if="gatewayForm.provider === 'paypal'"
                        v-model="gatewayForm.credentials.client_secret"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                    <input
                        v-else-if="gatewayForm.provider === 'asaas'"
                        v-model="gatewayForm.credentials.api_key"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                    <input
                        v-else
                        v-model="gatewayForm.credentials.token"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <label class="grid gap-1 text-xs font-bold">
                    {{ t('store.gateways.webhook_secret') }}
                    <input
                        v-model="gatewayForm.credentials.webhook_secret"
                        type="password"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm"
                    />
                </label>
                <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                    <label class="flex items-center gap-2 text-xs font-bold">
                        <input
                            v-model="gatewayForm.is_active"
                            type="checkbox"
                            class="size-4 rounded"
                        />
                        {{ t('store.gateways.is_active') }}
                    </label>
                    <label class="flex items-center gap-2 text-xs font-bold">
                        <input
                            v-model="gatewayForm.is_sandbox"
                            type="checkbox"
                            class="size-4 rounded"
                        />
                        {{ t('store.gateways.is_sandbox') }}
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <button
                        type="submit"
                        :disabled="gatewayForm.processing"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground disabled:opacity-50"
                    >
                        {{ t('store.gateways.save') }}
                    </button>
                </div>
            </form>
        </section>
    </main>
</template>
