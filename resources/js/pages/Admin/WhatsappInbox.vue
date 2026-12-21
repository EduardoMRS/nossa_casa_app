<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
    ArrowLeft,
    CheckCircle2,
    FileText,
    Forward,
    ListChecks,
    LogOut,
    MessageSquare,
    Paperclip,
    Plus,
    Send,
    Settings,
    UserCheck,
    X,
} from '@lucide/vue';
import axios from 'axios';
import { computed, nextTick, ref, watch } from 'vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import WhatsappLinkPreview from '@/components/WhatsappLinkPreview.vue';
import { useI18n } from '@/lib/i18n';

type TicketItem = {
    id: string;
    whatsapp_instance_id?: string | null;
    instance_label?: string | null;
    contact_phone: string;
    contact_name: string;
    contact_avatar_url?: string | null;
    last_message_preview?: string | null;
    assigned_to_id: string | null;
    assigned_to_name: string | null;
    department_role: string | null;
    status: string;
    ai_paused?: boolean;
    human_requested?: boolean;
    unread_count: number;
    last_message_at: string | null;
};

type MessageItem = {
    id: string;
    direction: string;
    body: string | null;
    media_url?: string | null;
    media_type?: string | null;
    media_mime?: string | null;
    media_filename?: string | null;
    buttons?: string[];
    sender_name: string | null;
    sent_at: string | null;
};

type MessagesResponse = {
    messages: MessageItem[];
    has_more: boolean;
    next_before_id: string | null;
};

type AgentItem = {
    id: string;
    name: string;
    role: string;
};

type InstanceItem = {
    id: string;
    instance_name: string;
    label?: string | null;
    phone_number: string | null;
    status: string;
    allowed_roles: string[];
    allowed_user_ids?: string[];
    ai_enabled?: boolean;
    ai_guide?: string | null;
    qr_code: string | null;
};

const props = defineProps<{
    churchId: string | null;
    isPortalScope?: boolean;
    canManageInstance: boolean;
    instance: InstanceItem | null;
    instances?: InstanceItem[];
    tickets: TicketItem[];
    agents: AgentItem[];
    availableRoles: string[];
}>();

const { t } = useI18n();
const tickets = ref<TicketItem[]>([...props.tickets]);
const initialTicketIdFromUrl =
    typeof window !== 'undefined'
        ? new URLSearchParams(window.location.search).get('ticket')
        : null;
const selectedTicketId = ref<string | null>(
    (initialTicketIdFromUrl &&
    props.tickets.some((item) => item.id === initialTicketIdFromUrl)
        ? initialTicketIdFromUrl
        : props.tickets[0]?.id) ?? null,
);
const mobileChatOpen = ref(false);
const messages = ref<MessageItem[]>([]);
const hasMoreMessages = ref(false);
const nextBeforeId = ref<string | null>(null);
const loadingOlder = ref(false);
const messagesContainerRef = ref<HTMLElement | null>(null);
const statusFilter = ref<'all' | 'open' | 'in_progress' | 'closed'>('all');
const replyBody = ref('');
const isInternalNote = ref(false);
const mediaFile = ref<File | null>(null);
const mediaInputRef = ref<HTMLInputElement | null>(null);
const showButtonsInput = ref(false);
const buttonsInput = ref('');
const sendingReply = ref(false);
const forwardOpen = ref(false);
const forwardUserId = ref('');
const forwardRole = ref('');
const forwardNote = ref('');
const settingsOpen = ref(false);

const allInstances = computed<InstanceItem[]>(() => {
    if (props.instances && props.instances.length > 0) {
        return props.instances;
    }

    return props.instance ? [props.instance] : [];
});

const editingInstanceId = ref<string | null>(props.instance?.id ?? null);
const instanceLabel = ref<string>(props.instance?.label ?? '');
const allowedRoles = ref<string[]>([
    ...(props.instance?.allowed_roles ?? ['church_leader', 'leader']),
]);
const allowedUserIds = ref<string[]>([
    ...(props.instance?.allowed_user_ids ?? []),
]);
const aiEnabled = ref<boolean>(props.instance?.ai_enabled ?? false);
const aiGuide = ref<string>(props.instance?.ai_guide ?? '');
const qrCode = ref<string | null>(props.instance?.qr_code ?? null);
const instanceStatus = ref<string>(props.instance?.status ?? 'disconnected');
const instanceConnecting = ref(false);

