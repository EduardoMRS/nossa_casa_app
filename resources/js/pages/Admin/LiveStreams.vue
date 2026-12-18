<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
    Check,
    Clipboard,
    ExternalLink,
    KeyRound,
    Pencil,
    Plus,
    Radio,
    RefreshCw,
    Share2,
    Square,
    Trash2,
    Video,
} from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import { index as liveStreamControlIndex } from '@/actions/App/Http/Controllers/Admin/LiveStreamControlController';
import {
    destroy as destroyLiveStream,
    rotateToken as rotateLiveStreamToken,
    stop as stopLiveStream,
    store as storeLiveStream,
} from '@/actions/App/Http/Controllers/LiveStreamController';
import { update as updateMedia } from '@/actions/App/Http/Controllers/MediaController';
import AppModal from '@/components/AppModal.vue';
import { useConfirmDialog } from '@/composables/useConfirmDialog';
import { useI18n } from '@/lib/i18n';

type RecordingItem = {
    id: string;
    status: string;
    uploaded_at: string | null;
    media_id: string | null;
    is_public: boolean;
    ends_on_disconnect: boolean;
};

type StreamItem = {
    id: string;
    name: string;
    status: string;
    active: boolean;
    input_mode: string;
    record: boolean;
    is_public: boolean;
    started_at: string | null;
    ended_at: string | null;
    recordings_count: number;
    token: string | null;
    token_rotated_at: string | null;
    ingest_server: string | null;
    stream_key: string | null;
    ingest_url: string | null;
    public_url: string;
    restream_target_ids: string[];
    recordings: RecordingItem[];
};

type RestreamTargetItem = {
    id: string;
    church_id: string;
    name: string;
    platform: string;
    rtmp_url: string;
    is_active: boolean;
    has_stream_key: boolean;
};

type RestreamPlatformOption = {
    value: string;
    default_rtmp_url: string | null;
};

const props = defineProps<{
    church: { id: string; name: string };
    churches: Array<{ id: string; name: string }>;
    streams: StreamItem[];
    restreamTargets: RestreamTargetItem[];
    maxRestreamTargets: number;
    restreamPlatforms: RestreamPlatformOption[];
    canCreate: boolean;
    canDelete: boolean;
}>();

const { locale, t } = useI18n();
const { confirm } = useConfirmDialog();

const streams = ref([...props.streams]);
const canCreateStream = computed(
    () => streams.value.filter((stream) => stream.active).length < 2,
);

type StreamUpdatedPayload = {
    id: string;
    status: string;
    started_at: string | null;
    ended_at: string | null;
};

props.streams.forEach((stream) => {
    useEcho<StreamUpdatedPayload, 'reverb', 'private' | 'public'>(
        `live-stream.${stream.id}`,
        '.live-stream.updated',
        (payload) => {
            const index = streams.value.findIndex(
                (item) => item.id === payload.id,
            );

            if (index >= 0) {
                streams.value[index] = {
                    ...streams.value[index],
                    ...payload,
                    active: !['stopped', 'failed'].includes(payload.status),
                };
            }
        },
        [],
        stream.is_public ? 'public' : 'private',
    );
});

const createOpen = ref(false);
const name = ref('');
const record = ref(true);
const isPublic = ref(true);
const endsOnDisconnect = ref(false);
const selectedCreateRestreamIds = ref<string[]>([]);
const processing = ref(false);
const error = ref('');
const copied = ref('');
const selectedChurchId = ref(props.church.id);

const restreamTargets = ref<RestreamTargetItem[]>([...props.restreamTargets]);
const activeRestreamTargets = computed(() =>
    restreamTargets.value.filter((target) => target.is_active),
);
const restreamModalOpen = ref(false);
const editingTargetId = ref<string | null>(null);
const targetName = ref('');
const targetPlatform = ref('youtube');
const targetRtmpUrl = ref(
    props.restreamPlatforms.find((item) => item.value === 'youtube')
        ?.default_rtmp_url ?? '',
);
const targetStreamKey = ref('');
const targetActive = ref(true);
const targetError = ref('');
const targetProcessing = ref(false);
const streamRestreamSaving = ref<Record<string, boolean>>({});
const streamRestreamError = ref<Record<string, string>>({});

