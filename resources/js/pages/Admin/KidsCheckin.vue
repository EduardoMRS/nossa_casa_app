<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Camera, Check, LogOut, Plus, UserCheck } from '@lucide/vue';
import axios from 'axios';
import { ref } from 'vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import AppModal from '@/components/AppModal.vue';
import { useI18n } from '@/lib/i18n';

type GuardianOption = {
    id: string;
    name: string;
    phone?: string | null;
    relationship?: string | null;
    has_face?: boolean;
};

type ChildItem = {
    id: string;
    name: string;
    allergies: string | null;
    has_face: boolean;
    guardians: GuardianOption[];
};

type ActiveCheckinItem = {
    id: string;
    child_id: string;
    child_name: string;
    allergies: string | null;
    room_name: string | null;
    pickup_code: string;
    checkin_method: string;
    expected_pickup_guardian_id: string | null;
    expected_pickup_guardian_name: string | null;
    checked_in_at: string | null;
};

const props = defineProps<{
    churchId: string;
    children: ChildItem[];
    guardians: GuardianOption[];
    activeCheckins: ActiveCheckinItem[];
}>();

const { t } = useI18n();
const selectedChildId = ref(props.children[0]?.id ?? '');
const selectedPickupGuardianId = ref('');
const roomName = ref('');
const registerOpen = ref(false);
const childName = ref('');
const childAllergies = ref('');
const guardianName = ref('');
const guardianPhone = ref('');
const guardianRelationship = ref('');
const processing = ref(false);
const errorMessage = ref('');

const videoRef = ref<HTMLVideoElement | null>(null);
const cameraActive = ref(false);

const startCamera = async (): Promise<void> => {
    if (!navigator.mediaDevices?.getUserMedia) {
        return;
    }

    const stream = await navigator.mediaDevices.getUserMedia({ video: true });
    cameraActive.value = true;

    if (videoRef.value) {
        videoRef.value.srcObject = stream;
    }
};

const refresh = (): void => {
    router.reload({ only: ['children', 'guardians', 'activeCheckins'] });
};

const performCheckIn = async (): Promise<void> => {
    if (!selectedChildId.value) {
        return;
    }

    processing.value = true;
    errorMessage.value = '';

    try {
        await axios.post('/api/kids-checkin/check-in', {
            church_id: props.churchId,
            kids_child_id: selectedChildId.value,
            room_name: roomName.value || null,
            expected_pickup_guardian_id:
                selectedPickupGuardianId.value || null,
            checkin_method: 'manual',
        });
        roomName.value = '';
        refresh();
    } catch {
        errorMessage.value = t('admin.kids_checkin.checkin_error');
    } finally {
        processing.value = false;
    }
};

const performCheckOut = async (checkin: ActiveCheckinItem): Promise<void> => {
    processing.value = true;

    try {
        await axios.post(`/api/kids-checkin/${checkin.id}/check-out`, {
            church_id: props.churchId,
            pickup_guardian_id: checkin.expected_pickup_guardian_id,
        });
        refresh();
    } finally {
        processing.value = false;
    }
};

const registerChild = async (): Promise<void> => {
    processing.value = true;
    errorMessage.value = '';

    try {
        await axios.post('/api/kids-checkin/children', {
            church_id: props.churchId,
            name: childName.value,
            allergies: childAllergies.value || null,
            guardian: guardianName.value
                ? {
                      name: guardianName.value,
                      phone: guardianPhone.value || null,
                      relationship: guardianRelationship.value || null,
                  }
                : undefined,
        });
        registerOpen.value = false;
        childName.value = '';
        childAllergies.value = '';
        guardianName.value = '';
        guardianPhone.value = '';
        guardianRelationship.value = '';
        refresh();
    } finally {
        processing.value = false;
    }
};
</script>

