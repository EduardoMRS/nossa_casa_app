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
