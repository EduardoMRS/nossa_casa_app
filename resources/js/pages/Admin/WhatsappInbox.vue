<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import {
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
    churchId: string;
    canManageInstance: boolean;
    instance: InstanceItem | null;
    instances?: InstanceItem[];
    tickets: TicketItem[];
    agents: AgentItem[];
    availableRoles: string[];
}>();

useEcho<{ church_id: string; ticket_id: string | null; event_type: string }, 'reverb', 'private'>(
    `whatsapp.church.${props.churchId}`,
    '.whatsapp.inbox.updated',
    (payload) => {
        router.reload({ only: ['tickets'] });
        if (payload.ticket_id && payload.ticket_id === selectedTicketId.value) {
            axios
                .get<MessageItem[]>(`/api/whatsapp/tickets/${payload.ticket_id}/messages`)
                .then((res) => {
                    messages.value = res.data;
                });
        }
    },
    [],
    'private',
);

const { t } = useI18n();
const tickets = ref<TicketItem[]>([...props.tickets]);
const selectedTicketId = ref<string | null>(props.tickets[0]?.id ?? null);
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

const saveInstanceRoles = async (): Promise<void> => {
    await axios.post('/api/whatsapp/instance', {
        church_id: props.churchId,
        instance_id: props.instance?.id ?? null,
        allowed_roles: allowedRoles.value,
        ai_enabled: aiEnabled.value,
        ai_guide: aiGuide.value || null,
    });
    settingsOpen.value = false;
    router.reload({ only: ['instance', 'instances'] });
};
</script>

<template>
    <Head :title="t('admin.whatsapp.title')" />

    <main class="space-y-4 p-4 md:p-6">
        <header
            class="flex flex-col justify-between gap-4 rounded-2xl bg-gradient-to-br from-emerald-900 to-teal-800 p-6 text-white sm:flex-row sm:items-center"
        >
            <div>
                <h1 class="text-2xl font-black">
                    {{ t('admin.whatsapp.title') }}
                </h1>
                <p class="mt-1 text-xs text-emerald-100">
                    {{ t('admin.whatsapp.description') }}
                </p>
            </div>
            <button
                v-if="canManageInstance"
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-xs font-black text-emerald-950"
                @click="settingsOpen = true"
            >
                <Settings class="size-4" />
                {{ t('admin.whatsapp.instance_settings') }}
            </button>
        </header>

        <div class="grid min-h-[540px] gap-4 lg:grid-cols-3">
            <aside class="flex flex-col rounded-2xl border bg-white">
                <div class="flex gap-1 border-b p-2">
                    <button
                        v-for="tab in ['all', 'open', 'in_progress', 'closed'] as const"
                        :key="tab"
                        type="button"
                        class="flex-1 rounded-lg px-2 py-1.5 text-xs font-bold"
                        :class="
                            statusFilter === tab
                                ? 'bg-emerald-600 text-white'
                                : 'text-slate-600 hover:bg-slate-100'
                        "
                        @click="statusFilter = tab"
                    >
                        {{ t(`admin.whatsapp.filters.${tab}`) }}
                    </button>
                </div>
                <div class="flex-1 divide-y overflow-y-auto">
                    <button
                        v-for="ticket in filteredTickets"
                        :key="ticket.id"
                        type="button"
                        class="flex w-full items-start justify-between gap-2 p-3.5 text-left hover:bg-slate-50"
                        :class="{
                            'bg-emerald-50/70':
                                selectedTicketId === ticket.id,
                        }"
                        @click="selectTicket(ticket)"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-slate-900">
                                {{ ticket.contact_name }}
                            </p>
                            <span
                                v-if="ticket.human_requested"
                                class="mt-0.5 inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-black text-amber-900"
                            >
                                {{ t('admin.whatsapp.human_requested') }}
                            </span>
                            <p class="truncate text-xs text-slate-500">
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
                        class="p-6 text-center text-xs text-slate-500"
                    >
                        {{ t('admin.whatsapp.empty_tickets') }}
                    </p>
                </div>
            </aside>

            <section
                class="flex flex-col rounded-2xl border bg-white lg:col-span-2"
            >
                <template v-if="selectedTicket">
                    <header
                        class="flex flex-wrap items-center justify-between gap-2 border-b p-4"
                    >
                        <div>
                            <h2 class="font-black text-slate-900">
                                {{ selectedTicket.contact_name }}
                            </h2>
                            <p class="text-xs text-slate-500">
                                {{ selectedTicket.contact_phone }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="!selectedTicket.assigned_to_id"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white"
                                @click="assumeTicket"
                            >
                                <UserCheck class="size-3.5" />
                                {{ t('admin.whatsapp.assume') }}
                            </button>
                            <button
                                v-if="selectedTicket.assigned_to_id"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-900"
                                @click="releaseTicket"
                            >
                                <LogOut class="size-3.5" />
                                {{ t('admin.whatsapp.release') }}
                            </button>
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border px-3 py-1.5 text-xs font-bold"
                                @click="forwardOpen = true"
                            >
                                <Forward class="size-3.5" />
                                {{ t('admin.whatsapp.forward') }}
                            </button>
                            <button
                                v-if="selectedTicket.status !== 'closed'"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-bold"
                                @click="closeTicket"
                            >
                                <CheckCircle2 class="size-3.5" />
                                {{ t('admin.whatsapp.close') }}
                            </button>
                        </div>
                    </header>

                    <div class="flex-1 space-y-2 overflow-y-auto p-4">
                        <div
                            v-for="msg in messages"
                            :key="msg.id"
                            class="max-w-[80%] rounded-xl px-3.5 py-2.5 text-sm"
                            :class="{
                                'bg-slate-100 text-slate-900':
                                    msg.direction === 'inbound',
                                'ml-auto bg-emerald-600 text-white':
                                    msg.direction === 'outbound',
                                'mx-auto border border-amber-200 bg-amber-50 text-amber-950':
                                    msg.direction === 'internal_note',
                            }"
                        >
                            <p
                                v-if="msg.sender_name"
                                class="mb-0.5 text-[10px] font-bold opacity-80"
                            >
                                {{ msg.sender_name }}
                            </p>
                            <p class="whitespace-pre-wrap">{{ msg.body }}</p>
                        </div>
                    </div>

                    <form
                        class="space-y-2 border-t p-3"
                        @submit.prevent="sendReply"
                    >
                        <div class="flex gap-2">
                            <input
                                v-model="replyBody"
                                class="flex-1 rounded-lg border-slate-300 text-sm"
                                :placeholder="t('admin.whatsapp.reply_placeholder')"
                            />
                            <button
                                type="submit"
                                :disabled="!replyBody.trim()"
                                class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white disabled:opacity-50"
                            >
                                <Send class="size-3.5" />
                                {{ t('actions.send') }}
                            </button>
                        </div>
                        <label class="flex items-center gap-2 text-xs font-bold text-slate-600">
                            <input
                                v-model="isInternalNote"
                                type="checkbox"
                                class="rounded border-slate-300"
                            />
                            {{ t('admin.whatsapp.internal_note') }}
                        </label>
                    </form>
                </template>
                <div
                    v-else
                    class="grid flex-1 place-items-center p-8 text-center text-slate-400"
                >
                    <div>
                        <MessageSquare class="mx-auto size-10" />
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
</template>