const normalizeMessagesPayload = (
    data: MessagesResponse | MessageItem[],
): MessagesResponse => {
    if (Array.isArray(data)) {
        return {
            messages: data,
            has_more: false,
            next_before_id: null,
        };
    }

    return {
        messages: Array.isArray(data.messages) ? data.messages : [],
        has_more: Boolean(data.has_more),
        next_before_id: data.next_before_id ?? null,
    };
};

const scrollMessagesToBottom = async (): Promise<void> => {
    await nextTick();
    if (messagesContainerRef.value) {
        messagesContainerRef.value.scrollTop =
            messagesContainerRef.value.scrollHeight;
    }
};

watch(
    () => props.tickets,
    (nextTickets) => {
        tickets.value = [...nextTickets];
    },
);

if (props.churchId) {
    try {
        useEcho<
            { church_id: string; ticket_id: string | null; event_type: string },
            'reverb',
            'private'
        >(
            `whatsapp.church.${props.churchId}`,
            '.whatsapp.inbox.updated',
            (payload) => {
                router.reload({ only: ['tickets'] });
                if (
                    payload.ticket_id &&
                    payload.ticket_id === selectedTicketId.value
                ) {
                    axios
                        .get<MessagesResponse | MessageItem[]>(
                            `/api/whatsapp/tickets/${payload.ticket_id}/messages?limit=15`,
                        )
                        .then((res) => {
                            const normalized = normalizeMessagesPayload(
                                res.data,
                            );
                            messages.value = normalized.messages;
                            hasMoreMessages.value = normalized.has_more;
                            nextBeforeId.value = normalized.next_before_id;
                            scrollMessagesToBottom();
                        });
                }
            },
            [],
            'private',
        );
    } catch {
        // Real-time WebSocket unavailable; inbox remains usable via standard requests
    }
}

const selectedTicket = computed(
    () =>
        tickets.value.find((item) => item.id === selectedTicketId.value) ??
        null,
);

const filteredTickets = computed(() =>
    statusFilter.value === 'all'
        ? tickets.value
        : tickets.value.filter((item) => item.status === statusFilter.value),
);

const parsedButtons = computed<string[]>(() =>
    buttonsInput.value
        .split(',')
        .map((item) => item.trim())
        .filter((item) => item.length > 0)
        .slice(0, 3),
);

const canSendReply = computed<boolean>(
    () =>
        !sendingReply.value &&
        (replyBody.value.trim().length > 0 ||
            mediaFile.value !== null ||
            parsedButtons.value.length > 0),
);

const contactInitials = (name: string): string => {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return '?';
    }
    if (parts.length === 1) {
        return parts[0].slice(0, 2).toUpperCase();
    }

    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
};

const splitMessageLinks = (
    text: string | null,
): Array<{ text: string; href: string; isUrl: boolean }> => {
    if (!text) {
        return [];
    }

    const parts = text.split(/((?:https?:\/\/|www\.)[^\s<]+)/gi);

    return parts
        .filter((part) => part.length > 0)
        .map((part) => {
            if (!/^(?:https?:\/\/|www\.)[^\s<]+$/i.test(part)) {
                return { text: part, href: '', isUrl: false };
            }

            const cleaned = part.replace(/[.,;:!?)]+$/, '');
            const href = /^https?:\/\//i.test(cleaned)
                ? cleaned
                : `https://${cleaned}`;

            return { text: part, href, isUrl: true };
        });
};

const firstMessageUrl = (text: string | null): string | null => {
    const found = splitMessageLinks(text).find((seg) => seg.isUrl);
    return found ? found.href : null;
};

const selectTicket = async (ticket: TicketItem): Promise<void> => {
    selectedTicketId.value = ticket.id;
    mobileChatOpen.value = true;
    ticket.unread_count = 0;
    const response = await axios.get<MessagesResponse | MessageItem[]>(
        `/api/whatsapp/tickets/${ticket.id}/messages?limit=15`,
    );
    const normalized = normalizeMessagesPayload(response.data);
    messages.value = normalized.messages;
    hasMoreMessages.value = normalized.has_more;
    nextBeforeId.value = normalized.next_before_id;
    await scrollMessagesToBottom();
};

