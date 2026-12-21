<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, RotateCcw, Send, ShieldAlert, Sparkles, X } from '@lucide/vue';
import axios from 'axios';
import { computed, nextTick, ref } from 'vue';
import { renderChatMarkdown } from '@/lib/chatMarkdown';
import { useI18n } from '@/lib/i18n';

const MAX_CONTEXT_MESSAGES = 10;
const MAX_CONTEXT_CHARS = 6000;

type ChatMessage = {
    role: 'user' | 'assistant';
    content: string;
    actionApplied?: boolean;
    actionSummary?: string | null;
    actionDenied?: boolean;
};

type AssistantResponse = {
    reply: string;
    action_applied?: boolean;
    action_summary?: string | null;
    action_denied?: boolean;
    context_limit_reached?: boolean;
};

type WhatsappInstanceOption = {
    id: string;
    label: string;
    status: string;
};

const { t } = useI18n();
const page = usePage<{
    integrations?: {
        aiConfigured?: boolean;
        whatsappInstances?: WhatsappInstanceOption[];
    };
    churchContext?: { isMainDomain?: boolean };
}>();

const aiConfigured = computed(() =>
    Boolean(page.props.integrations?.aiConfigured),
);

const whatsappInstances = computed<WhatsappInstanceOption[]>(
    () => page.props.integrations?.whatsappInstances ?? [],
);

const isPortalScope = computed(
    () => page.props.churchContext?.isMainDomain === true,
);

const open = ref(false);
const input = ref('');
const loading = ref(false);
const contextLimitReached = ref(false);
const messages = ref<ChatMessage[]>([]);
const scrollRef = ref<HTMLElement | null>(null);
const pendingWhatsappPhone = ref<string | null>(null);
const selectedWhatsappInstanceId = ref<string>('');
const startingWhatsapp = ref(false);

const handleMessageClick = (event: MouseEvent): void => {
    const target = event.target as HTMLElement | null;
    const phoneButton = target?.closest('[data-whatsapp-phone]') as HTMLElement | null;
    if (!phoneButton) {
        return;
    }

    const phone = phoneButton.dataset.whatsappPhone ?? '';
    if (!phone) {
        return;
    }

    if (!whatsappInstances.value.length) {
        return;
    }

    pendingWhatsappPhone.value = phone;
    selectedWhatsappInstanceId.value = whatsappInstances.value[0]?.id ?? '';
};

const cancelWhatsappStart = (): void => {
    pendingWhatsappPhone.value = null;
    selectedWhatsappInstanceId.value = '';
};

const confirmWhatsappStart = async (): Promise<void> => {
    if (!pendingWhatsappPhone.value || startingWhatsapp.value) {
        return;
    }

    startingWhatsapp.value = true;
    try {
        const { data } = await axios.post<{ ticket_id: string; url: string }>(
            '/api/whatsapp/tickets/start',
            {
                phone: pendingWhatsappPhone.value,
                whatsapp_instance_id: selectedWhatsappInstanceId.value || undefined,
            },
        );

        pendingWhatsappPhone.value = null;
        open.value = false;
        router.visit(data.url);
    } finally {
        startingWhatsapp.value = false;
    }
};

const historyCharCount = computed(() =>
    messages.value.reduce((sum, item) => sum + item.content.length, 0),
);

const isLimitReached = computed(
    () =>
        contextLimitReached.value ||
        messages.value.length >= MAX_CONTEXT_MESSAGES ||
        historyCharCount.value >= MAX_CONTEXT_CHARS,
);

const resetChat = (): void => {
    messages.value = [];
    input.value = '';
    contextLimitReached.value = false;
};

const quickPrompts = computed(() =>
    isPortalScope.value
        ? [
              t('admin.assistant.portal_prompts.0'),
              t('admin.assistant.portal_prompts.1'),
              t('admin.assistant.portal_prompts.2'),
          ]
        : [
              t('admin.assistant.prompts.0'),
              t('admin.assistant.prompts.1'),
              t('admin.assistant.prompts.2'),
          ],
);

const scrollToBottom = async (): Promise<void> => {
    await nextTick();
    if (scrollRef.value) {
        scrollRef.value.scrollTop = scrollRef.value.scrollHeight;
    }
};

