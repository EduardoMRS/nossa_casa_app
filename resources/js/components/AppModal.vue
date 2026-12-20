<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { computed, useSlots } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { modalSizeClass } from '@/lib/modal';
import type { ModalSize } from '@/lib/modal';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        size?: ModalSize;
        scrollable?: boolean;
        showCloseButton?: boolean;
        intent?: 'default' | 'danger' | 'success';
        contentClass?: HTMLAttributes['class'];
        headerClass?: HTMLAttributes['class'];
    }>(),
    {
        description: undefined,
        size: 'md',
        scrollable: false,
        showCloseButton: true,
        intent: 'default',
        contentClass: undefined,
        headerClass: undefined,
    },
);

const open = defineModel<boolean>('open', { required: true });
const slots = useSlots();
const intentBorderClass = computed(() => {
    if (props.intent === 'danger') {
        return 'border-t-4 border-t-destructive';
    }
    if (props.intent === 'success') {
        return 'border-t-4 border-t-emerald-500';
    }
    return '';
});
const contentClasses = computed(() =>
    cn(
        'rounded-2xl shadow-xl',
        modalSizeClass(props.size),
        intentBorderClass.value,
        props.contentClass,
    ),
);
</script>

<template>
    <Dialog v-model:open="open" class="z-1000">
        <DialogScrollContent
            v-if="scrollable"
            :class="contentClasses"
            :show-close-button="showCloseButton"
        >
            <DialogHeader
                :class="cn('border-b border-border/70 pb-3 pr-8', headerClass)"
            >
                <DialogTitle class="text-base font-black tracking-tight sm:text-lg"
                    ><slot name="title">{{ title }}</slot></DialogTitle
                >
                <DialogDescription
                    v-if="description || slots.description"
                    class="text-xs leading-relaxed"
                >
                    <slot name="description">{{ description }}</slot>
                </DialogDescription>
            </DialogHeader>

            <div class="-mx-1 min-h-0 flex-1 overflow-y-auto px-1 py-1">
                <slot />
            </div>

            <DialogFooter
                v-if="slots.footer"
                class="flex-col-reverse gap-2 border-t border-border/70 pt-3 sm:flex-row sm:justify-end"
            >
                <slot name="footer" />
            </DialogFooter>
        </DialogScrollContent>

        <DialogContent
            v-else
            :class="contentClasses"
            :show-close-button="showCloseButton"
        >
            <DialogHeader :class="cn('pr-8', headerClass)">
                <DialogTitle class="text-base font-black tracking-tight sm:text-lg"
                    ><slot name="title">{{ title }}</slot></DialogTitle
                >
                <DialogDescription v-if="description || slots.description">
                    <slot name="description">{{ description }}</slot>
                </DialogDescription>
            </DialogHeader>

            <slot />

            <DialogFooter
                v-if="slots.footer"
                class="flex-col-reverse gap-2 sm:flex-row sm:justify-end"
            >
                <slot name="footer" />
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