const loadOlderMessages = async (): Promise<void> => {
    if (
        !selectedTicket.value ||
        !hasMoreMessages.value ||
        !nextBeforeId.value ||
        loadingOlder.value
    ) {
        return;
    }

    loadingOlder.value = true;
    const container = messagesContainerRef.value;
    const prevHeight = container?.scrollHeight ?? 0;
    const prevTop = container?.scrollTop ?? 0;

    try {
        const response = await axios.get<MessagesResponse | MessageItem[]>(
            `/api/whatsapp/tickets/${selectedTicket.value.id}/messages?limit=15&before_id=${encodeURIComponent(nextBeforeId.value)}`,
        );
        const normalized = normalizeMessagesPayload(response.data);
        const existingIds = new Set(messages.value.map((m) => m.id));
        const olderUnique = normalized.messages.filter(
            (m) => !existingIds.has(m.id),
        );
        messages.value = [...olderUnique, ...messages.value];
        hasMoreMessages.value = normalized.has_more;
        nextBeforeId.value = normalized.next_before_id;

        await nextTick();
        if (container) {
            container.scrollTop = container.scrollHeight - prevHeight + prevTop;
        }
    } finally {
        loadingOlder.value = false;
    }
};

const onMessagesScroll = (): void => {
    const container = messagesContainerRef.value;
    if (
        container &&
        container.scrollTop <= 40 &&
        hasMoreMessages.value &&
        !loadingOlder.value
    ) {
        loadOlderMessages();
    }
};

const onMediaSelected = (event: Event): void => {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;
    mediaFile.value = file;
    target.value = '';
};

const clearMediaFile = (): void => {
    mediaFile.value = null;
};

const assumeTicket = async (): Promise<void> => {
    if (!selectedTicket.value) {
        return;
    }

    await axios.post(`/api/whatsapp/tickets/${selectedTicket.value.id}/assume`);
    router.reload({ only: ['tickets'] });
};

const releaseTicket = async (): Promise<void> => {
    if (!selectedTicket.value) {
        return;
    }

    await axios.post(
        `/api/whatsapp/tickets/${selectedTicket.value.id}/release`,
    );
    router.reload({ only: ['tickets'] });
};

const sendReply = async (): Promise<void> => {
    if (!selectedTicket.value || !canSendReply.value) {
        return;
    }

    sendingReply.value = true;
    try {
        let response;
        if (mediaFile.value) {
            const formData = new FormData();
            formData.append('media', mediaFile.value);
            if (replyBody.value.trim()) {
                formData.append('body', replyBody.value.trim());
            }
            formData.append('is_internal', isInternalNote.value ? '1' : '0');
            parsedButtons.value.forEach((btn, idx) => {
                formData.append(`buttons[${idx}]`, btn);
            });
            response = await axios.post<MessageItem>(
                `/api/whatsapp/tickets/${selectedTicket.value.id}/messages`,
                formData,
            );
        } else {
            response = await axios.post<MessageItem>(
                `/api/whatsapp/tickets/${selectedTicket.value.id}/messages`,
                {
                    body: replyBody.value.trim() || null,
                    is_internal: isInternalNote.value,
                    buttons: parsedButtons.value,
                },
            );
        }

        messages.value.push(response.data);
        if (!isInternalNote.value && selectedTicket.value) {
            selectedTicket.value.last_message_preview =
                response.data.body ?? selectedTicket.value.last_message_preview;
        }
        replyBody.value = '';
        mediaFile.value = null;
        buttonsInput.value = '';
        showButtonsInput.value = false;
        isInternalNote.value = false;
        await scrollMessagesToBottom();
    } finally {
        sendingReply.value = false;
    }
};

const submitForward = async (): Promise<void> => {
    if (!selectedTicket.value) {
        return;
    }

    await axios.post(
        `/api/whatsapp/tickets/${selectedTicket.value.id}/forward`,
        {
            target_user_id: forwardUserId.value || null,
            department_role: forwardRole.value || null,
            note: forwardNote.value || null,
        },
    );

    forwardOpen.value = false;
    forwardUserId.value = '';
    forwardRole.value = '';
    forwardNote.value = '';
    router.reload({ only: ['tickets'] });
};

const closeTicket = async (): Promise<void> => {
    if (!selectedTicket.value) {
        return;
    }

    await axios.post(`/api/whatsapp/tickets/${selectedTicket.value.id}/close`);
    router.reload({ only: ['tickets'] });
};

