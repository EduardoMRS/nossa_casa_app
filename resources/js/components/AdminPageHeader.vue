<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

defineProps<{
    kicker: string;
    title: string;
    description: string;
    backHref?: string;
    backLabel?: string;
}>();
</script>

<template>
    <header
        class="flex flex-col justify-between gap-4 rounded-2xl border border-primary/25 bg-primary p-4 text-primary-foreground shadow-sm sm:p-6 md:flex-row md:items-end md:gap-5 md:p-7"
    >
        <div class="min-w-0">
            <Link
                v-if="backHref"
                :href="backHref"
                class="mb-2.5 inline-flex min-h-8 items-center gap-1.5 text-xs font-bold text-primary-foreground/80 transition hover:text-primary-foreground"
            >
                <ArrowLeft class="size-4 shrink-0" />
                <span>{{ backLabel }}</span>
            </Link>
            <p
                class="font-mono text-[10px] font-bold tracking-[0.2em] text-primary-foreground/75 uppercase"
            >
                {{ kicker }}
            </p>
            <h1
                class="mt-1.5 text-xl leading-tight font-black tracking-tight break-words sm:mt-2 sm:text-2xl md:text-3xl"
            >
                {{ title }}
            </h1>
            <p
                class="mt-1.5 max-w-3xl text-xs leading-relaxed text-primary-foreground/85 sm:mt-2 sm:text-sm"
            >
                {{ description }}
            </p>
        </div>
        <div
            v-if="$slots.default"
            class="flex w-full flex-wrap items-center gap-2 sm:w-auto [&>a]:min-h-10 [&>a]:flex-1 [&>a]:justify-center sm:[&>a]:flex-none [&>button]:min-h-10 [&>button]:flex-1 [&>button]:justify-center sm:[&>button]:flex-none"
        >
            <slot />
        </div>
    </header>
</template>
