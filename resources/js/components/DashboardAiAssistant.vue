<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Send, ShieldAlert, Sparkles, X } from '@lucide/vue';
import axios from 'axios';
import { computed, nextTick, ref } from 'vue';
import { useI18n } from '@/lib/i18n';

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
};

const { t } = useI18n();
const page = usePage<{
    integrations?: { aiConfigured?: boolean };
}>();

const aiConfigured = computed(() =>
    Boolean(page.props.integrations?.aiConfigured),
);

const open = ref(false);
const input = ref('');
const loading = ref(false);
const messages = ref<ChatMessage[]>([]);
const scrollRef = ref<HTMLElement | null>(null);

const quickPrompts = computed(() => [
    t('admin.assistant.prompts.0'),
    t('admin.assistant.prompts.1'),
    t('admin.assistant.prompts.2'),
]);

const scrollToBottom = async (): Promise<void> => {
    await nextTick();
    if (scrollRef.value) {
        scrollRef.value.scrollTop = scrollRef.value.scrollHeight;
    }
};

const sendMessage = async (preset?: string): Promise<void> => {
    const text = (preset ?? input.value).trim();
    if (!text || loading.value) {
        return;
    }

    const historyPayload = messages.value.slice(-8).map((item) => ({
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
                <button
                    type="button"
                    class="grid size-9 shrink-0 place-items-center rounded-xl border border-border bg-background text-foreground transition hover:bg-muted"
                    :aria-label="t('admin.assistant.close')"
                    :title="t('admin.assistant.close')"
                    @click="open = false"
                >
                    <X class="size-4" />
                </button>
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
                    <p class="break-words whitespace-pre-wrap">{{ msg.content }}</p>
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

            <form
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
