<script setup lang="ts">
import { useSidebar } from '@/components/ui/sidebar';
import UserAccountButton from '@/components/UserAccountButton.vue';

const { isMobile, state } = useSidebar();
</script>

<template>
    <UserAccountButton
        variant="sidebar"
        :show-name="!isMobile"
        :show-chevron="!isMobile"
        :side="isMobile ? 'bottom' : state === 'collapsed' ? 'left' : 'bottom'"
        data-test="sidebar-menu-button"
    />
</template>
