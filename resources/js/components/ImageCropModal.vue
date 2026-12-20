<script setup lang="ts">
import {
    FlipHorizontal2,
    Loader2,
    RotateCcw,
    RotateCw,
    Undo2,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AppModal from '@/components/AppModal.vue';
import { useI18n } from '@/lib/i18n';

const props = withDefaults(
    defineProps<{
        file?: File | null;
        src?: string | null;
        filename?: string;
        mimeType?: string | null;
        saving?: boolean;
    }>(),
    {
        file: null,
        src: null,
        filename: 'image.png',
        mimeType: null,
        saving: false,
    },
);

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{
    apply: [file: File];
}>();

const { t } = useI18n();

const rotation = ref(0);
const flipH = ref(false);
const aspectRatio = ref<'free' | '1:1' | '4:3' | '16:9' | '4:5'>('free');
const cropZoom = ref(100);
const cropOffsetX = ref(50);
const cropOffsetY = ref(50);
const canvasRef = ref<HTMLCanvasElement | null>(null);
const loadedImage = ref<HTMLImageElement | null>(null);
const currentMime = ref('image/png');
const loadingImage = ref(false);
const loadError = ref(false);
const activeObjectUrl = ref<string | null>(null);

const isDragging = ref(false);
const dragStart = ref({ x: 0, y: 0, offsetX: 50, offsetY: 50 });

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

const revokeObjectUrl = (): void => {
    if (activeObjectUrl.value) {
        URL.revokeObjectURL(activeObjectUrl.value);
        activeObjectUrl.value = null;
    }
};

const normalizeMime = (raw?: string | null): string => {
    const lower = (raw ?? '').toLowerCase();
    if (lower === 'image/jpeg' || lower === 'image/jpg') {
        return 'image/jpeg';
    }
    if (lower === 'image/webp') {
        return 'image/webp';
    }
    return 'image/png';
};

const resetControls = (): void => {
    rotation.value = 0;
    flipH.value = false;
    aspectRatio.value = 'free';
    cropZoom.value = 100;
    cropOffsetX.value = 50;
    cropOffsetY.value = 50;
};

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
    if (flipH.value) {
        ctx.scale(-1, 1);
    }
    ctx.drawImage(img, -img.naturalWidth / 2, -img.naturalHeight / 2);
    ctx.restore();
};

