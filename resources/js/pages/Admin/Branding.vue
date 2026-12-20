<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowDown,
    ArrowUp,
    Check,
    Clock3,
    Crop,
    Globe2,
    HardDrive,
    ImageUp,
    Info,
    Languages,
    LayoutTemplate,
    Loader2,
    MapPinned,
    PanelTop,
    Plus,
    Trash2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BrandingController from '@/actions/App/Http/Controllers/Settings/BrandingController';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import ImageCropModal from '@/components/ImageCropModal.vue';
import InputError from '@/components/InputError.vue';
import PhoneInput from '@/components/PhoneInput.vue';
import TemplateVariantPreview from '@/components/TemplateVariantPreview.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useI18n } from '@/lib/i18n';
import { edit } from '@/routes/admin/branding';
import type { ChurchNetworkSettingsData } from '@/types/church-network';

type AddressData = {
    country: string;
    state: string;
    city: string;
    neighborhood: string;
    street: string;
    number: string;
    complement: string;
    zipcode: string;
    latitude: number | null;
    longitude: number | null;
};

type BrandingData = {
    domain: string;
    brand_name: string;
    tagline: string;
    banner_title: string;
    banner_subtitle: string;
    primary_color: string;
    secondary_color: string;
    accent_color: string;
    surface_color: string;
    font_family: string;
    logo_path: string;
    logo_url: string;
    logo_source_church_name?: string | null;
    logo_inherited?: boolean;
    logo_fallback?: boolean;
    icon_name: string;
    contact_email: string;
    contact_phone: string;
    contact_whatsapp: string;
    address: AddressData;
    map_embed: string;
    weekly_schedule: WeeklySchedule[];
    social_links: Record<SocialNetwork, string>;
};

type SocialNetwork =
    | 'instagram'
    | 'facebook'
    | 'whatsapp'
    | 'tiktok'
    | 'youtube'
    | 'x'
    | 'telegram'
    | 'linkedin';

type WeeklySchedule = {
    title: string;
    day_of_week: number;
    start_time: string;
    end_time: string;
    frequency?: 'weekly' | 'monthly' | 'yearly';
    monthly_rule?:
        | 'weekday_occurrence'
        | 'day_of_month'
        | 'business_day'
        | 'business_day_after';
    monthly_ordinal?: 'first' | 'second' | 'third' | 'fourth' | 'last';
    monthly_day?: number;
    monthly_business_position?: 'first' | 'last';
    monthly_after_day?: number;
    monthly_after_position?: 'first' | 'last';
    yearly_month?: number;
    yearly_day?: number;
};

type TemplateSection =
    | 'home'
    | 'posts_index'
    | 'posts_show'
    | 'events_index'
    | 'events_show'
    | 'form'
    | 'library'
    | 'gallery';

type TemplateVariant = 'classic' | 'editorial' | 'minimal';

type TerminologySelections = {
    units: Record<'headquarters' | 'branch', string>;
    roles: Record<string, string>;
};

type TerminologyOptions = {
    units: Record<
        'headquarters' | 'branch',
        Array<{ value: string; singular: string; plural: string }>
    >;
    roles: Record<
        string,
        {
            technical_label: string;
            options: Array<{ value: string; label: string }>;
        }
    >;
};

type MailSettings = {
    enabled: boolean;
    allow_branches: boolean;
    host: string;
    port: string;
    scheme: string;
    username: string;
    from_address: string;
    from_name: string;
    has_password: boolean;
};

type PortalHeaderMenuItem = {
    key: string;
    enabled: boolean;
};

type PortalFooterLink = {
    label: string;
    url: string;
};

type PortalHomeSections = {
    banner: boolean;
    next_event: boolean;
    daily_verse: boolean;
    featured_events: boolean;
    latest_posts: boolean;
    latest_media: boolean;
    calendar: boolean;
    prayer_contact: boolean;
    location_map: boolean;
};

type PortalSettingsData = {
    header_menu: PortalHeaderMenuItem[];
    home_layout: 'two_columns' | 'single_column';
    home_sections: PortalHomeSections;
    footer: {
        message: string;
        links: PortalFooterLink[];
    };
    custom_css: string;
    propagate_to_branches: boolean;
    is_inherited?: boolean;
    source_church_id?: number | string | null;
    source_church_name?: string | null;
};

type StorageDriver =
    'default' | 's3' | 'ftp' | 'sftp' | 'google_drive' | 'onedrive';

type StorageConfig = {
    key?: string;
    secret?: string;
    has_secret?: boolean;
    region?: string;
    bucket?: string;
    endpoint?: string;
    url?: string;
    root?: string;
    use_path_style_endpoint?: boolean;
    host?: string;
    port?: number | string;
    username?: string;
    password?: string;
    has_password?: boolean;
    passive?: boolean;
    ssl?: boolean;
    private_key?: string;
    has_private_key?: boolean;
    client_id?: string;
    client_secret?: string;
    has_client_secret?: boolean;
    refresh_token?: string;
    has_refresh_token?: boolean;
    tenant_id?: string;
    folder_id?: string;
};

type StorageSettingsData = {
    enabled: boolean;
    allow_branches: boolean;
    driver: StorageDriver;
    config: StorageConfig;
    is_inherited?: boolean;
    source_church_name?: string | null;
    quota?: {
        used_bytes: number;
        limit_bytes: number;
        percent_used: number;
        is_custom_storage: boolean;
        quota_exceeded: boolean;
    };
};

const props = defineProps<{
    branding: BrandingData;
    templates: Record<TemplateSection, TemplateVariant>;
    terminology: TerminologySelections;
    terminologyOptions: TerminologyOptions;
    currency: string;
    defaultLocale: 'pt' | 'en';
    mainDomain: string;
    mailSettings: MailSettings;
    storageSettings?: StorageSettingsData;
    networkSettings: ChurchNetworkSettingsData;
    registrationProof: { name: string; url: string } | null;
    portal?: PortalSettingsData;
}>();
const useOwnMailServer = ref(props.mailSettings.enabled);
const colors = ref({
    primary_color: props.branding.primary_color,
    secondary_color: props.branding.secondary_color,
    accent_color: props.branding.accent_color,
    surface_color: props.branding.surface_color,
});
const weeklySchedule = ref<WeeklySchedule[]>(
    props.branding.weekly_schedule.map((item) => ({
        ...item,
        frequency: item.frequency ?? 'weekly',
        monthly_rule: item.monthly_rule ?? 'weekday_occurrence',
        monthly_ordinal: item.monthly_ordinal ?? 'first',
        monthly_day: item.monthly_day ?? 1,
        monthly_business_position: item.monthly_business_position ?? 'first',
        monthly_after_day: item.monthly_after_day ?? 1,
        monthly_after_position: item.monthly_after_position ?? 'first',
        yearly_month: item.yearly_month ?? 1,
        yearly_day: item.yearly_day ?? 1,
    })),
);
const templateSelections = ref<Record<TemplateSection, TemplateVariant>>({
    ...props.templates,
});
const localLogoPreview = ref('');
const removeLogo = ref(false);
const logoPreview = computed(() =>
    removeLogo.value
        ? ''
        : localLogoPreview.value || props.branding.logo_url || '',
);

const logoInputRef = ref<HTMLInputElement | null>(null);
const selectedLogoFile = ref<File | null>(null);
const logoCropOpen = ref(false);

const chooseLogo = (event: Event): void => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    if (localLogoPreview.value) {
        URL.revokeObjectURL(localLogoPreview.value);
    }

    selectedLogoFile.value = file;
    localLogoPreview.value = file ? URL.createObjectURL(file) : '';
    removeLogo.value = false;
};

const applyCroppedLogo = (editedFile: File): void => {
    if (localLogoPreview.value) {
        URL.revokeObjectURL(localLogoPreview.value);
    }

    selectedLogoFile.value = editedFile;
    localLogoPreview.value = URL.createObjectURL(editedFile);
    removeLogo.value = false;

    if (logoInputRef.value && typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        dt.items.add(editedFile);
        logoInputRef.value.files = dt.files;
    }

    logoCropOpen.value = false;
};

onBeforeUnmount(() => {
    if (localLogoPreview.value) {
        URL.revokeObjectURL(localLogoPreview.value);
    }
});

const addSchedule = (): void => {
    weeklySchedule.value.push({
        title: '',
        day_of_week: 0,
        start_time: '09:00',
        end_time: '10:00',
        frequency: 'weekly',
        monthly_rule: 'weekday_occurrence',
        monthly_ordinal: 'first',
        monthly_day: 1,
        monthly_business_position: 'first',
        monthly_after_day: 1,
        monthly_after_position: 'first',
        yearly_month: 1,
        yearly_day: 1,
    });
};

const removeSchedule = (index: number): void => {
    weeklySchedule.value.splice(index, 1);
};

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'admin.branding.title',
                href: edit(),
            },
        ],
    },
});
const { locale, t } = useI18n();
const weekdays = [
    'sunday',
    'monday',
    'tuesday',
    'wednesday',
    'thursday',
    'friday',
    'saturday',
];
const scheduleFrequencies = ['weekly', 'monthly', 'yearly'] as const;
const scheduleMonthlyRules = [
    'weekday_occurrence',
    'day_of_month',
    'business_day',
    'business_day_after',
] as const;
const scheduleOrdinals = [
    'first',
    'second',
    'third',
    'fourth',
    'last',
] as const;
const scheduleMonths = Array.from({ length: 12 }, (_, index) => index + 1);
const templateSections: TemplateSection[] = [
    'home',
    'posts_index',
    'posts_show',
    'events_index',
    'events_show',
    'form',
    'library',
    'gallery',
];
const templateVariants = ['classic', 'editorial', 'minimal'] as const;
const socialNetworks: SocialNetwork[] = [
    'instagram',
    'facebook',
    'whatsapp',
    'tiktok',
    'youtube',
    'x',
    'telegram',
    'linkedin',
];
const domainModes = ['internal', 'external'] as const;
const isInternalDomain =
    props.branding.domain.endsWith(`.${props.mainDomain}`) &&
    props.branding.domain !== props.mainDomain;
