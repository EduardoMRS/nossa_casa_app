<?php

namespace App\Services\Whatsapp;

use App\Events\WhatsappInboxUpdated;
use App\Models\Church;
use App\Models\Setting;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTicket;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsappAiResponder
{
    public function __construct(private readonly EvolutionGoClient $evolution) {}

    /**
     * Resolve the configured OpenAI-compatible AI provider from config/services.php.
     * Defaults to OpenRouter when AI_API_URL is omitted, and returns null when
     * AI_API_KEY is missing so AI stays safely disabled.
     *
     * @return array{provider: string, url: string, token: string, model: string}|null
     */
    public function resolveProvider(): ?array
    {
        $token = trim((string) config('services.ai.api_key', ''));

        if ($token === '') {
            return null;
        }

        $configuredUrl = trim((string) config('services.ai.api_url', ''));
        $url = self::normalizeChatCompletionsUrl(
            $configuredUrl !== '' ? $configuredUrl : 'https://openrouter.ai/api/v1/chat/completions'
        );

        $model = trim((string) config('services.ai.model', 'auto'));
        if ($model === '') {
            $model = 'auto';
        }

        $isOpenRouter = strcasecmp((string) parse_url($url, PHP_URL_HOST), 'openrouter.ai') === 0;

        if ($model === 'auto' && $isOpenRouter) {
            $model = 'openrouter/auto';
        }

        return [
            'provider' => $isOpenRouter ? 'openrouter' : 'openai_compatible',
            'url' => $url,
            'token' => $token,
            'model' => $model,
        ];
    }

    /**
     * Normalize OpenAI-compatible base endpoints (e.g. https://host or https://host/v1)
     * to their chat completions URL while preserving full endpoint URLs as configured.
     */
    public static function normalizeChatCompletionsUrl(string $rawUrl): string
    {
        $url = trim($rawUrl);

        if ($url === '') {
            return '';
        }

        $trimmed = rtrim($url, '/');
        $path = (string) (parse_url($trimmed, PHP_URL_PATH) ?? '');

        if ($path === '' || $path === '/') {
            return $trimmed.'/v1/chat/completions';
        }

        if (preg_match('#/(chat/completions|completions|responses)$#i', $path) === 1) {
            return $trimmed;
        }

        if (preg_match('#/(v\d+(?:beta)?(?:/openai)?|openai)$#i', $path) === 1) {
            return $trimmed.'/chat/completions';
        }

        return $trimmed;
    }

    /**
     * Extract plain reply text from OpenAI-compatible chat/completions payloads,
     * supporting both string content and structured content-part arrays.
     */
    public static function extractReplyText(mixed $json): string
    {
        if (! is_array($json)) {
            return '';
        }

        $candidates = [
            data_get($json, 'choices.0.message.content'),
            data_get($json, 'choices.0.text'),
            data_get($json, 'message.content'),
            data_get($json, 'output_text'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }

            if (is_array($candidate)) {
                $parts = [];
                foreach ($candidate as $item) {
                    if (is_string($item) && trim($item) !== '') {
                        $parts[] = trim($item);
                    } elseif (is_array($item) && is_string($item['text'] ?? null) && trim($item['text']) !== '') {
                        $parts[] = trim($item['text']);
                    }
                }

                if ($parts !== []) {
                    return trim(implode("\n", $parts));
                }
            }
        }

        return '';
    }

    public function wantsHuman(string $text): bool
    {
        $normalized = mb_strtolower(trim($text));

        if ($normalized === '') {
            return false;
        }

        $keywords = [
            'falar com um humano',
            'falar com humano',
            'falar com atendente',
            'falar com alguém',
            'falar com alguem',
            'atendimento humano',
            'quero um humano',
            'falar com pastor',
            'talk to a human',
            'speak to a human',
            'human agent',
            'real person',
            'hablar con un humano',
            'atención humana',
        ];

        foreach ($keywords as $keyword) {
            if (str_contains($normalized, $keyword)) {
                return true;
            }
        }

        return false;
    }

    public function reply(WhatsappTicket $ticket, string $inboundText): ?string
    {
        $instance = $ticket->instance;

        if (! $instance || ! $instance->ai_enabled || $ticket->ai_paused || $ticket->assigned_to_id !== null) {
            return null;
        }

        $provider = $this->resolveProvider();

        if ($provider === null) {
            return null;
        }

        $church = Church::query()->find($ticket->church_id);

        if (! $church instanceof Church) {
            return null;
        }

        $systemPrompt = $this->buildSystemPrompt($church, $instance->ai_guide);

        try {
            $response = Http::withToken($provider['token'])
                ->acceptJson()
                ->asJson()
                ->timeout(20)
                ->post($provider['url'], [
                    'model' => $provider['model'],
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $inboundText],
                    ],
                ])
                ->throw();

            $replyText = self::extractReplyText($response->json());

            if ($replyText === '') {
                return null;
            }

            $sent = $this->evolution->sendTextMessage($instance, $ticket->contact_phone, $replyText);

            WhatsappMessage::query()->create([
                'whatsapp_ticket_id' => $ticket->id,
                'external_id' => $sent['id'],
                'direction' => 'outbound',
                'sender_id' => null,
                'body' => $replyText,
                'sent_at' => now(),
            ]);

            $ticket->update(['last_message_at' => now()]);
            WhatsappInboxUpdated::dispatch($ticket->church_id, $ticket->id, 'ai_reply');

            return $replyText;
        } catch (Throwable $exception) {
            Log::warning('WhatsApp AI responder failed.', [
                'ticket_id' => $ticket->id,
                'provider' => $provider['provider'],
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    private function buildSystemPrompt(Church $church, ?string $customGuide): string
    {
        $setting = Setting::query()->where('church_id', $church->id)->first();
        $branding = is_array($setting?->options['branding'] ?? null) ? $setting->options['branding'] : [];
        $address = $church->address()->first();

        $parts = [
            "You are the initial WhatsApp assistant for the church \"{$church->name}\".",
            'Answer politely, concisely, and in the same language as the user.',
            'Only answer using the public church information and guide below. If the user needs personal assistance, say a human team member will follow up.',
        ];

        if (! empty($branding['tagline'])) {
            $parts[] = 'Tagline: '.$branding['tagline'];
        }

        if ($address?->to_string) {
            $parts[] = 'Address: '.$address->to_string;
        }

        if (! empty($branding['contact_email'])) {
            $parts[] = 'Email: '.$branding['contact_email'];
        }

        if (! empty($branding['weekly_schedule']) && is_array($branding['weekly_schedule'])) {
            $scheduleLines = collect($branding['weekly_schedule'])
                ->filter(fn (mixed $item): bool => is_array($item) && ! empty($item['title']))
                ->map(fn (array $item): string => trim(($item['title'] ?? '').' '.($item['start_time'] ?? '').'-'.($item['end_time'] ?? '')))
                ->implode('; ');

            if ($scheduleLines !== '') {
                $parts[] = 'Schedule: '.$scheduleLines;
            }
        }

        if (filled($customGuide)) {
            $parts[] = "Additional guide for this WhatsApp number:\n".trim((string) $customGuide);
        }

        return implode("\n", $parts);
    }
}
