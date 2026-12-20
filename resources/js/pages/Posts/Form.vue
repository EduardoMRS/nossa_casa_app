<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Crop, Save } from '@lucide/vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { store, update } from '@/actions/App/Http/Controllers/PostController';
import CategorySelector from '@/components/CategorySelector.vue';
import ImageCropModal from '@/components/ImageCropModal.vue';
import ImageCropRotateEditor from '@/components/ImageCropRotateEditor.vue';
import MarkdownWysiwyg from '@/components/MarkdownWysiwyg.vue';
import { useI18n } from '@/lib/i18n';
import { index } from '@/routes/posts';

type SavedMediaItem = {
    id: string;
    title: string | null;
    original_filename: string | null;
    preview_url: string | null;
    mimetype: string | null;
};

type PostResource = {
    id?: string;
    title: string;
    slug: string;
    content: string;
    published_at?: string | null;
    expires_at?: string | null;
    category_ids?: string[];
    comments_enabled?: boolean;
    reactions_enabled?: boolean;
    medias?: SavedMediaItem[];
};

type CategoryOption = {
    id: string;
    name: string;
    slug: string;
    type: string;
};

type ConnectedSocialAccount = {
    id: string;
    platform: string;
    name: string;
    username: string | null;
};

const props = defineProps<{
    post?: PostResource;
    categories: CategoryOption[];
    privateEvent?: { id: string; title: string } | null;
    returnUrl?: string;
    canPublishSocial?: boolean;
    connectedSocialAccounts?: ConnectedSocialAccount[];
}>();

const { t } = useI18n();
const isEditing = computed(() => Boolean(props.post?.id));

const toDateTimeLocal = (value?: string | null) => {
    if (!value) {
        return '';
    }

    const date = new Date(value);
    const tzOffset = date.getTimezoneOffset() * 60000;

    return new Date(date.getTime() - tzOffset).toISOString().slice(0, 16);
};

const form = useForm({
    title: props.post?.title ?? '',
    slug: props.post?.slug ?? '',
    content: props.post?.content ?? '',
    published_at: toDateTimeLocal(props.post?.published_at),
    expires_at: toDateTimeLocal(props.post?.expires_at),
    category_ids: props.post?.category_ids ? [...props.post.category_ids] : [],
    comments_enabled: props.post?.comments_enabled ?? true,
    reactions_enabled: props.post?.reactions_enabled ?? true,
    publish_to_app: true,
    add_to_gallery: true,
    tag_social_category: true,
    social_platforms: [] as string[],
    images: [] as File[],
});

const hasFacebookAccount = computed(() =>
    (props.connectedSocialAccounts ?? []).some(
        (account) => account.platform === 'facebook',
    ),
);
const hasInstagramAccount = computed(() =>
    (props.connectedSocialAccounts ?? []).some(
        (account) => account.platform === 'instagram',
    ),
);

const onImagesSelected = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    form.images = input.files ? Array.from(input.files).slice(0, 10) : [];
};

const savedMedias = ref<SavedMediaItem[]>([...(props.post?.medias ?? [])]);
const savedCropOpen = ref(false);
const savedCropTarget = ref<SavedMediaItem | null>(null);
const savedCropSaving = ref(false);
const savedMediaVersions = ref<Record<string, number>>({});

const savedImageMedias = computed(() =>
    savedMedias.value.filter((item) =>
        item.mimetype?.toLowerCase().startsWith('image/'),
    ),
);

const savedCropSrc = computed(() => {
    const target = savedCropTarget.value;
    if (!target) {
        return null;
    }

    const version = savedMediaVersions.value[target.id] ?? 0;
    return `/api/media/${target.id}/source?v=${version}`;
});

const savedPreviewUrl = (item: SavedMediaItem): string => {
    const base = item.preview_url ?? '';
    const version = savedMediaVersions.value[item.id];
    if (!base || !version) {
        return base;
    }

    return `${base}${base.includes('?') ? '&' : '?'}v=${version}`;
};

