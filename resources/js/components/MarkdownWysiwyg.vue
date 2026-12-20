<script setup lang="ts">
import { Code2, Loader2, Upload, Video } from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AppModal from '@/components/AppModal.vue';
import ImageCropModal from '@/components/ImageCropModal.vue';
import { useI18n } from '@/lib/i18n';
import '@toast-ui/editor/dist/toastui-editor.css';

type Props = {
    modelValue: string;
    height?: string;
};

const props = withDefaults(defineProps<Props>(), {
    modelValue: '',
    height: '360px',
});

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const root = ref<HTMLElement | null>(null);
const { t } = useI18n();
const pickerOpen = ref(false);
const loadingEmbeds = ref(false);
const uploadingMedia = ref(false);
const activeType = ref<
    'upload' | 'video' | 'html' | 'media' | 'form' | 'post' | 'event' | 'library'
>('upload');
const search = ref('');
const category = ref('');
const videoUrl = ref('');
const customHtml = ref('');

const pendingCropFile = ref<File | null>(null);
const cropModalOpen = ref(false);

type EmbedItem = {
    id: string;
    title: string;
    description?: string | null;
    url?: string;
    mimetype?: string;
    categories?: Array<{ id: string; name: string }>;
};
type EditorInstance = {
    getMarkdown: () => string;
    setMarkdown: (value: string) => void;
    insertText: (value: string) => void;
    destroy: () => void;
};
const embeds = ref<Record<string, EmbedItem[]>>({
    form: [],
    media: [],
    post: [],
    event: [],
    library: [],
});
let editor: EditorInstance | null = null;

const isCollectionTab = computed(() =>
    ['form', 'media', 'post', 'event', 'library'].includes(activeType.value),
);

const categories = computed(() => {
    const names =
        embeds.value[activeType.value]
            ?.flatMap((item) => item.categories ?? [])
            .map((item) => item.name) ?? [];

    return [...new Set(names)].sort();
});
const filteredItems = computed(() =>
    (embeds.value[activeType.value] ?? []).filter((item) => {
        const matchesSearch = `${item.title} ${item.description ?? ''}`
            .toLocaleLowerCase()
            .includes(search.value.toLocaleLowerCase());
        const matchesCategory =
            !category.value ||
            item.categories?.some(
                (itemCategory) => itemCategory.name === category.value,
            );

        return matchesSearch && matchesCategory;
    }),
);

const syncFromEditor = () => {
    if (!editor) {
        return;
    }

    emit('update:modelValue', editor.getMarkdown());
};

const uploadEditorFile = async (
    file: File,
): Promise<{ id: string; url: string; mimetype: string; title: string; embed_token: string } | null> => {
    uploadingMedia.value = true;
    try {
        const payload = new FormData();
        payload.append('file', file);
        const response = await axios.post('/api/editor/media', payload);
        return response.data;
    } catch {
        toast.error(t('editor.embeds.upload_error'));
        return null;
    } finally {
        uploadingMedia.value = false;
    }
};

const handleDirectUploadChange = async (event: Event): Promise<void> => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    if (file.type.startsWith('image/')) {
        pendingCropFile.value = file;
        cropModalOpen.value = true;
        return;
    }

    const uploaded = await uploadEditorFile(file);
    if (uploaded) {
        editor?.insertText(`\n${uploaded.embed_token}\n`);
        pickerOpen.value = false;
    }
};

const applyCroppedUpload = async (editedFile: File): Promise<void> => {
    const uploaded = await uploadEditorFile(editedFile);
    if (uploaded) {
        cropModalOpen.value = false;
        pendingCropFile.value = null;
        editor?.insertText(`\n${uploaded.embed_token}\n`);
        pickerOpen.value = false;
    }
};

const insertVideoEmbed = (): void => {
    const trimmed = videoUrl.value.trim();
    if (!trimmed) {
        return;
    }

    editor?.insertText(`\n[[video:${trimmed}]]\n`);
    videoUrl.value = '';
    pickerOpen.value = false;
};

const insertCustomHtml = (): void => {
    const trimmed = customHtml.value.trim();
    if (!trimmed) {
        return;
    }

    editor?.insertText(`\n\n${trimmed}\n\n`);
    customHtml.value = '';
    pickerOpen.value = false;
};

const openPicker = async (): Promise<void> => {
    pickerOpen.value = true;

    if (Object.values(embeds.value).some((items) => items.length)) {
        return;
    }

    loadingEmbeds.value = true;

    try {
        const response = await axios.get('/api/content-embeds');
        const data = response.data as Record<string, EmbedItem[]>;
        embeds.value = {
            form: data.form ?? data.forms ?? [],
            media: data.media ?? [],
            post: data.post ?? data.posts ?? [],
            event: data.event ?? data.events ?? [],
            library: data.library ?? [],
        };
    } finally {
        loadingEmbeds.value = false;
    }
};