const refresh = (): void =>
    router.reload({ only: ['streams', 'canCreate', 'restreamTargets'] });

const switchChurch = (): void => {
    router.get(liveStreamControlIndex.url(), {
        church_id: selectedChurchId.value,
    });
};

const createStream = async (): Promise<void> => {
    processing.value = true;
    error.value = '';

    try {
        await axios.post(storeLiveStream.url(), {
            name: name.value,
            mode: 'publisher',
            record: record.value,
            is_public: isPublic.value,
            ends_on_disconnect: endsOnDisconnect.value,
            church_id: props.church.id,
            restream_target_ids: selectedCreateRestreamIds.value,
        });
        createOpen.value = false;
        name.value = '';
        isPublic.value = true;
        endsOnDisconnect.value = false;
        selectedCreateRestreamIds.value = [];
        refresh();
    } catch (exception: unknown) {
        const responseErrors = axios.isAxiosError<{
            errors?: Record<string, string[]>;
        }>(exception)
            ? exception.response?.data?.errors
            : undefined;
        error.value =
            responseErrors?.church?.[0] ||
            responseErrors?.name?.[0] ||
            t('admin.live_streams.create_error');
    } finally {
        processing.value = false;
    }
};

const stopStream = async (stream: StreamItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.live_streams.stop_confirm', {
                name: stream.name,
            }),
            intent: 'danger',
        }))
    ) {
        return;
    }

    await axios.post(stopLiveStream.url(stream.id));
    refresh();
};

const deleteStream = async (stream: StreamItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.live_streams.delete_confirm', {
                name: stream.name,
            }),
            intent: 'danger',
        }))
    ) {
        return;
    }

    await axios.delete(destroyLiveStream.url(stream.id));
    refresh();
};

const rotateToken = async (stream: StreamItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.live_streams.rotate_confirm'),
            intent: 'danger',
        }))
    ) {
        return;
    }

    processing.value = true;

    try {
        await axios.post(rotateLiveStreamToken.url(stream.id));
        refresh();
    } finally {
        processing.value = false;
    }
};

const toggleRecordingVisibility = async (
    recording: RecordingItem,
): Promise<void> => {
    if (!recording.media_id) {
        return;
    }

    processing.value = true;

    try {
        await axios.put(updateMedia.url(recording.media_id), {
            gallery: !recording.is_public,
        });
        refresh();
    } finally {
        processing.value = false;
    }
};

const copy = async (value: string | null, key: string): Promise<void> => {
    if (!value) {
        return;
    }

    await navigator.clipboard.writeText(value);
    copied.value = key;
    window.setTimeout(() => {
        if (copied.value === key) {
            copied.value = '';
        }
    }, 1800);
};

const formatDate = (value: string | null): string =>
    value
        ? new Intl.DateTimeFormat(locale.value, {
              dateStyle: 'short',
              timeStyle: 'short',
          }).format(new Date(value))
        : '—';

const onPlatformChange = (): void => {
    if (editingTargetId.value !== null) {
        return;
    }

    const preset = props.restreamPlatforms.find(
        (item) => item.value === targetPlatform.value,
    );

    if (preset?.default_rtmp_url) {
        targetRtmpUrl.value = preset.default_rtmp_url;
    }
};

const resetTargetForm = (): void => {
    editingTargetId.value = null;
    targetName.value = '';
    targetPlatform.value = 'youtube';
    targetRtmpUrl.value =
        props.restreamPlatforms.find((item) => item.value === 'youtube')
            ?.default_rtmp_url ?? '';
    targetStreamKey.value = '';
    targetActive.value = true;
    targetError.value = '';
};

const editTarget = (target: RestreamTargetItem): void => {
    editingTargetId.value = target.id;
    targetName.value = target.name;
    targetPlatform.value = target.platform;
    targetRtmpUrl.value = target.rtmp_url;
    targetStreamKey.value = '';
    targetActive.value = target.is_active;
    targetError.value = '';
};