const loadSource = async (): Promise<void> => {
    revokeObjectUrl();
    loadedImage.value = null;
    loadError.value = false;
    resetControls();

    if (!props.file && !props.src) {
        return;
    }

    loadingImage.value = true;

    try {
        let imageUrl = '';
        let detectedMime = props.mimeType || props.file?.type || null;

        if (props.file) {
            imageUrl = URL.createObjectURL(props.file);
            activeObjectUrl.value = imageUrl;
        } else if (props.src) {
            try {
                const response = await fetch(props.src, {
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (response.ok) {
                    const blob = await response.blob();
                    detectedMime = detectedMime || blob.type;
                    imageUrl = URL.createObjectURL(blob);
                    activeObjectUrl.value = imageUrl;
                } else {
                    imageUrl = props.src;
                }
            } catch {
                imageUrl = props.src;
            }
        }

        currentMime.value = normalizeMime(detectedMime);

        await new Promise<void>((resolve, reject) => {
            const img = new Image();
            if (!imageUrl.startsWith('blob:')) {
                img.crossOrigin = 'anonymous';
            }
            img.onload = () => {
                loadedImage.value = img;
                resolve();
            };
            img.onerror = () => reject(new Error('image_load_failed'));
            img.src = imageUrl;
        });

        await nextTick();
        drawPreview();
    } catch {
        loadError.value = true;
    } finally {
        loadingImage.value = false;
    }
};

watch(
    [open, () => props.file, () => props.src],
    ([isOpen]) => {
        if (isOpen) {
            void loadSource();
        } else {
            revokeObjectUrl();
            loadedImage.value = null;
        }
    },
    { immediate: true },
);

watch([rotation, flipH, aspectRatio, cropZoom, cropOffsetX, cropOffsetY], drawPreview);

onBeforeUnmount(revokeObjectUrl);

const rotateBy = (delta: number): void => {
    rotation.value = (rotation.value + delta + 360) % 360;
};

const onPointerDown = (event: PointerEvent): void => {
    const canvas = canvasRef.value;
    if (!canvas) {
        return;
    }
    canvas.setPointerCapture(event.pointerId);
    isDragging.value = true;
    dragStart.value = {
        x: event.clientX,
        y: event.clientY,
        offsetX: cropOffsetX.value,
        offsetY: cropOffsetY.value,
    };
};

const onPointerMove = (event: PointerEvent): void => {
    if (!isDragging.value || !canvasRef.value) {
        return;
    }
    const rect = canvasRef.value.getBoundingClientRect();
    if (rect.width <= 0 || rect.height <= 0) {
        return;
    }

    const dx = ((event.clientX - dragStart.value.x) / rect.width) * 100;
    const dy = ((event.clientY - dragStart.value.y) / rect.height) * 100;

    cropOffsetX.value = Math.min(100, Math.max(0, Math.round(dragStart.value.offsetX - dx)));
    cropOffsetY.value = Math.min(100, Math.max(0, Math.round(dragStart.value.offsetY - dy)));
};

const onPointerUp = (): void => {
    isDragging.value = false;
};

const resolveOutputFilename = (mime: string): string => {
    const rawName = props.file?.name || props.filename || 'image.png';
    const base = rawName.replace(/\.[^.]+$/, '') || 'image';
    const ext = mime === 'image/jpeg' ? 'jpg' : mime === 'image/webp' ? 'webp' : 'png';
    return `${base}.${ext}`;
};

const applyEdit = async (): Promise<void> => {
    const canvas = canvasRef.value;
    if (!canvas || !loadedImage.value) {
        return;
    }

    const outputType = currentMime.value;
    const quality = outputType === 'image/png' ? undefined : 0.9;

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob((result) => resolve(result), outputType, quality),
    );

    if (!blob) {
        return;
    }

    const nextFile = new File([blob], resolveOutputFilename(outputType), {
        type: outputType,
        lastModified: Date.now(),
    });

    emit('apply', nextFile);
};
</script>

<template>
    <AppModal
        v-model:open="open"
        :title="t('media_editor.title')"
        :description="t('media_editor.description')"
        size="lg"
        scrollable
    >
        <div class="space-y-4">
            <div
                class="relative grid min-h-[200px] place-items-center overflow-hidden rounded-xl border border-border p-2 sm:min-h-[240px] sm:p-3"
                style="background-image: repeating-conic-gradient(#e2e8f0 0% 25%, #ffffff 0% 50%); background-size: 20px 20px;"
            >
                <div
                    v-if="loadingImage"
                    class="flex flex-col items-center gap-2 rounded-xl bg-background/90 px-4 py-3 text-xs font-bold text-foreground shadow-sm"
                >
                    <Loader2 class="size-5 animate-spin text-primary" />
                    <span>{{ t('media_editor.loading') }}</span>
                </div>
                <p
                    v-else-if="loadError"
                    class="rounded-xl bg-destructive/10 px-4 py-3 text-center text-xs font-bold text-destructive"
                >
                    {{ t('media_editor.load_error') }}
                </p>
                <canvas
                    v-show="!loadingImage && !loadError"
                    ref="canvasRef"
                    class="max-h-[38dvh] w-auto max-w-full cursor-grab touch-none rounded active:cursor-grabbing sm:max-h-[340px]"
                    @pointerdown="onPointerDown"
                    @pointermove="onPointerMove"
                    @pointerup="onPointerUp"
                    @pointercancel="onPointerUp"
                />
            </div>

            <p class="text-center text-[11px] text-muted-foreground">
                {{ t('media_editor.drag_hint') }}
            </p>

            <div class="space-y-3">
                <div class="grid grid-cols-4 gap-1.5 sm:flex sm:flex-wrap sm:items-center sm:gap-2">
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl border border-border bg-background px-2.5 py-2 text-xs font-bold text-foreground hover:bg-muted"
                        @click="rotateBy(-90)"
                    >
                        <RotateCcw class="size-3.5 shrink-0" />
                        <span>-90°</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl border border-border bg-background px-2.5 py-2 text-xs font-bold text-foreground hover:bg-muted"
                        @click="rotateBy(90)"
                    >
                        <RotateCw class="size-3.5 shrink-0" />
                        <span>+90°</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl border px-2.5 py-2 text-xs font-bold"
                        :class="
                            flipH
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-foreground hover:bg-muted'
                        "
                        @click="flipH = !flipH"
                    >
                        <FlipHorizontal2 class="size-3.5 shrink-0" />
                        <span class="truncate">{{ t('media_editor.flip_h') }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl border border-border bg-background px-2.5 py-2 text-xs font-bold text-muted-foreground hover:bg-muted hover:text-foreground"
                        @click="resetControls"
                    >
                        <Undo2 class="size-3.5 shrink-0" />
                        <span class="truncate">{{ t('media_editor.reset') }}</span>
                    </button>
                </div>

                <div class="flex gap-1.5 overflow-x-auto pb-1">
                    <button
                        v-for="ratio in ['free', '1:1', '4:3', '16:9', '4:5'] as const"
                        :key="ratio"
                        type="button"
                        class="min-h-9 shrink-0 rounded-lg border px-3 py-1.5 text-xs font-bold transition"
                        :class="
                            aspectRatio === ratio
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-foreground hover:bg-muted'
                        "
                        @click="aspectRatio = ratio"
                    >
                        {{ ratio === 'free' ? t('media_editor.free') : ratio }}
                    </button>
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-3">
                <label class="block text-xs font-bold text-foreground">
                    {{ t('media_editor.zoom') }} ({{ cropZoom }}%)
                    <input
                        v-model.number="cropZoom"
                        type="range"
                        min="100"
                        max="300"
                        class="mt-1.5 h-2 w-full accent-primary"
                    />
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('media_editor.pan_x') }}
                    <input
                        v-model.number="cropOffsetX"
                        type="range"
                        min="0"
                        max="100"
                        class="mt-1.5 h-2 w-full accent-primary"
                    />
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('media_editor.pan_y') }}
                    <input
                        v-model.number="cropOffsetY"
                        type="range"
                        min="0"
                        max="100"
                        class="mt-1.5 h-2 w-full accent-primary"
                    />
                </label>
            </div>
        </div>

        <template #footer>
            <button
                type="button"
                class="min-h-10 rounded-xl border border-border bg-background px-4 py-2 text-xs font-bold text-foreground hover:bg-muted sm:min-h-9"
                :disabled="saving"
                @click="open = false"
            >
                {{ t('actions.cancel') }}
            </button>
            <button
                type="button"
                class="inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90 disabled:opacity-50 sm:min-h-9"
                :disabled="saving || loadingImage || loadError || !loadedImage"
                @click="applyEdit"
            >
                <Loader2 v-if="saving" class="size-3.5 animate-spin" />
                <span>{{ saving ? t('media_editor.saving') : t('media_editor.apply') }}</span>
            </button>
        </template>
    </AppModal>
</template>