const selectInstanceForEdit = (inst: InstanceItem | null): void => {
    if (!inst) {
        editingInstanceId.value = null;
        instanceLabel.value = '';
        allowedRoles.value = ['church_leader', 'leader'];
        allowedUserIds.value = [];
        aiEnabled.value = false;
        aiGuide.value = '';
        qrCode.value = null;
        instanceStatus.value = 'disconnected';
        return;
    }

    editingInstanceId.value = inst.id;
    instanceLabel.value = inst.label ?? '';
    allowedRoles.value = [...(inst.allowed_roles ?? [])];
    allowedUserIds.value = [...(inst.allowed_user_ids ?? [])];
    aiEnabled.value = Boolean(inst.ai_enabled);
    aiGuide.value = inst.ai_guide ?? '';
    qrCode.value = inst.qr_code ?? null;
    instanceStatus.value = inst.status ?? 'disconnected';
};

const openSettingsModal = (): void => {
    selectInstanceForEdit(allInstances.value[0] ?? null);
    settingsOpen.value = true;
};

const connectWhatsappInstance = async (): Promise<void> => {
    instanceConnecting.value = true;
    try {
        let currentId = editingInstanceId.value;
        if (!currentId) {
            const created = await axios.post<InstanceItem>(
                '/api/whatsapp/instance',
                {
                    church_id: props.churchId,
                    label: instanceLabel.value.trim() || null,
                    allowed_roles: allowedRoles.value,
                    allowed_user_ids: allowedUserIds.value,
                    ai_enabled: aiEnabled.value,
                    ai_guide: aiGuide.value || null,
                },
            );
            currentId = created.data.id;
            editingInstanceId.value = created.data.id;
            qrCode.value = created.data.qr_code;
            instanceStatus.value = created.data.status;
        }
        const { data } = await axios.post<InstanceItem>(
            '/api/whatsapp/instance/connect',
            {
                church_id: props.churchId,
                instance_id: currentId,
            },
        );
        qrCode.value = data.qr_code;
        instanceStatus.value = data.status;
        router.reload({ only: ['instance', 'instances'] });
    } finally {
        instanceConnecting.value = false;
    }
};

const disconnectWhatsappInstance = async (): Promise<void> => {
    if (!editingInstanceId.value) {
        return;
    }
    instanceConnecting.value = true;
    try {
        const { data } = await axios.post<InstanceItem>(
            '/api/whatsapp/instance/disconnect',
            {
                church_id: props.churchId,
                instance_id: editingInstanceId.value,
            },
        );
        qrCode.value = null;
        instanceStatus.value = data.status;
        router.reload({ only: ['instance', 'instances'] });
    } finally {
        instanceConnecting.value = false;
    }
};

const saveInstanceRoles = async (): Promise<void> => {
    const { data } = await axios.post<InstanceItem>('/api/whatsapp/instance', {
        church_id: props.churchId,
        instance_id: editingInstanceId.value,
        label: instanceLabel.value.trim() || null,
        allowed_roles: allowedRoles.value,
        allowed_user_ids: allowedUserIds.value,
        ai_enabled: aiEnabled.value,
        ai_guide: aiGuide.value || null,
    });
    editingInstanceId.value = data.id;
    qrCode.value = data.qr_code;
    instanceStatus.value = data.status;
    if (!data.qr_code) {
        settingsOpen.value = false;
    }
    router.reload({ only: ['instance', 'instances'] });
};
</script>

