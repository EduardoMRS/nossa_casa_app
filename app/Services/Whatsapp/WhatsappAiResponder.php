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
     * Resolve the first configured OpenAI-compatible AI provider from config/services.php.
     * Returns null when no provider has a valid URL + token so AI stays safely disabled.
     *
     * @return array{provider: string, url: string, token: string, model: string}|null
     */
    public function resolveProvider(): ?array
    {
        $providers = (array) config('services.ia', []);
        $priority = ['openai_compatible', 'openrouter', 'gemini', 'openai'];

        foreach ($priority as $name) {
            $cfg = $providers[$name] ?? null;

            if (! is_array($cfg)) {
                continue;
            }

            $url = trim((string) ($cfg['url'] ?? ''));
            $token = trim((string) ($cfg['token'] ?? ''));
            $models = array_values(array_filter((array) ($cfg['models'] ?? [])));

            if ($url !== '' && $token !== '') {
                return [
                    'provider' => $name,
                    'url' => $url,
                    'token' => $token,
                    'model' => (string) ($models[0] ?? 'gpt-4o-mini'),
                ];
            }
        }

        return null;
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

            $replyText = trim((string) ($response->json('choices.0.message.content') ?? ''));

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