const domainMode = ref<'internal' | 'external'>(
    isInternalDomain ? 'internal' : 'external',
);
const domainInput = ref(
    isInternalDomain
        ? props.branding.domain.slice(0, -(props.mainDomain.length + 1))
        : props.branding.domain,
);
const normalizedDomainInput = computed(() =>
    domainInput.value
        .trim()
        .toLowerCase()
        .replace(/^https?:\/\//, '')
        .split('/')[0]
        .replace(/\.$/, ''),
);
const resolvedDomain = computed(() =>
    domainMode.value === 'internal'
        ? `${normalizedDomainInput.value}.${props.mainDomain}`
        : normalizedDomainInput.value,
);

const portalForm = ref<PortalSettingsData>({
    header_menu: props.portal?.header_menu
        ? props.portal.header_menu.map((item) => ({ ...item }))
        : [
              { key: 'home', enabled: true },
              { key: 'posts', enabled: true },
              { key: 'events', enabled: true },
              { key: 'groups', enabled: true },
              { key: 'gallery', enabled: true },
              { key: 'library', enabled: true },
              { key: 'give', enabled: true },
              { key: 'network', enabled: true },
          ],
    home_layout: props.portal?.home_layout ?? 'two_columns',
    home_sections: {
        banner: props.portal?.home_sections?.banner ?? true,
        next_event: props.portal?.home_sections?.next_event ?? true,
        daily_verse: props.portal?.home_sections?.daily_verse ?? true,
        featured_events: props.portal?.home_sections?.featured_events ?? true,
        latest_posts: props.portal?.home_sections?.latest_posts ?? true,
        latest_media: props.portal?.home_sections?.latest_media ?? true,
        calendar: props.portal?.home_sections?.calendar ?? true,
        prayer_contact: props.portal?.home_sections?.prayer_contact ?? true,
        location_map: props.portal?.home_sections?.location_map ?? true,
    },
    footer: {
        message: props.portal?.footer?.message ?? '',
        links: props.portal?.footer?.links
            ? props.portal.footer.links.map((link) => ({ ...link }))
            : [],
    },
    custom_css: props.portal?.custom_css ?? '',
    propagate_to_branches: props.portal?.propagate_to_branches ?? false,
    is_inherited: props.portal?.is_inherited,
    source_church_name: props.portal?.source_church_name,
});

const moveHeaderMenuItem = (index: number, direction: -1 | 1): void => {
    const targetIndex = index + direction;
    if (targetIndex < 0 || targetIndex >= portalForm.value.header_menu.length) {
        return;
    }
    const [item] = portalForm.value.header_menu.splice(index, 1);
    portalForm.value.header_menu.splice(targetIndex, 0, item);
};

const addFooterLink = (): void => {
    if (portalForm.value.footer.links.length < 10) {
        portalForm.value.footer.links.push({ label: '', url: '' });
    }
};

const removeFooterLink = (index: number): void => {
    portalForm.value.footer.links.splice(index, 1);
};

const homeSectionKeys: Array<keyof PortalHomeSections> = [
    'banner',
    'next_event',
    'daily_verse',
    'featured_events',
    'latest_posts',
    'latest_media',
    'calendar',
    'prayer_contact',
    'location_map',
];

const storageForm = ref<{
    enabled: boolean;
    allow_branches: boolean;
    driver: StorageDriver;
    config: StorageConfig;
}>({
    enabled: props.storageSettings?.enabled ?? false,
    allow_branches: props.storageSettings?.allow_branches ?? false,
    driver: props.storageSettings?.driver ?? 'default',
    config: { ...(props.storageSettings?.config ?? {}) },
});

const isTestingStorage = ref(false);
const storageTestResult = ref<{ success: boolean; message: string } | null>(
    null,
);

const testStorageConnection = async (): Promise<void> => {
    isTestingStorage.value = true;
    storageTestResult.value = null;

    try {
        const token =
            (
                document.querySelector(
                    'meta[name="csrf-token"]',
                ) as HTMLMetaElement
            )?.content || '';

        const response = await fetch(
            '/dashboard/church-settings/test-storage',
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token,
                    Accept: 'application/json',
                },
                body: JSON.stringify({
                    driver: storageForm.value.driver,
                    config: storageForm.value.config,
                }),
            },
        );

        const data = await response.json();
        storageTestResult.value = {
            success: response.ok && Boolean(data.success),
            message:
                data.message ||
                (response.ok
                    ? t('admin.branding.storage.connection_ok')
                    : t('admin.branding.storage.connection_fail', {
                          message: 'Error',
                      })),
        };
    } catch (e: any) {
        storageTestResult.value = {
            success: false,
            message:
                e?.message ||
                t('admin.branding.storage.connection_fail', {
                    message: 'Network error',
                }),
        };
    } finally {
        isTestingStorage.value = false;
    }
};

const mapEmbedInput = ref(props.branding.map_embed ?? '');
watch(
    () => props.branding.map_embed,
    (value) => {
        mapEmbedInput.value = value ?? '';
    },
);

const isCustomMapEmbed = computed(() => {
    const val = mapEmbedInput.value.trim().toLowerCase();
    return val !== '' && !val.includes('openstreetmap.org');
});

const clearToAutomaticMap = (): void => {
    mapEmbedInput.value = '';
};

const previewMapEmbedUrl = computed(() => {
    const val = mapEmbedInput.value.trim();
    return val.startsWith('https://') ? val : '';
});

const formatBytes = (bytes: number): string => {
    if (bytes >= 1024 ** 3) {
        return `${(bytes / 1024 ** 3).toFixed(2)} GB`;
    }
    if (bytes >= 1024 ** 2) {
        return `${(bytes / 1024 ** 2).toFixed(1)} MB`;
    }
    return `${Math.round(bytes / 1024)} KB`;
};
</script>