<template>
    <div>
        <Head :title="t('admin.whatsapp.title')" />

        <main class="space-y-4 p-3 sm:p-4 md:p-6">
        <AdminPageHeader
            :kicker="t('navigation.communication')"
            :title="t('admin.whatsapp.title')"
            :description="t('admin.whatsapp.description')"
        >
            <button
                v-if="canManageInstance"
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-4 py-2.5 text-xs font-black text-primary transition hover:opacity-90"
                @click="openSettingsModal"
            >
                <Settings class="size-4 shrink-0" />
                <span>{{ t('admin.whatsapp.instance_settings') }}</span>
            </button>
        </AdminPageHeader>

        <div class="grid gap-4 lg:h-[68vh] lg:min-h-[540px] lg:grid-cols-3">
            <aside
                class="flex h-[calc(100dvh-14rem)] min-h-[420px] flex-col overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm lg:flex lg:h-full"
                :class="mobileChatOpen ? 'hidden lg:flex' : 'flex'"
            >
                <div class="flex gap-1 border-b border-border bg-muted/20 p-2">
                    <button
                        v-for="tab in ['all', 'open', 'in_progress', 'closed'] as const"
                        :key="tab"
                        type="button"
                        class="min-h-9 flex-1 rounded-lg px-2 py-1.5 text-[11px] font-bold transition sm:text-xs"
                        :class="
                            statusFilter === tab
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        "
                        @click="statusFilter = tab"
                    >
                        {{ t(`admin.whatsapp.filters.${tab}`) }}
                    </button>
                </div>
                <div class="flex-1 divide-y divide-border overflow-y-auto">
                    <button
                        v-for="ticket in filteredTickets"
                        :key="ticket.id"
                        type="button"
                        class="flex w-full items-start justify-between gap-2.5 p-3.5 text-left transition hover:bg-muted/40"
                        :class="{
                            'bg-primary/10':
                                selectedTicketId === ticket.id,
                        }"
                        @click="selectTicket(ticket)"
                    >
                        <div class="flex min-w-0 flex-1 items-start gap-2.5">
                            <img
                                v-if="ticket.contact_avatar_url"
                                :src="ticket.contact_avatar_url"
                                :alt="ticket.contact_name"
                                class="size-10 shrink-0 rounded-full border border-border object-cover"
                            />
                            <div
                                v-else
                                class="grid size-10 shrink-0 place-items-center rounded-full bg-primary/15 text-xs font-black text-primary"
                            >
                                {{ contactInitials(ticket.contact_name) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    <p class="truncate text-sm font-bold text-card-foreground">
                                        {{ ticket.contact_name }}
                                    </p>
                                    <span
                                        v-if="allInstances.length > 1 && ticket.instance_label"
                                        class="shrink-0 rounded bg-muted px-1.5 py-0.5 text-[10px] font-bold text-muted-foreground"
                                    >
                                        {{ ticket.instance_label }}
                                    </span>
                                </div>
                                <p
                                    v-if="ticket.last_message_preview"
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ ticket.last_message_preview }}
                                </p>
                                <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                    <span
                                        v-if="ticket.human_requested"
                                        class="inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-black text-amber-900 dark:bg-amber-900/40 dark:text-amber-200"
                                    >
                                        {{ t('admin.whatsapp.human_requested') }}
                                    </span>
                                    <p class="truncate text-[11px] text-muted-foreground/80">
                                        {{
                                            ticket.assigned_to_name ||
                                            t('admin.whatsapp.unassigned')
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>
                        <span
                            v-if="ticket.unread_count > 0"
                            class="shrink-0 rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-black text-white"
                        >
                            {{ ticket.unread_count }}
                        </span>
                    </button>
                    <p
                        v-if="!filteredTickets.length"
                        class="p-6 text-center text-xs text-muted-foreground"
                    >
                        {{ t('admin.whatsapp.empty_tickets') }}
                    </p>
                </div>
            </aside>

            <section
                class="flex h-[calc(100dvh-12rem)] min-h-[440px] flex-col overflow-hidden rounded-2xl border border-border bg-card text-card-foreground shadow-sm lg:col-span-2 lg:flex lg:h-full"
                :class="mobileChatOpen ? 'flex' : 'hidden lg:flex'"
            >
                <template v-if="selectedTicket">
                    <header
                        class="flex flex-col gap-2.5 border-b border-border bg-muted/20 p-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:p-4"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <button
                                type="button"
                                class="grid size-9 shrink-0 place-items-center rounded-lg border border-border bg-background text-foreground hover:bg-muted lg:hidden"
                                :aria-label="t('nav.back')"
                                @click="mobileChatOpen = false"
                            >
                                <ArrowLeft class="size-4" />
                            </button>
                            <img
                                v-if="selectedTicket.contact_avatar_url"
                                :src="selectedTicket.contact_avatar_url"
                                :alt="selectedTicket.contact_name"
                                class="size-9 shrink-0 rounded-full border border-border object-cover"
                            />
                            <div
                                v-else
                                class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/15 text-xs font-black text-primary"
                            >
                                {{ contactInitials(selectedTicket.contact_name) }}
                            </div>
                            <div class="min-w-0">
                                <h2 class="truncate font-black text-card-foreground">
                                    {{ selectedTicket.contact_name }}
                                </h2>
                                <p class="truncate text-xs text-muted-foreground">
                                    {{ selectedTicket.contact_phone }}
                                </p>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 sm:gap-2">
                            <button
                                v-if="!selectedTicket.assigned_to_id"
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-bold text-white"
                                @click="assumeTicket"
                            >
                                <UserCheck class="size-3.5" />
                                {{ t('admin.whatsapp.assume') }}
                            </button>
                            <button
                                v-if="selectedTicket.assigned_to_id"
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-amber-400/50 bg-amber-500/10 px-2.5 py-1.5 text-xs font-bold text-amber-800 dark:text-amber-200"
                                @click="releaseTicket"
                            >
                                <LogOut class="size-3.5" />
                                {{ t('admin.whatsapp.release') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-bold text-foreground hover:bg-muted"
                                @click="forwardOpen = true"
                            >
                                <Forward class="size-3.5" />
                                {{ t('admin.whatsapp.forward') }}
                            </button>
                            <button
                                v-if="selectedTicket.status !== 'closed'"
                                type="button"
                                class="inline-flex min-h-9 items-center gap-1 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs font-bold text-foreground hover:bg-muted"
                                @click="closeTicket"
                            >
                                <CheckCircle2 class="size-3.5" />
                                {{ t('admin.whatsapp.close') }}
                            </button>
                        </div>
                    </header>

                    <div
                        ref="messagesContainerRef"
                        class="flex-1 space-y-2 overflow-y-auto p-3 sm:p-4"
                        @scroll="onMessagesScroll"
                    >
                        <div
                            v-if="hasMoreMessages"
                            class="flex justify-center pb-2"
                        >
                            <button
                                type="button"
                                :disabled="loadingOlder"
                                class="rounded-full border border-border bg-background px-3 py-1 text-xs font-bold text-muted-foreground transition hover:bg-muted disabled:opacity-50"
                                @click="loadOlderMessages"
                            >
                                {{ t('admin.whatsapp.load_older') }}
                            </button>
                        </div>
                        <div
                            v-for="msg in messages"
                            :key="msg.id"
                            class="max-w-[85%] rounded-2xl px-3.5 py-2.5 text-sm sm:max-w-[80%]"
                            :class="{
                                'bg-muted text-foreground':
                                    msg.direction === 'inbound',
                                'ml-auto bg-emerald-600 text-white':
                                    msg.direction === 'outbound',
                                'mx-auto border border-amber-300/60 bg-amber-50 text-amber-950 dark:border-amber-500/30 dark:bg-amber-950/40 dark:text-amber-200':
                                    msg.direction === 'internal_note',
                            }"
                        >
                            <p
                                v-if="msg.sender_name"
                                class="mb-0.5 text-[10px] font-bold opacity-80"
                            >
                                {{ msg.sender_name }}
                            </p>
                            <a
                                v-if="msg.media_url && msg.media_type === 'image'"
                                :href="msg.media_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mb-1.5 block"
                            >
                                <img
                                    :src="msg.media_url"
                                    :alt="msg.media_filename || 'image'"
                                    class="max-h-60 rounded-xl object-cover"
                                />
                            </a>
                            <video
                                v-else-if="msg.media_url && msg.media_type === 'video'"
                                :src="msg.media_url"
                                controls
                                class="mb-1.5 max-h-60 w-full rounded-xl"
                            />
                            <audio
                                v-else-if="msg.media_url && msg.media_type === 'audio'"
                                :src="msg.media_url"
                                controls
                                class="mb-1.5 w-full max-w-xs"
                            />
                            <a
                                v-else-if="msg.media_url"
                                :href="msg.media_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mb-1.5 inline-flex items-center gap-1.5 rounded-lg border border-current/25 px-2.5 py-1 text-xs font-bold underline"
                            >
                                <FileText class="size-3.5 shrink-0" />
                                <span class="truncate">{{
                                    msg.media_filename || msg.media_url
                                }}</span>
                            </a>
                            <WhatsappLinkPreview
                                v-if="msg.body && firstMessageUrl(msg.body)"
                                :url="firstMessageUrl(msg.body)!"
                            />
                            <p
                                v-if="msg.body"
                                class="break-words whitespace-pre-wrap"
                            >
                                <template
                                    v-for="(seg, sIdx) in splitMessageLinks(msg.body)"
                                    :key="sIdx"
                                >
                                    <a
                                        v-if="seg.isUrl"
                                        :href="seg.href"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="break-all underline"
                                    >{{ seg.text }}</a>
                                    <span v-else>{{ seg.text }}</span>
                                </template>
                            </p>
                            <div
                                v-if="msg.buttons && msg.buttons.length"
                                class="mt-2 flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="(btn, bIdx) in msg.buttons"
                                    :key="bIdx"
                                    class="rounded-lg border border-current/30 bg-background/15 px-2.5 py-1 text-xs font-bold"
                                >
                                    {{ btn }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <form
                        class="space-y-2 border-t border-border bg-muted/10 p-3"
                        @submit.prevent="sendReply"
                    >
                        <div
                            v-if="mediaFile"
                            class="flex items-center justify-between gap-2 rounded-lg border border-border bg-background px-2.5 py-1.5 text-xs"
                        >
                            <span class="truncate font-bold">{{ mediaFile.name }}</span>
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground"
                                @click="clearMediaFile"
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                        <input
                            v-if="showButtonsInput"
                            v-model="buttonsInput"
                            class="h-9 w-full rounded-xl border border-input bg-background px-3 text-xs text-foreground placeholder:text-muted-foreground"
                            :placeholder="t('admin.whatsapp.buttons_placeholder')"
                        />
                        <input
                            ref="mediaInputRef"
                            type="file"
                            accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.txt"
                            class="hidden"
                            @change="onMediaSelected"
                        />
                        <div class="flex gap-2">
                            <button
                                type="button"
                                class="grid size-10 shrink-0 place-items-center rounded-xl border border-input bg-background text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                :title="t('admin.whatsapp.attach_media')"
                                :aria-label="t('admin.whatsapp.attach_media')"
                                @click="mediaInputRef?.click()"
                            >
                                <Paperclip class="size-4" />
                            </button>
                            <button
                                type="button"
                                class="grid size-10 shrink-0 place-items-center rounded-xl border border-input bg-background transition hover:bg-muted"
                                :class="
                                    showButtonsInput
                                        ? 'border-emerald-500 text-emerald-600'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                :title="t('admin.whatsapp.add_buttons')"
                                :aria-label="t('admin.whatsapp.add_buttons')"
                                @click="showButtonsInput = !showButtonsInput"
                            >
                                <ListChecks class="size-4" />
                            </button>
                            <input
                                v-model="replyBody"
                                class="h-10 min-w-0 flex-1 rounded-xl border border-input bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                                :placeholder="t('admin.whatsapp.reply_placeholder')"
                            />
                            <button
                                type="submit"
                                :disabled="!canSendReply"
                                class="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white disabled:opacity-50 sm:px-4"
                            >
                                <Send class="size-3.5" />
                                <span class="hidden sm:inline">{{ t('actions.send') }}</span>
                            </button>
                        </div>
                        <label class="flex items-center gap-2 text-xs font-bold text-muted-foreground">
                            <input
                                v-model="isInternalNote"
                                type="checkbox"
                                class="rounded border-input"
                            />
                            {{ t('admin.whatsapp.internal_note') }}
                        </label>
                    </form>
                </template>
                <div
                    v-else
                    class="grid flex-1 place-items-center p-8 text-center text-muted-foreground"
                >
                    <div>
                        <MessageSquare class="mx-auto size-10 opacity-50" />
                        <p class="mt-2 text-sm font-bold">
                            {{ t('admin.whatsapp.select_ticket') }}
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <AppModal
            v-model:open="forwardOpen"
            :title="t('admin.whatsapp.forward_title')"
        >
            <form class="space-y-3" @submit.prevent="submitForward">
                <label class="block text-xs font-bold">
                    {{ t('admin.whatsapp.forward_user') }}
                    <select
                        v-model="forwardUserId"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">—</option>
                        <option
                            v-for="agent in agents"
                            :key="agent.id"
                            :value="agent.id"
                        >
                            {{ agent.name }} ({{ agent.role }})
                        </option>
                    </select>
                </label>
                <label class="block text-xs font-bold">
                    {{ t('admin.whatsapp.forward_role') }}
                    <select
                        v-model="forwardRole"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    >
                        <option value="">—</option>
                        <option
                            v-for="role in availableRoles"
                            :key="role"
                            :value="role"
                        >
                            {{ role }}
                        </option>
                    </select>
                </label>
                <label class="block text-xs font-bold">
                    {{ t('admin.whatsapp.forward_note') }}
                    <textarea
                        v-model="forwardNote"
                        rows="2"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                    />
                </label>
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg border px-4 py-2 text-xs font-bold"
                        @click="forwardOpen = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white"
                    >
                        {{ t('admin.whatsapp.forward') }}
                    </button>
                </div>
            </form>
        </AppModal>

        <AppModal
            v-model:open="settingsOpen"
            :title="t('admin.whatsapp.instance_settings')"
        >
            <div class="space-y-4">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="inst in allInstances"
                        :key="inst.id"
                        type="button"
                        class="rounded-lg border px-2.5 py-1.5 text-xs font-bold transition"
                        :class="
                            editingInstanceId === inst.id
                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                : 'border-border bg-background text-foreground hover:bg-muted'
                        "
                        @click="selectInstanceForEdit(inst)"
                    >
                        {{ inst.label || inst.instance_name }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border border-dashed border-emerald-500 px-2.5 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40"
                        :class="
                            editingInstanceId === null
                                ? 'bg-emerald-50 dark:bg-emerald-950/40'
                                : ''
                        "
                        @click="selectInstanceForEdit(null)"
                    >
                        <Plus class="size-3.5" />
                        {{ t('admin.whatsapp.new_instance') }}
                    </button>
                </div>

                <label class="block text-xs font-bold">
                    {{ t('admin.whatsapp.instance_label') }}
                    <input
                        v-model="instanceLabel"
                        type="text"
                        class="mt-1 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm font-normal"
                        :placeholder="t('admin.whatsapp.instance_label_placeholder')"
                    />
                </label>

                <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-900/50">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase">
                            {{ instanceStatus }}
                        </span>
                        <div class="flex gap-2">
                            <button
                                type="button"
                                :disabled="instanceConnecting"
                                class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                                @click="connectWhatsappInstance"
                            >
                                {{ t('admin.whatsapp.connect_qr') }}
                            </button>
                            <button
                                v-if="editingInstanceId && instanceStatus === 'connected'"
                                type="button"
                                :disabled="instanceConnecting"
                                class="rounded-lg border border-rose-300 px-3 py-1.5 text-xs font-bold text-rose-600 disabled:opacity-50"
                                @click="disconnectWhatsappInstance"
                            >
                                {{ t('admin.whatsapp.disconnect') }}
                            </button>
                        </div>
                    </div>
                    <div
                        v-if="qrCode"
                        class="flex justify-center pt-2"
                    >
                        <img
                            :src="qrCode.startsWith('data:') ? qrCode : `data:image/png;base64,${qrCode}`"
                            alt="WhatsApp QR Code"
                            class="size-52 rounded-xl border bg-white p-2"
                        />
                    </div>
                </div>
                <div class="space-y-2">
                    <p class="text-xs font-bold text-slate-700 dark:text-slate-200">
                        {{ t('admin.whatsapp.allowed_roles') }}
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="role in availableRoles"
                            :key="role"
                            class="flex items-center gap-2 text-xs font-bold"
                        >
                            <input
                                v-model="allowedRoles"
                                :value="role"
                                type="checkbox"
                                class="rounded border-slate-300"
                            />
                            {{ role }}
                        </label>
                    </div>
                </div>
                <div
                    v-if="agents.length"
                    class="space-y-2 border-t pt-3"
                >
                    <p class="text-xs font-bold text-slate-700 dark:text-slate-200">
                        {{ t('admin.whatsapp.allowed_users') }}
                    </p>
                    <div class="max-h-36 space-y-1.5 overflow-y-auto pr-1">
                        <label
                            v-for="agent in agents"
                            :key="agent.id"
                            class="flex items-center gap-2 text-xs font-medium"
                        >
                            <input
                                v-model="allowedUserIds"
                                :value="agent.id"
                                type="checkbox"
                                class="rounded border-slate-300"
                            />
                            <span class="truncate">{{ agent.name }}</span>
                            <span class="text-[10px] text-muted-foreground">({{ agent.role }})</span>
                        </label>
                    </div>
                </div>
                <div class="space-y-2 border-t pt-3">
                    <label class="flex items-center gap-2 text-xs font-bold">
                        <input
                            v-model="aiEnabled"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />
                        {{ t('admin.whatsapp.ai_enabled') }}
                    </label>
                    <label class="block text-xs font-bold">
                        {{ t('admin.whatsapp.ai_guide') }}
                        <textarea
                            v-model="aiGuide"
                            rows="3"
                            class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal"
                            :placeholder="t('admin.whatsapp.ai_guide_placeholder')"
                        />
                    </label>
                </div>
                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg border px-4 py-2 text-xs font-bold"
                        @click="settingsOpen = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white"
                        @click="saveInstanceRoles"
                    >
                        {{ t('actions.save') }}
                    </button>
                </div>
            </div>
        </AppModal>
        </main>
    </div>
</template>
