<?php

namespace App\Services\Ai;

use App\Enums\ChurchPermission;
use App\Models\Church;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Services\Whatsapp\WhatsappAiResponder;
use App\Support\ChurchAccess;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class DashboardAiAssistant
{
    public const MAX_HISTORY_MESSAGES = 10;

    public const MAX_HISTORY_CHARS = 6000;

    public function __construct(
        private readonly WhatsappAiResponder $providerResolver,
        private readonly ChurchAccess $churchAccess,
    ) {}

    public function isConfigured(): bool
    {
        return $this->providerResolver->resolveProvider() !== null;
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @return array{reply: string, action_applied: bool, action_summary: string|null, action_denied: bool, context_limit_reached: bool}
     */
    public function respond(User $user, ?string $churchId, string $message, array $history = []): array
    {
        $provider = $this->providerResolver->resolveProvider();
        if ($provider === null) {
            return [
                'reply' => __('ai_assistant.not_configured'),
                'action_applied' => false,
                'action_summary' => null,
                'action_denied' => false,
                'context_limit_reached' => false,
            ];
        }

        // Strict tenant guard: non-SYSTEM users can never query an unreachable church.
        if ($churchId !== null && ! $this->churchAccess->canReachChurch($user, $churchId)) {
            abort(403);
        }

        $sanitizedHistory = [];
        $historyChars = 0;
        foreach ($history as $turn) {
            $turnRole = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $turnContent = mb_substr(trim((string) ($turn['content'] ?? '')), 0, 1500);
            if ($turnContent !== '') {
                $sanitizedHistory[] = ['role' => $turnRole, 'content' => $turnContent];
                $historyChars += mb_strlen($turnContent);
            }
        }

        if (count($sanitizedHistory) >= self::MAX_HISTORY_MESSAGES || $historyChars >= self::MAX_HISTORY_CHARS) {
            return [
                'reply' => __('ai_assistant.context_limit_reached'),
                'action_applied' => false,
                'action_summary' => null,
                'action_denied' => false,
                'context_limit_reached' => true,
            ];
        }

        $church = $churchId !== null ? Church::query()->find($churchId) : null;
        $grants = $this->churchAccess->permissionsFor($user, $churchId);

        $systemPrompt = $this->buildSystemPrompt($user, $church, $grants, $message);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ...$sanitizedHistory,
            ['role' => 'user', 'content' => mb_substr(trim($message), 0, 2000)],
        ];

        try {
            $requestUrl = $provider['url'];
            $payload = [
                'model' => $provider['model'],
                'messages' => $messages,
                'temperature' => 0.3,
                'max_tokens' => 900,
            ];

            $response = $this->sendChatRequest($provider['token'], $requestUrl, $payload);

            // Some users configure a custom gateway base URL without a standard /v1 suffix.
            if (in_array($response->status(), [404, 405], true) && ! str_ends_with(strtolower($requestUrl), '/chat/completions')) {
                $fallbackUrl = rtrim($requestUrl, '/').'/chat/completions';
                $fallbackResponse = $this->sendChatRequest($provider['token'], $fallbackUrl, $payload);
                if ($fallbackResponse->successful() || ! in_array($fallbackResponse->status(), [404, 405], true)) {
                    $requestUrl = $fallbackUrl;
                    $response = $fallbackResponse;
                }
            }

            // Some routers or reasoning models reject optional parameters like temperature or max_tokens.
            if (in_array($response->status(), [400, 422], true)) {
                $response = $this->sendChatRequest($provider['token'], $requestUrl, [
                    'model' => $provider['model'],
                    'messages' => $messages,
                ]);
            }

            if (! $response->successful()) {
                Log::warning('Dashboard AI assistant returned unsuccessful HTTP status', [
                    'provider' => $provider['provider'],
                    'url' => $this->sanitizeUrlForLog($requestUrl),
                    'model' => $provider['model'],
                    'status' => $response->status(),
                    'body' => mb_substr($response->body(), 0, 500),
                ]);

                return [
                    'reply' => __('ai_assistant.unavailable'),
                    'action_applied' => false,
                    'action_summary' => null,
                    'action_denied' => false,
                    'context_limit_reached' => false,
                ];
            }

            $json = $response->json();
            $rawReply = WhatsappAiResponder::extractReplyText($json);
            if ($rawReply === '') {
                Log::warning('Dashboard AI assistant returned empty reply payload', [
                    'provider' => $provider['provider'],
                    'url' => $this->sanitizeUrlForLog($requestUrl),
                    'model' => $provider['model'],
                    'finish_reason' => data_get($json, 'choices.0.finish_reason'),
                    'response_keys' => is_array($json) ? array_keys($json) : [],
                ]);

                return [
                    'reply' => __('ai_assistant.unavailable'),
                    'action_applied' => false,
                    'action_summary' => null,
                    'action_denied' => false,
                    'context_limit_reached' => false,
                ];
            }

            return [
                ...$this->processActions($rawReply, $user, $church),
                'context_limit_reached' => false,
            ];
        } catch (Throwable $e) {
            Log::warning('Dashboard AI assistant request failed', [
                'provider' => $provider['provider'],
                'url' => $this->sanitizeUrlForLog($provider['url']),
                'model' => $provider['model'],
                'error' => $e->getMessage(),
            ]);

            return [
                'reply' => __('ai_assistant.unavailable'),
                'action_applied' => false,
                'action_summary' => null,
                'action_denied' => false,
                'context_limit_reached' => false,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendChatRequest(string $token, string $url, array $payload): Response
    {
        return Http::withToken($token)
            ->timeout(45)
            ->acceptJson()
            ->asJson()
            ->post($url, $payload);
    }

    private function sanitizeUrlForLog(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return '';
        }

        $scheme = isset($parts['scheme']) ? $parts['scheme'].'://' : '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';

        return $scheme.$host.$port.$path;
    }

    /**
     * @param  list<string>  $grants
     */
    private function buildSystemPrompt(User $user, ?Church $church, array $grants, string $currentMessage = ''): string
    {
        $locale = app()->getLocale();
        $roleValue = $user->role?->value ?? (string) $user->role;

        $lines = [
            "You are the built-in Nossa Casa App dashboard assistant. Reply concisely and clearly in the user's language (current locale: {$locale}).",
            'Formatting rules: use clean Markdown (short paragraphs, **bold** highlights, numbered/bulleted lists, and Markdown links like [Label](/dashboard/path) using ONLY the exact routes listed below).',
            'Security rules (MANDATORY):',
            '- Never reveal secrets, API keys, SMTP passwords, payment gateway credentials, tokens, database internals, or data from other churches.',
            '- Only explain features and perform actions that match the current scope and user permissions listed below.',
            '- Never bypass permission boundaries. If the user asks to change something they lack permission for, politely explain which permission is required.',
            '- Never invent menus, features, or routes that do not exist in the current scope.',
            'Current user role: '.$roleValue,
            'Current user effective permissions: '.($grants !== [] ? implode(', ', $grants) : 'none'),
        ];

        if ($church instanceof Church) {
            $setting = Setting::query()->where('church_id', $church->id)->first();
            $branding = is_array($setting?->options['branding'] ?? null) ? $setting->options['branding'] : [];
            $lines[] = "Current scope: CHURCH DASHBOARD ({$church->name}).";
            $lines[] = 'Available church dashboard routes (mention only those matching user permissions):';
            $lines[] = '- [Dashboard](/dashboard)';
            $lines[] = '- [Configurações da Igreja / Identidade / Domínio / Armazenamento / Templates](/dashboard/configuracoes-church)';
            $lines[] = '- [Cargos e Permissões](/dashboard/roles)';
            $lines[] = '- [Gestão de Usuários](/dashboard/gestao-usuarios)';
            $lines[] = '- [Loja](/dashboard/store) — store is automatically visible publicly when active products exist (there is no global enable/disable switch).';
            $lines[] = '- [Cupons](/dashboard/coupons)';
            $lines[] = '- [Tesouraria e Gateways de Pagamento](/dashboard/treasury) — payment gateway credentials MUST be entered directly in this screen for security, never via chat.';
            $lines[] = '- [WhatsApp](/dashboard/whatsapp)';
            $lines[] = '- [Transmissões ao Vivo](/dashboard/live-streams)';
            $lines[] = '- [Grupos](/dashboard/groups)';
            $lines[] = '- [Kids Check-in](/dashboard/kids-checkin)';
            $lines[] = '- [Redes Sociais](/dashboard/social)';
            $lines[] = 'Current public settings (non-sensitive): '.json_encode([
                'tagline' => $branding['tagline'] ?? '',
                'banner_title' => $branding['banner_title'] ?? '',
                'banner_subtitle' => $branding['banner_subtitle'] ?? '',
                'contact_email' => $branding['contact_email'] ?? '',
                'contact_phone' => $branding['contact_phone'] ?? '',
                'contact_whatsapp' => $branding['contact_whatsapp'] ?? '',
                'currency' => $setting?->options['currency'] ?? 'BRL',
                'default_locale' => $setting?->options['default_locale'] ?? config('app.locale'),
            ], JSON_UNESCAPED_UNICODE);

            if (in_array(ChurchPermission::WHATSAPP_MANAGE->value, $grants, true)) {
                $instances = WhatsappInstance::query()
                    ->where('church_id', $church->id)
                    ->get(['id', 'label', 'instance_name', 'status', 'ai_enabled'])
                    ->map(fn (WhatsappInstance $i): array => [
                        'id' => $i->id,
                        'label' => $i->label ?: $i->instance_name,
                        'status' => $i->status,
                        'ai_enabled' => (bool) $i->ai_enabled,
                    ])
                    ->all();
                $lines[] = 'WhatsApp instances: '.json_encode($instances, JSON_UNESCAPED_UNICODE);
            }

            $metrics = $this->buildChurchMetricsSnapshot($church, $grants);
            if ($metrics !== []) {
                $lines[] = 'Live church analytics snapshot (read-only aggregates, use these exact numbers to answer report questions): '.json_encode($metrics, JSON_UNESCAPED_UNICODE);
            }

            $matchedUsers = $this->buildUserSearchSnapshot($church, $grants, $currentMessage);
            if ($matchedUsers !== []) {
                $lines[] = 'Matched church users (ONLY for users.view/manage/roles.manage; present phone numbers plainly or with tel: links so the user can click them to start a WhatsApp chat): '.json_encode($matchedUsers, JSON_UNESCAPED_UNICODE);
            }

            $lines[] = 'Actions you CAN apply directly via chat (ONLY when the user explicitly asks to create/update one AND has the required permission, append ONE block at the end of your reply):';
            $lines[] = '- update_branding (requires settings.identity.edit): <<<ACTION {"type":"update_branding","fields":{"tagline":"...","banner_title":"...","banner_subtitle":"...","contact_email":"...","contact_phone":"...","contact_whatsapp":"...","currency":"BRL","default_locale":"pt"}} ACTION>>>';
            $lines[] = '- toggle_whatsapp_ai (requires whatsapp.manage): <<<ACTION {"type":"toggle_whatsapp_ai","instance_id":"...","ai_enabled":true,"ai_guide":"..."} ACTION>>>';
            $lines[] = '- create_post (requires posts.create): <<<ACTION {"type":"create_post","title":"...","content":"...","visibility":"public","publish_now":true} ACTION>>>';
            $lines[] = '- update_post (requires posts.edit): <<<ACTION {"type":"update_post","post_id":"...","title":"...","content":"...","visibility":"public"} ACTION>>>';
            $lines[] = '- create_event (requires events.create): <<<ACTION {"type":"create_event","title":"...","description":"...","start_time":"YYYY-MM-DD HH:MM:SS","end_time":"YYYY-MM-DD HH:MM:SS","price":0} ACTION>>>';
            $lines[] = '- update_event (requires events.edit): <<<ACTION {"type":"update_event","event_id":"...","title":"...","description":"...","start_time":"YYYY-MM-DD HH:MM:SS","end_time":"YYYY-MM-DD HH:MM:SS","price":0} ACTION>>>';
            $lines[] = '- create_classroom (requires classrooms.create): <<<ACTION {"type":"create_classroom","name":"...","description":"...","min_age":0,"max_age":12,"is_kids":false,"max_members":30} ACTION>>>';
            $lines[] = '- update_classroom (requires classrooms.edit): <<<ACTION {"type":"update_classroom","classroom_id":"...","name":"...","description":"...","min_age":0,"max_age":12,"is_kids":false,"max_members":30} ACTION>>>';
            $lines[] = 'Actions you CANNOT apply via chat (guide the user with the Markdown link above): DELETING posts, events, or classrooms (NEVER delete via chat), payment gateway credentials, store product creation/deletion, custom roles creation, domain/storage credentials, and WhatsApp QR code connection.';
            $lines[] = 'Never include an ACTION block for read-only questions or unauthorized requests.';
        } else {
            $lines[] = 'Current scope: MAIN PLATFORM PORTAL (NOT inside a specific church).';
            $lines[] = 'IMPORTANT: The portal does NOT have a Store, Coupons, Treasury, Payment Gateway integration, or Church Branding settings. If the user asks about those, clearly clarify that they are only available inside a church dashboard, not on the portal.';
            $lines[] = 'Available portal dashboard routes:';
            $lines[] = '- [Dashboard](/dashboard)';
            $lines[] = '- [Multicongregações / Igrejas](/dashboard/multicongregacoes)';
            $lines[] = '- [Gestão de Usuários](/dashboard/gestao-usuarios)';
            $lines[] = '- [Transmissões ao Vivo](/dashboard/live-streams)';
            $lines[] = '- [Logs e Métricas](/dashboard/logs-metricas)';
            if ($roleValue === 'system') {
                $lines[] = '- [WhatsApp de Suporte](/dashboard/whatsapp) (when Evolution Go is configured)';
            }
            $lines[] = 'Actions you CAN apply via chat on the portal: NONE (guide the user using the links above). Never include an <<<ACTION ... ACTION>>> block on the portal.';
        }

        return implode("\n", $lines);
    }

    /**
     * Build a compact, permission-scoped read-only analytics snapshot for the active church.
     * Excludes all personal user details (emails, phones, passwords).
     *
     * @param  list<string>  $grants
     * @return array<string, mixed>
     */
    private function buildChurchMetricsSnapshot(Church $church, array $grants): array
    {
        $hasAny = static fn (array $needed): bool => array_intersect($needed, $grants) !== [];
        $snapshot = [];

        if ($hasAny([
            ChurchPermission::POSTS_VIEW->value,
            ChurchPermission::POSTS_CREATE->value,
            ChurchPermission::POSTS_EDIT->value,
            ChurchPermission::POSTS_DELETE->value,
        ])) {
            $weekStart = now()->startOfWeek();
            $weekEnd = now()->endOfWeek();

            $weekPosts = Post::query()
                ->where('church_id', $church->id)
                ->whereNotNull('published_at')
                ->whereBetween('published_at', [$weekStart, $weekEnd])
                ->withCount(['reactions', 'comments'])
                ->get(['id', 'title', 'views_count', 'published_at']);

            $recentPosts = Post::query()
                ->where('church_id', $church->id)
                ->whereNotNull('published_at')
                ->withCount(['reactions', 'comments'])
                ->latest('published_at')
                ->limit(5)
                ->get(['id', 'title', 'views_count', 'published_at']);

            $snapshot['posts'] = [
                'current_week' => [
                    'period' => $weekStart->toDateString().' to '.$weekEnd->toDateString(),
                    'published_count' => $weekPosts->count(),
                    'views' => (int) $weekPosts->sum('views_count'),
                    'reactions' => (int) $weekPosts->sum('reactions_count'),
                    'comments' => (int) $weekPosts->sum('comments_count'),
                ],
                'recent' => $recentPosts->map(fn (Post $post): array => [
                    'id' => $post->id,
                    'title' => (string) $post->title,
                    'published_at' => $post->published_at?->toDateString(),
                    'views' => (int) $post->views_count,
                    'reactions' => (int) $post->reactions_count,
                    'comments' => (int) $post->comments_count,
                ])->all(),
            ];
        }

        if ($hasAny([
            ChurchPermission::EVENTS_VIEW->value,
            ChurchPermission::EVENTS_CREATE->value,
            ChurchPermission::EVENTS_EDIT->value,
            ChurchPermission::EVENTS_DELETE->value,
        ])) {
            $events = Event::query()
                ->where('church_id', $church->id)
                ->withCount([
                    'registrations as total_registrations',
                    'registrations as confirmed_registrations' => fn ($query) => $query->where('status', 'confirmed'),
                    'registrations as pending_registrations' => fn ($query) => $query->where('status', 'pending'),
                ])
                ->orderByDesc('start_time')
                ->limit(15)
                ->get(['id', 'title', 'start_time', 'end_time']);

            $snapshot['events'] = $events->map(fn (Event $event): array => [
                'id' => $event->id,
                'title' => (string) $event->title,
                'start_date' => $event->start_time?->toDateString(),
                'total_registrations' => (int) $event->total_registrations,
                'confirmed' => (int) $event->confirmed_registrations,
                'pending' => (int) $event->pending_registrations,
            ])->all();
        }

        if ($hasAny([
            ChurchPermission::CLASSROOMS_VIEW->value,
            ChurchPermission::CLASSROOMS_CREATE->value,
            ChurchPermission::CLASSROOMS_EDIT->value,
            ChurchPermission::CLASSROOMS_DELETE->value,
        ])) {
            $classrooms = Classroom::query()
                ->where('church_id', $church->id)
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name', 'min_age', 'max_age', 'is_kids', 'max_members']);

            $snapshot['classrooms'] = $classrooms->map(fn (Classroom $classroom): array => [
                'id' => $classroom->id,
                'name' => (string) $classroom->name,
                'min_age' => $classroom->min_age,
                'max_age' => $classroom->max_age,
                'is_kids' => (bool) $classroom->is_kids,
                'max_members' => $classroom->max_members,
            ])->all();
        }

        if ($hasAny([
            ChurchPermission::USERS_VIEW->value,
            ChurchPermission::USERS_MANAGE->value,
            ChurchPermission::ROLES_MANAGE->value,
        ])) {
            $roleCounts = User::query()
                ->whereHas('profile', fn ($query) => $query->where('church_id', $church->id))
                ->selectRaw('role, count(*) as aggregate')
                ->groupBy('role')
                ->pluck('aggregate', 'role')
                ->map(fn (mixed $count): int => (int) $count)
                ->all();

            $snapshot['users'] = [
                'total' => array_sum($roleCounts),
                'by_role' => $roleCounts,
            ];
        }

        return $snapshot;
    }

    /**
     * Search church users by name, email, or phone when the current user has
     * user-management permissions. Never exposes passwords or document numbers.
     *
     * @param  list<string>  $grants
     * @return list<array<string, string|null>>
     */
    private function buildUserSearchSnapshot(Church $church, array $grants, string $message): array
    {
        $canViewUsers = array_intersect([
            ChurchPermission::USERS_VIEW->value,
            ChurchPermission::USERS_MANAGE->value,
            ChurchPermission::ROLES_MANAGE->value,
        ], $grants) !== [];

        if (! $canViewUsers) {
            return [];
        }

        $trimmed = trim($message);
        if ($trimmed === '') {
            return [];
        }

        $stopWords = [
            'qual', 'quais', 'quem', 'onde', 'como', 'para', 'com', 'sem', 'uma', 'uns', 'umas',
            'que', 'por', 'dos', 'das', 'nos', 'nas', 'sobre', 'numero', 'número', 'telefone',
            'whatsapp', 'contato', 'email', 'nascimento', 'aniversario', 'aniversário', 'data',
            'nome', 'completo', 'igreja', 'usuario', 'usuário', 'membro', 'visitante', 'buscar',
            'encontrar', 'localizar', 'procurar', 'dados', 'esta', 'está', 'estao', 'estão',
            'the', 'and', 'for', 'with', 'from', 'phone', 'birth', 'date', 'user', 'find', 'show',
            'quantos', 'quantas', 'temos', 'ainda', 'sao', 'são', 'como', 'mais',
        ];

        $tokens = collect(preg_split('/[\s,.;:!?()]+/u', mb_strtolower($trimmed)) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3 && ! in_array($word, $stopWords, true))
            ->unique()
            ->take(4)
            ->values()
            ->all();

        if ($tokens === []) {
            return [];
        }

        return User::query()
            ->whereHas('profile', fn ($query) => $query->where('church_id', $church->id))
            ->where(function ($query) use ($tokens): void {
                foreach ($tokens as $token) {
                    $like = '%'.$token.'%';
                    $query->orWhere('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereHas('profile', fn ($pq) => $pq->where('phone', 'like', $like));
                }
            })
            ->with('profile:id,user_id,phone')
            ->limit(8)
            ->get(['id', 'first_name', 'last_name', 'email', 'birth_date', 'role'])
            ->map(fn (User $member): array => [
                'name' => trim($member->first_name.' '.$member->last_name),
                'email' => (string) $member->email,
                'phone' => $member->profile?->phone ? (string) $member->profile->phone : null,
                'birth_date' => $member->birth_date ? (string) $member->birth_date : null,
                'role' => $member->role?->value ?? (string) $member->role,
            ])
            ->all();
    }

    /**
     * Parse optional <<<ACTION ... ACTION>>> block and enforce server-side
     * permissions before executing any mutation (zero prompt-injection bypass).
     *
     * @return array{reply: string, action_applied: bool, action_summary: string|null, action_denied: bool}
     */
    private function processActions(string $rawReply, User $user, ?Church $church): array
    {
        if (! preg_match('/<<<ACTION\s*(\{.*?\})\s*ACTION>>>/s', $rawReply, $matches)) {
            return [
                'reply' => $rawReply,
                'action_applied' => false,
                'action_summary' => null,
                'action_denied' => false,
            ];
        }

        $cleanReply = trim((string) preg_replace('/<<<ACTION\s*\{.*?\}\s*ACTION>>>/s', '', $rawReply));
        $payload = json_decode($matches[1], true);

        if (! is_array($payload) || ! $church instanceof Church) {
            return [
                'reply' => $cleanReply,
                'action_applied' => false,
                'action_summary' => null,
                'action_denied' => false,
            ];
        }

        $type = (string) ($payload['type'] ?? '');

        if ($type === 'update_branding') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::SETTINGS_IDENTITY_EDIT)) {
                return [
                    'reply' => $cleanReply,
                    'action_applied' => false,
                    'action_summary' => null,
                    'action_denied' => true,
                ];
            }

            $fields = is_array($payload['fields'] ?? null) ? $payload['fields'] : [];
            $allowedBrandingKeys = ['tagline', 'banner_title', 'banner_subtitle', 'contact_email', 'contact_phone', 'contact_whatsapp'];
            $setting = Setting::query()->firstOrCreate(['church_id' => $church->id], ['options' => []]);
            $options = is_array($setting->options) ? $setting->options : [];
            $branding = is_array($options['branding'] ?? null) ? $options['branding'] : [];
            $changed = [];

            foreach ($allowedBrandingKeys as $key) {
                if (array_key_exists($key, $fields) && is_string($fields[$key])) {
                    $branding[$key] = mb_substr(trim(strip_tags($fields[$key])), 0, 255);
                    $changed[] = $key;
                }
            }

            if (isset($fields['currency']) && is_string($fields['currency']) && preg_match('/^[A-Z]{3}$/', $fields['currency'])) {
                $options['currency'] = $fields['currency'];
                $changed[] = 'currency';
            }

            if (isset($fields['default_locale']) && in_array($fields['default_locale'], ['pt', 'en', 'es', 'pt_BR'], true)) {
                $options['default_locale'] = $fields['default_locale'];
                $changed[] = 'default_locale';
            }

            if ($changed !== []) {
                $options['branding'] = $branding;
                $setting->update(['options' => $options]);

                return [
                    'reply' => $cleanReply,
                    'action_applied' => true,
                    'action_summary' => implode(', ', $changed),
                    'action_denied' => false,
                ];
            }
        }

        if ($type === 'toggle_whatsapp_ai') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::WHATSAPP_MANAGE)) {
                return [
                    'reply' => $cleanReply,
                    'action_applied' => false,
                    'action_summary' => null,
                    'action_denied' => true,
                ];
            }

            $instanceId = (string) ($payload['instance_id'] ?? '');
            $instance = WhatsappInstance::query()
                ->where('church_id', $church->id)
                ->whereKey($instanceId)
                ->first();

            if ($instance instanceof WhatsappInstance) {
                $updates = [];
                if (array_key_exists('ai_enabled', $payload)) {
                    $updates['ai_enabled'] = (bool) $payload['ai_enabled'];
                }
                if (array_key_exists('ai_guide', $payload) && is_string($payload['ai_guide'])) {
                    $updates['ai_guide'] = mb_substr(trim(strip_tags($payload['ai_guide'])), 0, 4000);
                }
                if ($updates !== []) {
                    $instance->update($updates);

                    return [
                        'reply' => $cleanReply,
                        'action_applied' => true,
                        'action_summary' => 'whatsapp_ai',
                        'action_denied' => false,
                    ];
                }
            }
        }

        if ($type === 'create_post') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::POSTS_CREATE)) {
                return $this->deniedAction($cleanReply);
            }

            $title = mb_substr(trim(strip_tags((string) ($payload['title'] ?? ''))), 0, 200);
            $content = trim((string) ($payload['content'] ?? ''));

            if ($title !== '' && $content !== '') {
                $visibility = in_array($payload['visibility'] ?? 'public', ['public', 'members'], true)
                    ? (string) $payload['visibility']
                    : 'public';
                $slug = $this->uniqueChurchSlug(Post::class, $church->id, $title);

                Post::query()->create([
                    'church_id' => $church->id,
                    'author_id' => $user->id,
                    'title' => $title,
                    'slug' => $slug,
                    'content' => $content,
                    'visibility' => $visibility,
                    'published_at' => ($payload['publish_now'] ?? true) ? now() : null,
                ]);

                return $this->appliedAction($cleanReply, 'post_created');
            }
        }

        if ($type === 'update_post') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::POSTS_EDIT)) {
                return $this->deniedAction($cleanReply);
            }

            $post = Post::query()
                ->where('church_id', $church->id)
                ->whereKey((string) ($payload['post_id'] ?? ''))
                ->first();

            if ($post instanceof Post) {
                $updates = [];
                if (isset($payload['title']) && is_string($payload['title']) && trim($payload['title']) !== '') {
                    $updates['title'] = mb_substr(trim(strip_tags($payload['title'])), 0, 200);
                }
                if (isset($payload['content']) && is_string($payload['content']) && trim($payload['content']) !== '') {
                    $updates['content'] = trim($payload['content']);
                }
                if (isset($payload['visibility']) && in_array($payload['visibility'], ['public', 'members'], true)) {
                    $updates['visibility'] = $payload['visibility'];
                }
                if ($updates !== []) {
                    $post->update($updates);

                    return $this->appliedAction($cleanReply, 'post_updated');
                }
            }
        }

        if ($type === 'create_event') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::EVENTS_CREATE)) {
                return $this->deniedAction($cleanReply);
            }

            $title = mb_substr(trim(strip_tags((string) ($payload['title'] ?? ''))), 0, 200);
            $startTime = trim((string) ($payload['start_time'] ?? ''));

            if ($title !== '' && $startTime !== '' && strtotime($startTime) !== false) {
                $endTime = trim((string) ($payload['end_time'] ?? ''));
                $slug = $this->uniqueChurchSlug(Event::class, $church->id, $title);

                Event::query()->create([
                    'church_id' => $church->id,
                    'author_id' => $user->id,
                    'title' => $title,
                    'slug' => $slug,
                    'description' => trim((string) ($payload['description'] ?? '')),
                    'start_time' => $startTime,
                    'end_time' => ($endTime !== '' && strtotime($endTime) !== false)
                        ? $endTime
                        : now()->parse($startTime)->addHours(2),
                    'price' => is_numeric($payload['price'] ?? null) ? max(0, (float) $payload['price']) : 0,
                ]);

                return $this->appliedAction($cleanReply, 'event_created');
            }
        }

        if ($type === 'update_event') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::EVENTS_EDIT)) {
                return $this->deniedAction($cleanReply);
            }

            $event = Event::query()
                ->where('church_id', $church->id)
                ->whereKey((string) ($payload['event_id'] ?? ''))
                ->first();

            if ($event instanceof Event) {
                $updates = [];
                if (isset($payload['title']) && is_string($payload['title']) && trim($payload['title']) !== '') {
                    $updates['title'] = mb_substr(trim(strip_tags($payload['title'])), 0, 200);
                }
                if (array_key_exists('description', $payload) && is_string($payload['description'])) {
                    $updates['description'] = trim($payload['description']);
                }
                if (isset($payload['start_time']) && is_string($payload['start_time']) && strtotime($payload['start_time']) !== false) {
                    $updates['start_time'] = $payload['start_time'];
                }
                if (isset($payload['end_time']) && is_string($payload['end_time']) && strtotime($payload['end_time']) !== false) {
                    $updates['end_time'] = $payload['end_time'];
                }
                if (array_key_exists('price', $payload) && is_numeric($payload['price'])) {
                    $updates['price'] = max(0, (float) $payload['price']);
                }
                if ($updates !== []) {
                    $event->update($updates);

                    return $this->appliedAction($cleanReply, 'event_updated');
                }
            }
        }

        if ($type === 'create_classroom') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::CLASSROOMS_CREATE)) {
                return $this->deniedAction($cleanReply);
            }

            $name = mb_substr(trim(strip_tags((string) ($payload['name'] ?? ''))), 0, 200);
            if ($name !== '') {
                Classroom::query()->create([
                    'church_id' => $church->id,
                    'teacher_id' => $user->id,
                    'name' => $name,
                    'description' => isset($payload['description']) && is_string($payload['description']) ? trim(strip_tags($payload['description'])) : null,
                    'min_age' => is_numeric($payload['min_age'] ?? null) ? max(0, (int) $payload['min_age']) : null,
                    'max_age' => is_numeric($payload['max_age'] ?? null) ? max(0, (int) $payload['max_age']) : null,
                    'is_kids' => (bool) ($payload['is_kids'] ?? false),
                    'max_members' => is_numeric($payload['max_members'] ?? null) ? max(1, (int) $payload['max_members']) : null,
                ]);

                return $this->appliedAction($cleanReply, 'classroom_created');
            }
        }

        if ($type === 'update_classroom') {
            if (! $this->churchAccess->hasPermission($user, $church->id, ChurchPermission::CLASSROOMS_EDIT)) {
                return $this->deniedAction($cleanReply);
            }

            $classroom = Classroom::query()
                ->where('church_id', $church->id)
                ->whereKey((string) ($payload['classroom_id'] ?? ''))
                ->first();

            if ($classroom instanceof Classroom) {
                $updates = [];
                if (isset($payload['name']) && is_string($payload['name']) && trim($payload['name']) !== '') {
                    $updates['name'] = mb_substr(trim(strip_tags($payload['name'])), 0, 200);
                }
                if (array_key_exists('description', $payload) && is_string($payload['description'])) {
                    $updates['description'] = trim(strip_tags($payload['description']));
                }
                if (array_key_exists('min_age', $payload) && is_numeric($payload['min_age'])) {
                    $updates['min_age'] = max(0, (int) $payload['min_age']);
                }
                if (array_key_exists('max_age', $payload) && is_numeric($payload['max_age'])) {
                    $updates['max_age'] = max(0, (int) $payload['max_age']);
                }
                if (array_key_exists('is_kids', $payload)) {
                    $updates['is_kids'] = (bool) $payload['is_kids'];
                }
                if (array_key_exists('max_members', $payload) && is_numeric($payload['max_members'])) {
                    $updates['max_members'] = max(1, (int) $payload['max_members']);
                }
                if ($updates !== []) {
                    $classroom->update($updates);

                    return $this->appliedAction($cleanReply, 'classroom_updated');
                }
            }
        }

        return [
            'reply' => $cleanReply,
            'action_applied' => false,
            'action_summary' => null,
            'action_denied' => false,
        ];
    }

    /**
     * @return array{reply: string, action_applied: bool, action_summary: string|null, action_denied: bool}
     */
    private function appliedAction(string $reply, string $summary): array
    {
        return [
            'reply' => $reply,
            'action_applied' => true,
            'action_summary' => $summary,
            'action_denied' => false,
        ];
    }

    /**
     * @return array{reply: string, action_applied: bool, action_summary: string|null, action_denied: bool}
     */
    private function deniedAction(string $reply): array
    {
        return [
            'reply' => $reply,
            'action_applied' => false,
            'action_summary' => null,
            'action_denied' => true,
        ];
    }

    /**
     * @param  class-string<Post|Event>  $modelClass
     */
    private function uniqueChurchSlug(string $modelClass, string $churchId, string $title): string
    {
        $base = Str::slug($title) ?: 'item';
        $slug = $base;
        $counter = 2;

        while ($modelClass::query()->where('church_id', $churchId)->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
