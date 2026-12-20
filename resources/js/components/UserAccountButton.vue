<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ChevronsUpDown, CircleAlert } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import type { User } from '@/types';

const props = withDefaults(
    defineProps<{
        variant?: 'header' | 'sidebar' | 'mobile-full';
        showName?: boolean;
        showEmail?: boolean;
        showChevron?: boolean;
        side?: 'top' | 'right' | 'bottom' | 'left';
        triggerClass?: string;
        contentClass?: string;
        dataTest?: string;
    }>(),
    {
        variant: 'header',
        showName: true,
        showEmail: false,
        showChevron: false,
        side: 'bottom',
        triggerClass: undefined,
        contentClass: undefined,
        dataTest: 'user-account-button',
    },
);

const page = usePage();
const { t } = useI18n();
const user = computed<User | null>(() => (page.props.auth?.user as User | null) ?? null);
const isForeignChurch = computed(
    () =>
        (page.props.churchContext as { isForeignChurch?: boolean } | undefined)
            ?.isForeignChurch === true,
);

const defaultTriggerClass = computed(() => {
    if (props.variant === 'mobile-full') {
        return 'h-auto w-full justify-start gap-3 rounded-xl border border-white/15 bg-white/5 px-3 py-2.5 text-white hover:bg-white/10 hover:text-white';
    }

    if (props.variant === 'sidebar') {
        return 'h-10 gap-2 rounded-full border border-white/15 bg-white/5 px-2 text-white hover:bg-white/15 hover:text-white';
    }

    return 'h-10 gap-2 rounded-full border border-white/20 bg-white/5 pr-1 pl-2.5 text-white hover:bg-white/15 hover:text-white';
});
</script>

<template>
    <DropdownMenu v-if="user">
        <DropdownMenuTrigger :as-child="true">
            <Button
                variant="ghost"
                :data-test="dataTest"
                :class="cn(defaultTriggerClass, triggerClass)"
            >
                <UserInfo
                    :user="user"
                    :show-name="showName"
                    :show-email="showEmail"
                    :first-name-only="true"
                    :avatar-on-right="true"
                >
                    <template #before-avatar>
                        <CircleAlert
                            v-if="isForeignChurch"
                            class="size-4 shrink-0 text-sky-300"
                            :aria-label="t('membership.foreign_indicator')"
                        />
                    </template>
                </UserInfo>
                <ChevronsUpDown
                    v-if="showChevron"
                    class="ml-auto size-4 shrink-0 opacity-80"
                />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="end"
            :side="side"
            :side-offset="4"
            :class="
                cn(
                    variant === 'mobile-full'
                        ? 'w-[calc(100vw-1.5rem)] max-w-sm rounded-xl'
                        : 'min-w-56 rounded-xl',
                    contentClass,
                )
            "
        >
            <UserMenuContent :user="user" />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
