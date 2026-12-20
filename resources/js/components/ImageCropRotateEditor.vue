<script setup lang="ts">
import { Crop, Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ImageCropModal from '@/components/ImageCropModal.vue';
import { useI18n } from '@/lib/i18n';

withDefaults(
    defineProps<{
        multiple?: boolean;
    }>(),
    {
        multiple: false,
    },
);

const modelValue = defineModel<File[]>({ default: () => [] });
const { t } = useI18n();

const previewUrls = ref<string[]>([]);
const editingIndex = ref<number | null>(null);
const editorOpen = ref(false);

const revokePreviews = (): void => {
    previewUrls.value.forEach((url) => URL.revokeObjectURL(url));
    previewUrls.value = [];
};

watch(
    modelValue,
    (files) => {
        revokePreviews();
        previewUrls.value = files.map((file) =>
            file.type.startsWith('image/') ? URL.createObjectURL(file) : '',
        );
    },
    { immediate: true, deep: false },
);

onBeforeUnmount(() => {
    revokePreviews();
});

const editingFile = computed(() =>
    editingIndex.value !== null ? (modelValue.value[editingIndex.value] ?? null) : null,
);

const openEditor = (index: number): void => {
    const file = modelValue.value[index];
    if (!file || !file.type.startsWith('image/')) {
        return;
    }

    editingIndex.value = index;
    editorOpen.value = true;
};

const handleApply = (nextFile: File): void => {
    const index = editingIndex.value;
    if (index === null) {
        return;
    }

    const nextFiles = [...modelValue.value];
    nextFiles[index] = nextFile;
    modelValue.value = nextFiles;
    editorOpen.value = false;
};

const removeFile = (index: number): void => {
    modelValue.value = modelValue.value.filter((_, idx) => idx !== index);
};
</script>

<template>
    <div v-if="modelValue.length" class="space-y-3">
        <div
            class="grid gap-3"
            :class="multiple ? 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4' : 'grid-cols-1 max-w-xs'"
        >
            <article
                v-for="(file, index) in modelValue"
                :key="`${file.name}-${index}`"
                class="group overflow-hidden rounded-xl border border-border bg-card shadow-sm"
            >
                <div
                    class="relative aspect-square overflow-hidden"
                    style="background-image: repeating-conic-gradient(#e2e8f0 0% 25%, #ffffff 0% 50%); background-size: 16px 16px;"
                >
                    <img
                        v-if="previewUrls[index]"
                        :src="previewUrls[index]"
                        :alt="file.name"
                        class="h-full w-full object-contain"
                    />
                    <div
                        v-else
                        class="grid h-full w-full place-items-center bg-muted p-3 text-center text-xs font-bold text-muted-foreground"
                    >
                        <span class="line-clamp-2 break-all">{{ file.name }}</span>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-1.5 p-2">
                    <button
                        v-if="file.type.startsWith('image/')"
                        type="button"
                        class="inline-flex min-h-9 flex-1 items-center justify-center gap-1 rounded-lg bg-primary/10 px-2 py-1.5 text-[11px] font-bold text-primary hover:bg-primary/20"
                        @click="openEditor(index)"
                    >
                        <Crop class="size-3.5 shrink-0" />
                        <span class="truncate">{{ t('media_editor.edit') }}</span>
                    </button>
                    <span
                        v-else
                        class="flex-1 truncate px-1 text-[11px] font-semibold text-muted-foreground"
                    >
                        {{ file.name }}
                    </span>
                    <button
                        type="button"
                        class="grid size-9 shrink-0 place-items-center rounded-lg border border-destructive/20 text-destructive hover:bg-destructive/10"
                        :title="t('actions.delete')"
                        @click="removeFile(index)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>
            </article>
        </div>

        <ImageCropModal
            v-model:open="editorOpen"
            :file="editingFile"
            @apply="handleApply"
        />
    </div>
</template>
