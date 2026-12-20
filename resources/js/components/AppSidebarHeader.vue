<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import NavUser from '@/components/NavUser.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="sticky top-0 z-30 flex h-13 min-w-0 shrink-0 items-center gap-2 border-b border-indigo-950 bg-[#342f87] px-2.5 text-white shadow-sm transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:h-14 sm:px-4 md:h-16 md:px-6"
    >
        <div class="flex min-w-0 flex-1 items-center gap-1.5 overflow-hidden sm:gap-2">
            <SidebarTrigger
                class="-ml-0.5 size-9 text-white hover:bg-indigo-800 hover:text-white"
            />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <div class="min-w-0 truncate">
                    <Breadcrumbs :breadcrumbs="breadcrumbs" />
                </div>
            </template>
        </div>
        <div class="ml-auto flex items-center gap-2">
            <NavUser />
        </div>
    </header>
</template>