const openSavedCrop = (item: SavedMediaItem): void => {
    savedCropTarget.value = item;
    savedCropOpen.value = true;
};

const saveCroppedPostImage = async (editedFile: File): Promise<void> => {
    const target = savedCropTarget.value;
    if (!target) {
        return;
    }

    savedCropSaving.value = true;

    try {
        const payload = new FormData();
        payload.append('file', editedFile);
        const response = await axios.post(`/api/media/${target.id}/image`, payload);
        const updated = response.data as Partial<SavedMediaItem>;

        savedMedias.value = savedMedias.value.map((item) =>
            item.id === target.id
                ? {
                      ...item,
                      preview_url: updated.preview_url ?? item.preview_url,
                      mimetype: updated.mimetype ?? item.mimetype,
                  }
                : item,
        );
        savedMediaVersions.value = {
            ...savedMediaVersions.value,
            [target.id]: Date.now(),
        };
        savedCropOpen.value = false;
        toast.success(t('media_editor.saved'));
    } catch {
        toast.error(t('media_editor.save_error'));
    } finally {
        savedCropSaving.value = false;
    }
};

const toggleSocialPlatform = (platform: string): void => {
    if (form.social_platforms.includes(platform)) {
        form.social_platforms = form.social_platforms.filter(
            (item) => item !== platform,
        );
        return;
    }

    form.social_platforms = [...form.social_platforms, platform];
};

const slugify = (value: string): string => {
    return value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9\s-]/g, '')
        .replace(/\s+/g, '-')
        .replace(/-+/g, '-');
};

watch(
    () => form.title,
    (value) => {
        if (!isEditing.value) {
            form.slug = slugify(value);
        }
    },
);

const navigateBack = (): void => {
    router.visit(props.returnUrl ?? index());
};

