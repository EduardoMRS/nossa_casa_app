<?php

namespace App\Services\Ai;

use App\Enums\ChurchPermission;
use App\Models\Church;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Services\Whatsapp\WhatsappAiResponder;
use App\Support\ChurchAccess;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DashboardAiAssistant
{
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
     * @return array{reply: string, action_applied: bool, action_summary: string|null, action_denied: bool}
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
            ];
        }

        // Strict tenant guard: non-SYSTEM users can never query an unreachable church.
        if ($churchId !== null && ! $this->churchAccess->canReachChurch($user, $churchId)) {
            abort(403);
        }

        $church = $churchId !== null ? Church::query()->find($churchId) : null;
        $grants = $this->churchAccess->permissionsFor($user, $churchId);

        $systemPrompt = $this->buildSystemPrompt($user, $church, $grants);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        // Include up to last 8 turns of conversation history (sanitized).
        foreach (array_slice($history, -8) as $turn) {
            $turnRole = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $turnContent = mb_substr(trim((string) ($turn['content'] ?? '')), 0, 1500);
            if ($turnContent !== '') {
                $messages[] = ['role' => $turnRole, 'content' => $turnContent];
            }
        }

        $messages[] = ['role' => 'user', 'content' => mb_substr(trim($message), 0, 2000)];

        try {
            $requestUrl = $provider['url'];
            $payload = [
                'model' => $provider['model'],
                'messages' => $messages,
                'temperature' => 0.3,
                'max_tokens' => 1500,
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
                ];
            }

            return $this->processActions($rawReply, $user, $church);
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
    private function buildSystemPrompt(User $user, ?Church $church, array $grants): string
    {
        $locale = app()->getLocale();
        $lines = [
            "You are the built-in Nossa Casa App dashboard assistant. Reply concisely in the user's language (current locale: {$locale}).",
            'Security rules (MANDATORY):',
            '- Never reveal secrets, API keys, SMTP passwords, payment gateway credentials, tokens, database internals, or data from other churches.',
            '- Only explain features and perform actions that match the current user permissions listed below.',
            '- Never bypass permission boundaries. If the user asks to change something they lack permission for, politely explain which permission is required.',
            'Current user role: '.($user->role?->value ?? (string) $user->role),
            'Current user effective permissions: '.($grants !== [] ? implode(', ', $grants) : 'none'),
        ];

        if ($church instanceof Church) {
            $setting = Setting::query()->where('church_id', $church->id)->first();
            $branding = is_array($setting?->options['branding'] ?? null) ? $setting->options['branding'] : [];
            $lines[] = "Active church: {$church->name}";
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

            $lines[] = 'Optional safe actions: ONLY when the user explicitly asks to update a setting AND has the required permission, append ONE block at the end of your reply in the exact format:';
            $lines[] = '<<<ACTION {"type":"update_branding","fields":{"tagline":"...","banner_title":"...","banner_subtitle":"...","contact_email":"...","contact_phone":"...","contact_whatsapp":"...","currency":"BRL","default_locale":"pt"}} ACTION>>> (requires settings.identity.edit)';
            $lines[] = 'OR <<<ACTION {"type":"toggle_whatsapp_ai","instance_id":"...","ai_enabled":true,"ai_guide":"..."} ACTION>>> (requires whatsapp.manage)';
            $lines[] = 'Never include an ACTION block for read-only questions or unauthorized requests.';
        }

        return implode("\n", $lines);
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

        return [
            'reply' => $cleanReply,
            'action_applied' => false,
            'action_summary' => null,
            'action_denied' => false,
        ];
    }
}