const saveTarget = async (): Promise<void> => {
    targetProcessing.value = true;
    targetError.value = '';

    try {
        if (editingTargetId.value) {
            const payload: Record<string, unknown> = {
                name: targetName.value,
                platform: targetPlatform.value,
                rtmp_url: targetRtmpUrl.value,
                is_active: targetActive.value,
            };

            if (targetStreamKey.value.trim() !== '') {
                payload.stream_key = targetStreamKey.value.trim();
            }

            const response = await axios.patch<RestreamTargetItem>(
                `/api/live-restream-targets/${editingTargetId.value}`,
                payload,
            );
            const index = restreamTargets.value.findIndex(
                (item) => item.id === editingTargetId.value,
            );
            if (index >= 0) {
                restreamTargets.value[index] = response.data;
            }
        } else {
            const response = await axios.post<RestreamTargetItem>(
                '/api/live-restream-targets',
                {
                    church_id: props.church.id,
                    name: targetName.value,
                    platform: targetPlatform.value,
                    rtmp_url: targetRtmpUrl.value,
                    stream_key: targetStreamKey.value.trim(),
                    is_active: targetActive.value,
                },
            );
            restreamTargets.value.push(response.data);
        }

        resetTargetForm();
        refresh();
    } catch (exception: unknown) {
        const responseErrors = axios.isAxiosError<{
            errors?: Record<string, string[]>;
        }>(exception)
            ? exception.response?.data?.errors
            : undefined;
        targetError.value =
            responseErrors?.name?.[0] ||
            responseErrors?.rtmp_url?.[0] ||
            responseErrors?.stream_key?.[0] ||
            t('admin.live_streams.restream.save_error');
    } finally {
        targetProcessing.value = false;
    }
};

const deleteTarget = async (target: RestreamTargetItem): Promise<void> => {
    if (
        !(await confirm({
            message: t('admin.live_streams.restream.delete_confirm', {
                name: target.name,
            }),
            intent: 'danger',
        }))
    ) {
        return;
    }

    await axios.delete(`/api/live-restream-targets/${target.id}`);
    restreamTargets.value = restreamTargets.value.filter(
        (item) => item.id !== target.id,
    );
    selectedCreateRestreamIds.value = selectedCreateRestreamIds.value.filter(
        (id) => id !== target.id,
    );
    if (editingTargetId.value === target.id) {
        resetTargetForm();
    }
    refresh();
};

const toggleCreateRestreamTarget = (targetId: string): void => {
    if (selectedCreateRestreamIds.value.includes(targetId)) {
        selectedCreateRestreamIds.value = selectedCreateRestreamIds.value.filter(
            (id) => id !== targetId,
        );
        return;
    }

    if (selectedCreateRestreamIds.value.length >= props.maxRestreamTargets) {
        return;
    }

    selectedCreateRestreamIds.value = [
        ...selectedCreateRestreamIds.value,
        targetId,
    ];
};

const toggleStreamRestreamTarget = async (
    stream: StreamItem,
    targetId: string,
): Promise<void> => {
    const current = stream.restream_target_ids ?? [];
    const exists = current.includes(targetId);

    if (!exists && current.length >= props.maxRestreamTargets) {
        return;
    }

    const next = exists
        ? current.filter((id) => id !== targetId)
        : [...current, targetId];

    streamRestreamSaving.value[stream.id] = true;
    streamRestreamError.value[stream.id] = '';

    try {
        const response = await axios.post<{ restream_target_ids: string[] }>(
            `/api/live-streams/${stream.id}/restreams`,
            { restream_target_ids: next },
        );
        stream.restream_target_ids = response.data.restream_target_ids;
    } catch (exception: unknown) {
        const responseErrors = axios.isAxiosError<{
            errors?: Record<string, string[]>;
        }>(exception)
            ? exception.response?.data?.errors
            : undefined;
        streamRestreamError.value[stream.id] =
            responseErrors?.restream_target_ids?.[0] ||
            t('admin.live_streams.restream.sync_error');
    } finally {
        streamRestreamSaving.value[stream.id] = false;
    }
};
</script>

