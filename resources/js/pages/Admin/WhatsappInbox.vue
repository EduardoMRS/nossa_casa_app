<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
    ArrowLeft,
    CheckCircle2,
    Forward,
    LogOut,
    MessageSquare,
    Send,
    Settings,
    UserCheck,
} from '@lucide/vue';
import axios from 'axios';
import { computed, ref } from 'vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useI18n } from '@/lib/i18n';

type TicketItem = {
    id: string;
    contact_phone: string;
    contact_name: string;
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
    sender_name: string | null;
    sent_at: string | null;
};

type AgentItem = {
    id: string;
    name: string;
    role: string;
};

type InstanceItem = {
    id: string;
    instance_name: string;
    phone_number: string | null;
    status: string;
    allowed_roles: string[];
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
                        .get<MessageItem[]>(
                            `/api/whatsapp/tickets/${payload.ticket_id}/messages`,
                        )
                        .then((res) => {
                            messages.value = res.data;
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

const { t } = useI18n();
const tickets = ref<TicketItem[]>([...props.tickets]);
const selectedTicketId = ref<string | null>(props.tickets[0]?.id ?? null);
const mobileChatOpen = ref(false);
const messages = ref<MessageItem[]>([]);
const statusFilter = ref<'all' | 'open' | 'in_progress' | 'closed'>('all');
const replyBody = ref('');
const isInternalNote = ref(false);
const forwardOpen = ref(false);
const forwardUserId = ref('');
const forwardRole = ref('');
const forwardNote = ref('');
const settingsOpen = ref(false);
const allowedRoles = ref<string[]>([
    ...(props.instance?.allowed_roles ?? ['church_leader', 'leader']),
]);
const aiEnabled = ref<boolean>(props.instance?.ai_enabled ?? false);
const aiGuide = ref<string>(props.instance?.ai_guide ?? '');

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

const selectTicket = async (ticket: TicketItem): Promise<void> => {
    selectedTicketId.value = ticket.id;
    mobileChatOpen.value = true;
    ticket.unread_count = 0;
    const response = await axios.get<MessageItem[]>(
        `/api/whatsapp/tickets/${ticket.id}/messages`,
    );
    messages.value = response.data;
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

    await axios.post(`/api/whatsapp/tickets/${selectedTicket.value.id}/release`);
    router.reload({ only: ['tickets'] });
};

const sendReply = async (): Promise<void> => {
    if (!selectedTicket.value || !replyBody.value.trim()) {
        return;
    }

    const response = await axios.post<MessageItem>(
        `/api/whatsapp/tickets/${selectedTicket.value.id}/messages`,
        {
            body: replyBody.value,
            is_internal: isInternalNote.value,
        },
    );

    messages.value.push(response.data);
    replyBody.value = '';
    isInternalNote.value = false;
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

const qrCode = ref<string | null>(props.instance?.qr_code ?? null);
const instanceStatus = ref<string>(props.instance?.status ?? 'disconnected');
const instanceConnecting = ref(false);

const connectWhatsappInstance = async (): Promise<void> => {
    instanceConnecting.value = true;
    try {
        let currentId = props.instance?.id ?? null;
        if (!currentId) {
            const created = await axios.post<InstanceItem>('/api/whatsapp/instance', {
                church_id: props.churchId,
                allowed_roles: allowedRoles.value,
                ai_enabled: aiEnabled.value,
                ai_guide: aiGuide.value || null,
            });
            currentId = created.data.id;
            qrCode.value = created.data.qr_code;
            instanceStatus.value = created.data.status;
        }
        const { data } = await axios.post<InstanceItem>('/api/whatsapp/instance/connect', {
            church_id: props.churchId,
            instance_id: currentId,
        });
        qrCode.value = data.qr_code;
        instanceStatus.value = data.status;
        router.reload({ only: ['instance', 'instances'] });
    } finally {
        instanceConnecting.value = false;
    }
};

const disconnectWhatsappInstance = async (): Promise<void> => {
    if (!props.instance?.id) {
        return;
    }
    instanceConnecting.value = true;
    try {
        const { data } = await axios.post<InstanceItem>('/api/whatsapp/instance/disconnect', {
            church_id: props.churchId,
            instance_id: props.instance.id,
        });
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
        instance_id: props.instance?.id ?? null,
        allowed_roles: allowedRoles.value,
        ai_enabled: aiEnabled.value,
        ai_guide: aiGuide.value || null,
    });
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
                @click="settingsOpen = true"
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
                        class="flex w-full items-start justify-between gap-2 p-3.5 text-left transition hover:bg-muted/40"
                        :class="{
                            'bg-primary/10':
                                selectedTicketId === ticket.id,
                        }"
                        @click="selectTicket(ticket)"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-card-foreground">
                                {{ ticket.contact_name }}
                            </p>
                            <span
                                v-if="ticket.human_requested"
                                class="mt-0.5 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-black text-amber-900 dark:bg-amber-900/40 dark:text-amber-200"
                            >
                                {{ t('admin.whatsapp.human_requested') }}
                            </span>
                            <p class="truncate text-xs text-muted-foreground">
                                {{
                                    ticket.assigned_to_name ||
                                    t('admin.whatsapp.unassigned')
                                }}
                            </p>
                        </div>
                        <span
                            v-if="ticket.unread_count > 0"
                            class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-black text-white"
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
                        <div class="flex min-w-0 items-center gap-2">
                            <button
                                type="button"
                                class="grid size-9 shrink-0 place-items-center rounded-lg border border-border bg-background text-foreground hover:bg-muted lg:hidden"
                                :aria-label="t('nav.back')"
                                @click="mobileChatOpen = false"
                            >
                                <ArrowLeft class="size-4" />
                            </button>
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

                    <div class="flex-1 space-y-2 overflow-y-auto p-3 sm:p-4">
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
                            <p class="break-words whitespace-pre-wrap">{{ msg.body }}</p>
                        </div>
                    </div>

                    <form
                        class="space-y-2 border-t border-border bg-muted/10 p-3"
                        @submit.prevent="sendReply"
                    >
                        <div class="flex gap-2">
                            <input
                                v-model="replyBody"
                                class="h-10 min-w-0 flex-1 rounded-xl border border-input bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                                :placeholder="t('admin.whatsapp.reply_placeholder')"
                            />
                            <button
                                type="submit"
                                :disabled="!replyBody.trim()"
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
                                v-if="instance && instanceStatus === 'connected'"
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
                    <p class="text-xs font-bold text-slate-700">
                        {{ t('admin.whatsapp.allowed_roles') }}
                    </p>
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