const sendMessage = async (preset?: string): Promise<void> => {
    const text = (preset ?? input.value).trim();
    if (!text || loading.value || isLimitReached.value) {
        return;
    }

    const historyPayload = messages.value.slice(-MAX_CONTEXT_MESSAGES).map((item) => ({
        role: item.role,
        content: item.content,
    }));

    messages.value.push({ role: 'user', content: text });
    if (!preset) {
        input.value = '';
    }
    loading.value = true;
    await scrollToBottom();

    try {
        const { data } = await axios.post<AssistantResponse>(
            '/api/dashboard/assistant/chat',
            {
                message: text,
                history: historyPayload,
            },
        );

        if (data.context_limit_reached) {
            contextLimitReached.value = true;
        }

        messages.value.push({
            role: 'assistant',
            content: data.reply || t('admin.assistant.error'),
            actionApplied: Boolean(data.action_applied),
            actionSummary: data.action_summary ?? null,
            actionDenied: Boolean(data.action_denied),
        });

        if (data.action_applied) {
            router.reload();
        }
    } catch {
        messages.value.push({
            role: 'assistant',
            content: t('admin.assistant.error'),
        });
    } finally {
        loading.value = false;
        await scrollToBottom();
    }
};
</script>

<template>
    <div v-if="aiConfigured">
        <button
            v-if="!open"
            type="button"
            class="fixed right-4 bottom-4 z-40 inline-flex h-12 items-center gap-2 rounded-full bg-primary px-4 text-xs font-black text-primary-foreground shadow-lg transition hover:scale-[1.02] hover:opacity-95 sm:right-6 sm:bottom-6"
            :aria-label="t('admin.assistant.button_label')"
            @click="open = true"
        >
            <Sparkles class="size-4 shrink-0" />
            <span class="hidden sm:inline">{{ t('admin.assistant.button_label') }}</span>
        </button>

        <aside
            v-if="open"
            class="fixed top-0 right-0 bottom-0 z-50 flex w-full flex-col border-l border-border bg-card text-card-foreground shadow-2xl md:w-[400px]"
        >
            <header
                class="flex items-center justify-between gap-3 border-b border-border bg-muted/30 px-4 py-3"
            >
                <div class="flex min-w-0 items-center gap-2.5">
                    <div
                        class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/15 text-primary"
                    >
                        <Sparkles class="size-4" />
                    </div>
                    <div class="min-w-0">
                        <h2 class="truncate text-sm font-black">
                            {{ t('admin.assistant.title') }}
                        </h2>
                        <p class="truncate text-[11px] text-muted-foreground">
                            {{ t('admin.assistant.subtitle') }}
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-1.5">
                    <button
                        v-if="messages.length"
                        type="button"
                        class="grid size-9 shrink-0 place-items-center rounded-xl border border-border bg-background text-foreground transition hover:bg-muted"
                        :aria-label="t('admin.assistant.new_chat')"
                        :title="t('admin.assistant.new_chat')"
                        @click="resetChat"
                    >
                        <RotateCcw class="size-4" />
                    </button>
                    <button
                        type="button"
                        class="grid size-9 shrink-0 place-items-center rounded-xl border border-border bg-background text-foreground transition hover:bg-muted"
                        :aria-label="t('admin.assistant.close')"
                        :title="t('admin.assistant.close')"
                        @click="open = false"
                    >
                        <X class="size-4" />
                    </button>
                </div>
            </header>

            <div
                ref="scrollRef"
                class="flex-1 space-y-3 overflow-y-auto p-4"
            >
                <div
                    class="rounded-2xl border border-border bg-muted/30 p-3 text-xs leading-relaxed text-foreground"
                >
                    {{ t('admin.assistant.welcome') }}
                </div>

                <div
                    v-if="!messages.length"
                    class="flex flex-wrap gap-1.5"
                >
                    <button
                        v-for="(prompt, idx) in quickPrompts"
                        :key="idx"
                        type="button"
                        class="rounded-xl border border-border bg-background px-3 py-1.5 text-left text-xs font-semibold text-foreground transition hover:border-primary/40 hover:bg-primary/5"
                        @click="sendMessage(prompt)"
                    >
                        {{ prompt }}
                    </button>
                </div>

                <div
                    v-for="(msg, index) in messages"
                    :key="index"
                    class="max-w-[88%] space-y-1.5 rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed sm:text-sm"
                    :class="
                        msg.role === 'user'
                            ? 'ml-auto bg-primary text-primary-foreground'
                            : 'bg-muted text-foreground'
                    "
                >
                    <p
                        v-if="msg.role === 'user'"
                        class="break-words whitespace-pre-wrap"
                    >
                        {{ msg.content }}
                    </p>
                    <div
                        v-else
                        class="space-y-2 break-words"
                        @click="handleMessageClick"
                        v-html="renderChatMarkdown(msg.content)"
                    />
                    <div
                        v-if="msg.actionApplied"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-500/15 px-2 py-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300"
                    >
                        <CheckCircle2 class="size-3.5 shrink-0" />
                        <span>{{
                            t('admin.assistant.action_applied', {
                                fields: msg.actionSummary || '',
                            })
                        }}</span>
                    </div>
                    <div
                        v-if="msg.actionDenied"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-amber-500/15 px-2 py-1 text-[11px] font-bold text-amber-800 dark:text-amber-200"
                    >
                        <ShieldAlert class="size-3.5 shrink-0" />
                        <span>{{ t('admin.assistant.action_denied') }}</span>
                    </div>
                </div>

                <div
                    v-if="loading"
                    class="max-w-[70%] rounded-2xl bg-muted px-3.5 py-2.5 text-xs font-semibold text-muted-foreground"
                >
                    {{ t('admin.assistant.thinking') }}
                </div>
            </div>

            <div
                v-if="pendingWhatsappPhone"
                class="flex flex-col gap-2.5 border-t border-border bg-primary/5 p-3 text-xs"
            >
                <p class="font-bold text-foreground">
                    {{
                        t('admin.assistant.whatsapp_start_title', {
                            phone: pendingWhatsappPhone,
                        })
                    }}
                </p>
                <div v-if="whatsappInstances.length > 1" class="space-y-1">
                    <label
                        for="assistant-whatsapp-instance"
                        class="block text-[11px] font-semibold text-muted-foreground"
                    >
                        {{ t('admin.assistant.whatsapp_select_instance') }}
                    </label>
                    <select
                        id="assistant-whatsapp-instance"
                        v-model="selectedWhatsappInstanceId"
                        class="h-9 w-full rounded-xl border border-input bg-background px-2.5 text-xs text-foreground"
                    >
                        <option
                            v-for="instance in whatsappInstances"
                            :key="instance.id"
                            :value="instance.id"
                        >
                            {{ instance.label }}
                        </option>
                    </select>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex h-8 flex-1 items-center justify-center rounded-xl bg-primary px-3 text-xs font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                        :disabled="startingWhatsapp"
                        @click="confirmWhatsappStart"
                    >
                        {{ t('admin.assistant.whatsapp_start_confirm') }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex h-8 items-center justify-center rounded-xl border border-border bg-background px-3 text-xs font-semibold text-foreground transition hover:bg-muted"
                        :disabled="startingWhatsapp"
                        @click="cancelWhatsappStart"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                </div>
            </div>

            <div
                v-if="isLimitReached"
                class="flex flex-col gap-2 border-t border-border bg-amber-500/10 p-3 text-xs text-amber-900 dark:text-amber-100"
            >
                <p class="font-bold">{{ t('admin.assistant.context_limit_title') }}</p>
                <p class="leading-relaxed opacity-90">
                    {{ t('admin.assistant.context_limit_reached') }}
                </p>
                <button
                    type="button"
                    class="inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-bold text-primary-foreground transition hover:opacity-90"
                    @click="resetChat"
                >
                    <RotateCcw class="size-3.5" />
                    <span>{{ t('admin.assistant.new_chat') }}</span>
                </button>
            </div>

            <form
                v-else
                class="flex items-center gap-2 border-t border-border bg-muted/15 p-3"
                @submit.prevent="sendMessage()"
            >
                <input
                    v-model="input"
                    type="text"
                    class="h-10 min-w-0 flex-1 rounded-xl border border-input bg-background px-3 text-sm text-foreground placeholder:text-muted-foreground"
                    :placeholder="t('admin.assistant.placeholder')"
                    :disabled="loading"
                />
                <button
                    type="submit"
                    :disabled="loading || !input.trim()"
                    class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                    :aria-label="t('actions.send')"
                >
                    <Send class="size-4" />
                </button>
            </form>
        </aside>
    </div>
</template>
