<script setup lang="ts">
import { Crop, RotateCcw, RotateCw, Trash2 } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppModal from '@/components/AppModal.vue';
import { useI18n } from '@/lib/i18n';

const props = withDefaults(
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
const rotation = ref(0);
const aspectRatio = ref<'free' | '1:1' | '4:3' | '16:9' | '4:5'>('free');
const cropZoom = ref(100);
const cropOffsetX = ref(50);
const cropOffsetY = ref(50);
const canvasRef = ref<HTMLCanvasElement | null>(null);
const loadedImage = ref<HTMLImageElement | null>(null);
const currentMime = ref('image/png');

const revokePreviews = (): void => {
    previewUrls.value.forEach((url) => URL.revokeObjectURL(url));
    previewUrls.value = [];
};

watch(
    modelValue,
    (files) => {
        revokePreviews();
        previewUrls.value = files.map((file) => URL.createObjectURL(file));
    },
    { immediate: true, deep: false },
);

onBeforeUnmount(() => {
    revokePreviews();
});

const editingFile = computed(() =>
    editingIndex.value !== null ? (modelValue.value[editingIndex.value] ?? null) : null,
);

const ratioValue = computed<number | null>(() => {
    switch (aspectRatio.value) {
        case '1:1':
            return 1;
        case '4:3':
            return 4 / 3;
        case '16:9':
            return 16 / 9;
        case '4:5':
            return 4 / 5;
        default:
            return null;
    }
});

const drawPreview = (): void => {
    const canvas = canvasRef.value;
    const img = loadedImage.value;
    if (!canvas || !img) {
        return;
    }

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        return;
    }

    const normalizedRotation = ((rotation.value % 360) + 360) % 360;
    const swapped = normalizedRotation === 90 || normalizedRotation === 270;
    const rotW = swapped ? img.naturalHeight : img.naturalWidth;
    const rotH = swapped ? img.naturalWidth : img.naturalHeight;

    const zoomFactor = Math.max(100, cropZoom.value) / 100;
    let cropW = rotW / zoomFactor;
    let cropH = rotH / zoomFactor;

    if (ratioValue.value !== null) {
        const target = ratioValue.value;
        if (cropW / cropH > target) {
            cropW = cropH * target;
        } else {
            cropH = cropW / target;
        }
    }

    const maxLeft = Math.max(0, rotW - cropW);
    const maxTop = Math.max(0, rotH - cropH);
    const sx = maxLeft * (cropOffsetX.value / 100);
    const sy = maxTop * (cropOffsetY.value / 100);

    const outScale = Math.min(1, 1600 / Math.max(cropW, cropH));
    canvas.width = Math.max(1, Math.round(cropW * outScale));
    canvas.height = Math.max(1, Math.round(cropH * outScale));

    // Preserve full alpha transparency (never fill background).
    ctx.clearRect(0, 0, canvas.width, canvas.height);

    ctx.save();
    ctx.scale(outScale, outScale);
    ctx.translate(-sx + rotW / 2, -sy + rotH / 2);
    ctx.rotate((normalizedRotation * Math.PI) / 180);
    ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
    ctx.restore();
};

watch([rotation, aspectRatio, cropZoom, cropOffsetX, cropOffsetY], drawPreview);

const openEditor = (index: number): void => {
    const file = modelValue.value[index];
    if (!file) {
        return;
    }

    editingIndex.value = index;
    rotation.value = 0;
    aspectRatio.value = 'free';
    cropZoom.value = 100;
    cropOffsetX.value = 50;
    cropOffsetY.value = 50;
    // Preserve PNG/WebP transparency; JPEG only when original is JPEG.
    currentMime.value =
        file.type === 'image/jpeg' ? 'image/jpeg' : file.type === 'image/webp' ? 'image/webp' : 'image/png';
    editorOpen.value = true;

    const img = new Image();
    img.onload = () => {
        loadedImage.value = img;
        drawPreview();
    };
    img.src = previewUrls.value[index] ?? URL.createObjectURL(file);
};