<template>
    <Head :title="t('admin.live_streams.title')" />

    <main class="space-y-6 p-4 md:p-8">
        <header
            class="flex flex-col justify-between gap-5 rounded-2xl bg-gradient-to-br from-indigo-950 to-indigo-800 p-7 text-white shadow-sm md:flex-row md:items-end"
        >
            <div>
                <p
                    class="text-xs font-black tracking-[0.18em] text-cyan-200 uppercase"
                >
                    {{ church.name }}
                </p>
                <h1 class="mt-2 text-3xl font-black">
                    {{ t('admin.live_streams.title') }}
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-indigo-100">
                    {{ t('admin.live_streams.description') }}
                </p>
            </div>
            <div class="flex flex-col gap-2 sm:flex-row">
                <select
                    v-if="churches.length > 1"
                    v-model="selectedChurchId"
                    class="rounded-xl border-white/30 bg-indigo-950 px-3 py-2 text-sm text-white"
                    :aria-label="t('admin.live_streams.select_church')"
                    @change="switchChurch"
                >
                    <option
                        v-for="option in churches"
                        :key="option.id"
                        :value="option.id"
                        class="text-slate-950"
                    >
                        {{ option.name }}
                    </option>
                </select>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-white/30 bg-indigo-900/60 px-4 py-3 text-sm font-bold text-white"
                    @click="restreamModalOpen = true"
                >
                    <Share2 class="size-4" />
                    {{ t('admin.live_streams.restream.manage_button') }}
                </button>
                <button
                    v-if="canCreateStream"
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-black text-indigo-950"
                    @click="createOpen = true"
                >
                    <Plus class="size-4" /> {{ t('admin.live_streams.new') }}
                </button>
            </div>
        </header>

        <section v-if="streams.length" class="space-y-5">
            <article
                v-for="stream in streams"
                :key="stream.id"
                class="overflow-hidden rounded-2xl border bg-white shadow-sm"
            >
                <header
                    class="flex flex-col justify-between gap-4 border-b p-5 sm:flex-row sm:items-center"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="grid size-11 place-items-center rounded-xl"
                            :class="
                                stream.status === 'live'
                                    ? 'bg-rose-100 text-rose-600'
                                    : 'bg-slate-100 text-slate-500'
                            "
                        >
                            <Radio class="size-5" />
                        </span>
                        <div>
                            <h2 class="font-black text-slate-950">
                                {{ stream.name }}
                            </h2>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{
                                    t(
                                        `admin.live_streams.status.${stream.status}`,
                                    )
                                }}
                                ·
                                {{
                                    t('admin.live_streams.recordings_count', {
                                        count: stream.recordings_count,
                                    })
                                }}
                                ·
                                {{
                                    t(
                                        stream.is_public
                                            ? 'admin.live_streams.public'
                                            : 'admin.live_streams.private',
                                    )
                                }}
                            </p>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a
                            :href="stream.public_url"
                            target="_blank"
                            class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold text-indigo-700"
                        >
                            <ExternalLink class="size-4" />
                            {{ t('admin.live_streams.open_page') }}
                        </a>
                        <button
                            v-if="stream.active"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg bg-rose-600 px-3 py-2 text-xs font-bold text-white"
                            @click="stopStream(stream)"
                        >
                            <Square class="size-3.5 fill-current" />
                            {{ t('admin.live_streams.stop') }}
                        </button>
                        <button
                            v-if="canDelete"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg border border-rose-200 px-3 py-2 text-xs font-bold text-rose-700"
                            @click="deleteStream(stream)"
                        >
                            <Trash2 class="size-3.5" />
                            {{ t('admin.live_streams.delete') }}
                        </button>
                    </div>
                </header>

                <div class="grid gap-5 p-5 lg:grid-cols-2">
                    <section
                        v-if="stream.input_mode === 'publisher'"
                        class="space-y-4"
                    >
                        <div>
                            <p
                                class="text-xs font-black text-slate-500 uppercase"
                            >
                                {{ t('admin.live_streams.obs_server') }}
                            </p>
                            <div class="mt-2 flex gap-2">
                                <input
                                    :value="stream.ingest_server ?? ''"
                                    readonly
                                    class="min-w-0 flex-1 rounded-lg border-slate-300 bg-slate-50 text-sm"
                                />
                                <button
                                    type="button"
                                    class="grid size-10 place-items-center rounded-lg border"
                                    :title="t('admin.live_streams.copy_link')"
                                    @click="
                                        copy(
                                            stream.ingest_server,
                                            `server-${stream.id}`,
                                        )
                                    "
                                >
                                    <Check
                                        v-if="copied === `server-${stream.id}`"
                                        class="size-4 text-emerald-600"
                                    />
                                    <Clipboard v-else class="size-4" />
                                </button>
                            </div>
                        </div>

                        <div>
                            <p
                                class="text-xs font-black text-slate-500 uppercase"
                            >
                                {{ t('admin.live_streams.obs_stream_key') }}
                            </p>
                            <div class="mt-2 flex gap-2">
                                <input
                                    :value="stream.stream_key ?? ''"
                                    readonly
                                    class="min-w-0 flex-1 rounded-lg border-slate-300 bg-slate-50 font-mono text-xs"
                                />
                                <button
                                    type="button"
                                    class="grid size-10 place-items-center rounded-lg border"
                                    :title="
                                        t('admin.live_streams.copy_stream_key')
                                    "
                                    @click="
                                        copy(
                                            stream.stream_key,
                                            `stream-key-${stream.id}`,
                                        )
                                    "
                                >
                                    <Check
                                        v-if="
                                            copied === `stream-key-${stream.id}`
                                        "
                                        class="size-4 text-emerald-600"
                                    />
                                    <Clipboard v-else class="size-4" />
                                </button>
                            </div>
                        </div>

                        <div>
                            <p
                                class="text-xs font-black text-slate-500 uppercase"
                            >
                                {{ t('admin.live_streams.token') }}
                            </p>
                            <div class="mt-2 flex gap-2">
                                <input
                                    :value="stream.token ?? ''"
                                    readonly
                                    class="min-w-0 flex-1 rounded-lg border-slate-300 bg-slate-50 font-mono text-xs"
                                />
                                <button
                                    type="button"
                                    class="grid size-10 place-items-center rounded-lg border"
                                    :title="t('admin.live_streams.copy_token')"
                                    @click="
                                        copy(stream.token, `token-${stream.id}`)
                                    "
                                >
                                    <Check
                                        v-if="copied === `token-${stream.id}`"
                                        class="size-4 text-emerald-600"
                                    />
                                    <KeyRound v-else class="size-4" />
                                </button>
                                <button
                                    v-if="stream.active"
                                    type="button"
                                    :disabled="processing"
                                    class="inline-flex items-center gap-2 rounded-lg border px-3 text-xs font-bold text-amber-700 disabled:opacity-50"
                                    @click="rotateToken(stream)"
                                >
                                    <RefreshCw class="size-4" />
                                    {{ t('admin.live_streams.rotate') }}
                                </button>
                            </div>
                            <p class="mt-2 text-[11px] text-slate-400">
                                {{ t('admin.live_streams.last_rotation') }}
                                {{ formatDate(stream.token_rotated_at) }}
                            </p>
                        </div>
                    </section>

                    <section class="grid grid-cols-2 gap-3 text-sm">
                        <div class="rounded-xl bg-slate-50 p-4">
                            <p
                                class="text-xs font-bold text-slate-400 uppercase"
                            >
                                {{ t('admin.live_streams.started_at') }}
                            </p>
                            <p class="mt-2 font-bold">
                                {{ formatDate(stream.started_at) }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-slate-50 p-4">
                            <p
                                class="text-xs font-bold text-slate-400 uppercase"
                            >
                                {{ t('admin.live_streams.recording') }}
                            </p>
                            <p class="mt-2 font-bold">
                                {{
                                    t(
                                        stream.record
                                            ? 'admin.live_streams.enabled'
                                            : 'admin.live_streams.disabled',
                                    )
                                }}
                            </p>
                        </div>
                        <div class="col-span-2 rounded-xl bg-slate-50 p-4">
                            <p
                                class="text-xs font-bold text-slate-400 uppercase"
                            >
                                {{ t('admin.live_streams.visibility') }}
                            </p>
                            <p class="mt-2 font-bold">
                                {{
                                    t(
                                        stream.is_public
                                            ? 'admin.live_streams.public_visibility'
                                            : 'admin.live_streams.private_visibility',
                                    )
                                }}
                            </p>
                        </div>
                        <div
                            class="col-span-2 rounded-xl border border-cyan-100 bg-cyan-50 p-4 text-xs leading-5 text-cyan-950"
                        >
                            <Video class="mr-1 inline size-4" />
                            {{ t('admin.live_streams.obs_hint') }}
                        </div>
                    </section>
                </div>

                <section
                    v-if="stream.active"
                    class="border-t bg-slate-50/40 p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-black tracking-wide text-slate-600 uppercase">
                                {{ t('admin.live_streams.restream.stream_title') }}
                            </h3>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{
                                    t('admin.live_streams.restream.stream_limit_hint', {
                                        count: (stream.restream_target_ids ?? []).length,
                                        max: maxRestreamTargets,
                                    })
                                }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="text-xs font-bold text-indigo-700 hover:underline"
                            @click="restreamModalOpen = true"
                        >
                            {{ t('admin.live_streams.restream.manage_button') }}
                        </button>
                    </div>

                    <div
                        v-if="activeRestreamTargets.length"
                        class="mt-3 flex flex-wrap gap-2"
                    >
                        <button
                            v-for="target in activeRestreamTargets"
                            :key="target.id"
                            type="button"
                            :disabled="
                                streamRestreamSaving[stream.id] ||
                                (!(stream.restream_target_ids ?? []).includes(target.id) &&
                                    (stream.restream_target_ids ?? []).length >= maxRestreamTargets)
                            "
                            class="inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-50"
                            :class="
                                (stream.restream_target_ids ?? []).includes(target.id)
                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-900'
                                    : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300'
                            "
                            @click="toggleStreamRestreamTarget(stream, target.id)"
                        >
                            <Check
                                v-if="(stream.restream_target_ids ?? []).includes(target.id)"
                                class="size-3.5 text-indigo-600"
                            />
                            <Share2 v-else class="size-3.5 text-slate-400" />
                            <span>{{ target.name }}</span>
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] uppercase text-slate-600">
                                {{ t(`admin.live_streams.restream.platforms.${target.platform}`) }}
                            </span>
                        </button>
                    </div>
                    <p v-else class="mt-2 text-xs text-slate-500">
                        {{ t('admin.live_streams.restream.no_active_targets') }}
                    </p>
                    <p
                        v-if="streamRestreamError[stream.id]"
                        class="mt-2 text-xs font-bold text-rose-600"
                    >
                        {{ streamRestreamError[stream.id] }}
                    </p>
                </section>

                <section
                    v-if="stream.recordings.length"
                    class="border-t bg-slate-50/70 p-5"
                >
                    <h3 class="text-sm font-black text-slate-950">
                        {{ t('admin.live_streams.recordings_title') }}
                    </h3>
                    <div class="mt-3 grid gap-2 md:grid-cols-2">
                        <div
                            v-for="recording in stream.recordings"
                            :key="recording.id"
                            class="flex items-center justify-between gap-4 rounded-xl border bg-white p-3"
                        >
                            <div>
                                <p class="text-sm font-bold">
                                    {{
                                        t(
                                            recording.is_public
                                                ? 'admin.live_streams.recording_public'
                                                : 'admin.live_streams.recording_private',
                                        )
                                    }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ recording.status }} ·
                                    {{ formatDate(recording.uploaded_at) }}
                                </p>
                            </div>
                            <button
                                v-if="recording.media_id"
                                type="button"
                                :disabled="processing"
                                class="rounded-lg border px-3 py-2 text-xs font-bold text-indigo-700 disabled:opacity-50"
                                @click="toggleRecordingVisibility(recording)"
                            >
                                {{
                                    t(
                                        recording.is_public
                                            ? 'admin.live_streams.make_private'
                                            : 'admin.live_streams.publish_recording',
                                    )
                                }}
                            </button>
                        </div>
                    </div>
                </section>
            </article>
        </section>

        <section
            v-else
            class="grid min-h-64 place-items-center rounded-2xl border-2 border-dashed bg-white p-8 text-center text-slate-500"
        >
            <div>
                <Radio class="mx-auto size-10 text-slate-300" />
                <p class="mt-3 font-bold">
                    {{ t('admin.live_streams.empty') }}
                </p>
            </div>
        </section>

        <AppModal
            v-model:open="createOpen"
            :title="t('admin.live_streams.create_title')"
            :description="t('admin.live_streams.create_kicker')"
            scrollable
        >
            <form class="space-y-4" @submit.prevent="createStream">
                <div class="space-y-4">
                    <label class="block text-sm font-bold"
                        >{{ t('admin.live_streams.name')
                        }}<input
                            v-model="name"
                            required
                            maxlength="255"
                            class="mt-1 w-full rounded-lg border-slate-300"
                            :placeholder="
                                t('admin.live_streams.name_placeholder')
                            "
                    /></label>
                    <label
                        class="flex items-center gap-3 rounded-xl border p-4 text-sm font-bold"
                        ><input
                            v-model="record"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />
                        {{ t('admin.live_streams.record_stream') }}</label
                    >
                    <label
                        class="flex items-start gap-3 rounded-xl border p-4 text-sm"
                        ><input
                            v-model="isPublic"
                            type="checkbox"
                            class="mt-0.5 rounded border-slate-300"
                        />
                        <span
                            ><strong class="block">{{
                                t('admin.live_streams.public_stream')
                            }}</strong
                            ><small class="mt-1 block text-slate-500">{{
                                t('admin.live_streams.public_stream_hint')
                            }}</small></span
                        ></label
                    >
                    <p v-if="error" class="text-sm font-bold text-rose-600">
                        {{ error }}
                    </p>
                    <label
                        class="flex items-start gap-3 rounded-xl border p-4 text-sm"
                        ><input
                            v-model="endsOnDisconnect"
                            type="checkbox"
                            class="mt-0.5 rounded border-slate-300"
                        />
                        <span
                            ><strong class="block">{{
                                t('admin.live_streams.end_on_disconnect')
                            }}</strong
                            ><small class="mt-1 block text-slate-500">{{
                                t('admin.live_streams.end_on_disconnect_hint')
                            }}</small></span
                        ></label
                    >
                    <div
                        v-if="activeRestreamTargets.length"
                        class="space-y-2 rounded-xl border p-4"
                    >
                        <p class="text-sm font-bold">
                            {{ t('admin.live_streams.restream.stream_title') }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{
                                t('admin.live_streams.restream.stream_limit_hint', {
                                    count: selectedCreateRestreamIds.length,
                                    max: maxRestreamTargets,
                                })
                            }}
                        </p>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <button
                                v-for="target in activeRestreamTargets"
                                :key="target.id"
                                type="button"
                                :disabled="
                                    !selectedCreateRestreamIds.includes(target.id) &&
                                    selectedCreateRestreamIds.length >= maxRestreamTargets
                                "
                                class="inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-bold disabled:opacity-50"
                                :class="
                                    selectedCreateRestreamIds.includes(target.id)
                                        ? 'border-indigo-600 bg-indigo-50 text-indigo-900'
                                        : 'border-slate-200 bg-white text-slate-700'
                                "
                                @click="toggleCreateRestreamTarget(target.id)"
                            >
                                <Check
                                    v-if="selectedCreateRestreamIds.includes(target.id)"
                                    class="size-3.5 text-indigo-600"
                                />
                                <span>{{ target.name }}</span>
                            </button>
                        </div>
                    </div>
                </div>
                <footer class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        class="rounded-lg border px-4 py-2 text-sm font-bold"
                        @click="createOpen = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        :disabled="processing || !name.trim()"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                    >
                        {{
                            processing
                                ? t('admin.live_streams.creating')
                                : t('admin.live_streams.create')
                        }}
                    </button>
                </footer>
            </form>
        </AppModal>

        <AppModal
            v-model:open="restreamModalOpen"
            :title="t('admin.live_streams.restream.modal_title')"
            :description="t('admin.live_streams.restream.modal_description', { max: maxRestreamTargets })"
            scrollable
        >
            <div class="space-y-6">
                <form class="space-y-3 rounded-xl border bg-slate-50 p-4" @submit.prevent="saveTarget">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-bold text-slate-700">
                            {{ t('admin.live_streams.restream.name') }}
                            <input
                                v-model="targetName"
                                required
                                maxlength="120"
                                class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm"
                                :placeholder="t('admin.live_streams.restream.name_placeholder')"
                            />
                        </label>
                        <label class="block text-xs font-bold text-slate-700">
                            {{ t('admin.live_streams.restream.platform') }}
                            <select
                                v-model="targetPlatform"
                                class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm"
                                @change="onPlatformChange"
                            >
                                <option
                                    v-for="platform in restreamPlatforms"
                                    :key="platform.value"
                                    :value="platform.value"
                                >
                                    {{ t(`admin.live_streams.restream.platforms.${platform.value}`) }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <label class="block text-xs font-bold text-slate-700">
                        {{ t('admin.live_streams.restream.rtmp_url') }}
                        <input
                            v-model="targetRtmpUrl"
                            required
                            maxlength="2048"
                            class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm"
                            placeholder="rtmp://a.rtmp.youtube.com/live2"
                        />
                    </label>
                    <label class="block text-xs font-bold text-slate-700">
                        {{ t('admin.live_streams.restream.stream_key') }}
                        <input
                            v-model="targetStreamKey"
                            :required="editingTargetId === null"
                            type="password"
                            autocomplete="off"
                            maxlength="1024"
                            class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm"
                            :placeholder="
                                editingTargetId
                                    ? t('admin.live_streams.restream.stream_key_keep_hint')
                                    : t('admin.live_streams.restream.stream_key_placeholder')
                            "
                        />
                    </label>
                    <label class="flex items-center gap-2 text-xs font-bold text-slate-700">
                        <input
                            v-model="targetActive"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />
                        {{ t('admin.live_streams.restream.active') }}
                    </label>
                    <p v-if="targetError" class="text-xs font-bold text-rose-600">
                        {{ targetError }}
                    </p>
                    <div class="flex justify-end gap-2">
                        <button
                            v-if="editingTargetId"
                            type="button"
                            class="rounded-lg border px-3 py-1.5 text-xs font-bold"
                            @click="resetTargetForm"
                        >
                            {{ t('actions.cancel') }}
                        </button>
                        <button
                            :disabled="targetProcessing || !targetName.trim() || !targetRtmpUrl.trim()"
                            class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                        >
                            {{
                                editingTargetId
                                    ? t('admin.live_streams.restream.update_target')
                                    : t('admin.live_streams.restream.add_target')
                            }}
                        </button>
                    </div>
                </form>

                <div class="space-y-2">
                    <div
                        v-for="target in restreamTargets"
                        :key="target.id"
                        class="flex flex-col justify-between gap-2 rounded-xl border p-3 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate text-sm font-bold text-slate-900">
                                    {{ target.name }}
                                </p>
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold uppercase text-slate-600">
                                    {{ t(`admin.live_streams.restream.platforms.${target.platform}`) }}
                                </span>
                                <span
                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold uppercase"
                                    :class="
                                        target.is_active
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-slate-100 text-slate-500'
                                    "
                                >
                                    {{
                                        t(
                                            target.is_active
                                                ? 'admin.live_streams.enabled'
                                                : 'admin.live_streams.disabled',
                                        )
                                    }}
                                </span>
                            </div>
                            <p class="mt-0.5 truncate text-xs text-slate-500">
                                {{ target.rtmp_url }}
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-bold"
                                @click="editTarget(target)"
                            >
                                <Pencil class="size-3.5" />
                                {{ t('actions.edit') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-2.5 py-1.5 text-xs font-bold text-rose-700"
                                @click="deleteTarget(target)"
                            >
                                <Trash2 class="size-3.5" />
                                {{ t('actions.delete') }}
                            </button>
                        </div>
                    </div>
                    <p
                        v-if="!restreamTargets.length"
                        class="rounded-xl border border-dashed p-4 text-center text-xs text-slate-500"
                    >
                        {{ t('admin.live_streams.restream.empty_targets') }}
                    </p>
                </div>
            </div>
        </AppModal>
    </main>
</template>