const insertEmbed = (item: EmbedItem): void => {
    editor?.insertText(`\n[[${activeType.value}:${item.id}]]\n`);
    pickerOpen.value = false;
};

onMounted(async () => {
    if (!root.value) {
        return;
    }

    const { default: Editor } = await import('@toast-ui/editor');
    const embedButton = document.createElement('button');
    embedButton.type = 'button';
    embedButton.className =
        'toastui-editor-toolbar-icons content-embed-toolbar';
    embedButton.innerHTML = `
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <rect x="4" y="4" width="16" height="16" rx="3"></rect>
            <path d="M12 8v8M8 12h8"></path>
        </svg>
    `;
    embedButton.setAttribute('aria-label', t('editor.embeds.open'));
    embedButton.setAttribute('title', t('editor.embeds.open'));
    embedButton.addEventListener('click', openPicker);

    editor = new Editor({
        el: root.value,
        initialValue: props.modelValue,
        initialEditType: 'wysiwyg',
        previewStyle: 'vertical',
        usageStatistics: false,
        height: props.height,
        toolbarItems: [
            ['heading', 'bold', 'italic', 'strike'],
            ['hr', 'quote'],
            ['ul', 'ol', 'task', 'indent', 'outdent'],
            ['table', 'image', 'link'],
            ['code', 'codeblock'],
            [
                {
                    name: 'contentEmbed',
                    tooltip: t('editor.embeds.open'),
                    el: embedButton,
                },
            ],
        ],
        hooks: {
            addImageBlobHook: async (
                blob: Blob | File,
                callback: (url: string, altText?: string) => void,
            ) => {
                const file =
                    blob instanceof File
                        ? blob
                        : new File([blob], 'editor-image.png', {
                              type: blob.type || 'image/png',
                          });
                const uploaded = await uploadEditorFile(file);
                if (uploaded) {
                    callback(`${uploaded.url}#media=${uploaded.id}`, uploaded.title || '');
                }
            },
        },
        events: {
            change: syncFromEditor,
        },
    });
});

watch(
    () => props.modelValue,
    (value) => {
        if (!editor) {
            return;
        }

        const markdown = editor.getMarkdown();

        if (value !== markdown) {
            editor.setMarkdown(value || '');
        }
    },
);

onBeforeUnmount(() => {
    editor?.destroy();
    editor = null;
});
</script>