<template>
    <Head :title="t('admin.branding.title')" />

    <div class="space-y-6 p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('admin.branding.title')"
            :title="t('admin.branding.heading')"
            :description="t('admin.branding.description')"
        />

        <nav
            class="sticky top-16 z-20 flex gap-2 overflow-x-auto rounded-xl border border-border bg-background/95 p-2 shadow-sm backdrop-blur"
        >
            <a
                v-for="section in [
                    'identity',
                    'domain',
                    'network',
                    'communication',
                    'location',
                    'templates',
                    'schedule',
                    'portal',
                    'storage',
                ]"
                :key="section"
                :href="`#settings-${section}`"
                class="rounded-lg px-3 py-2 text-xs font-bold whitespace-nowrap text-muted-foreground hover:bg-muted hover:text-foreground"
                >{{ t(`admin.branding.groups.${section}`) }}</a
            >
        </nav>

        <Form
            v-bind="BrandingController.update.form()"
            :options="{ preserveScroll: true }"
            class="space-y-6"
            v-slot="{ errors, processing }"
        >
            <div
                id="settings-identity"
                class="grid gap-4 rounded-2xl border border-border bg-card p-5 text-card-foreground shadow-sm md:p-6"
            >
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="brand_name">{{
                            t('admin.branding.brand_name')
                        }}</Label>
                        <Input
                            id="brand_name"
                            name="brand_name"
                            :default-value="props.branding.brand_name"
                        />
                        <InputError :message="errors.brand_name" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="tagline">{{
                            t('admin.branding.tagline')
                        }}</Label>
                        <Input
                            id="tagline"
                            name="tagline"
                            :default-value="props.branding.tagline"
                        />
                        <InputError :message="errors.tagline" />
                    </div>
                </div>

                <div class="grid gap-2 md:max-w-md">
                    <Label for="default_locale">{{
                        t('admin.branding.default_language')
                    }}</Label>
                    <select
                        id="default_locale"
                        name="default_locale"
                        :value="props.defaultLocale"
                        class="h-10 rounded-md border border-input bg-background px-3 text-sm"
                    >
                        <option value="pt">
                            {{ t('portal.fields.language_pt') }}
                        </option>
                        <option value="en">
                            {{ t('portal.fields.language_en') }}
                        </option>
                        <option value="es">
                            {{ t('portal.fields.language_es') }}
                        </option>
                    </select>
                    <InputError :message="errors.default_locale" />
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="banner_title">{{
                            t('admin.branding.banner_title')
                        }}</Label>
                        <Input
                            id="banner_title"
                            name="banner_title"
                            :default-value="props.branding.banner_title"
                        />
                        <InputError :message="errors.banner_title" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="banner_subtitle">{{
                            t('admin.branding.banner_subtitle')
                        }}</Label>
                        <Input
                            id="banner_subtitle"
                            name="banner_subtitle"
                            :default-value="props.branding.banner_subtitle"
                        />
                        <InputError :message="errors.banner_subtitle" />
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="font_family">{{
                            t('admin.branding.font_family')
                        }}</Label>
                        <Input
                            id="font_family"
                            name="font_family"
                            :default-value="props.branding.font_family"
                        />
                        <InputError :message="errors.font_family" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="icon_name">{{
                            t('admin.branding.icon_name')
                        }}</Label>
                        <Input
                            id="icon_name"
                            name="icon_name"
                            :default-value="props.branding.icon_name"
                        />
                        <InputError :message="errors.icon_name" />
                    </div>
                </div>

                <section
                    class="grid gap-5 rounded-2xl border border-border bg-muted/30 p-4 md:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] md:p-5"
                >
                    <div class="flex items-start gap-4">
                        <div
                            class="grid size-24 shrink-0 place-items-center overflow-hidden rounded-2xl border border-border bg-background shadow-sm"
                        >
                            <img
                                v-if="logoPreview"
                                :src="logoPreview"
                                :alt="t('admin.branding.logo_preview')"
                                class="h-full w-full object-contain p-2"
                            />
                            <ImageUp
                                v-else
                                class="size-9 text-muted-foreground"
                            />
                        </div>
                        <div>
                            <h2 class="font-bold">
                                {{ t('admin.branding.logo_file') }}
                            </h2>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ t('admin.branding.logo_hint') }}
                            </p>
                            <p
                                v-if="props.branding.logo_inherited"
                                class="mt-2 text-xs font-semibold text-sky-700"
                            >
                                {{
                                    t('admin.branding.logo_inherited', {
                                        church:
                                            props.branding
                                                .logo_source_church_name || '',
                                    })
                                }}
                            </p>
                            <p
                                v-else-if="props.branding.logo_fallback"
                                class="mt-2 text-xs font-semibold text-sky-700"
                            >
                                {{ t('admin.branding.logo_project_fallback') }}
                            </p>
                        </div>
                    </div>
                    <div class="grid gap-3">
                        <input
                            id="logo"
                            ref="logoInputRef"
                            name="logo"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="w-full rounded-xl border border-input bg-background p-2 text-sm text-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-primary file:px-3 file:py-2 file:text-xs file:font-bold file:text-primary-foreground"
                            @change="chooseLogo"
                        />
                        <input
                            type="hidden"
                            name="remove_logo"
                            :value="removeLogo ? 1 : 0"
                        />
                        <div class="flex flex-wrap items-center gap-3">
                            <button
                                v-if="logoPreview"
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-primary/30 bg-primary/10 px-3 py-1.5 text-xs font-bold text-primary transition hover:bg-primary/20"
                                @click="logoCropOpen = true"
                            >
                                <Crop class="size-3.5" />
                                {{ t('media_editor.edit') }}
                            </button>
                            <button
                                v-if="
                                    (logoPreview || props.branding.logo_url) &&
                                    !props.branding.logo_inherited &&
                                    !props.branding.logo_fallback
                                "
                                type="button"
                                class="text-xs font-bold text-destructive hover:underline"
                                @click="removeLogo = !removeLogo"
                            >
                                {{
                                    removeLogo
                                        ? t('admin.branding.keep_logo')
                                        : t('admin.branding.remove_logo')
                                }}
                            </button>
                        </div>
                        <InputError :message="errors.logo" />
                    </div>
                </section>

                <section
                    id="settings-domain"
                    class="grid scroll-mt-36 gap-3 border-t border-border pt-6"
                >
                    <div class="flex items-start gap-3">
                        <Globe2 class="mt-0.5 size-5 text-primary" />
                        <div>
                            <h2 class="font-bold">
                                {{ t('admin.branding.domain_title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ t('admin.branding.domain_description') }}
                            </p>
                        </div>
                    </div>
                    <div class="grid max-w-2xl gap-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label
                                v-for="mode in domainModes"
                                :key="mode"
                                class="flex cursor-pointer items-start gap-3 rounded-xl border border-input bg-background p-4"
                                :class="{
                                    'ring-2 ring-primary': domainMode === mode,
                                }"
                            >
                                <input
                                    v-model="domainMode"
                                    type="radio"
                                    :value="mode"
                                    class="mt-1"
                                />
                                <span>
                                    <strong class="block text-sm">{{
                                        t(`admin.branding.domain_${mode}`)
                                    }}</strong>
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            t(
                                                `admin.branding.domain_${mode}_hint`,
                                            )
                                        }}</span
                                    >
                                </span>
                            </label>
                        </div>
                        <Label for="domain">{{
                            t('admin.branding.domain')
                        }}</Label>
                        <input
                            type="hidden"
                            name="domain"
                            :value="resolvedDomain"
                        />
                        <div
                            class="flex overflow-hidden rounded-md border border-input bg-background"
                        >
                            <Input
                                id="domain"
                                v-model="domainInput"
                                class="border-0 shadow-none focus-visible:ring-0"
                                :placeholder="
                                    domainMode === 'internal'
                                        ? t(
                                              'portal.domain.subdomain_placeholder',
                                          )
                                        : t('admin.branding.domain_placeholder')
                                "
                            />
                            <span
                                v-if="domainMode === 'internal'"
                                class="flex items-center border-l border-input bg-muted px-3 text-sm text-muted-foreground"
                                >.{{ mainDomain }}</span
                            >
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{ t('admin.branding.domain_hint') }}
                        </p>
                        <InputError :message="errors.domain" />
                    </div>
                </section>

                <section class="grid gap-4 border-t border-border pt-6">
                    <div class="flex items-start gap-3">
                        <Languages class="mt-0.5 size-5 text-primary" />
                        <div>
                            <h2 class="font-bold">
                                {{ t('admin.branding.terminology_title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{
                                    t('admin.branding.terminology_description')
                                }}
                            </p>
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="grid gap-2 text-sm font-bold">
                            {{ t('admin.branding.headquarters_term') }}
                            <select
                                name="terminology[units][headquarters]"
                                :value="props.terminology.units.headquarters"
                                class="h-10 rounded-md border border-input bg-background px-3 text-sm font-normal"
                            >
                                <option
                                    v-for="option in props.terminologyOptions
                                        .units.headquarters"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.singular }}
                                </option>
                            </select>
                            <InputError
                                :message="
                                    errors['terminology.units.headquarters']
                                "
                            />
                        </label>
                        <label class="grid gap-2 text-sm font-bold">
                            {{ t('admin.branding.branch_term') }}
                            <select
                                name="terminology[units][branch]"
                                :value="props.terminology.units.branch"
                                class="h-10 rounded-md border border-input bg-background px-3 text-sm font-normal"
                            >
                                <option
                                    v-for="option in props.terminologyOptions
                                        .units.branch"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.singular }}
                                </option>
                            </select>
                            <InputError
                                :message="errors['terminology.units.branch']"
                            />
                        </label>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <label
                            v-for="(definition, role) in props
                                .terminologyOptions.roles"
                            :key="role"
                            class="grid gap-2 text-sm font-bold"
                        >
                            {{ definition.technical_label }}
                            <select
                                :name="`terminology[roles][${role}]`"
                                :value="props.terminology.roles[role]"
                                class="h-10 rounded-md border border-input bg-background px-3 text-sm font-normal"
                            >
                                <option
                                    v-for="option in definition.options"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </option>
                            </select>
                            <InputError
                                :message="errors[`terminology.roles.${role}`]"
                            />
                        </label>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('admin.branding.terminology_hint') }}
                    </p>
                    <InputError :message="errors.terminology" />
                </section>

                <div
                    id="settings-communication"
                    class="grid scroll-mt-36 gap-4 md:grid-cols-3"
                >
                    <div class="grid gap-2">
                        <Label for="currency">{{
                            t('admin.branding.currency')
                        }}</Label>
                        <select
                            id="currency"
                            name="currency"
                            :value="props.currency"
                            class="h-10 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="BRL">BRL</option>
                            <option value="USD">USD</option>
                            <option value="EUR">EUR</option>
                            <option value="GBP">GBP</option>
                            <option value="ARS">ARS</option>
                            <option value="PYG">PYG</option>
                            <option value="BOB">BOB</option>
                            <option value="CLP">CLP</option>
                            <option value="COP">COP</option>
                            <option value="MXN">MXN</option>
                        </select>
                        <InputError :message="errors.currency" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="primary_color">{{
                            t('admin.branding.primary_color')
                        }}</Label>
                        <div class="flex gap-2">
                            <input
                                id="primary_color"
                                v-model="colors.primary_color"
                                name="primary_color"
                                type="color"
                                class="h-10 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            />
                            <Input
                                v-model="colors.primary_color"
                                placeholder="#2f6e79"
                            />
                        </div>
                        <InputError :message="errors.primary_color" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="secondary_color">{{
                            t('admin.branding.secondary_color')
                        }}</Label>
                        <div class="flex gap-2">
                            <input
                                id="secondary_color"
                                v-model="colors.secondary_color"
                                name="secondary_color"
                                type="color"
                                class="h-10 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            />
                            <Input
                                v-model="colors.secondary_color"
                                placeholder="#5f7d95"
                            />
                        </div>
                        <InputError :message="errors.secondary_color" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="accent_color">{{
                            t('admin.branding.accent_color')
                        }}</Label>
                        <div class="flex gap-2">
                            <input
                                id="accent_color"
                                v-model="colors.accent_color"
                                name="accent_color"
                                type="color"
                                class="h-10 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            />
                            <Input
                                v-model="colors.accent_color"
                                placeholder="#c88b4a"
                            />
                        </div>
                        <InputError :message="errors.accent_color" />
                    </div>
                </div>

                <section
                    class="grid min-w-0 gap-4 rounded-2xl border border-border bg-muted/30 p-4 sm:p-5"
                >
                    <div>
                        <h2 class="font-bold">
                            {{ t('admin.branding.mail_title') }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('admin.branding.mail_description') }}
                        </p>
                    </div>

                    <label
                        class="flex min-w-0 items-center gap-3 rounded-xl border bg-background p-4 text-sm font-bold"
                    >
                        <input type="hidden" name="mail[enabled]" value="0" />
                        <input
                            v-model="useOwnMailServer"
                            name="mail[enabled]"
                            value="1"
                            type="checkbox"
                        />
                        <span class="min-w-0">
                            {{ t('admin.branding.mail_enabled') }}
                        </span>
                    </label>

                    <div
                        v-if="useOwnMailServer"
                        class="grid min-w-0 gap-4"
                        data-test="custom-mail-server-options"
                    >
                        <p
                            class="rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800"
                        >
                            {{ t('admin.branding.mail_encryption_notice') }}
                        </p>

                        <label
                            class="flex min-w-0 items-center gap-3 rounded-xl border bg-background p-4 text-sm font-bold"
                        >
                            <input
                                type="hidden"
                                name="mail[allow_branches]"
                                value="0"
                            />
                            <input
                                name="mail[allow_branches]"
                                value="1"
                                type="checkbox"
                                :checked="mailSettings.allow_branches"
                            />
                            <span class="min-w-0">
                                {{ t('admin.branding.mail_allow_branches') }}
                            </span>
                        </label>

                        <div class="grid min-w-0 gap-4 md:grid-cols-3">
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_host')
                                }}<Input
                                    name="mail[host]"
                                    :default-value="
                                        mailSettings.host
                                    " /><InputError
                                    :message="errors['mail.host']"
                            /></label>
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_port')
                                }}<Input
                                    name="mail[port]"
                                    type="number"
                                    min="1"
                                    max="65535"
                                    :default-value="
                                        mailSettings.port
                                    " /><InputError
                                    :message="errors['mail.port']"
                            /></label>
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_security')
                                }}<select
                                    name="mail[scheme]"
                                    :value="mailSettings.scheme"
                                    class="h-10 w-full max-w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                >
                                    <option value="tls">TLS</option>
                                    <option value="ssl">SSL</option>
                                </select></label
                            >
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_username')
                                }}<Input
                                    name="mail[username]"
                                    autocomplete="off"
                                    :default-value="mailSettings.username"
                            /></label>
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_password')
                                }}<Input
                                    name="mail[password]"
                                    type="password"
                                    autocomplete="new-password"
                                    :placeholder="
                                        mailSettings.has_password
                                            ? t(
                                                  'admin.branding.mail_password_saved',
                                              )
                                            : ''
                                    "
                            /></label>
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_from_address')
                                }}<Input
                                    name="mail[from_address]"
                                    type="email"
                                    :default-value="mailSettings.from_address"
                            /></label>
                            <label class="grid min-w-0 gap-2 text-sm font-bold"
                                >{{ t('admin.branding.mail_from_name')
                                }}<Input
                                    name="mail[from_name]"
                                    :default-value="mailSettings.from_name"
                            /></label>
                        </div>
                    </div>
                </section>

                <section class="grid gap-4 border-t border-border pt-6">
                    <div>
                        <h2 class="font-bold">
                            {{ t('admin.branding.social_links_title') }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ t('admin.branding.social_links_description') }}
                        </p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div
                            v-for="network in socialNetworks"
                            :key="network"
                            class="grid gap-2"
                        >
                            <Label :for="`social_${network}`">{{
                                t(`admin.branding.social_networks.${network}`)
                            }}</Label>
                            <Input
                                :id="`social_${network}`"
                                :name="`social_links[${network}]`"
                                type="url"
                                :default-value="
                                    props.branding.social_links?.[network]
                                "
                                placeholder="https://"
                            />
                            <InputError
                                :message="errors[`social_links.${network}`]"
                            />
                        </div>
                    </div>
                </section>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="surface_color">{{
                            t('admin.branding.surface_color')
                        }}</Label>
                        <div class="flex gap-2">
                            <input
                                id="surface_color"
                                v-model="colors.surface_color"
                                name="surface_color"
                                type="color"
                                class="h-10 w-14 cursor-pointer rounded-md border border-input bg-background p-1"
                            />
                            <Input
                                v-model="colors.surface_color"
                                placeholder="#f4f7fb"
                            />
                        </div>
                        <InputError :message="errors.surface_color" />
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="contact_email">{{
                            t('admin.branding.email')
                        }}</Label>
                        <Input
                            id="contact_email"
                            name="contact_email"
                            :default-value="props.branding.contact_email"
                        />
                        <InputError :message="errors.contact_email" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="contact_phone">{{
                            t('admin.branding.phone')
                        }}</Label>
                        <PhoneInput
                            id="contact_phone"
                            name="contact_phone"
                            :model-value="props.branding.contact_phone"
                        />
                        <InputError :message="errors.contact_phone" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="contact_whatsapp">{{
                            t('admin.branding.whatsapp')
                        }}</Label>
                        <PhoneInput
                            id="contact_whatsapp"
                            name="contact_whatsapp"
                            :model-value="props.branding.contact_whatsapp"
                        />
                        <InputError :message="errors.contact_whatsapp" />
                    </div>
                </div>

                <section
                    id="settings-location"
                    class="grid scroll-mt-36 gap-4 border-t border-border pt-6"
                >
                    <div class="flex items-start gap-3">
                        <MapPinned class="mt-0.5 size-5 text-primary" />
                        <div>
                            <h2 class="font-bold">
                                {{ t('admin.branding.location_title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ t('admin.branding.location_description') }}
                            </p>
                        </div>
                    </div>

                    <div
                        class="grid gap-4 rounded-xl border border-border bg-muted/20 p-4 md:grid-cols-2"
                    >
                        <div class="grid gap-2 md:col-span-2">
                            <Label for="address_street">{{
                                t('portal.fields.street')
                            }}</Label>
                            <Input
                                id="address_street"
                                name="address[street]"
                                :default-value="props.branding.address.street"
                            />
                            <InputError :message="errors['address.street']" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_number">{{
                                t('portal.fields.number')
                            }}</Label>
                            <Input
                                id="address_number"
                                name="address[number]"
                                :default-value="props.branding.address.number"
                            />
                            <InputError :message="errors['address.number']" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_complement">{{
                                t('portal.fields.complement')
                            }}</Label>
                            <Input
                                id="address_complement"
                                name="address[complement]"
                                :default-value="
                                    props.branding.address.complement
                                "
                            />
                            <InputError
                                :message="errors['address.complement']"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_neighborhood">{{
                                t('portal.fields.neighborhood')
                            }}</Label>
                            <Input
                                id="address_neighborhood"
                                name="address[neighborhood]"
                                :default-value="
                                    props.branding.address.neighborhood
                                "
                            />
                            <InputError
                                :message="errors['address.neighborhood']"
                            />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_city">{{
                                t('portal.fields.city')
                            }}</Label>
                            <Input
                                id="address_city"
                                name="address[city]"
                                :default-value="props.branding.address.city"
                            />
                            <InputError :message="errors['address.city']" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_state">{{
                                t('portal.fields.state')
                            }}</Label>
                            <Input
                                id="address_state"
                                name="address[state]"
                                :default-value="props.branding.address.state"
                            />
                            <InputError :message="errors['address.state']" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_zipcode">{{
                                t('portal.fields.zipcode')
                            }}</Label>
                            <Input
                                id="address_zipcode"
                                name="address[zipcode]"
                                :default-value="props.branding.address.zipcode"
                            />
                            <InputError :message="errors['address.zipcode']" />
                        </div>

                        <div class="grid gap-2 md:col-span-2">
                            <Label for="address_country">{{
                                t('portal.fields.country')
                            }}</Label>
                            <Input
                                id="address_country"
                                name="address[country]"
                                :default-value="props.branding.address.country"
                            />
                            <InputError :message="errors['address.country']" />
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="address_latitude">{{
                                t('admin.branding.latitude')
                            }}</Label>
                            <Input
                                id="address_latitude"
                                name="address[latitude]"
                                type="number"
                                step="0.0000001"
                                min="-90"
                                max="90"
                                :default-value="
                                    props.branding.address.latitude ?? ''
                                "
                            />
                            <InputError :message="errors['address.latitude']" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="address_longitude">{{
                                t('admin.branding.longitude')
                            }}</Label>
                            <Input
                                id="address_longitude"
                                name="address[longitude]"
                                type="number"
                                step="0.0000001"
                                min="-180"
                                max="180"
                                :default-value="
                                    props.branding.address.longitude ?? ''
                                "
                            />
                            <InputError
                                :message="errors['address.longitude']"
                            />
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('admin.branding.coordinates_hint') }}
                    </p>

                    <div class="grid gap-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <Label for="map_embed">{{
                                t('admin.branding.map_embed')
                            }}</Label>
                            <button
                                v-if="isCustomMapEmbed"
                                type="button"
                                class="text-xs font-bold text-primary hover:underline"
                                @click="clearToAutomaticMap"
                            >
                                {{ t('admin.branding.use_automatic_map') }}
                            </button>
                        </div>
                        <textarea
                            id="map_embed"
                            v-model="mapEmbedInput"
                            name="map_embed"
                            rows="4"
                            class="rounded-xl border border-input bg-background px-3 py-2 font-mono text-xs text-foreground"
                            :placeholder="
                                t('admin.branding.map_embed_placeholder')
                            "
                        />
                        <p class="text-xs text-muted-foreground">
                            {{ t('admin.branding.map_embed_hint') }}
                        </p>
                        <InputError :message="errors.map_embed" />
                        <div
                            v-if="previewMapEmbedUrl"
                            class="mt-2 overflow-hidden rounded-xl border border-border"
                        >
                            <iframe
                                :src="previewMapEmbedUrl"
                                class="h-52 w-full border-0"
                                loading="lazy"
                                referrerpolicy="no-referrer-when-downgrade"
                            />
                        </div>
                    </div>
                    <a
                        v-if="props.registrationProof"
                        :href="props.registrationProof.url"
                        target="_blank"
                        rel="noreferrer"
                        class="inline-flex w-fit items-center gap-2 rounded-lg border px-3 py-2 text-sm font-bold"
                    >
                        <MapPinned class="size-4" />
                        {{ t('admin.branding.registration_proof') }}
                        <span class="font-normal text-muted-foreground">
                            {{ props.registrationProof.name }}
                        </span>
                    </a>
                </section>

                <section
                    id="settings-templates"
                    class="grid scroll-mt-36 gap-4 border-t border-border pt-6"
                >
                    <div class="flex items-start gap-3">
                        <LayoutTemplate class="mt-0.5 size-5 text-primary" />
                        <div>
                            <h2 class="font-bold">
                                {{ t('admin.branding.templates_title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ t('admin.branding.templates_description') }}
                            </p>
                        </div>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ t('admin.branding.templates_preview_hint') }}
                    </p>
                    <div class="grid gap-4 xl:grid-cols-2">
                        <fieldset
                            v-for="section in templateSections"
                            :key="section"
                            class="rounded-xl border border-border bg-muted/20 p-3"
                        >
                            <legend
                                class="px-1 text-sm font-bold text-foreground"
                            >
                                {{
                                    t(
                                        `admin.branding.template_sections.${section}`,
                                    )
                                }}
                            </legend>
                            <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                <label
                                    v-for="variant in templateVariants"
                                    :key="variant"
                                    class="group relative grid min-w-0 cursor-pointer gap-2 rounded-xl border bg-background p-2 transition focus-within:ring-2 focus-within:ring-ring focus-within:ring-offset-2 hover:-translate-y-0.5 hover:border-primary/60 hover:shadow-sm"
                                    :class="
                                        templateSelections[section] === variant
                                            ? 'border-primary ring-1 ring-primary'
                                            : 'border-border'
                                    "
                                >
                                    <input
                                        v-model="templateSelections[section]"
                                        type="radio"
                                        class="sr-only"
                                        :name="`templates[${section}]`"
                                        :value="variant"
                                    />
                                    <TemplateVariantPreview
                                        :section="section"
                                        :variant="variant"
                                        :primary-color="colors.primary_color"
                                        :secondary-color="
                                            colors.secondary_color
                                        "
                                        :surface-color="colors.surface_color"
                                    />
                                    <span
                                        class="flex items-center justify-center gap-1 text-center text-[11px] font-semibold text-foreground sm:text-xs"
                                    >
                                        <Check
                                            v-if="
                                                templateSelections[section] ===
                                                variant
                                            "
                                            class="size-3 text-primary"
                                        />
                                        {{
                                            t(
                                                `admin.branding.template_variants.${variant}`,
                                            )
                                        }}
                                    </span>
                                    <span
                                        class="line-clamp-2 px-0.5 text-center text-[10px] leading-4 text-muted-foreground"
                                    >
                                        {{
                                            t(
                                                `admin.branding.template_variant_descriptions.${variant}`,
                                            )
                                        }}
                                    </span>
                                </label>
                            </div>
                            <InputError
                                class="mt-2"
                                :message="errors[`templates.${section}`]"
                            />
                        </fieldset>
                    </div>
                    <InputError :message="errors.templates" />
                </section>

                <section
                    id="settings-schedule"
                    class="grid scroll-mt-36 gap-4 border-t border-border pt-6"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="flex items-start gap-3">
                            <Clock3 class="mt-0.5 size-5 text-primary" />
                            <div>
                                <h2 class="font-bold">
                                    {{ t('admin.branding.schedule_title') }}
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        t('admin.branding.schedule_description')
                                    }}
                                </p>
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            @click="addSchedule"
                        >
                            <Plus class="size-4" />
                            {{ t('admin.branding.schedule_add') }}
                        </Button>
                    </div>

                    <div v-if="weeklySchedule.length" class="grid gap-3">
                        <article
                            v-for="(schedule, index) in weeklySchedule"
                            :key="index"
                            class="grid gap-3 rounded-xl border border-border bg-muted/40 p-4 md:grid-cols-2 md:items-end xl:grid-cols-4"
                        >
                            <div class="grid gap-2">
                                <Label :for="`schedule_title_${index}`">{{
                                    t('admin.branding.schedule_name')
                                }}</Label>
                                <Input
                                    :id="`schedule_title_${index}`"
                                    v-model="schedule.title"
                                    :name="`weekly_schedule[${index}][title]`"
                                    required
                                />
                                <InputError
                                    :message="
                                        errors[`weekly_schedule.${index}.title`]
                                    "
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label :for="`schedule_frequency_${index}`">{{
                                    t('admin.branding.schedule_frequency')
                                }}</Label>
                                <select
                                    :id="`schedule_frequency_${index}`"
                                    v-model="schedule.frequency"
                                    :name="`weekly_schedule[${index}][frequency]`"
                                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option
                                        v-for="frequency in scheduleFrequencies"
                                        :key="frequency"
                                        :value="frequency"
                                    >
                                        {{
                                            t(
                                                `admin.branding.schedule_frequencies.${frequency}`,
                                            )
                                        }}
                                    </option>
                                </select>
                            </div>
                            <div
                                v-if="
                                    schedule.frequency === 'weekly' ||
                                    (schedule.frequency === 'monthly' &&
                                        schedule.monthly_rule ===
                                            'weekday_occurrence')
                                "
                                class="grid gap-2"
                            >
                                <Label :for="`schedule_day_${index}`">{{
                                    t('admin.branding.schedule_day')
                                }}</Label>
                                <select
                                    :id="`schedule_day_${index}`"
                                    v-model.number="schedule.day_of_week"
                                    :name="`weekly_schedule[${index}][day_of_week]`"
                                    class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                                >
                                    <option
                                        v-for="(weekday, dayIndex) in weekdays"
                                        :key="weekday"
                                        :value="dayIndex"
                                    >
                                        {{ t(`weekdays.${weekday}`) }}
                                    </option>
                                </select>
                            </div>
                            <input
                                v-else
                                type="hidden"
                                :name="`weekly_schedule[${index}][day_of_week]`"
                                :value="schedule.day_of_week"
                            />
                            <div
                                v-if="schedule.frequency === 'monthly'"
                                class="grid gap-3 rounded-lg border border-border bg-background/70 p-3 sm:grid-cols-2 xl:col-span-4"
                            >
                                <label class="grid gap-2 text-sm font-bold">
                                    {{
                                        t(
                                            'admin.branding.schedule_monthly_rule',
                                        )
                                    }}
                                    <select
                                        v-model="schedule.monthly_rule"
                                        :name="`weekly_schedule[${index}][monthly_rule]`"
                                        class="h-9 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                    >
                                        <option
                                            v-for="rule in scheduleMonthlyRules"
                                            :key="rule"
                                            :value="rule"
                                        >
                                            {{
                                                t(
                                                    `admin.branding.schedule_monthly_rules.${rule}`,
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <label
                                    v-if="
                                        schedule.monthly_rule ===
                                        'weekday_occurrence'
                                    "
                                    class="grid gap-2 text-sm font-bold"
                                >
                                    {{ t('admin.branding.schedule_ordinal') }}
                                    <select
                                        v-model="schedule.monthly_ordinal"
                                        :name="`weekly_schedule[${index}][monthly_ordinal]`"
                                        class="h-9 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                    >
                                        <option
                                            v-for="ordinal in scheduleOrdinals"
                                            :key="ordinal"
                                            :value="ordinal"
                                        >
                                            {{
                                                t(
                                                    `admin.branding.schedule_ordinals.${ordinal}`,
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <label
                                    v-if="
                                        schedule.monthly_rule === 'day_of_month'
                                    "
                                    class="grid gap-2 text-sm font-bold"
                                >
                                    {{ t('admin.branding.schedule_month_day') }}
                                    <Input
                                        v-model.number="schedule.monthly_day"
                                        :name="`weekly_schedule[${index}][monthly_day]`"
                                        type="number"
                                        min="1"
                                        max="31"
                                    />
                                </label>
                                <label
                                    v-if="
                                        schedule.monthly_rule === 'business_day'
                                    "
                                    class="grid gap-2 text-sm font-bold"
                                >
                                    {{
                                        t(
                                            'admin.branding.schedule_business_position',
                                        )
                                    }}
                                    <select
                                        v-model="
                                            schedule.monthly_business_position
                                        "
                                        :name="`weekly_schedule[${index}][monthly_business_position]`"
                                        class="h-9 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                    >
                                        <option value="first">
                                            {{
                                                t(
                                                    'admin.branding.schedule_ordinals.first',
                                                )
                                            }}
                                        </option>
                                        <option value="last">
                                            {{
                                                t(
                                                    'admin.branding.schedule_ordinals.last',
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <template
                                    v-if="
                                        schedule.monthly_rule ===
                                        'business_day_after'
                                    "
                                >
                                    <label class="grid gap-2 text-sm font-bold">
                                        {{
                                            t(
                                                'admin.branding.schedule_after_day',
                                            )
                                        }}
                                        <!-- prettier-ignore -->
                                        <Input v-model.number="schedule.monthly_after_day" :name="`weekly_schedule[${index}][monthly_after_day]`" type="number" min="1" max="31" />
                                    </label>
                                    <label class="grid gap-2 text-sm font-bold">
                                        {{
                                            t(
                                                'admin.branding.schedule_business_position',
                                            )
                                        }}
                                        <select
                                            v-model="
                                                schedule.monthly_after_position
                                            "
                                            :name="`weekly_schedule[${index}][monthly_after_position]`"
                                            class="h-9 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                        >
                                            <option value="first">
                                                {{
                                                    t(
                                                        'admin.branding.schedule_ordinals.first',
                                                    )
                                                }}
                                            </option>
                                            <option value="last">
                                                {{
                                                    t(
                                                        'admin.branding.schedule_ordinals.last',
                                                    )
                                                }}
                                            </option>
                                        </select>
                                    </label>
                                    <p
                                        class="text-xs text-muted-foreground sm:col-span-2"
                                    >
                                        {{
                                            t(
                                                'admin.branding.schedule_business_day_hint',
                                            )
                                        }}
                                    </p>
                                </template>
                            </div>
                            <div
                                v-if="schedule.frequency === 'yearly'"
                                class="grid gap-3 rounded-lg border border-border bg-background/70 p-3 sm:grid-cols-2 xl:col-span-4"
                            >
                                <label class="grid gap-2 text-sm font-bold">
                                    {{
                                        t('admin.branding.schedule_year_month')
                                    }}
                                    <select
                                        v-model.number="schedule.yearly_month"
                                        :name="`weekly_schedule[${index}][yearly_month]`"
                                        class="h-9 rounded-md border border-input bg-background px-3 text-sm font-normal"
                                    >
                                        <option
                                            v-for="month in scheduleMonths"
                                            :key="month"
                                            :value="month"
                                        >
                                            {{
                                                new Intl.DateTimeFormat(
                                                    locale === 'pt'
                                                        ? 'pt-BR'
                                                        : 'en-US',
                                                    { month: 'long' },
                                                ).format(
                                                    new Date(
                                                        2024,
                                                        month - 1,
                                                        1,
                                                    ),
                                                )
                                            }}
                                        </option>
                                    </select>
                                </label>
                                <label class="grid gap-2 text-sm font-bold">
                                    {{ t('admin.branding.schedule_month_day') }}
                                    <Input
                                        v-model.number="schedule.yearly_day"
                                        :name="`weekly_schedule[${index}][yearly_day]`"
                                        type="number"
                                        min="1"
                                        max="31"
                                    />
                                </label>
                            </div>
                            <div class="grid gap-2">
                                <Label :for="`schedule_start_${index}`">{{
                                    t('admin.branding.schedule_start')
                                }}</Label>
                                <Input
                                    :id="`schedule_start_${index}`"
                                    v-model="schedule.start_time"
                                    :name="`weekly_schedule[${index}][start_time]`"
                                    type="time"
                                    required
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label :for="`schedule_end_${index}`">{{
                                    t('admin.branding.schedule_end')
                                }}</Label>
                                <Input
                                    :id="`schedule_end_${index}`"
                                    v-model="schedule.end_time"
                                    :name="`weekly_schedule[${index}][end_time]`"
                                    type="time"
                                    required
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="text-destructive"
                                :aria-label="
                                    t('admin.branding.schedule_remove')
                                "
                                @click="removeSchedule(index)"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </article>
                    </div>
                    <p
                        v-else
                        class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground"
                    >
                        {{ t('admin.branding.schedule_empty') }}
                    </p>
                    <InputError :message="errors.weekly_schedule" />
                </section>

                <section
                    id="settings-portal"
                    class="grid scroll-mt-36 gap-6 border-t border-border pt-6"
                >
                    <div class="flex items-start gap-3">
                        <PanelTop class="mt-0.5 size-5 text-primary" />
                        <div>
                            <h2 class="text-base font-black">
                                {{ t('admin.branding.portal.title') }}
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                {{ t('admin.branding.portal.description') }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="props.portal?.is_inherited"
                        class="flex items-center gap-3 rounded-xl border border-amber-500/20 bg-amber-500/10 p-4 text-sm text-amber-900 dark:text-amber-200"
                    >
                        <Info
                            class="size-5 shrink-0 text-amber-600 dark:text-amber-400"
                        />
                        <p>
                            {{
                                t('admin.branding.portal.inherited_from', {
                                    name:
                                        props.portal?.source_church_name ?? '',
                                })
                            }}
                        </p>
                    </div>

                    <!-- Propagate to branches checkbox -->
                    <div
                        class="rounded-xl border border-border bg-muted/30 p-4"
                    >
                        <label class="flex cursor-pointer items-start gap-3">
                            <input
                                v-model="portalForm.propagate_to_branches"
                                type="checkbox"
                                class="mt-1 h-4 w-4 rounded border-input text-primary focus:ring-primary"
                            />
                            <input
                                type="hidden"
                                name="portal[propagate_to_branches]"
                                :value="
                                    portalForm.propagate_to_branches ? '1' : '0'
                                "
                            />
                            <div class="grid gap-0.5">
                                <strong class="text-sm font-semibold">{{
                                    t(
                                        'admin.branding.portal.propagate_to_branches',
                                    )
                                }}</strong>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        t(
                                            'admin.branding.portal.propagate_to_branches_desc',
                                        )
                                    }}
                                </p>
                            </div>
                        </label>
                        <InputError
                            :message="errors['portal.propagate_to_branches']"
                        />
                    </div>

                    <!-- Header Navigation Menu -->
                    <div class="space-y-3">
                        <div>
                            <h3 class="text-sm font-bold">
                                {{ t('admin.branding.portal.menu_title') }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t('admin.branding.portal.menu_description')
                                }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <div
                                v-for="(item, index) in portalForm.header_menu"
                                :key="item.key"
                                class="flex items-center justify-between gap-3 rounded-xl border border-border bg-background p-3 transition hover:border-primary/40"
                            >
                                <input
                                    type="hidden"
                                    :name="`portal[header_menu][${index}][key]`"
                                    :value="item.key"
                                />
                                <input
                                    type="hidden"
                                    :name="`portal[header_menu][${index}][enabled]`"
                                    :value="item.enabled ? '1' : '0'"
                                />
                                <label
                                    class="flex flex-1 cursor-pointer items-center gap-3"
                                >
                                    <input
                                        v-model="item.enabled"
                                        type="checkbox"
                                        class="h-4 w-4 rounded border-input text-primary focus:ring-primary"
                                    />
                                    <span
                                        class="text-sm font-semibold"
                                        :class="{
                                            'text-muted-foreground line-through':
                                                !item.enabled,
                                        }"
                                    >
                                        {{
                                            t(
                                                `admin.branding.portal.menu_items.${item.key}`,
                                            )
                                        }}
                                    </span>
                                </label>

                                <div class="flex items-center gap-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :disabled="index === 0"
                                        :aria-label="
                                            t('admin.branding.portal.move_up')
                                        "
                                        class="size-8"
                                        @click="moveHeaderMenuItem(index, -1)"
                                    >
                                        <ArrowUp class="size-4" />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :disabled="
                                            index ===
                                            portalForm.header_menu.length - 1
                                        "
                                        :aria-label="
                                            t('admin.branding.portal.move_down')
                                        "
                                        class="size-8"
                                        @click="moveHeaderMenuItem(index, 1)"
                                    >
                                        <ArrowDown class="size-4" />
                                    </Button>
                                </div>
                            </div>
                        </div>
                        <InputError :message="errors['portal.header_menu']" />
                    </div>

                    <!-- Home Page Layout -->
                    <div class="space-y-3">
                        <h3 class="text-sm font-bold">
                            {{ t('admin.branding.portal.layout_title') }}
                        </h3>
                        <input
                            type="hidden"
                            name="portal[home_layout]"
                            :value="portalForm.home_layout"
                        />
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                                :class="[
                                    portalForm.home_layout === 'two_columns'
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                        : 'border-border bg-background hover:bg-muted/50',
                                ]"
                            >
                                <input
                                    v-model="portalForm.home_layout"
                                    type="radio"
                                    value="two_columns"
                                    class="sr-only"
                                />
                                <div class="grid gap-1">
                                    <span class="text-sm font-bold">{{
                                        t(
                                            'admin.branding.portal.layout_two_columns',
                                        )
                                    }}</span>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            t(
                                                'admin.branding.portal.layout_two_columns_desc',
                                            )
                                        }}
                                    </p>
                                </div>
                            </label>

                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition"
                                :class="[
                                    portalForm.home_layout === 'single_column'
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                        : 'border-border bg-background hover:bg-muted/50',
                                ]"
                            >
                                <input
                                    v-model="portalForm.home_layout"
                                    type="radio"
                                    value="single_column"
                                    class="sr-only"
                                />
                                <div class="grid gap-1">
                                    <span class="text-sm font-bold">{{
                                        t(
                                            'admin.branding.portal.layout_single_column',
                                        )
                                    }}</span>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            t(
                                                'admin.branding.portal.layout_single_column_desc',
                                            )
                                        }}
                                    </p>
                                </div>
                            </label>
                        </div>
                        <InputError :message="errors['portal.home_layout']" />
                    </div>

                    <!-- Home Sections Visibility -->
                    <div class="space-y-3">
                        <div>
                            <h3 class="text-sm font-bold">
                                {{ t('admin.branding.portal.sections_title') }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'admin.branding.portal.sections_description',
                                    )
                                }}
                            </p>
                        </div>

                        <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                            <label
                                v-for="secKey in homeSectionKeys"
                                :key="secKey"
                                class="flex cursor-pointer items-center gap-3 rounded-xl border border-border bg-background p-3 transition hover:border-primary/40"
                            >
                                <input
                                    v-model="portalForm.home_sections[secKey]"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-input text-primary focus:ring-primary"
                                />
                                <input
                                    type="hidden"
                                    :name="`portal[home_sections][${secKey}]`"
                                    :value="
                                        portalForm.home_sections[secKey]
                                            ? '1'
                                            : '0'
                                    "
                                />
                                <span class="text-xs font-semibold">
                                    {{
                                        t(
                                            `admin.branding.portal.sections.${secKey}`,
                                        )
                                    }}
                                </span>
                            </label>
                        </div>
                        <InputError :message="errors['portal.home_sections']" />
                    </div>

                    <!-- Footer Customization -->
                    <div class="space-y-4">
                        <div>
                            <h3 class="text-sm font-bold">
                                {{ t('admin.branding.portal.footer_title') }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'admin.branding.portal.footer_description',
                                    )
                                }}
                            </p>
                        </div>

                        <div class="grid gap-2">
                            <Label for="portal_footer_message">{{
                                t('admin.branding.portal.footer_message')
                            }}</Label>
                            <textarea
                                id="portal_footer_message"
                                v-model="portalForm.footer.message"
                                name="portal[footer][message]"
                                rows="3"
                                maxlength="1000"
                                class="w-full rounded-md border border-input bg-background p-3 text-sm focus:border-primary focus:ring-1 focus:ring-primary"
                                :placeholder="
                                    t(
                                        'admin.branding.portal.footer_message_placeholder',
                                    )
                                "
                            />
                            <InputError
                                :message="errors['portal.footer.message']"
                            />
                        </div>

                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <Label>{{
                                    t(
                                        'admin.branding.portal.footer_links_title',
                                    )
                                }}</Label>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :disabled="
                                        portalForm.footer.links.length >= 10
                                    "
                                    @click="addFooterLink"
                                >
                                    <Plus class="mr-1.5 size-3.5" />
                                    {{
                                        t(
                                            'admin.branding.portal.footer_add_link',
                                        )
                                    }}
                                </Button>
                            </div>

                            <div
                                v-if="portalForm.footer.links.length"
                                class="space-y-2"
                            >
                                <div
                                    v-for="(link, lIndex) in portalForm.footer
                                        .links"
                                    :key="lIndex"
                                    class="flex items-center gap-2"
                                >
                                    <Input
                                        v-model="link.label"
                                        :name="`portal[footer][links][${lIndex}][label]`"
                                        :placeholder="
                                            t(
                                                'admin.branding.portal.footer_link_label',
                                            )
                                        "
                                        maxlength="60"
                                        required
                                        class="flex-1"
                                    />
                                    <Input
                                        v-model="link.url"
                                        :name="`portal[footer][links][${lIndex}][url]`"
                                        :placeholder="
                                            t(
                                                'admin.branding.portal.footer_link_url',
                                            )
                                        "
                                        type="url"
                                        maxlength="255"
                                        required
                                        class="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        class="shrink-0 text-destructive"
                                        :aria-label="
                                            t(
                                                'admin.branding.portal.footer_remove_link',
                                            )
                                        "
                                        @click="removeFooterLink(lIndex)"
                                    >
                                        <Trash2 class="size-4" />
                                    </Button>
                                </div>
                            </div>
                            <p
                                v-else
                                class="rounded-xl border border-dashed border-border p-4 text-center text-xs text-muted-foreground"
                            >
                                {{ t('admin.branding.portal.footer_no_links') }}
                            </p>
                            <InputError
                                :message="errors['portal.footer.links']"
                            />
                        </div>
                    </div>

                    <!-- Custom CSS -->
                    <div class="space-y-2">
                        <div>
                            <h3 class="text-sm font-bold">
                                {{
                                    t('admin.branding.portal.custom_css_title')
                                }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'admin.branding.portal.custom_css_description',
                                    )
                                }}
                            </p>
                        </div>
                        <textarea
                            id="portal_custom_css"
                            v-model="portalForm.custom_css"
                            name="portal[custom_css]"
                            rows="6"
                            maxlength="20000"
                            class="w-full rounded-md border border-input bg-background p-3 font-mono text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                            :placeholder="
                                t(
                                    'admin.branding.portal.custom_css_placeholder',
                                )
                            "
                        />
                        <InputError :message="errors['portal.custom_css']" />
                    </div>
                </section>

                <!-- File Storage Section -->
                <section
                    id="settings-storage"
                    class="grid min-w-0 gap-4 rounded-2xl border border-border bg-muted/30 p-4 sm:p-5"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2 class="flex items-center gap-2 font-bold">
                                <HardDrive class="size-5 text-primary" />
                                {{ t('admin.branding.storage.title') }}
                            </h2>
                            <p class="text-sm text-muted-foreground">
                                {{ t('admin.branding.storage.description') }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="props.storageSettings?.quota"
                        class="space-y-2 rounded-xl border border-border bg-background p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-bold text-foreground">
                                {{ t('admin.branding.storage.quota_title') }}
                            </span>
                            <span
                                v-if="props.storageSettings.quota.is_custom_storage"
                                class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-800"
                            >
                                {{ t('admin.branding.storage.quota_custom_unlimited') }}
                            </span>
                            <span
                                v-else
                                class="font-semibold"
                                :class="
                                    props.storageSettings.quota.quota_exceeded
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ formatBytes(props.storageSettings.quota.used_bytes) }}
                                /
                                {{ formatBytes(props.storageSettings.quota.limit_bytes) }}
                                ({{ props.storageSettings.quota.percent_used }}%)
                            </span>
                        </div>
                        <div
                            v-if="!props.storageSettings.quota.is_custom_storage"
                            class="h-2 w-full overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full transition-all"
                                :class="
                                    props.storageSettings.quota.percent_used >= 95
                                        ? 'bg-destructive'
                                        : props.storageSettings.quota.percent_used >= 80
                                          ? 'bg-amber-500'
                                          : 'bg-emerald-500'
                                "
                                :style="{
                                    width: `${Math.min(100, props.storageSettings.quota.percent_used)}%`,
                                }"
                            />
                        </div>
                        <p
                            v-if="props.storageSettings.quota.quota_exceeded"
                            class="text-xs font-semibold text-destructive"
                        >
                            {{ t('admin.branding.storage.quota_exceeded_hint') }}
                        </p>
                    </div>

                    <div
                        v-if="props.storageSettings?.is_inherited"
                        class="flex items-center gap-3 rounded-xl border border-sky-200 bg-sky-50/80 p-4 text-xs font-semibold text-sky-800"
                    >
                        <Info class="size-4 shrink-0 text-sky-600" />
                        <span>
                            {{
                                t('admin.branding.storage.using_inherited', {
                                    church:
                                        props.storageSettings
                                            ?.source_church_name || '',
                                })
                            }}
                        </span>
                    </div>

                    <label
                        class="flex min-w-0 items-center gap-3 rounded-xl border bg-background p-4 text-sm font-bold"
                    >
                        <input
                            type="hidden"
                            name="storage[enabled]"
                            value="0"
                        />
                        <input
                            v-model="storageForm.enabled"
                            name="storage[enabled]"
                            value="1"
                            type="checkbox"
                        />
                        <span class="min-w-0">
                            {{ t('admin.branding.storage.enabled') }}
                        </span>
                    </label>

                    <div
                        v-if="storageForm.enabled"
                        class="grid min-w-0 gap-5"
                        data-test="custom-storage-options"
                    >
                        <p
                            class="rounded-lg bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800"
                        >
                            {{ t('admin.branding.storage.encryption_notice') }}
                        </p>

                        <label
                            class="flex min-w-0 items-center gap-3 rounded-xl border bg-background p-4 text-sm font-bold"
                        >
                            <input
                                type="hidden"
                                name="storage[allow_branches]"
                                value="0"
                            />
                            <input
                                v-model="storageForm.allow_branches"
                                name="storage[allow_branches]"
                                value="1"
                                type="checkbox"
                            />
                            <span class="min-w-0">
                                {{ t('admin.branding.storage.allow_branches') }}
                            </span>
                        </label>

                        <div class="grid gap-2">
                            <Label for="storage_driver">{{
                                t('admin.branding.storage.driver_label')
                            }}</Label>
                            <select
                                id="storage_driver"
                                name="storage[driver]"
                                v-model="storageForm.driver"
                                class="h-10 w-full max-w-full min-w-0 rounded-md border border-input bg-background px-3 text-sm font-normal"
                            >
                                <option value="default">
                                    {{
                                        t(
                                            'admin.branding.storage.drivers.default',
                                        )
                                    }}
                                </option>
                                <option value="s3">
                                    {{ t('admin.branding.storage.drivers.s3') }}
                                </option>
                                <option value="ftp">
                                    {{
                                        t('admin.branding.storage.drivers.ftp')
                                    }}
                                </option>
                                <option value="sftp">
                                    {{
                                        t('admin.branding.storage.drivers.sftp')
                                    }}
                                </option>
                                <option value="google_drive">
                                    {{
                                        t(
                                            'admin.branding.storage.drivers.google_drive',
                                        )
                                    }}
                                </option>
                                <option value="onedrive">
                                    {{
                                        t(
                                            'admin.branding.storage.drivers.onedrive',
                                        )
                                    }}
                                </option>
                            </select>
                        </div>

                        <!-- Driver: S3 & Compatibles -->
                        <div
                            v-if="storageForm.driver === 's3'"
                            class="grid min-w-0 gap-4"
                        >
                            <p class="text-xs text-muted-foreground">
                                {{ t('admin.branding.storage.help.endpoint') }}
                            </p>
                            <div class="grid min-w-0 gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="s3_bucket">{{
                                        t(
                                            'admin.branding.storage.fields.bucket',
                                        )
                                    }}</Label>
                                    <Input
                                        id="s3_bucket"
                                        name="storage[config][bucket]"
                                        v-model="storageForm.config.bucket"
                                    />
                                    <InputError
                                        :message="
                                            errors['storage.config.bucket']
                                        "
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_region">{{
                                        t(
                                            'admin.branding.storage.fields.region',
                                        )
                                    }}</Label>
                                    <Input
                                        id="s3_region"
                                        name="storage[config][region]"
                                        v-model="storageForm.config.region"
                                        placeholder="us-east-1"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_key">{{
                                        t('admin.branding.storage.fields.key')
                                    }}</Label>
                                    <Input
                                        id="s3_key"
                                        name="storage[config][key]"
                                        v-model="storageForm.config.key"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_secret">{{
                                        t(
                                            'admin.branding.storage.fields.secret',
                                        )
                                    }}</Label>
                                    <Input
                                        id="s3_secret"
                                        name="storage[config][secret]"
                                        v-model="storageForm.config.secret"
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config?.has_secret
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_endpoint">{{
                                        t(
                                            'admin.branding.storage.fields.endpoint',
                                        )
                                    }}</Label>
                                    <Input
                                        id="s3_endpoint"
                                        name="storage[config][endpoint]"
                                        v-model="storageForm.config.endpoint"
                                        placeholder="https://<account>.r2.cloudflarestorage.com"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_url">{{
                                        t('admin.branding.storage.fields.url')
                                    }}</Label>
                                    <Input
                                        id="s3_url"
                                        name="storage[config][url]"
                                        v-model="storageForm.config.url"
                                        placeholder="https://cdn.example.com"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="s3_root">{{
                                        t('admin.branding.storage.fields.root')
                                    }}</Label>
                                    <Input
                                        id="s3_root"
                                        name="storage[config][root]"
                                        v-model="storageForm.config.root"
                                        placeholder="church-media"
                                    />
                                </div>
                                <div class="flex items-center gap-3 pt-6">
                                    <input
                                        type="hidden"
                                        name="storage[config][use_path_style_endpoint]"
                                        value="0"
                                    />
                                    <input
                                        id="s3_path_style"
                                        name="storage[config][use_path_style_endpoint]"
                                        v-model="
                                            storageForm.config
                                                .use_path_style_endpoint
                                        "
                                        value="1"
                                        type="checkbox"
                                    />
                                    <Label
                                        for="s3_path_style"
                                        class="text-xs font-normal"
                                    >
                                        {{
                                            t(
                                                'admin.branding.storage.fields.use_path_style_endpoint',
                                            )
                                        }}
                                    </Label>
                                </div>
                            </div>
                        </div>

                        <!-- Driver: FTP -->
                        <div
                            v-if="storageForm.driver === 'ftp'"
                            class="grid min-w-0 gap-4"
                        >
                            <div class="grid min-w-0 gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="ftp_host">{{
                                        t('admin.branding.storage.fields.host')
                                    }}</Label>
                                    <Input
                                        id="ftp_host"
                                        name="storage[config][host]"
                                        v-model="storageForm.config.host"
                                        placeholder="ftp.example.com"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="ftp_port">{{
                                        t('admin.branding.storage.fields.port')
                                    }}</Label>
                                    <Input
                                        id="ftp_port"
                                        name="storage[config][port]"
                                        v-model="storageForm.config.port"
                                        type="number"
                                        placeholder="21"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="ftp_username">{{
                                        t(
                                            'admin.branding.storage.fields.username',
                                        )
                                    }}</Label>
                                    <Input
                                        id="ftp_username"
                                        name="storage[config][username]"
                                        v-model="storageForm.config.username"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="ftp_password">{{
                                        t(
                                            'admin.branding.storage.fields.password',
                                        )
                                    }}</Label>
                                    <Input
                                        id="ftp_password"
                                        name="storage[config][password]"
                                        v-model="storageForm.config.password"
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_password
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="ftp_root">{{
                                        t('admin.branding.storage.fields.root')
                                    }}</Label>
                                    <Input
                                        id="ftp_root"
                                        name="storage[config][root]"
                                        v-model="storageForm.config.root"
                                        placeholder="/public_html/media"
                                    />
                                </div>
                                <div class="flex items-center gap-6 pt-6">
                                    <label
                                        class="flex items-center gap-2 text-xs font-normal"
                                    >
                                        <input
                                            type="hidden"
                                            name="storage[config][passive]"
                                            value="0"
                                        />
                                        <input
                                            name="storage[config][passive]"
                                            v-model="storageForm.config.passive"
                                            value="1"
                                            type="checkbox"
                                        />
                                        {{
                                            t(
                                                'admin.branding.storage.fields.passive',
                                            )
                                        }}
                                    </label>
                                    <label
                                        class="flex items-center gap-2 text-xs font-normal"
                                    >
                                        <input
                                            type="hidden"
                                            name="storage[config][ssl]"
                                            value="0"
                                        />
                                        <input
                                            name="storage[config][ssl]"
                                            v-model="storageForm.config.ssl"
                                            value="1"
                                            type="checkbox"
                                        />
                                        {{
                                            t(
                                                'admin.branding.storage.fields.ssl',
                                            )
                                        }}
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Driver: SFTP -->
                        <div
                            v-if="storageForm.driver === 'sftp'"
                            class="grid min-w-0 gap-4"
                        >
                            <div class="grid min-w-0 gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="sftp_host">{{
                                        t('admin.branding.storage.fields.host')
                                    }}</Label>
                                    <Input
                                        id="sftp_host"
                                        name="storage[config][host]"
                                        v-model="storageForm.config.host"
                                        placeholder="sftp.example.com"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="sftp_port">{{
                                        t('admin.branding.storage.fields.port')
                                    }}</Label>
                                    <Input
                                        id="sftp_port"
                                        name="storage[config][port]"
                                        v-model="storageForm.config.port"
                                        type="number"
                                        placeholder="22"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="sftp_username">{{
                                        t(
                                            'admin.branding.storage.fields.username',
                                        )
                                    }}</Label>
                                    <Input
                                        id="sftp_username"
                                        name="storage[config][username]"
                                        v-model="storageForm.config.username"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="sftp_password">{{
                                        t(
                                            'admin.branding.storage.fields.password',
                                        )
                                    }}</Label>
                                    <Input
                                        id="sftp_password"
                                        name="storage[config][password]"
                                        v-model="storageForm.config.password"
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_password
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2 md:col-span-2">
                                    <Label for="sftp_root">{{
                                        t('admin.branding.storage.fields.root')
                                    }}</Label>
                                    <Input
                                        id="sftp_root"
                                        name="storage[config][root]"
                                        v-model="storageForm.config.root"
                                        placeholder="/var/www/uploads"
                                    />
                                </div>
                                <div class="grid gap-2 md:col-span-2">
                                    <Label for="sftp_private_key">{{
                                        t(
                                            'admin.branding.storage.fields.private_key',
                                        )
                                    }}</Label>
                                    <textarea
                                        id="sftp_private_key"
                                        name="storage[config][private_key]"
                                        v-model="storageForm.config.private_key"
                                        rows="3"
                                        class="w-full rounded-md border border-input bg-background p-3 font-mono text-xs focus:border-primary focus:ring-1 focus:ring-primary"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_private_key
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : '-----BEGIN OPENSSH PRIVATE KEY-----...'
                                        "
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Driver: Google Drive -->
                        <div
                            v-if="storageForm.driver === 'google_drive'"
                            class="grid min-w-0 gap-4"
                        >
                            <p class="text-xs text-muted-foreground">
                                {{
                                    t(
                                        'admin.branding.storage.help.google_drive',
                                    )
                                }}
                            </p>
                            <div class="grid min-w-0 gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="gdrive_client_id">{{
                                        t(
                                            'admin.branding.storage.fields.client_id',
                                        )
                                    }}</Label>
                                    <Input
                                        id="gdrive_client_id"
                                        name="storage[config][client_id]"
                                        v-model="storageForm.config.client_id"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="gdrive_client_secret">{{
                                        t(
                                            'admin.branding.storage.fields.client_secret',
                                        )
                                    }}</Label>
                                    <Input
                                        id="gdrive_client_secret"
                                        name="storage[config][client_secret]"
                                        v-model="
                                            storageForm.config.client_secret
                                        "
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_client_secret
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2 md:col-span-2">
                                    <Label for="gdrive_refresh_token">{{
                                        t(
                                            'admin.branding.storage.fields.refresh_token',
                                        )
                                    }}</Label>
                                    <Input
                                        id="gdrive_refresh_token"
                                        name="storage[config][refresh_token]"
                                        v-model="
                                            storageForm.config.refresh_token
                                        "
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_refresh_token
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2 md:col-span-2">
                                    <Label for="gdrive_folder_id">{{
                                        t(
                                            'admin.branding.storage.fields.folder_id',
                                        )
                                    }}</Label>
                                    <Input
                                        id="gdrive_folder_id"
                                        name="storage[config][folder_id]"
                                        v-model="storageForm.config.folder_id"
                                        placeholder="1A2B3C4D5E6F..."
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Driver: OneDrive -->
                        <div
                            v-if="storageForm.driver === 'onedrive'"
                            class="grid min-w-0 gap-4"
                        >
                            <p class="text-xs text-muted-foreground">
                                {{ t('admin.branding.storage.help.onedrive') }}
                            </p>
                            <div class="grid min-w-0 gap-4 md:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="onedrive_client_id">{{
                                        t(
                                            'admin.branding.storage.fields.client_id',
                                        )
                                    }}</Label>
                                    <Input
                                        id="onedrive_client_id"
                                        name="storage[config][client_id]"
                                        v-model="storageForm.config.client_id"
                                        autocomplete="off"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <Label for="onedrive_client_secret">{{
                                        t(
                                            'admin.branding.storage.fields.client_secret',
                                        )
                                    }}</Label>
                                    <Input
                                        id="onedrive_client_secret"
                                        name="storage[config][client_secret]"
                                        v-model="
                                            storageForm.config.client_secret
                                        "
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="
                                            storageSettings?.config
                                                ?.has_client_secret
                                                ? t(
                                                      'admin.branding.storage.secret_placeholder',
                                                  )
                                                : ''
                                        "
                                    />
                                </div>
                                <div class="grid gap-2 md:col-span-2">
                                    <Label for="onedrive_tenant_id">{{
                                        t(
                                            'admin.branding.storage.fields.tenant_id',
                                        )
                                    }}</Label>
                                    <Input
                                        id="onedrive_tenant_id"
                                        name="storage[config][tenant_id]"
                                        v-model="storageForm.config.tenant_id"
                                        placeholder="common or directory-id"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Test Connection Action -->
                        <div class="flex flex-col gap-3 pt-2">
                            <div class="flex items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    :disabled="isTestingStorage"
                                    @click="testStorageConnection"
                                >
                                    <Loader2
                                        v-if="isTestingStorage"
                                        class="mr-2 size-4 animate-spin"
                                    />
                                    {{
                                        isTestingStorage
                                            ? t(
                                                  'admin.branding.storage.testing_connection',
                                              )
                                            : t(
                                                  'admin.branding.storage.test_connection',
                                              )
                                    }}
                                </Button>
                            </div>

                            <div
                                v-if="storageTestResult"
                                :class="[
                                    'flex items-center gap-2 rounded-lg p-3 text-xs font-semibold',
                                    storageTestResult.success
                                        ? 'border border-emerald-200 bg-emerald-50 text-emerald-800'
                                        : 'border border-destructive/20 bg-destructive/10 text-destructive',
                                ]"
                            >
                                <Check
                                    v-if="storageTestResult.success"
                                    class="size-4 shrink-0 text-emerald-600"
                                />
                                <AlertCircle
                                    v-else
                                    class="size-4 shrink-0 text-destructive"
                                />
                                <span>{{ storageTestResult.message }}</span>
                            </div>
                        </div>
                    </div>
                </section>

                <div
                    v-if="Object.keys(errors).length > 0"
                    class="rounded-xl border border-destructive/30 bg-destructive/10 p-4 text-sm text-destructive"
                    role="alert"
                >
                    <p class="font-bold">
                        {{ t('admin.branding.validation_errors_summary') }}
                    </p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                        <li
                            v-for="(message, field) in errors"
                            :key="field"
                        >
                            <strong>{{ field }}:</strong> {{ message }}
                        </li>
                    </ul>
                </div>

                <div class="flex items-center gap-4 pt-2">
                    <Button :disabled="processing">{{
                        t('admin.branding.save')
                    }}</Button>
                </div>
            </div>
        </Form>

        <ImageCropModal
            v-model:open="logoCropOpen"
            :file="selectedLogoFile"
            :src="selectedLogoFile ? null : logoPreview"
            filename="church-logo.png"
            @apply="applyCroppedLogo"
        />
    </div>
</template>
