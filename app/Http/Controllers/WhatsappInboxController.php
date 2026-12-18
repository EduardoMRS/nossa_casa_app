<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTicket;
use App\Services\Whatsapp\EvolutionGoClient;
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
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $churchId = $this->resolveChurchId($request);
        $instance = WhatsappInstance::query()->where('church_id', $churchId)->first();

        if ($instance instanceof WhatsappInstance) {
            abort_unless($instance->allowsUser($user), 403);
        } else {
            abort_unless(
                $this->churchAccess()->canManageChurch($user, $churchId, [UserRole::CHURCH_LEADER]),
                403,
            );
        }

        $tickets = $instance instanceof WhatsappInstance
            ? WhatsappTicket::query()
                ->where('whatsapp_instance_id', $instance->id)
                ->with(['assignedTo:id,first_name,last_name,role'])
                ->orderByDesc('last_message_at')
                ->limit(100)
                ->get()
                ->map(fn (WhatsappTicket $ticket): array => [
                    'id' => $ticket->id,
                    'contact_phone' => $ticket->contact_phone,
                    'contact_name' => $ticket->contact_name ?: $ticket->contact_phone,
                    'assigned_to_id' => $ticket->assigned_to_id,
                    'assigned_to_name' => $ticket->assignedTo?->name,
                    'department_role' => $ticket->department_role,
                    'status' => $ticket->status,
                    'unread_count' => $ticket->unread_count,
                    'last_message_at' => $ticket->last_message_at?->toIso8601String(),
                ])
                ->all()
            : [];

        $agents = Church::query()->findOrFail($churchId)
            ->members()
            ->select(['users.id', 'users.first_name', 'users.last_name', 'users.role'])
            ->orderBy('users.first_name')
            ->get()
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'role' => $member->role instanceof UserRole ? $member->role->value : (string) $member->role,
            ])
            ->all();

        return Inertia::render('Admin/WhatsappInbox', [
            'churchId' => $churchId,
            'canManageInstance' => $this->churchAccess()->canManageChurch($user, $churchId, [UserRole::CHURCH_LEADER]),
            'instance' => $instance?->toPublicArray(),
            'tickets' => $tickets,
            'agents' => $agents,
            'availableRoles' => collect([
                UserRole::CHURCH_LEADER,
                UserRole::LEADER,
                UserRole::MEDIA,
                UserRole::TREASURER,
            ])->map(fn (UserRole $role): string => $role->value)->all(),
        ]);
    }

    public function upsertInstance(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $churchId, [UserRole::CHURCH_LEADER]),
            403,
        );

        $validated = $request->validate([
            'allowed_roles' => ['present', 'array'],
            'allowed_roles.*' => ['string', Rule::in([
                UserRole::CHURCH_LEADER->value,
                UserRole::LEADER->value,
                UserRole::MEDIA->value,
                UserRole::TREASURER->value,
            ])],
        ]);

        $instance = WhatsappInstance::query()->where('church_id', $churchId)->first();

        if (! $instance instanceof WhatsappInstance) {
            $church = Church::query()->findOrFail($churchId);
            $instanceName = Str::slug($church->slug.'-'.Str::lower(Str::random(6)));
            $webhookUrl = route('api.webhooks.evolution-go', ['instanceName' => $instanceName]);
            $remote = $this->evolution->createInstance($instanceName, $webhookUrl);

            $instance = WhatsappInstance::query()->create([
                'church_id' => $churchId,
                'instance_name' => $remote['instance_name'],
                'api_token' => $remote['token'],
                'qr_code' => $remote['qrcode'],
                'status' => $remote['qrcode'] ? 'connecting' : 'disconnected',
                'allowed_roles' => $validated['allowed_roles'],
            ]);
        } else {
            $instance->update([
                'allowed_roles' => $validated['allowed_roles'],
            ]);
        }

        return response()->json($instance->toPublicArray(), 201);
    }

    public function connectInstance(Request $request): JsonResponse
    {
        $churchId = $this->resolveChurchId($request);
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $churchId, [UserRole::CHURCH_LEADER]),
            403,
        );

        $instance = WhatsappInstance::query()->where('church_id', $churchId)->firstOrFail();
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
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $churchId, [UserRole::CHURCH_LEADER]),
            403,
        );

        $instance = WhatsappInstance::query()->where('church_id', $churchId)->firstOrFail();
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

        $ticket->update([
            'assigned_to_id' => $request->user()->id,
            'status' => 'in_progress',
        ]);

        return response()->json($ticket->refresh()->load('assignedTo:id,first_name,last_name'));
    }

    public function forward(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);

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
                'sender_id' => $request->user()->id,
                'body' => $validated['note'],
                'sent_at' => now(),
            ]);
        }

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

        return response()->json($message, 201);
    }

    public function close(Request $request, WhatsappTicket $ticket): JsonResponse
    {
        $this->authorizeTicket($request, $ticket);

        $ticket->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);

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
                'body' => $body,
                'sent_at' => now(),
            ]);

            $ticket->increment('unread_count');
            $ticket->update(['last_message_at' => now()]);
        }

        return response()->json(['ok' => true]);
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

    private function resolveChurchId(Request $request): string
    {
        $user = $request->user();
        $requestedChurchId = $request->string('church_id')->toString();

        $churchId = $requestedChurchId !== ''
            && ($user->role === UserRole::SYSTEM || $user->church()->whereKey($requestedChurchId)->exists())
            ? $requestedChurchId
            : ($this->domainContext->churchId() ?? $user?->church?->id);

        abort_unless(is_string($churchId) && $churchId !== '', 422, __('church.context_required'));

        return $churchId;
    }
}
