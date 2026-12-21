<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappInstance;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class EvolutionGoClient
{
    public static function isConfigured(): bool
    {
        return filled(config('services.evolution_go.base_url'))
            && filled(config('services.evolution_go.api_key'));
    }

    /**
     * @return array{instance_name: string, token: string|null, qrcode: string|null}
     */
    public function createInstance(string $instanceName, string $webhookUrl): array
    {
        $response = $this->request()
            ->post('/instance/create', [
                'instanceName' => $instanceName,
                'qrcode' => true,
                'webhook' => [
                    'url' => $webhookUrl,
                    'byEvents' => false,
                    'events' => ['MESSAGES_UPSERT', 'CONNECTION_UPDATE'],
                ],
            ])
            ->throw();

        return [
            'instance_name' => (string) ($response->json('instance.instanceName') ?: $instanceName),
            'token' => $response->json('hash') ?: $response->json('token'),
            'qrcode' => $response->json('qrcode.base64') ?: $response->json('qrcode.code'),
        ];
    }

    /**
     * @return array{qrcode: string|null, status: string}
     */
    public function connectQr(WhatsappInstance $instance): array
    {
        $response = $this->request($instance->api_token)
            ->get('/instance/connect/'.rawurlencode($instance->instance_name))
            ->throw();

        $qr = $response->json('base64') ?: $response->json('code');

        return [
            'qrcode' => is_string($qr) ? $qr : null,
            'status' => $qr ? 'connecting' : 'connected',
        ];
    }

    /**
     * @return array{id: string|null}
     */
    public function sendTextMessage(WhatsappInstance $instance, string $toPhone, string $text): array
    {
        $response = $this->request($instance->api_token)
            ->post('/message/sendText/'.rawurlencode($instance->instance_name), [
                'number' => preg_replace('/\D+/', '', $toPhone),
                'text' => $text,
            ])
            ->throw();

        return [
            'id' => $response->json('key.id') ?: $response->json('id'),
        ];
    }

    /**
     * @return array{id: string|null}
     */
    public function sendMediaMessage(
        WhatsappInstance $instance,
        string $toPhone,
        string $mediaType,
        string $mediaUrl,
        ?string $caption = null,
        ?string $fileName = null,
    ): array {
        $number = preg_replace('/\D+/', '', $toPhone);

        if ($mediaType === 'audio') {
            $response = $this->request($instance->api_token)
                ->post('/message/sendWhatsAppAudio/'.rawurlencode($instance->instance_name), [
                    'number' => $number,
                    'audio' => $mediaUrl,
                ])
                ->throw();

            return ['id' => $response->json('key.id') ?: $response->json('id')];
        }

        $response = $this->request($instance->api_token)
            ->post('/message/sendMedia/'.rawurlencode($instance->instance_name), [
                'number' => $number,
                'mediatype' => $mediaType,
                'media' => $mediaUrl,
                'caption' => $caption ?? '',
                'fileName' => $fileName ?? basename(parse_url($mediaUrl, PHP_URL_PATH) ?: 'file'),
            ])
            ->throw();

        return [
            'id' => $response->json('key.id') ?: $response->json('id'),
        ];
    }

    /**
     * @param  list<string>  $buttons
     * @return array{id: string|null}
     */
    public function sendButtonsMessage(
        WhatsappInstance $instance,
        string $toPhone,
        string $text,
        array $buttons,
    ): array {
        $number = preg_replace('/\D+/', '', $toPhone);
        $formattedButtons = array_values(array_map(
            static fn (string $label, int $index): array => [
                'type' => 'reply',
                'displayText' => $label,
                'id' => 'btn_'.($index + 1),
            ],
            $buttons,
            array_keys($buttons),
        ));

        $response = $this->request($instance->api_token)
            ->post('/message/sendButtons/'.rawurlencode($instance->instance_name), [
                'number' => $number,
                'title' => $instance->label ?: $instance->instance_name,
                'description' => $text,
                'buttons' => $formattedButtons,
            ]);

        if ($response->successful()) {
            return ['id' => $response->json('key.id') ?: $response->json('id')];
        }

        // Graceful fallback when interactive buttons are not enabled on the Evolution Go instance
        $fallbackLines = [$text, ''];
        foreach ($buttons as $idx => $label) {
            $fallbackLines[] = ($idx + 1).'. '.$label;
        }

        return $this->sendTextMessage($instance, $toPhone, implode("\n", $fallbackLines));
    }

    /**
     * @return array{name: string|null, avatar_url: string|null}
     */
    public function fetchContactProfile(WhatsappInstance $instance, string $toPhone): array
    {
        $number = preg_replace('/\D+/', '', $toPhone);
        if ($number === '') {
            return ['name' => null, 'avatar_url' => null];
        }

        try {
            $pic = $this->request($instance->api_token)
                ->timeout(5)
                ->post('/chat/fetchProfilePictureUrl/'.rawurlencode($instance->instance_name), [
                    'number' => $number,
                ]);

            $avatarUrl = $pic->successful()
                ? ($pic->json('profilePictureUrl') ?: $pic->json('picture') ?: $pic->json('url'))
                : null;

            return [
                'name' => null,
                'avatar_url' => is_string($avatarUrl) && $avatarUrl !== '' ? $avatarUrl : null,
            ];
        } catch (\Throwable) {
            return ['name' => null, 'avatar_url' => null];
        }
    }

    public function logout(WhatsappInstance $instance): void
    {
        $response = $this->request($instance->api_token)
            ->delete('/instance/logout/'.rawurlencode($instance->instance_name));

        if ($response->failed() && ! $response->notFound()) {
            $response->throw();
        }
    }

    private function request(?string $instanceToken = null): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) config('services.evolution_go.base_url'), '/'))
            ->acceptJson()
            ->asJson()
            ->timeout(15);

        $apiKey = $instanceToken ?: config('services.evolution_go.api_key');

        return is_string($apiKey) && $apiKey !== ''
            ? $request->withHeaders(['apikey' => $apiKey])
            : $request;
    }
}
