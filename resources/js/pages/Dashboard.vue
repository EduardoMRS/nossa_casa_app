<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Link } from '@inertiajs/vue3';
import { usePage } from '@inertiajs/vue3';
import { AlertTriangle, HardDrive, Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { useTerminology } from '@/composables/useTerminology';
import { useI18n } from '@/lib/i18n';
import { dashboard } from '@/routes';

type ModuleItem = {
    title_key: string;
    description_key: string;
    href: string;
};

type ActivityItem = { type: string; title: string; at: string | null };
type LikedItem = { type: string; title: string; likes: number };
type AccessRegion = {
    country_code: string | null;
    country: string | null;
    region: string | null;
    visits: number;
};
type Shortcut = { label_key: string; href: string };
type PrayerItem = { content: string; is_anonymous: boolean; at: string | null };
type TreasurySummary = {
    month: string;
    tithe_total: string;
    offering_total: string;
    total: string;
    can_manage: boolean;
};
type StorageQuotaSummary = {
    is_custom: boolean;
    used_bytes: number;
    used_formatted: string;
    limit_bytes: number;
    limit_formatted: string;
    usage_percentage: number;
    is_exceeded: boolean;
    should_show_warning: boolean;
};
type DashboardInsights = {
    recent_activity: ActivityItem[];
    most_liked: LikedItem[];
    access_map: AccessRegion[];
    recent_prayers: PrayerItem[];
    treasury: TreasurySummary | null;
    storage_quota?: StorageQuotaSummary | null;
    shortcuts: Shortcut[];
};

const props = defineProps<{
    role: string;
    context: 'church' | 'platform';
    kpis: Record<string, number>;
    modules: ModuleItem[];
    insights?: DashboardInsights | null;
}>();

const { t } = useI18n();
const { roleLabel: terminologyRoleLabel } = useTerminology();
const page = usePage<{
    branding?: {
        brand_name?: string;
        tagline?: string;
        banner_title?: string;
        banner_subtitle?: string;
        primary_color?: string;
        contact_email?: string;
    };
}>();

const branding = computed(() => page.props.branding ?? {});
const isPlatformDashboard = computed(() => props.context === 'platform');
const kpiItems = computed(() =>
    Object.entries(props.kpis).map(([key, value]) => ({
        key,
        value,
        label: t(`dashboard.kpis.${key}`),
    })),
);
const { resolvedAppearance, updateAppearance } = useAppearance();

const paletteStyle = computed(() => ({
    '--dashboard-primary': branding.value.primary_color ?? '#342f87',
}));

const roleLabel = computed(() => {
    return terminologyRoleLabel(props.role);
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'nav.dashboard',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head
        :title="
            isPlatformDashboard
                ? t('dashboard.platform.title')
                : t('dashboard.title')
        "
    />

    <!-- prettier-ignore -->
    <div
        class="flex h-full min-w-0 max-w-full flex-1 flex-col gap-4 overflow-x-clip bg-background p-3 text-foreground sm:gap-6 sm:p-4 md:p-8"
        :style="paletteStyle"
    >
        <section
            class="relative overflow-hidden rounded-2xl border border-slate-900/20 p-4 pr-14 text-white shadow-sm sm:p-6 sm:pr-16 md:p-8"
            :style="{ backgroundColor: 'var(--dashboard-primary)' }"
        >
            <button
                type="button"
                class="absolute top-3.5 right-3.5 grid size-10 place-items-center rounded-full border border-white/25 bg-black/15 text-white backdrop-blur-sm transition hover:bg-black/25 sm:top-4 sm:right-4"
                :aria-label="
                    resolvedAppearance === 'dark'
                        ? t('dashboard.activate_light')
                        : t('dashboard.activate_dark')
                "
                @click="
                    updateAppearance(
                        resolvedAppearance === 'dark' ? 'light' : 'dark',
                    )
                "
            >
                <Sun v-if="resolvedAppearance === 'dark'" class="size-4" />
                <Moon v-else class="size-4" />
            </button>
            <p
                class="mb-1 text-[10px] font-bold tracking-[0.2em] text-slate-100/80 uppercase sm:text-xs"
            >
                {{
                    isPlatformDashboard
                        ? t('dashboard.platform.workspace')
                        : t('dashboard.workspace')
                }}
            </p>
            <h1
                class="text-xl leading-tight font-black break-words sm:text-3xl md:text-4xl"
            >
                {{
                    isPlatformDashboard
                        ? t('dashboard.platform.title')
                        : branding.banner_title || t('dashboard.title')
                }}
            </h1>
            <p class="mt-1.5 text-xs leading-relaxed text-slate-100/90 sm:mt-2 sm:text-sm md:text-base">
                {{
                    isPlatformDashboard
                        ? t('dashboard.platform.description')
                        : branding.banner_subtitle ||
                          t('dashboard.profile_context', { role: roleLabel })
                }}
            </p>
            <p
                v-if="!isPlatformDashboard && branding.contact_email"
                class="mt-2.5 text-[11px] font-semibold break-all text-slate-100/80 sm:mt-3 sm:text-xs"
            >
                {{ branding.contact_email }}
            </p>
        </section>

        <!-- Storage Quota Warning Banner -->
        <section
            v-if="insights?.storage_quota?.should_show_warning"
            class="flex flex-col gap-3 rounded-2xl border border-amber-300 bg-amber-50/95 p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:p-5"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle class="mt-0.5 size-5 shrink-0 text-amber-600" />
                <div>
                    <h3 class="text-sm font-bold text-amber-950">
                        {{ t('dashboard.storage.warning_title') }}
                    </h3>
                    <p class="mt-0.5 text-xs text-amber-900">
                        {{
                            t('dashboard.storage.warning_message', {
                                used: insights.storage_quota.used_formatted,
                                limit: insights.storage_quota.limit_formatted,
                            })
                        }}
                    </p>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                <Link
                    href="/dashboard/church-settings#settings-storage"
                    class="inline-flex items-center rounded-lg bg-amber-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-amber-700"
                >
                    {{ t('dashboard.storage.manage_action') }}
                </Link>
            </div>
        </section>

        <section
            class="grid grid-cols-2 gap-2.5 sm:gap-4"
            :class="kpiItems.length > 3 ? 'xl:grid-cols-4' : 'xl:grid-cols-3'"
        >
            <article
                v-for="item in kpiItems"
                :key="item.key"
                class="min-w-0 rounded-2xl border border-border bg-card p-3.5 text-card-foreground shadow-sm sm:p-5"
            >
                <p
                    class="line-clamp-2 text-[10px] font-bold tracking-[0.12em] text-muted-foreground uppercase sm:text-xs sm:tracking-[0.14em]"
                >
                    {{ item.label }}
                </p>
                <p class="mt-1.5 text-2xl font-black text-card-foreground sm:mt-2 sm:text-3xl">
                    {{ item.value }}
                </p>
            </article>
        </section>

        <section
            v-if="insights && insights.shortcuts.length"
            class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 sm:mx-0 sm:flex-wrap sm:gap-3 sm:overflow-visible sm:px-0 sm:pb-0"
        >
            <Link
                v-for="shortcut in insights.shortcuts"
                :key="shortcut.label_key"
                :href="shortcut.href"
                class="inline-flex min-h-9 shrink-0 items-center rounded-full px-3.5 py-2 text-xs font-bold text-white shadow-sm transition hover:opacity-90 sm:px-4"
                :style="{ backgroundColor: 'var(--dashboard-primary)' }"
            >
                {{ t(shortcut.label_key) }}
            </Link>
        </section>

        <section v-if="insights" class="grid gap-3 sm:gap-4 lg:grid-cols-3">
            <article
                class="min-w-0 rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:p-5"
            >
                <h3 class="mb-3 text-sm font-black">
                    {{ t('dashboard.insights.recent_activity') }}
                </h3>
                <ul v-if="insights.recent_activity.length" class="space-y-2">
                    <li
                        v-for="(item, index) in insights.recent_activity"
                        :key="index"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="truncate text-card-foreground">{{
                            item.title
                        }}</span>
                        <span
                            class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground uppercase"
                            >{{
                                t(`dashboard.insights.type_${item.type}`)
                            }}</span
                        >
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('dashboard.insights.no_activity') }}
                </p>
            </article>

            <article
                class="min-w-0 rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm"
            >
                <h3 class="mb-3 text-sm font-black">
                    {{ t('dashboard.insights.most_liked') }}
                </h3>
                <ul v-if="insights.most_liked.length" class="space-y-2">
                    <li
                        v-for="(item, index) in insights.most_liked"
                        :key="index"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="truncate text-card-foreground">{{
                            item.title
                        }}</span>
                        <span
                            class="shrink-0 text-xs font-bold text-muted-foreground"
                            >{{
                                t('dashboard.insights.likes', {
                                    count: item.likes,
                                })
                            }}</span
                        >
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('dashboard.insights.no_likes') }}
                </p>
            </article>

            <article
                v-if="insights.access_map.length || role !== 'media'"
                class="min-w-0 rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm"
            >
                <h3 class="mb-3 text-sm font-black">
                    {{ t('dashboard.insights.access_map') }}
                </h3>
                <ul v-if="insights.access_map.length" class="space-y-2">
                    <li
                        v-for="(region, index) in insights.access_map"
                        :key="index"
                        class="flex items-center justify-between gap-2 text-sm"
                    >
                        <span class="truncate text-card-foreground">{{
                            region.region ||
                            region.country ||
                            region.country_code
                        }}</span>
                        <span
                            class="shrink-0 text-xs font-bold text-muted-foreground"
                            >{{
                                t('dashboard.insights.visits', {
                                    count: region.visits,
                                })
                            }}</span
                        >
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    {{ t('dashboard.insights.no_access') }}
                </p>
            </article>
        </section>

        <section
            v-if="insights && insights.treasury"
            class="grid gap-3 rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:grid-cols-3 sm:gap-4 sm:p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2 sm:col-span-3">
                <p
                    class="text-xs font-bold tracking-[0.14em] text-muted-foreground uppercase"
                >
                    {{ t('dashboard.insights.treasury') }}
                </p>
                <Link
                    v-if="insights.treasury.can_manage"
                    href="/dashboard/treasury"
                    class="text-xs font-bold text-[color:var(--dashboard-primary)]"
                >
                    {{ t('dashboard.insights.treasury_manage') }}
                </Link>
                <span
                    v-else
                    class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground uppercase"
                >
                    {{ t('dashboard.insights.read_only') }}
                </span>
            </div>
            <div class="flex items-baseline justify-between border-t border-border/60 pt-2 sm:block sm:border-0 sm:pt-0">
                <p class="text-xs text-muted-foreground">
                    {{ t('dashboard.insights.tithes') }}
                </p>
                <p class="text-lg font-black sm:text-xl">
                    {{ insights.treasury.tithe_total }}
                </p>
            </div>
            <div class="flex items-baseline justify-between border-t border-border/60 pt-2 sm:block sm:border-0 sm:pt-0">
                <p class="text-xs text-muted-foreground">
                    {{ t('dashboard.insights.offerings') }}
                </p>
                <p class="text-lg font-black sm:text-xl">
                    {{ insights.treasury.offering_total }}
                </p>
            </div>
            <div class="flex items-baseline justify-between border-t border-border/60 pt-2 sm:block sm:border-0 sm:pt-0">
                <p class="text-xs text-muted-foreground">
                    {{ t('dashboard.insights.total') }}
                </p>
                <p class="text-lg font-black sm:text-xl">{{ insights.treasury.total }}</p>
            </div>
        </section>

        <section
            v-if="insights && insights.recent_prayers.length"
            class="rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm"
        >
            <h3 class="mb-3 text-sm font-black">
                {{ t('dashboard.insights.recent_prayers') }}
            </h3>
            <ul class="space-y-2">
                <li
                    v-for="(prayer, index) in insights.recent_prayers"
                    :key="index"
                    class="flex items-start justify-between gap-3 text-sm"
                >
                    <span class="text-card-foreground">{{
                        prayer.content
                    }}</span>
                    <span
                        v-if="prayer.is_anonymous"
                        class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground uppercase"
                        >{{ t('dashboard.insights.anonymous') }}</span
                    >
                </li>
            </ul>
        </section>

        <!-- Storage Quota Widget (Platform default storage) -->
        <section
            v-if="insights?.storage_quota && !insights.storage_quota.is_custom"
            class="rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm"
        >
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <HardDrive class="size-4 text-primary" />
                    <p
                        class="text-xs tracking-[0.14em] text-muted-foreground uppercase"
                    >
                        {{ t('dashboard.storage.widget_title') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span
                        :class="[
                            'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                            insights.storage_quota.is_exceeded
                                ? 'bg-destructive/15 text-destructive'
                                : 'bg-emerald-100 text-emerald-800',
                        ]"
                    >
                        {{
                            insights.storage_quota.is_exceeded
                                ? t('dashboard.storage.status_exceeded')
                                : t('dashboard.storage.status_normal')
                        }}
                    </span>
                    <Link
                        v-if="
                            [
                                'media',
                                'leader',
                                'church_leader',
                                'superadmin',
                                'system',
                            ].includes(role)
                        "
                        href="/dashboard/church-settings#settings-storage"
                        class="text-xs font-bold text-[color:var(--dashboard-primary)]"
                    >
                        {{ t('dashboard.storage.manage_action') }}
                    </Link>
                </div>
            </div>
            <div class="mt-4 space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-muted-foreground">
                        {{
                            t('dashboard.storage.used_of', {
                                used: insights.storage_quota.used_formatted,
                                limit: insights.storage_quota.limit_formatted,
                            })
                        }}
                    </span>
                    <span
                        :class="[
                            'font-bold',
                            insights.storage_quota.is_exceeded
                                ? 'text-destructive'
                                : 'text-card-foreground',
                        ]"
                    >
                        {{ insights.storage_quota.usage_percentage }}%
                    </span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full transition-all"
                        :class="
                            insights.storage_quota.is_exceeded
                                ? 'bg-destructive'
                                : 'bg-primary'
                        "
                        :style="{
                            width: `${Math.min(insights.storage_quota.usage_percentage, 100)}%`,
                        }"
                    />
                </div>
                <p class="pt-1 text-[11px] text-muted-foreground">
                    {{ t('dashboard.storage.default_hint') }}
                </p>
            </div>
        </section>

        <section v-if="isPlatformDashboard">
            <div class="mb-3">
                <p
                    class="text-xs tracking-[0.2em] text-muted-foreground uppercase"
                >
                    {{ t('dashboard.modules') }}
                </p>
                <h2 class="text-2xl font-black break-words text-foreground">
                    {{ t('dashboard.recommended_actions') }}
                </h2>
            </div>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="module in modules"
                    :key="module.title_key"
                    class="min-w-0 rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm"
                >
                    <h3 class="text-lg font-black text-card-foreground">
                        {{ t(module.title_key) }}
                    </h3>
                    <p class="mt-2 text-sm text-muted-foreground">
                        {{ t(module.description_key) }}
                    </p>
                    <Link
                        :href="module.href"
                        class="mt-4 inline-flex rounded-full px-4 py-2 text-xs font-bold text-white"
                        :style="{ backgroundColor: 'var(--dashboard-primary)' }"
                    >
                        {{ t('dashboard.open_module') }}
                    </Link>
                </article>
            </div>
        </section>
    </div>
</template>