<template>
    <div class="markdown-wysiwyg overflow-hidden rounded-xl border border-border bg-card">
        <div ref="root" />
        <AppModal
            v-model:open="pickerOpen"
            :title="t('editor.embeds.title')"
            :description="t('editor.embeds.description')"
            size="xl"
            scrollable
            content-class="max-h-[88dvh] overflow-hidden p-0"
            header-class="p-4 pb-0 sm:p-5 sm:pb-0"
        >
            <div class="border-b border-border px-4 pt-3 sm:px-5 sm:pt-4">
                <nav class="flex gap-1.5 overflow-x-auto pb-1 sm:gap-2">
                    <button
                        v-for="type in [
                            'upload',
                            'video',
                            'html',
                            'media',
                            'form',
                            'post',
                            'event',
                            'library',
                        ] as const"
                        :key="type"
                        type="button"
                        class="min-h-9 shrink-0 rounded-t-lg px-3 py-2 text-xs font-bold transition-colors sm:px-4 sm:text-sm"
                        :class="
                            activeType === type
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted text-muted-foreground hover:bg-accent hover:text-accent-foreground'
                        "
                        @click="
                            activeType = type;
                            category = '';
                        "
                    >
                        {{ t(`editor.embeds.types.${type}`) }}
                    </button>
                </nav>
            </div>

            <div v-if="activeType === 'upload'" class="space-y-4 p-4 sm:p-5">
                <p class="text-xs leading-relaxed text-muted-foreground sm:text-sm">
                    {{ t('editor.embeds.upload_hint') }}
                </p>
                <label
                    class="flex min-h-36 cursor-pointer flex-col items-center justify-center gap-3 rounded-2xl border-2 border-dashed border-border bg-muted/20 p-6 text-center transition hover:border-primary hover:bg-primary/5"
                >
                    <Loader2
                        v-if="uploadingMedia"
                        class="size-8 animate-spin text-primary"
                    />
                    <Upload v-else class="size-8 text-primary" />
                    <span class="text-sm font-bold text-foreground">
                        {{
                            uploadingMedia
                                ? t('editor.embeds.uploading')
                                : t('editor.embeds.upload_action')
                        }}
                    </span>
                    <input
                        type="file"
                        accept="image/*,video/mp4,video/webm,video/quicktime,video/ogg"
                        class="hidden"
                        :disabled="uploadingMedia"
                        @change="handleDirectUploadChange"
                    />
                </label>
            </div>

            <form
                v-else-if="activeType === 'video'"
                class="space-y-4 p-4 sm:p-5"
                @submit.prevent="insertVideoEmbed"
            >
                <label class="block text-xs font-bold text-foreground">
                    {{ t('editor.embeds.video_url_label') }}
                    <input
                        v-model="videoUrl"
                        type="url"
                        required
                        class="mt-1.5 h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground"
                        :placeholder="t('editor.embeds.video_url_placeholder')"
                    />
                </label>
                <button
                    type="submit"
                    class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90"
                >
                    <Video class="size-4" />
                    {{ t('editor.embeds.insert_video') }}
                </button>
            </form>

            <form
                v-else-if="activeType === 'html'"
                class="space-y-4 p-4 sm:p-5"
                @submit.prevent="insertCustomHtml"
            >
                <label class="block text-xs font-bold text-foreground">
                    {{ t('editor.embeds.html_label') }}
                    <textarea
                        v-model="customHtml"
                        rows="6"
                        required
                        class="mt-1.5 w-full rounded-xl border border-input bg-background p-3 font-mono text-xs text-foreground"
                    />
                </label>
                <p class="text-xs text-muted-foreground">
                    {{ t('editor.embeds.html_hint') }}
                </p>
                <button
                    type="submit"
                    class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90"
                >
                    <Code2 class="size-4" />
                    {{ t('editor.embeds.insert_html') }}
                </button>
            </form>

            <template v-else-if="isCollectionTab">
                <div
                    class="grid gap-3 border-b border-border bg-muted/30 p-4 sm:grid-cols-2 sm:p-5"
                >
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="t('editor.embeds.search')"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                    />
                    <select
                        v-if="categories.length"
                        v-model="category"
                        class="h-10 rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                    >
                        <option value="">
                            {{ t('editor.embeds.all_categories') }}
                        </option>
                        <option
                            v-for="name in categories"
                            :key="name"
                            :value="name"
                        >
                            {{ name }}
                        </option>
                    </select>
                </div>
                <div
                    class="grid max-h-[50vh] gap-3 overflow-y-auto p-4 sm:grid-cols-2 sm:p-5"
                >
                    <p
                        v-if="loadingEmbeds"
                        class="col-span-full text-sm text-muted-foreground"
                    >
                        {{ t('a11y.loading') }}
                    </p>
                    <button
                        v-for="item in filteredItems"
                        :key="item.id"
                        type="button"
                        class="flex gap-3 rounded-xl border border-border bg-background p-3 text-left transition hover:border-primary hover:bg-accent"
                        @click="insertEmbed(item)"
                    >
                        <img
                            v-if="item.url && item.mimetype?.startsWith('image/')"
                            :src="item.url"
                            :alt="item.title"
                            class="h-16 w-20 shrink-0 rounded object-cover"
                        />
                        <span class="min-w-0">
                            <strong class="block truncate text-sm">{{
                                item.title
                            }}</strong>
                            <span
                                class="mt-1 line-clamp-2 text-xs text-muted-foreground"
                                >{{ item.description }}</span
                            >
                        </span>
                    </button>
                    <p
                        v-if="!loadingEmbeds && !filteredItems.length"
                        class="col-span-full rounded-xl bg-muted p-5 text-sm text-muted-foreground"
                    >
                        {{ t('editor.embeds.empty') }}
                    </p>
                </div>
            </template>
        </AppModal>

        <ImageCropModal
            v-model:open="cropModalOpen"
            :file="pendingCropFile"
            :saving="uploadingMedia"
            @apply="applyCroppedUpload"
        />
    </div>
</template>

<style scoped>
:deep(.toastui-editor-toolbar-group) {
    align-items: center;
}

:deep(.content-embed-toolbar) {
    display: inline-flex !important;
    width: 32px !important;
    height: 32px !important;
    margin: 3px !important;
    padding: 0 !important;
    align-items: center;
    justify-content: center;
    border: 0;
    background: transparent !important;
    color: #475569;
    vertical-align: middle;
}

:deep(.content-embed-toolbar svg) {
    width: 19px;
    height: 19px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.8;
    stroke-linecap: round;
    stroke-linejoin: round;
}

:deep(.content-embed-toolbar:hover),
:deep(.content-embed-toolbar:focus-visible) {
    border-radius: 6px;
    background: #eef2ff !important;
    color: #4338ca;
}

:deep(.toastui-editor-dropdown-toolbar .content-embed-toolbar) {
    margin: 0 !important;
}
</style>
