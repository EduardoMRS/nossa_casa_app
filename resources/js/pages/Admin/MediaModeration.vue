<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    Check,
    Crop,
    Image,
    Pencil,
    Plus,
    Tags,
    Trash2,
    Upload,
} from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import CategoryManagerModal from '@/components/CategoryManagerModal.vue';
import type { ManagedCategory } from '@/components/CategoryManagerModal.vue';
import CategorySelector from '@/components/CategorySelector.vue';
import ImageCropModal from '@/components/ImageCropModal.vue';
import ImageCropRotateEditor from '@/components/ImageCropRotateEditor.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type MediaItem = {
    id: string;
    title: string | null;
    original_filename: string | null;
    description: string | null;
    file_path: string | null;
    preview_url: string | null;
    mimetype: string | null;
    size: number | null;
    gallery: boolean;
    status: string;
    created_at: string | null;
    uploader: { first_name: string; last_name: string } | null;
    category_ids: string[];
};
type ActionItem = { label: string; href: string };
type StatItem = { label: string; value: number };
defineProps<{
    title: string;
    subtitle: string;
    description: string;
    stats: StatItem[];
    actions: ActionItem[];
    media: MediaItem[];
    categories: ManagedCategory[];
}>();
const { t } = useI18n();
const returnUrl = computed(
    () =>
        new URLSearchParams(window.location.search).get('return_to') ||
        '/dashboard',
);
const { confirm } = useConfirmDialog();
const editorOpen = ref(false);
const categoriesOpen = ref(false);
const selected = ref<MediaItem | null>(null);
const sourceType = ref<'url' | 'file'>('file');
const fileUrl = ref('');
const selectedFile = ref<File | null>(null);
const selectedFiles = ref<File[]>([]);
const uploadedFileIndexes = ref<number[]>([]);
const localPreview = ref('');
const mediaTitle = ref('');
const mediaDescription = ref('');
const gallery = ref(true);
const status = ref('pending');
const categoryIds = ref<string[]>([]);
const processing = ref(false);
const errors = ref<Record<string, string>>({});

const savedCropOpen = ref(false);
const savedCropTarget = ref<MediaItem | null>(null);
const savedCropSaving = ref(false);
const mediaCacheVersion = ref<Record<string, number>>({});

const isImageMedia = (item: MediaItem | null): boolean =>
    Boolean(item?.mimetype?.toLowerCase().startsWith('image/'));

const versionedUrl = (item: MediaItem): string | null => {
    if (!item.preview_url) {
        return null;
    }

    const version = mediaCacheVersion.value[item.id];
    if (!version) {
        return item.preview_url;
    }

    const separator = item.preview_url.includes('?') ? '&' : '?';
    return `${item.preview_url}${separator}v=${version}`;
};

const savedCropSrc = computed(() => {
    const target = savedCropTarget.value;
    if (!target) {
        return null;
    }

    const version = mediaCacheVersion.value[target.id] ?? 0;
    return `/api/media/${target.id}/source?v=${version}`;
});

const openSavedCrop = (item: MediaItem): void => {
    if (!isImageMedia(item)) {
        return;
    }

    savedCropTarget.value = item;
    savedCropOpen.value = true;
};

const saveCroppedExistingImage = async (editedFile: File): Promise<void> => {
    const target = savedCropTarget.value;
    if (!target) {
        return;
    }

    savedCropSaving.value = true;

    try {
        const payload = new FormData();
        payload.append('file', editedFile);

        const response = await axios.post(`/api/media/${target.id}/image`, payload);
        const updated = response.data as Partial<MediaItem>;
        const stamp = Date.now();
        mediaCacheVersion.value = {
            ...mediaCacheVersion.value,
            [target.id]: stamp,
        };

        if (selected.value?.id === target.id) {
            selected.value = {
                ...selected.value,
                file_path: updated.file_path ?? selected.value.file_path,
                preview_url: updated.preview_url ?? selected.value.preview_url,
                mimetype: updated.mimetype ?? selected.value.mimetype,
                size: updated.size ?? selected.value.size,
            };
        }

        savedCropOpen.value = false;
        toast.success(t('media_editor.saved'));
        router.reload({ only: ['media'] });
    } catch {
        toast.error(t('media_editor.save_error'));
    } finally {
        savedCropSaving.value = false;
    }
};

