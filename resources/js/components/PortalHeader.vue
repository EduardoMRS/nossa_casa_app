<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import UserAccountButton from '@/components/UserAccountButton.vue';
import { useI18n } from '@/lib/i18n';
import { dashboard, home, login, register } from '@/routes';

defineProps<{
    userChurchUrl?: string | null;
    userChurchId?: string | null;
}>();

const page = usePage<{
    auth?: {
        user?: {
            role?: string | { value?: string };
        };
    };
    branding?: {
        logo_url?: string;
        brand_name?: string;
    };
}>();
const { locale, t } = useI18n();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));
const role = computed(() => {
    const rawRole = page.props.auth?.user?.role;

    return typeof rawRole === 'string' ? rawRole : rawRole?.value;
});
const isGlobalAdministrator = computed(() =>
    ['superadmin', 'system'].includes(role.value ?? ''),
);
const branding = computed(
    () =>
        (page.props.branding as
            | { logo_url?: string; brand_name?: string }
            | undefined) ?? {},
);
</script>

<template>
    <header
        data-test="public-top-navigation"
        class="public-top-navigation border-b border-indigo-900/60 bg-[#312e81] text-white"
    >
        <div
            class="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-3 sm:h-18 sm:px-5 lg:px-8"
        >
            <Link
                :href="home()"
                data-pwa-clear-church
                class="flex min-w-0 items-center gap-2.5 sm:gap-3"
            >
                <span
                    class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-xl border border-white/25 bg-white/10 p-1 sm:size-11"
                >
                    <img
                        :src="branding.logo_url || '/branding/logo'"
                        :alt="branding.brand_name || t('portal.brand_name')"
                        class="size-full object-contain"
                    />
                </span>
                <span class="min-w-0">
                    <strong class="block truncate text-sm leading-none sm:text-base">{{
                        t('portal.brand_name')
                    }}</strong>
                    <small
                        class="hidden font-mono text-[9px] tracking-[0.22em] text-indigo-200 uppercase sm:block"
                        >{{ t('portal.network_label') }}</small
                    >
                </span>
            </Link>
            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                <Link
                    :href="`/${locale}/wiki`"
                    class="rounded-xl px-2 py-2 text-xs font-bold text-indigo-100 transition hover:bg-white/10 sm:px-3 sm:py-2.5"
                    >{{ t('wiki.nav_label') }}</Link
                >
                <Link
                    v-if="isGlobalAdministrator"
                    :href="dashboard()"
                    class="rounded-xl bg-white px-2.5 py-2 text-xs font-black text-indigo-950 transition hover:bg-indigo-50 sm:px-4 sm:py-2.5"
                    >{{ t('portal.open_dashboard') }}</Link
                >
                <a
                    v-else-if="userChurchUrl"
                    :href="userChurchUrl"
                    :data-church-id="userChurchId"
                    class="rounded-xl bg-white px-2.5 py-2 text-xs font-black text-indigo-950 transition hover:bg-indigo-50 sm:px-4 sm:py-2.5"
                    >{{ t('portal.open_my_church') }}</a
                >
                <UserAccountButton
                    v-if="isAuthenticated"
                    variant="header"
                    :show-name="false"
                    trigger-class="h-9 px-1.5 sm:h-10"
                />
                <template v-else>
                    <Link
                        :href="login({ query: { redirect: page.url } })"
                        class="rounded-xl px-2 py-2 text-xs font-bold text-indigo-100 hover:bg-white/10 sm:px-4 sm:py-2.5"
                        >{{ t('nav.login') }}</Link
                    >
                    <Link
                        :href="register()"
                        class="rounded-xl bg-white px-2.5 py-2 text-xs font-black text-indigo-950 transition hover:bg-indigo-50 sm:px-4 sm:py-2.5"
                        >{{ t('portal.create_account') }}</Link
                    >
                </template>
            </div>
        </div>
    </header>
</template>