<template>
    <Head :title="t('admin.kids_checkin.title')" />

    <main class="space-y-4 p-3 sm:space-y-6 sm:p-4 md:p-8">
        <AdminPageHeader
            :kicker="t('navigation.ministries')"
            :title="t('admin.kids_checkin.title')"
            :description="t('admin.kids_checkin.description')"
        >
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl border border-primary-foreground/30 px-3.5 py-2.5 text-xs font-bold text-primary-foreground transition hover:bg-primary-foreground/10 sm:px-4 sm:text-sm"
                @click="startCamera"
            >
                <Camera class="size-4 shrink-0" />
                <span>{{ t('admin.kids_checkin.start_camera') }}</span>
            </button>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl bg-primary-foreground px-3.5 py-2.5 text-xs font-black text-primary transition hover:opacity-90 sm:px-4 sm:text-sm"
                @click="registerOpen = true"
            >
                <Plus class="size-4 shrink-0" />
                <span>{{ t('admin.kids_checkin.register_child') }}</span>
            </button>
        </AdminPageHeader>

        <div class="grid gap-4 sm:gap-6 lg:grid-cols-3">
            <section
                class="space-y-4 rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:p-5"
            >
                <h2 class="text-base font-black text-card-foreground">
                    {{ t('admin.kids_checkin.new_checkin') }}
                </h2>
                <video
                    v-show="cameraActive"
                    ref="videoRef"
                    autoplay
                    playsinline
                    class="aspect-video w-full rounded-xl bg-slate-950 object-cover"
                />
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.child') }}
                    <select
                        v-model="selectedChildId"
                        class="mt-1 h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground sm:h-9 sm:rounded-lg"
                    >
                        <option
                            v-for="child in children"
                            :key="child.id"
                            :value="child.id"
                        >
                            {{ child.name }}
                        </option>
                    </select>
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.pickup_guardian') }}
                    <select
                        v-model="selectedPickupGuardianId"
                        class="mt-1 h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground sm:h-9 sm:rounded-lg"
                    >
                        <option value="">—</option>
                        <option
                            v-for="guardian in guardians"
                            :key="guardian.id"
                            :value="guardian.id"
                        >
                            {{ guardian.name }}
                        </option>
                    </select>
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.room') }}
                    <input
                        v-model="roomName"
                        class="mt-1 h-10 w-full rounded-xl border border-input bg-background px-3 text-sm text-foreground sm:h-9 sm:rounded-lg"
                    />
                </label>
                <p v-if="errorMessage" class="text-xs font-bold text-destructive">
                    {{ errorMessage }}
                </p>
                <button
                    type="button"
                    :disabled="processing || !selectedChildId"
                    class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                    @click="performCheckIn"
                >
                    <UserCheck class="size-4" />
                    {{ t('admin.kids_checkin.confirm_checkin') }}
                </button>
            </section>

            <section
                class="rounded-2xl border border-border bg-card p-4 text-card-foreground shadow-sm sm:p-5 lg:col-span-2"
            >
                <h2 class="text-base font-black text-card-foreground">
                    {{ t('admin.kids_checkin.active_title') }}
                </h2>
                <div v-if="activeCheckins.length" class="mt-4 space-y-3">
                    <article
                        v-for="checkin in activeCheckins"
                        :key="checkin.id"
                        class="flex flex-col justify-between gap-3 rounded-xl border border-border bg-background/60 p-3.5 sm:flex-row sm:items-center sm:p-4"
                    >
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-black text-card-foreground">
                                    {{ checkin.child_name }}
                                </p>
                                <span
                                    class="rounded bg-primary/10 px-2 py-0.5 font-mono text-xs font-black text-primary"
                                >
                                    {{ checkin.pickup_code }}
                                </span>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{
                                    checkin.expected_pickup_guardian_name || '—'
                                }}
                                <template v-if="checkin.room_name">
                                    · {{ checkin.room_name }}
                                </template>
                            </p>
                            <p
                                v-if="checkin.allergies"
                                class="mt-1 text-xs font-bold text-destructive"
                            >
                                {{ checkin.allergies }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="inline-flex min-h-10 w-full items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white transition hover:bg-emerald-700 sm:min-h-9 sm:w-auto sm:rounded-lg"
                            @click="performCheckOut(checkin)"
                        >
                            <LogOut class="size-3.5" />
                            {{ t('admin.kids_checkin.checkout') }}
                        </button>
                    </article>
                </div>
                <p v-else class="mt-6 text-center text-sm text-muted-foreground">
                    {{ t('admin.kids_checkin.empty_active') }}
                </p>
            </section>
        </div>

        <AppModal
            v-model:open="registerOpen"
            :title="t('admin.kids_checkin.register_child')"
            scrollable
        >
            <form class="space-y-3" @submit.prevent="registerChild">
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.child_name') }}
                    <input
                        v-model="childName"
                        required
                        class="mt-1 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                    />
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.allergies') }}
                    <input
                        v-model="childAllergies"
                        class="mt-1 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                    />
                </label>
                <label class="block text-xs font-bold text-foreground">
                    {{ t('admin.kids_checkin.guardian_name') }}
                    <input
                        v-model="guardianName"
                        class="mt-1 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                    />
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-xs font-bold text-foreground">
                        {{ t('admin.kids_checkin.guardian_phone') }}
                        <input
                            v-model="guardianPhone"
                            class="mt-1 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                        />
                    </label>
                    <label class="block text-xs font-bold text-foreground">
                        {{ t('admin.kids_checkin.guardian_relationship') }}
                        <input
                            v-model="guardianRelationship"
                            class="mt-1 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm text-foreground"
                        />
                    </label>
                </div>
                <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="min-h-10 rounded-xl border border-border px-4 py-2 text-xs font-bold text-foreground hover:bg-muted sm:min-h-9"
                        @click="registerOpen = false"
                    >
                        {{ t('actions.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="processing || !childName.trim()"
                        class="inline-flex min-h-10 items-center justify-center gap-1 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground hover:opacity-90 disabled:opacity-50 sm:min-h-9"
                    >
                        <Check class="size-3.5" />
                        {{ t('actions.save') }}
                    </button>
                </div>
            </form>
        </AppModal>
    </main>
</template>