const isBulkUpload = computed(
    () =>
        !selected.value &&
        sourceType.value === 'file' &&
        selectedFiles.value.length > 1,
);
const preview = computed(
    () =>
        localPreview.value ||
        (sourceType.value === 'url' ? fileUrl.value : '') ||
        (selected.value ? versionedUrl(selected.value) || '' : ''),
);
const previewKind = computed<'image' | 'video' | 'pdf'>(() => {
    const type = selectedFile.value?.type || selected.value?.mimetype || '';

    if (type.startsWith('video/')) {
        return 'video';
    }

    if (type === 'application/pdf' || preview.value.match(/\.pdf(\?.*)?$/i)) {
        return 'pdf';
    }

    return 'image';
});

const revokePreview = (): void => {
    if (localPreview.value) {
        URL.revokeObjectURL(localPreview.value);
    }

    localPreview.value = '';
};

watch(selectedFiles, (files) => {
    const first = files[0] ?? null;
    selectedFile.value = first;
    revokePreview();

    if (first) {
        localPreview.value = URL.createObjectURL(first);
    }
});

const openUpload = (): void => {
    selected.value = null;
    sourceType.value = 'file';
    fileUrl.value = '';
    selectedFile.value = null;
    selectedFiles.value = [];
    uploadedFileIndexes.value = [];
    mediaTitle.value = '';
    mediaDescription.value = '';
    gallery.value = true;
    status.value = 'pending';
    categoryIds.value = [];
    errors.value = {};
    revokePreview();
    editorOpen.value = true;
};
const openEditor = (item: MediaItem): void => {
    selected.value = item;
    sourceType.value = item.file_path?.startsWith('http') ? 'url' : 'file';
    fileUrl.value = item.file_path?.startsWith('http') ? item.file_path : '';
    selectedFile.value = null;
    selectedFiles.value = [];
    uploadedFileIndexes.value = [];
    mediaTitle.value = item.title ?? '';
    mediaDescription.value = item.description ?? '';
    gallery.value = item.gallery;
    status.value = item.status;
    categoryIds.value = [...item.category_ids];
    errors.value = {};
    revokePreview();
    editorOpen.value = true;
};
const chooseFile = (event: Event): void => {
    const files = Array.from((event.target as HTMLInputElement).files ?? []);
    uploadedFileIndexes.value = [];
    selectedFiles.value = files;
};
const changeSource = (): void => {
    selectedFile.value = null;
    selectedFiles.value = [];
    uploadedFileIndexes.value = [];
    revokePreview();
};
const uploadMultiple = async (): Promise<void> => {
    const failedIndexes: number[] = [];

    for (const [index, file] of selectedFiles.value.entries()) {
        if (uploadedFileIndexes.value.includes(index)) {
            continue;
        }

        const payload = new FormData();
        payload.append('file', file);
        payload.append('gallery', gallery.value ? '1' : '0');
        categoryIds.value.forEach((categoryId) =>
            payload.append('category_ids[]', categoryId),
        );

        try {
            await axios.post('/api/media', payload);
            uploadedFileIndexes.value = [...uploadedFileIndexes.value, index];
        } catch {
            failedIndexes.push(index);
        }
    }

    if (failedIndexes.length > 0) {
        errors.value = {
            bulk: t('admin.media.bulk_error', {
                uploaded: uploadedFileIndexes.value.length,
                total: selectedFiles.value.length,
            }),
        };

        return;
    }

    editorOpen.value = false;
    router.visit(returnUrl.value);
};
const save = async (): Promise<void> => {
    processing.value = true;

    if (isBulkUpload.value) {
        errors.value = {};

        try {
            await uploadMultiple();
        } finally {
            processing.value = false;
        }

        return;
    }

    const payload: Record<string, any> = {
        title: mediaTitle.value || null,
        description: mediaDescription.value || null,
        gallery: gallery.value,
        status: status.value,
        category_ids: categoryIds.value,
    };

    if (!selected.value) {
        if (sourceType.value === 'url' && fileUrl.value.trim()) {
            payload.file_path = fileUrl.value.trim();
        }

        if (sourceType.value === 'file' && selectedFile.value) {
            payload.file = selectedFile.value;
        }
    }

    const options = {
        forceFormData: true,
        preserveScroll: true,
        onError: (value: Record<string, string>) => {
            errors.value = value;
        },
        onSuccess: () => {
            editorOpen.value = false;
            router.visit(returnUrl.value);
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    if (selected.value) {
        router.put(`/api/media/${selected.value.id}`, payload, options);
    } else {
        router.post('/api/media', payload, options);
    }
};
const remove = async (item: MediaItem): Promise<void> => {
    if (
        await confirm({
            message: t('admin.media.delete_confirm'),
            confirmLabel: t('actions.delete'),
            intent: 'danger',
        })
    ) {
        router.delete(`/api/media/${item.id}`, { preserveScroll: true });
    }
};
const moderate = (item: MediaItem, value: 'approved' | 'rejected'): void =>
    router.put(
        `/api/admin/media/${item.id}/status`,
        { status: value },
        { preserveScroll: true },
    );
onBeforeUnmount(revokePreview);
</script>

<template>
    <Head :title="t('admin.media.title')" />
    <main class="min-h-screen bg-background p-3 text-foreground sm:p-4 md:p-8">
        <div class="mx-auto max-w-7xl space-y-4 sm:space-y-6">
            <AdminPageHeader
                :kicker="t('admin.media.subtitle')"
                :title="t('admin.media.title')"
                :description="t('admin.media.description')"
                :back-href="returnUrl"
                :back-label="t('nav.back')"
            >
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl border border-primary-foreground/30 px-3.5 py-2.5 text-xs font-black text-primary-foreground transition hover:bg-primary-foreground/10 sm:px-4 sm:text-sm"
                    @click="categoriesOpen = true"
                >
                    <Tags class="size-4 shrink-0" />
                    <span>{{ t('admin.categories.title') }}</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-3.5 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:px-4 sm:text-sm"
                    @click="openUpload"
                >
                    <Upload class="size-4 shrink-0" />
                    <span>{{ t('admin.media.new') }}</span>
                </button>
            </AdminPageHeader>

            <section class="grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-4">
                <article
                    v-for="stat in stats"
                    :key="stat.label"
                    class="rounded-2xl border border-border bg-card p-3.5 text-card-foreground shadow-sm sm:p-4"
                >
                    <p
                        class="truncate text-[11px] font-bold tracking-wider text-muted-foreground uppercase sm:text-xs"
                    >
                        {{ stat.label }}
                    </p>
                    <p class="mt-1.5 text-2xl font-black sm:mt-2 sm:text-3xl">
                        {{ stat.value }}
                    </p>
                </article>
            </section>

            <section
                class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4"
            >
                <article
                    v-for="item in media"
                    :key="item.id"
                    class="group overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm"
                >
                    <button
                        type="button"
                        class="relative block aspect-square w-full overflow-hidden bg-muted"
                        @click="openEditor(item)"
                    >
                        <video
                            v-if="
                                versionedUrl(item) &&
                                item.mimetype?.startsWith('video/')
                            "
                            :src="versionedUrl(item)!"
                            muted
                            class="h-full w-full object-cover"
                        />
                        <img
                            v-else-if="versionedUrl(item)"
                            :src="versionedUrl(item)!"
                            class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                        />
                        <Image
                            v-else
                            class="absolute inset-0 m-auto size-10 text-muted-foreground/40"
                        />
                        <span
                            class="absolute top-2.5 left-2.5 rounded-full bg-slate-950/80 px-2.5 py-1 text-[10px] font-bold text-white uppercase"
                        >
                            {{ t(`admin.media.status.${item.status}`) }}
                        </span>
                        <span
                            v-if="item.gallery"
                            class="absolute top-2.5 right-2.5 rounded-full bg-emerald-500 p-1.5 text-white shadow-sm"
                        >
                            <Check class="size-3" />
                        </span>
                    </button>
                    <div class="p-3.5 sm:p-4">
                        <p class="truncate text-sm font-black">
                            {{ item.title ?? item.original_filename ?? item.file_path }}
                        </p>
                        <p class="mt-1 truncate text-xs text-muted-foreground">
                            {{ item.uploader?.first_name }}
                            {{ item.uploader?.last_name }}
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-1.5 sm:mt-4 sm:gap-2">
                            <button
                                type="button"
                                class="inline-flex min-h-9 flex-1 items-center justify-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-bold text-primary transition hover:bg-primary/10"
                                @click="openEditor(item)"
                            >
                                <Pencil class="size-3.5 shrink-0" />
                                <span>{{ t('actions.edit') }}</span>
                            </button>
                            <button
                                v-if="isImageMedia(item)"
                                type="button"
                                class="inline-flex min-h-9 items-center justify-center gap-1 rounded-lg border border-primary/30 bg-primary/10 px-2.5 py-1.5 text-xs font-bold text-primary transition hover:bg-primary/20"
                                :title="t('media_editor.edit')"
                                @click="openSavedCrop(item)"
                            >
                                <Crop class="size-3.5 shrink-0" />
                            </button>
                            <button
                                type="button"
                                class="inline-flex min-h-9 items-center justify-center rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1.5 text-xs font-bold text-emerald-700 transition hover:bg-emerald-500/20 dark:text-emerald-300"
                                @click="moderate(item, 'approved')"
                            >
                                {{ t('admin.media.approve') }}
                            </button>
                            <button
                                type="button"
                                class="grid size-9 shrink-0 place-items-center rounded-lg border border-destructive/30 text-destructive transition hover:bg-destructive/10"
                                :title="t('actions.delete')"
                                @click="remove(item)"
                            >
                                <Trash2 class="size-4" />
                            </button>
                        </div>
                    </div>
                </article>
                <button
                    type="button"
                    class="grid min-h-48 place-items-center rounded-2xl border-2 border-dashed border-border bg-card text-sm font-bold text-muted-foreground transition hover:border-primary hover:text-primary sm:min-h-64"
                    @click="openUpload"
                >
                    <span class="flex flex-col items-center gap-2.5">
                        <Plus class="size-7 sm:size-8" />
                        <span>{{ t('admin.media.new') }}</span>
                    </span>
                </button>
            </section>
        </div>

        <AppModal
            v-model:open="editorOpen"
            :title="mediaTitle || selected?.file_path || t('admin.media.crud')"
            :description="
                selected ? t('admin.media.edit') : t('admin.media.new')
            "
            size="xl"
            scrollable
        >
            <form class="contents space-y-5" @submit.prevent="save">
                <div class="flex flex-col gap-4 overflow-auto md:flex-row">
                    <div class="flex flex-col gap-2 md:min-w-[48%] md:max-w-[50%]">
                        <div
                            class="grid min-h-52 place-items-center overflow-hidden rounded-xl border border-border bg-muted sm:min-h-72"
                        >
                            <video
                                v-if="preview && previewKind === 'video'"
                                :src="preview"
                                controls
                                class="max-h-[40dvh] w-full sm:max-h-[28rem]"
                            />
                            <iframe
                                v-else-if="preview && previewKind === 'pdf'"
                                :src="preview"
                                class="h-[45dvh] w-full sm:h-[28rem]"
                            />
                            <img
                                v-else-if="preview"
                                :src="preview"
                                class="max-h-[40dvh] w-full object-contain sm:max-h-[28rem]"
                            />
                            <Image
                                v-else
                                class="size-16 text-muted-foreground/40"
                            />
                        </div>
                        <button
                            v-if="selected && isImageMedia(selected)"
                            type="button"
                            class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl border border-primary/30 bg-primary/10 px-4 py-2 text-xs font-bold text-primary transition hover:bg-primary/20"
                            @click="openSavedCrop(selected)"
                        >
                            <Crop class="size-4" />
                            <span>{{ t('media_editor.edit') }}</span>
                        </button>
                    </div>
                    <div class="flex-1 space-y-4 overflow-auto">
                        <div
                            v-if="selected"
                            class="rounded-xl border border-amber-300/60 bg-amber-50/80 p-3 dark:border-amber-500/30 dark:bg-amber-950/30"
                        >
                            <p
                                class="text-xs font-black text-amber-950 dark:text-amber-200"
                            >
                                {{ t('admin.media.original_source') }}
                            </p>
                            <p
                                class="mt-1 text-xs break-all text-amber-900 dark:text-amber-300"
                            >
                                {{ selected.file_path }}
                            </p>
                            <p
                                class="mt-2 text-xs text-amber-800 dark:text-amber-300/90"
                            >
                                {{ t('admin.media.source_locked') }}
                            </p>
                            <dl
                                class="mt-3 grid grid-cols-2 gap-2 text-[11px] text-amber-950 dark:text-amber-200"
                            >
                                <div>
                                    <dt class="font-bold">
                                        {{ t('admin.common.mimetype') }}
                                    </dt>
                                    <dd>{{ selected.mimetype || '—' }}</dd>
                                </div>
                                <div>
                                    <dt class="font-bold">
                                        {{ t('admin.media.size') }}
                                    </dt>
                                    <dd>{{ selected.size ?? '—' }}</dd>
                                </div>
                            </dl>
                        </div>
                        <template v-else>
                            <label class="block text-xs font-bold">
                                {{ t('admin.media.source') }}
                                <select
                                    v-model="sourceType"
                                    class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                                    @change="changeSource"
                                >
                                    <option value="file">
                                        {{ t('gallery.file') }}
                                    </option>
                                    <option value="url">
                                        {{ t('admin.common.url') }}
                                    </option>
                                </select>
                            </label>
                            <label class="block text-xs font-bold">
                                {{ t('admin.media.file_url') }}
                                <input
                                    v-if="sourceType === 'file'"
                                    type="file"
                                    accept="image/*,video/*,application/pdf"
                                    multiple
                                    class="mt-1 w-full rounded-lg border border-input bg-background p-2 text-sm text-foreground"
                                    @change="chooseFile"
                                />
                                <input
                                    v-else
                                    v-model="fileUrl"
                                    class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                                />
                            </label>
                            <ImageCropRotateEditor
                                v-if="sourceType === 'file' && selectedFiles.length"
                                v-model="selectedFiles"
                                :multiple="selectedFiles.length > 1"
                            />
                        </template>
                        <p
                            v-if="isBulkUpload"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('admin.media.files_selected', {
                                    count: selectedFiles.length,
                                })
                            }}
                        </p>
                        <p
                            v-for="message in errors"
                            :key="message"
                            class="text-xs text-destructive"
                        >
                            {{ message }}
                        </p>
                        <label
                            v-if="!isBulkUpload"
                            class="block text-xs font-bold"
                        >
                            {{ t('admin.media.record_title') }}
                            <input
                                v-model="mediaTitle"
                                maxlength="255"
                                class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                            />
                        </label>
                        <label
                            v-if="!isBulkUpload"
                            class="block text-xs font-bold"
                        >
                            {{ t('admin.media.record_description') }}
                            <textarea
                                v-model="mediaDescription"
                                maxlength="5000"
                                rows="4"
                                class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                            />
                        </label>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label
                                v-if="!isBulkUpload"
                                class="block text-xs font-bold"
                            >
                                {{ t('admin.common.status') }}
                                <select
                                    v-model="status"
                                    class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground"
                                >
                                    <option value="pending">
                                        {{ t('admin.media.status.pending') }}
                                    </option>
                                    <option value="approved">
                                        {{ t('admin.media.status.approved') }}
                                    </option>
                                    <option value="rejected">
                                        {{ t('admin.media.status.rejected') }}
                                    </option>
                                </select>
                            </label>
                            <label
                                class="flex min-h-10 items-center gap-2 self-end rounded-lg border border-input bg-background p-2.5 text-xs font-bold"
                            >
                                <input v-model="gallery" type="checkbox" />
                                {{ t('admin.media.public_gallery') }}
                            </label>
                        </div>
                        <CategorySelector
                            v-model="categoryIds"
                            :categories="categories"
                            :label="t('gallery.categories')"
                        />
                        <button
                            :disabled="processing"
                            class="min-h-11 w-full rounded-xl bg-primary px-4 py-3 text-sm font-black text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                        >
                            {{
                                processing && isBulkUpload
                                    ? t('admin.media.bulk_progress', {
                                          uploaded: uploadedFileIndexes.length,
                                          total: selectedFiles.length,
                                      })
                                    : processing
                                      ? t('admin.common.saving')
                                      : t('admin.common.save')
                            }}
                        </button>
                    </div>
                </div>
            </form>
        </AppModal>

        <ImageCropModal
            v-model:open="savedCropOpen"
            :src="savedCropSrc"
            :filename="
                savedCropTarget?.original_filename ||
                savedCropTarget?.title ||
                'image.png'
            "
            :mime-type="savedCropTarget?.mimetype"
            :saving="savedCropSaving"
            @apply="saveCroppedExistingImage"
        />

        <CategoryManagerModal
            :open="categoriesOpen"
            category-type="media"
            :categories="categories"
            @close="categoriesOpen = false"
        />
    </main>
</template>
