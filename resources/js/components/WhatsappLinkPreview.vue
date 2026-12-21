<script lang="ts">
type LinkPreviewData = {
    url: string;
    domain?: string;
    title?: string | null;
    description?: string | null;
    image?: string | null;
    site_name?: string | null;
    has_preview?: boolean;
};

const previewCache = new Map<string, LinkPreviewData | null>();
const inFlightRequests = new Map<string, Promise<LinkPreviewData | null>>();
</script>

<script setup lang="ts">
import axios from 'axios';
import { ref, watch } from 'vue';

const props = defineProps<{
    url: string;
}>();

const preview = ref<LinkPreviewData | null>(null);

const fetchPreview = async (targetUrl: string): Promise<void> => {
    if (!targetUrl) {
        preview.value = null;
        return;
    }

    if (previewCache.has(targetUrl)) {
        preview.value = previewCache.get(targetUrl) ?? null;
        return;
    }

    let requestPromise = inFlightRequests.get(targetUrl);
    if (!requestPromise) {
        requestPromise = axios
            .get<LinkPreviewData>('/api/whatsapp/link-preview', {
                params: { url: targetUrl },
            })
            .then(({ data }) => {
                const value = data?.has_preview ? data : null;
                previewCache.set(targetUrl, value);
                return value;
            })
            .catch(() => {
                previewCache.set(targetUrl, null);
                return null;
            })
            .finally(() => {
                inFlightRequests.delete(targetUrl);
            });
        inFlightRequests.set(targetUrl, requestPromise);
    }

    preview.value = await requestPromise;
};

watch(
    () => props.url,
    (nextUrl) => {
        void fetchPreview(nextUrl);
    },
    { immediate: true },
);
</script>

<template>
    <a
        v-if="preview"
        :href="preview.url"
        target="_blank"
        rel="noopener noreferrer"
        class="mb-2 flex overflow-hidden rounded-xl border border-current/15 bg-black/5 text-left transition hover:bg-black/10 dark:bg-white/5 dark:hover:bg-white/10"
    >
        <img
            v-if="preview.image"
            :src="preview.image"
            :alt="preview.title || preview.domain || ''"
            class="h-20 w-20 shrink-0 object-cover"
            loading="lazy"
        />
        <div class="flex min-w-0 flex-1 flex-col justify-center gap-0.5 px-2.5 py-2">
            <p
                v-if="preview.title"
                class="line-clamp-1 text-xs font-bold leading-snug"
            >
                {{ preview.title }}
            </p>
            <p
                v-if="preview.description"
                class="line-clamp-2 text-[11px] leading-snug opacity-80"
            >
                {{ preview.description }}
            </p>
            <p class="truncate text-[10px] font-medium uppercase tracking-wide opacity-60">
                {{ preview.site_name || preview.domain }}
            </p>
        </div>
    </a>
</template>