const rotateBy = (delta: number): void => {
    rotation.value = (rotation.value + delta + 360) % 360;
};

const applyEdit = async (): Promise<void> => {
    const canvas = canvasRef.value;
    const index = editingIndex.value;
    const original = editingFile.value;

    if (!canvas || index === null || !original) {
        return;
    }

    const outputType = currentMime.value;
    const quality = outputType === 'image/png' ? undefined : 0.88;

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob((result) => resolve(result), outputType, quality),
    );

    if (!blob) {
        return;
    }

    const nextFile = new File([blob], original.name, {
        type: outputType,
        lastModified: Date.now(),
    });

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
                        :src="previewUrls[index]"
                        :alt="file.name"
                        class="h-full w-full object-contain"
                    />
                </div>
                <div class="flex items-center justify-between gap-1 p-2">
                    <button
                        type="button"
                        class="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-primary/10 px-2 py-1.5 text-[11px] font-bold text-primary hover:bg-primary/20"
                        @click="openEditor(index)"
                    >
                        <Crop class="size-3.5" />
                        {{ t('media_editor.edit') }}
                    </button>
                    <button
                        type="button"
                        class="grid size-7 place-items-center rounded-lg border border-destructive/20 text-destructive hover:bg-destructive/10"
                        :title="t('actions.delete')"
                        @click="removeFile(index)"
                    >
                        <Trash2 class="size-3.5" />
                    </button>
                </div>
            </article>
        </div>

        <AppModal
            v-model:open="editorOpen"
            :title="t('media_editor.title')"
            :description="t('media_editor.description')"
            size="lg"
        >
            <div class="space-y-4">
                <div
                    class="grid place-items-center overflow-hidden rounded-xl border border-border p-3"
                    style="background-image: repeating-conic-gradient(#e2e8f0 0% 25%, #ffffff 0% 50%); background-size: 20px 20px;"
                >
                    <canvas
                        ref="canvasRef"
                        class="max-h-[360px] w-auto max-w-full rounded"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-bold"
                            @click="rotateBy(-90)"
                        >
                            <RotateCcw class="size-3.5" />
                            -90°
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-background px-3 py-1.5 text-xs font-bold"
                            @click="rotateBy(90)"
                        >
                            <RotateCw class="size-3.5" />
                            +90°
                        </button>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="ratio in ['free', '1:1', '4:3', '16:9', '4:5'] as const"
                            :key="ratio"
                            type="button"
                            class="rounded-lg border px-2.5 py-1 text-xs font-bold"
                            :class="
                                aspectRatio === ratio
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-background text-foreground'
                            "
                            @click="aspectRatio = ratio"
                        >
                            {{ ratio === 'free' ? t('media_editor.free') : ratio }}
                        </button>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block text-xs font-bold">
                        {{ t('media_editor.zoom') }} ({{ cropZoom }}%)
                        <input
                            v-model.number="cropZoom"
                            type="range"
                            min="100"
                            max="300"
                            class="mt-1 w-full"
                        />
                    </label>
                    <label class="block text-xs font-bold">
                        {{ t('media_editor.pan_x') }}
                        <input
                            v-model.number="cropOffsetX"
                            type="range"
                            min="0"
                            max="100"
                            class="mt-1 w-full"
                        />
                    </label>
                    <label class="block text-xs font-bold">
                        {{ t('media_editor.pan_y') }}
                        <input
                            v-model.number="cropOffsetY"
                            type="range"
                            min="0"
                            max="100"
                            class="mt-1 w-full"
                        />
                    </label>
                </div>
            </div>

            <template #footer>
                <button
                    type="button"
                    class="rounded-lg border border-border px-4 py-2 text-xs font-bold"
                    @click="editorOpen = false"
                >
                    {{ t('actions.cancel') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-primary px-4 py-2 text-xs font-bold text-primary-foreground"
                    @click="applyEdit"
                >
                    {{ t('media_editor.apply') }}
                </button>
            </template>
        </AppModal>
    </div>
</template>