const submit = () => {
    if (!form.slug && form.title) {
        form.slug = slugify(form.title);
    }

    if (props.privateEvent) {
        const baseUrl = `/dashboard/events/${props.privateEvent.id}/content/posts`;

        if (isEditing.value && props.post?.id) {
            form.put(`${baseUrl}/${props.post.id}`, {
                preserveScroll: true,
                onSuccess: navigateBack,
            });
        } else {
            form.post(baseUrl, {
                preserveScroll: true,
                onSuccess: navigateBack,
            });
        }

        return;
    }

    if (isEditing.value && props.post?.id) {
        form.put(update.url({ post: props.post.id }), {
            preserveScroll: true,
            onSuccess: navigateBack,
        });

        return;
    }

    form.post(store.url(), { preserveScroll: true, onSuccess: navigateBack });
};
</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <Head
            :title="
                isEditing
                    ? t('posts.form.edit_title')
                    : t('posts.form.create_title')
            "
        />

        <main class="mx-auto max-w-5xl px-5 py-8 md:px-8 md:py-10">
            <div class="mb-6 flex items-center justify-between">
                <div>
                    <p
                        class="text-xs font-semibold tracking-[0.2em] text-primary uppercase"
                    >
                        {{ t('posts.form.studio') }}
                    </p>
                    <h1
                        class="[font-family:Manrope,ui-sans-serif] text-3xl font-black"
                    >
                        {{
                            isEditing
                                ? t('posts.form.edit_title')
                                : t('posts.form.create_title')
                        }}
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ t('posts.form.subtitle') }}
                    </p>
                </div>

                <Link
                    :href="props.returnUrl ?? index()"
                    class="inline-flex items-center gap-2 rounded-lg border border-border bg-card px-4 py-2.5 text-sm font-bold text-card-foreground shadow-sm"
                >
                    <ArrowLeft class="h-4 w-4" />
                    {{ t('nav.back') }}
                </Link>
            </div>

            <form
                @submit.prevent="submit"
                class="space-y-6 rounded-2xl border border-border bg-card p-6 text-card-foreground shadow-sm md:p-8"
            >
                <div class="grid gap-5 md:grid-cols-2">
                    <div class="space-y-2">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.title')
                        }}</label>
                        <input
                            v-model="form.title"
                            type="text"
                            class="w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm text-foreground"
                        />
                        <p
                            v-if="form.errors.title"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.title }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.slug')
                        }}</label>
                        <input
                            v-model="form.slug"
                            type="text"
                            readonly
                            class="w-full rounded-lg border border-input bg-muted px-3 py-2.5 text-sm text-foreground"
                        />
                        <p v-if="form.errors.slug" class="text-xs text-red-600">
                            {{ form.errors.slug }}
                        </p>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.content')
                        }}</label>
                    </div>
                    <MarkdownWysiwyg v-model="form.content" />
                    <p v-if="form.errors.content" class="text-xs text-red-600">
                        {{ form.errors.content }}
                    </p>
                </div>

                <CategorySelector
                    v-model="form.category_ids"
                    :categories="categories"
                    :label="t('posts.form.category_title')"
                    :hint="t('posts.form.category_hint')"
                />

                <div class="grid gap-3 sm:grid-cols-2">
                    <label
                        class="flex items-center gap-3 rounded-xl border border-border bg-background p-4 text-sm font-bold"
                    >
                        <input
                            v-model="form.comments_enabled"
                            type="checkbox"
                            class="rounded border-input"
                        />
                        {{ t('posts.form.allow_comments') }}
                    </label>
                    <label
                        class="flex items-center gap-3 rounded-xl border border-border bg-background p-4 text-sm font-bold"
                    >
                        <input
                            v-model="form.reactions_enabled"
                            type="checkbox"
                            class="rounded border-input"
                        />
                        {{ t('posts.form.allow_reactions') }}
                    </label>
                </div>

                <div class="grid gap-5 md:grid-cols-2">
                    <div class="space-y-2">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.published_at')
                        }}</label>
                        <input
                            v-model="form.published_at"
                            type="datetime-local"
                            class="w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm text-foreground"
                        />
                        <p
                            v-if="form.errors.published_at"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.published_at }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.expires_at')
                        }}</label>
                        <input
                            v-model="form.expires_at"
                            type="datetime-local"
                            class="w-full rounded-lg border border-input bg-background px-3 py-2.5 text-sm text-foreground"
                        />
                        <p
                            v-if="form.errors.expires_at"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.expires_at }}
                        </p>
                    </div>
                </div>

                <section
                    v-if="isEditing && savedImageMedias.length"
                    class="space-y-3 rounded-xl border border-border bg-background p-4"
                >
                    <div>
                        <h3 class="text-sm font-bold text-foreground">
                            {{ t('media_editor.saved_images') }}
                        </h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ t('media_editor.saved_images_hint') }}
                        </p>
                    </div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                        <article
                            v-for="item in savedImageMedias"
                            :key="item.id"
                            class="overflow-hidden rounded-xl border border-border bg-card shadow-sm"
                        >
                            <div
                                class="aspect-square overflow-hidden bg-muted"
                                style="background-image: repeating-conic-gradient(#e2e8f0 0% 25%, #ffffff 0% 50%); background-size: 16px 16px;"
                            >
                                <img
                                    v-if="savedPreviewUrl(item)"
                                    :src="savedPreviewUrl(item)"
                                    :alt="item.title ?? item.original_filename ?? ''"
                                    class="h-full w-full object-contain"
                                />
                            </div>
                            <div class="p-2">
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 w-full items-center justify-center gap-1 rounded-lg bg-primary/10 px-2 py-1.5 text-[11px] font-bold text-primary transition hover:bg-primary/20"
                                    @click="openSavedCrop(item)"
                                >
                                    <Crop class="size-3.5 shrink-0" />
                                    <span class="truncate">{{ t('media_editor.edit') }}</span>
                                </button>
                            </div>
                        </article>
                    </div>
                </section>

                <section
                    v-if="!isEditing && !privateEvent"
                    class="space-y-4 rounded-xl border border-border bg-background p-4"
                >
                    <div class="space-y-2">
                        <label class="text-sm font-bold text-foreground">{{
                            t('posts.form.images')
                        }}</label>
                        <input
                            type="file"
                            multiple
                            accept="image/*"
                            class="block w-full text-sm text-foreground file:mr-3 file:rounded-lg file:border-0 file:bg-primary/10 file:px-3 file:py-2 file:text-xs file:font-bold file:text-primary"
                            @change="onImagesSelected"
                        />
                        <p
                            v-if="form.images.length"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                t('posts.form.images_selected', {
                                    count: form.images.length,
                                })
                            }}
                        </p>
                        <ImageCropRotateEditor
                            v-if="form.images.length"
                            v-model="form.images"
                            multiple
                        />
                        <label
                            v-if="form.images.length"
                            class="flex items-center gap-2 pt-1 text-xs font-bold text-foreground"
                        >
                            <input
                                v-model="form.add_to_gallery"
                                type="checkbox"
                                class="rounded border-input"
                            />
                            {{ t('posts.form.add_to_gallery') }}
                        </label>
                    </div>

                    <div
                        v-if="canPublishSocial"
                        class="space-y-3 border-t border-border pt-4"
                    >
                        <p class="text-sm font-bold text-foreground">
                            {{ t('posts.form.publish_destinations') }}
                        </p>
                        <div class="flex flex-wrap gap-3">
                            <label
                                class="inline-flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-xs font-bold"
                            >
                                <input
                                    v-model="form.publish_to_app"
                                    type="checkbox"
                                    class="rounded border-input"
                                />
                                {{ t('posts.form.destination_app') }}
                            </label>
                            <label
                                class="inline-flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-xs font-bold"
                                :class="{ 'opacity-50': !hasFacebookAccount }"
                            >
                                <input
                                    type="checkbox"
                                    :disabled="!hasFacebookAccount"
                                    :checked="
                                        form.social_platforms.includes(
                                            'facebook',
                                        )
                                    "
                                    class="rounded border-input"
                                    @change="toggleSocialPlatform('facebook')"
                                />
                                Facebook
                            </label>
                            <label
                                class="inline-flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-xs font-bold"
                                :class="{ 'opacity-50': !hasInstagramAccount }"
                            >
                                <input
                                    type="checkbox"
                                    :disabled="!hasInstagramAccount"
                                    :checked="
                                        form.social_platforms.includes(
                                            'instagram',
                                        )
                                    "
                                    class="rounded border-input"
                                    @change="toggleSocialPlatform('instagram')"
                                />
                                Instagram
                            </label>
                        </div>
                        <p
                            v-if="
                                form.social_platforms.includes('instagram') &&
                                !form.images.length
                            "
                            class="text-xs font-medium text-amber-600"
                        >
                            {{ t('posts.form.instagram_image_hint') }}
                        </p>
                        <label
                            v-if="form.social_platforms.length"
                            class="flex items-center gap-2 text-xs font-bold text-foreground"
                        >
                            <input
                                v-model="form.tag_social_category"
                                type="checkbox"
                                class="rounded border-input"
                            />
                            {{ t('posts.form.tag_social_category') }}
                        </label>
                        <p
                            v-if="form.errors.social_platforms"
                            class="text-xs text-red-600"
                        >
                            {{ form.errors.social_platforms }}
                        </p>
                    </div>
                </section>

                <div class="flex justify-end pt-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-60 sm:min-h-10 sm:w-auto sm:rounded-lg"
                    >
                        <Save class="h-4 w-4" />
                        {{
                            isEditing
                                ? t('posts.form.update')
                                : t('posts.form.save')
                        }}
                    </button>
                </div>
            </form>
        </main>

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
            @apply="saveCroppedPostImage"
        />
    </div>
</template>
