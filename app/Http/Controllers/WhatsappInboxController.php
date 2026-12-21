<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Events\WhatsappInboxUpdated;
use App\Models\Church;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTicket;
use App\Services\Whatsapp\EvolutionGoClient;
use App\Services\Whatsapp\WhatsappAiResponder;
use App\Support\ChurchDomainContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WhatsappInboxController extends Controller
{
    public function __construct(
        private readonly ChurchDomainContext $domainContext,
        private readonly EvolutionGoClient $evolution,
        private readonly WhatsappAiResponder $aiResponder,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(EvolutionGoClient::isConfigured(), 404);

        $user = $request->user();
        abort_if(in_array($user?->role, [UserRole::GUEST, UserRole::MEMBER], true), 403);

        $churchId = $this->resolveChurchId($request);
        $canManage = $this->canManageScope($user, $churchId);

        $allInstances = WhatsappInstance::query()
            ->when(
                $churchId !== null,
                fn ($q) => $q->where('church_id', $churchId),
                fn ($q) => $q->whereNull('church_id'),
            )
            ->orderBy('created_at')
            ->get();
        $accessibleInstances = $allInstances->filter(fn (WhatsappInstance $inst): bool => $inst->allowsUser($user))->values();

        if ($allInstances->isNotEmpty() && $accessibleInstances->isEmpty() && ! $canManage) {
            abort(403);
        }

        if ($allInstances->isEmpty()) {
            abort_unless($canManage, 403);
        }

        $visibleInstances = $canManage ? $allInstances : $accessibleInstances;
        $accessibleInstanceIds = $visibleInstances->pluck('id')->all();

        $tickets = $accessibleInstanceIds !== []
            ? WhatsappTicket::query()
                ->whereIn('whatsapp_instance_id', $accessibleInstanceIds)
                ->with(['assignedTo:id,first_name,last_name,role', 'instance:id,label,instance_name'])
                ->orderByDesc('last_message_at')
                ->limit(150)
                ->get()
                ->map(fn (WhatsappTicket $ticket): array => [
                    'id' => $ticket->id,
                    'whatsapp_instance_id' => $ticket->whatsapp_instance_id,
                    'instance_label' => $ticket->instance?->label ?: $ticket->instance?->instance_name,
                    'contact_phone' => $ticket->contact_phone,
                    'contact_name' => $ticket->contact_name ?: $ticket->contact_phone,
                    'assigned_to_id' => $ticket->assigned_to_id,
                    'assigned_to_name' => $ticket->assignedTo?->name,
                    'department_role' => $ticket->department_role,
                    'status' => $ticket->status,
                    'ai_paused' => (bool) $ticket->ai_paused,
                    'human_requested' => (bool) $ticket->human_requested,
                    'unread_count' => $ticket->unread_count,
                    'last_message_at' => $ticket->last_message_at?->toIso8601String(),
                ])
                ->all()
            : [];

        $agents = $churchId !== null
            ? Church::query()->findOrFail($churchId)
                ->members()
                ->select(['users.id', 'users.first_name', 'users.last_name', 'users.role'])
                ->whereNotIn('users.role', [UserRole::GUEST->value, UserRole::MEMBER->value])
                ->orderBy('users.first_name')
                ->get()
                ->map(fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'role' => $member->role instanceof UserRole ? $member->role->value : (string) $member->role,
                ])
                ->all()
            : User::query()
                ->select(['id', 'first_name', 'last_name', 'role'])
                ->whereIn('role', [UserRole::SYSTEM->value, UserRole::SUPERADMIN->value])
                ->orderBy('first_name')
                ->get()
                ->map(fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'role' => $member->role instanceof UserRole ? $member->role->value : (string) $member->role,
                ])
                ->all();

        return Inertia::render('Admin/WhatsappInbox', [
            'churchId' => $churchId,
            'isPortalScope' => $churchId === null,
            'canManageInstance' => $canManage,
            'instance' => $visibleInstances->first()?->toPublicArray(),
            'instances' => $visibleInstances->map(fn (WhatsappInstance $inst): array => $inst->toPublicArray())->all(),
            'tickets' => $tickets,
            'agents' => $agents,
            'availableRoles' => collect([
                UserRole::CHURCH_LEADER,
                UserRole::LEADER,
                UserRole::MEDIA,
                UserRole::TREASURER,
                UserRole::SYSTEM,
            ])->map(fn (UserRole $role): string => $role->value)->all(),
        ]);
    }

    public function upsertInstance(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($this->canManageScope($request->user(), $churchId), 403);

        $validated = $request->validate([
            'instance_id' => ['nullable', 'string', 'exists:whatsapp_instances,id'],
            'label' => ['nullable', 'string', 'max:120'],
            'allowed_roles' => ['present', 'array'],
            'allowed_roles.*' => ['string', Rule::in([
                UserRole::CHURCH_LEADER->value,
                UserRole::LEADER->value,
                UserRole::MEDIA->value,
                UserRole::TREASURER->value,
                UserRole::SUPERADMIN->value,
                UserRole::SYSTEM->value,
            ])],
            'allowed_user_ids' => ['sometimes', 'array'],
            'allowed_user_ids.*' => ['string', 'exists:users,id'],
            'ai_enabled' => ['sometimes', 'boolean'],
            'ai_guide' => ['nullable', 'string', 'max:4000'],
        ]);

        $allowedUserIds = [];
        if (! empty($validated['allowed_user_ids'])) {
            $allowedUserIds = $churchId !== null
                ? Church::query()->findOrFail($churchId)
                    ->members()
                    ->whereNotIn('users.role', [UserRole::GUEST->value, UserRole::MEMBER->value])
                    ->whereIn('users.id', $validated['allowed_user_ids'])
                    ->pluck('users.id')
                    ->all()
                : User::query()
                    ->whereIn('role', [UserRole::SYSTEM->value, UserRole::SUPERADMIN->value])
                    ->whereIn('id', $validated['allowed_user_ids'])
                    ->pluck('id')
                    ->all();
        }

        $instance = ! empty($validated['instance_id'])
            ? WhatsappInstance::query()
                ->when(
                    $churchId !== null,
                    fn ($q) => $q->where('church_id', $churchId),
                    fn ($q) => $q->whereNull('church_id'),
                )
                ->findOrFail($validated['instance_id'])
            : null;

        if (! $instance instanceof WhatsappInstance) {
            $slugPrefix = $churchId !== null
                ? Church::query()->findOrFail($churchId)->slug
                : 'portal-support';
            $instanceName = Str::slug($slugPrefix.'-'.Str::lower(Str::random(6)));
            $webhookUrl = route('api.webhooks.evolution-go', ['instanceName' => $instanceName]);
            $remote = $this->evolution->createInstance($instanceName, $webhookUrl);

            $instance = WhatsappInstance::query()->create([
                'church_id' => $churchId,
                'instance_name' => $remote['instance_name'],
                'label' => $validated['label'] ?? ($churchId === null ? 'Portal Support' : null),
                'api_token' => $remote['token'],
                'qr_code' => $remote['qrcode'],
                'status' => $remote['qrcode'] ? 'connecting' : 'disconnected',
                'allowed_roles' => $validated['allowed_roles'],
                'allowed_user_ids' => $allowedUserIds,
                'ai_enabled' => $request->boolean('ai_enabled', false),
                'ai_guide' => $validated['ai_guide'] ?? null,
            ]);
        } else {
            $instance->update([
                'label' => $validated['label'] ?? $instance->label,
                'allowed_roles' => $validated['allowed_roles'],
                'allowed_user_ids' => $allowedUserIds,
                'ai_enabled' => $request->has('ai_enabled') ? $request->boolean('ai_enabled') : $instance->ai_enabled,
                'ai_guide' => array_key_exists('ai_guide', $validated) ? $validated['ai_guide'] : $instance->ai_guide,
            ]);
        }

        return response()->json($instance->toPublicArray(), 201);
    }

    public function connectInstance(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($this->canManageScope($request->user(), $churchId), 403);

        $instance = $this->findScopeInstance($churchId, $request->input('instance_id'));
        $result = $this->evolution->connectQr($instance);

        $instance->update([
            'qr_code' => $result['qrcode'],
            'status' => $result['status'],
            'last_connected_at' => $result['status'] === 'connected' ? now() : $instance->last_connected_at,
        ]);

        return response()->json($instance->refresh()->toPublicArray());
    }

    public function disconnectInstance(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless($this->canManageScope($request->user(), $churchId), 403);

        $instance = $this->findScopeInstance($churchId, $request->input('instance_id'));
        $this->evolution->logout($instance);

        $instance->update([
            'status' => 'disconnected',
            'qr_code' => null,
        ]);

        return response()->json($instance->refresh()->toPublicArray());
    }

    public function messages(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);

        $ticket->update(['unread_count' => 0]);

        $messages = $ticket->messages()
            ->with('sender:id,first_name,last_name')
            ->orderBy('sent_at')
            ->get()
            ->map(fn (WhatsappMessage $msg): array => [
                'id' => $msg->id,
                'direction' => $msg->direction,
                'body' => $msg->body,
                'media_url' => $msg->media_url,
                'media_type' => $msg->media_type,
                'sender_name' => $msg->sender?->name,
                'sent_at' => $msg->sent_at?->toIso8601String(),
            ]);

        return response()->json($messages);
    }

    public function assume(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);
        $this->ensureExclusiveTicketAccess($request->user(), $ticket);

        $ticket->update([
            'assigned_to_id' => $request->user()->id,
            'status' => 'in_progress',
            'ai_paused' => true,
            'human_requested' => false,
        ]);

        WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'assumed');

        return response()->json($ticket->refresh()->load('assignedTo:id,first_name,last_name'));
    }

    public function release(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);
        $user = $request->user();

        if (
            $ticket->assigned_to_id !== null
            && $ticket->assigned_to_id !== $user->id
            && ! in_array($user->role, [UserRole::CHURCH_LEADER, UserRole::SYSTEM], true)
        ) {
            abort(409, __('whatsapp.ticket_locked_by_other'));
        }

        $ticket->update([
            'assigned_to_id' => null,
            'status' => 'open',
        ]);

        WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'released');

        return response()->json($ticket->refresh());
    }

    public function forward(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);
        $user = $request->user();

        if (
            $ticket->assigned_to_id !== null
            && $ticket->assigned_to_id !== $user->id
            && ! in_array($user->role, [UserRole::CHURCH_LEADER, UserRole::SYSTEM], true)
        ) {
            abort(409, __('whatsapp.ticket_locked_by_other'));
        }

        $validated = $request->validate([
            'target_user_id' => ['nullable', 'string', 'exists:users,id'],
            'department_role' => ['nullable', 'string', Rule::in([
                UserRole::CHURCH_LEADER->value,
                UserRole::LEADER->value,
                UserRole::MEDIA->value,
                UserRole::TREASURER->value,
            ])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($validated['target_user_id']) && empty($validated['department_role'])) {
            throw ValidationException::withMessages([
                'target_user_id' => __('whatsapp.forward_target_required'),
            ]);
        }

        if (! empty($validated['target_user_id'])) {
            $belongsToChurch = Church::query()->findOrFail($ticket->church_id)
                ->members()
                ->whereNotIn('users.role', [UserRole::GUEST->value, UserRole::MEMBER->value])
                ->where('users.id', $validated['target_user_id'])
                ->exists();

            if (! $belongsToChurch) {
                throw ValidationException::withMessages([
                    'target_user_id' => __('whatsapp.forward_same_church_required'),
                ]);
            }
        }

        $ticket->update([
            'assigned_to_id' => $validated['target_user_id'] ?? null,
            'department_role' => $validated['department_role'] ?? $ticket->department_role,
            'status' => ! empty($validated['target_user_id']) ? 'in_progress' : 'open',
        ]);

        if (! empty($validated['note'])) {
            WhatsappMessage::query()->create([
                'whatsapp_ticket_id' => $ticket->id,
                'direction' => 'internal_note',
                'sender_id' => $user->id,
                'body' => $validated['note'],
                'sent_at' => now(),
            ]);
        }

        WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'forwarded');

        return response()->json($ticket->refresh()->load('assignedTo:id,first_name,last_name'));
    }

    public function sendMessage(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4096'],
            'is_internal' => ['sometimes', 'boolean'],
        ]);

        $isInternal = $request->boolean('is_internal', false);

        if (! $isInternal) {
            $this->ensureExclusiveTicketAccess($request->user(), $ticket);
        }

        $externalId = null;

        if (! $isInternal) {
            $result = $this->evolution->sendTextMessage(
                $ticket->instance,
                $ticket->contact_phone,
                $validated['body'],
            );
            $externalId = $result['id'];
        }

        $message = WhatsappMessage::query()->create([
            'whatsapp_ticket_id' => $ticket->id,
            'external_id' => $externalId,
            'direction' => $isInternal ? 'internal_note' : 'outbound',
            'sender_id' => $request->user()->id,
            'body' => $validated['body'],
            'sent_at' => now(),
        ]);

        if (! $isInternal) {
            $ticket->update([
                'last_message_at' => now(),
                'assigned_to_id' => $ticket->assigned_to_id ?? $request->user()->id,
                'status' => 'in_progress',
            ]);
        }

        WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'message');

        return response()->json($message, 201);
    }

    public function close(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);

        $ticket->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);

        WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'closed');

        return response()->json($ticket->refresh());
    }

    public function webhook(Request $request, string $instanceName): JsonResponse
    {
        $secret = (string) config('services.evolution_go.webhook_secret');
        if ($secret !== '') {
            $provided = (string) ($request->header('X-Webhook-Secret') ?: $request->header('apikey') ?: '');
            abort_unless(hash_equals($secret, $provided), 403);
        }

        $instance = WhatsappInstance::query()->where('instance_name', $instanceName)->firstOrFail();
        $event = (string) $request->input('event', '');

        if ($event === 'connection.update' || $event === 'CONNECTION_UPDATE') {
            $state = (string) $request->input('data.state', '');
            $status = match ($state) {
                'open', 'connected' => 'connected',
                'connecting' => 'connecting',
                default => 'disconnected',
            };

            $instance->update([
                'status' => $status,
                'qr_code' => $status === 'connected' ? null : $instance->qr_code,
                'last_connected_at' => $status === 'connected' ? now() : $instance->last_connected_at,
            ]);

            return response()->json(['ok' => true]);
        }

        if ($event === 'messages.upsert' || $event === 'MESSAGES_UPSERT') {
            $fromMe = (bool) $request->input('data.key.fromMe', false);

            if ($fromMe) {
                return response()->json(['ok' => true]);
            }

            $remoteJid = (string) $request->input('data.key.remoteJid', '');
            $phone = preg_replace('/@.*$/', '', $remoteJid) ?: '';

            if ($phone === '') {
                return response()->json(['ok' => true]);
            }

            $messageData = (array) $request->input('data.message', []);
            $hasMedia = collect([
                'audioMessage',
                'imageMessage',
                'videoMessage',
                'documentMessage',
                'stickerMessage',
            ])->contains(fn (string $key): bool => isset($messageData[$key]));

            $body = (string) (
                $request->input('data.message.conversation')
                ?: $request->input('data.message.extendedTextMessage.text')
                ?: ''
            );

            $ticket = WhatsappTicket::query()
                ->where('whatsapp_instance_id', $instance->id)
                ->where('contact_phone', $phone)
                ->whereIn('status', ['open', 'in_progress'])
                ->first();

            if (! $ticket instanceof WhatsappTicket) {
                $ticket = WhatsappTicket::query()->create([
                    'church_id' => $instance->church_id,
                    'whatsapp_instance_id' => $instance->id,
                    'contact_phone' => $phone,
                    'contact_name' => $request->input('data.pushName') ?: $phone,
                    'status' => 'open',
                ]);
            }

            WhatsappMessage::query()->create([
                'whatsapp_ticket_id' => $ticket->id,
                'external_id' => $request->input('data.key.id'),
                'direction' => 'inbound',
                'body' => $body !== '' ? $body : ($hasMedia ? '[media]' : ''),
                'media_type' => $hasMedia ? 'media' : null,
                'sent_at' => now(),
            ]);

            $ticket->increment('unread_count');
            $ticket->update(['last_message_at' => now()]);

            $humanRequested = $hasMedia || $this->aiResponder->wantsHuman($body);

            if ($humanRequested) {
                $ticket->update([
                    'ai_paused' => true,
                    'human_requested' => true,
                ]);
                WhatsappInboxUpdated::dispatch($instance->church_id, $ticket->id, 'human_requested');
            } else {
                WhatsappInboxUpdated::dispatch($instance->church_id, $ticket->id, 'inbound');

                if ($instance->ai_enabled && ! $ticket->ai_paused && $ticket->assigned_to_id === null && $body !== '') {
                    $this->aiResponder->reply($ticket->refresh(), $body);
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function ensureExclusiveTicketAccess(User $user, WhatsappTicket $ticket): void
    {
        if ($ticket->assigned_to_id !== null && $ticket->assigned_to_id !== $user->id) {
            abort(409, __('whatsapp.ticket_locked_by_other'));
        }
    }

    private function authorizeTicket(Request $request, WhatsappTicket $ticket): void
    {
        $user = $request->user();
        $instance = $ticket->instance;

        abort_unless($instance instanceof WhatsappInstance && $instance->allowsUser($user), 403);

        if ($user->role !== UserRole::SYSTEM) {
            abort_unless($user->church()->whereKey($ticket->church_id)->exists(), 403);
        }
    }

    private function canManageScope(?User $user, ?string $churchId): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->role === UserRole::SYSTEM) {
            return true;
        }

        if ($churchId === null) {
            return false;
        }

        return $this->churchAccess()->canManageChurch($user, $churchId, [UserRole::CHURCH_LEADER]);
    }

    private function findScopeInstance(?string $churchId, mixed $instanceId = null): WhatsappInstance
    {
        $query = WhatsappInstance::query()->when(
            $churchId !== null,
            fn ($q) => $q->where('church_id', $churchId),
            fn ($q) => $q->whereNull('church_id'),
        );

        if (is_string($instanceId) && $instanceId !== '') {
            return $query->findOrFail($instanceId);
        }

        return $query->orderBy('created_at')->firstOrFail();
    }

    private function resolveChurchId(Request $request): ?string
    {
        $user = $request->user();
        $requestedChurchId = $request->string('church_id')->toString();

        $churchId = $requestedChurchId !== ''
            && ($user->role === UserRole::SYSTEM || $user->church()->whereKey($requestedChurchId)->exists())
            ? $requestedChurchId
            : ($this->domainContext->churchId() ?? ($user->role === UserRole::SYSTEM ? null : $user?->church?->id));

        if ($churchId === null && $user->role === UserRole::SYSTEM) {
            return null;
        }

        abort_unless(is_string($churchId) && $churchId !== '', 422, __('church.context_required'));

        return $churchId;
    }
}
