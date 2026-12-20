<?php

namespace App\Services\Payments;

use App\Enums\ContributionType;
use App\Enums\PaymentProvider;
use App\Models\Church;
use App\Models\ChurchPaymentGateway;
use App\Models\PaymentTransaction;
use App\Models\StoreOrder;
use App\Services\Store\StoreCheckoutService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentGatewayManager
{
    /**
     * Create a payment intent / checkout session for a configured church gateway.
     *
     * @param  array{
     *     payable_type: string,
     *     payable_id: string,
     *     method: string,
     *     gross_amount: float,
     *     discount_amount?: float,
     *     net_amount: float,
     *     currency?: string,
     *     description: string,
     *     customer_name?: string|null,
     *     customer_email?: string|null,
     *     customer_document?: string|null,
     *     return_url?: string|null
     * }  $payload
     */
    public function createCharge(Church $church, ChurchPaymentGateway $gateway, array $payload): PaymentTransaction
    {
        $credentials = is_array($gateway->credentials) ? $gateway->credentials : [];
        $provider = $gateway->provider instanceof PaymentProvider
            ? $gateway->provider->value
            : (string) $gateway->provider;

        $reference = strtoupper($provider).'-'.Str::ulid();
        $checkoutUrl = null;
        $pixQrCode = null;
        $boletoUrl = null;
        $metadata = ['description' => $payload['description']];

        try {
            $remote = match ($provider) {
                PaymentProvider::STRIPE->value => $this->createStripeSession($gateway, $credentials, $payload, $reference),
                PaymentProvider::PAYPAL->value => $this->createPayPalOrder($gateway, $credentials, $payload, $reference),
                PaymentProvider::ASAAS->value => $this->createAsaasCharge($gateway, $credentials, $payload, $reference),
                PaymentProvider::PAGSEGURO->value => $this->createPagSeguroOrder($gateway, $credentials, $payload, $reference),
                default => [],
            };

            $reference = $remote['reference'] ?? $reference;
            $checkoutUrl = $remote['checkout_url'] ?? null;
            $pixQrCode = $remote['pix_qr_code'] ?? null;
            $boletoUrl = $remote['boleto_url'] ?? null;
            if (! empty($remote['raw'])) {
                $metadata['provider_response'] = $remote['raw'];
            }
        } catch (\Throwable $e) {
            Log::warning('Payment gateway remote creation fallback', [
                'church_id' => $church->id,
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);
            $metadata['provider_error'] = $e->getMessage();
        }

        return PaymentTransaction::query()->create([
            'church_id' => $church->id,
            'gateway_id' => $gateway->id,
            'provider' => $provider,
            'provider_reference' => $reference,
            'payable_type' => $payload['payable_type'],
            'payable_id' => $payload['payable_id'],
            'method' => $payload['method'],
            'currency' => $payload['currency'] ?? 'BRL',
            'gross_amount' => round($payload['gross_amount'], 2),
            'discount_amount' => round($payload['discount_amount'] ?? 0.0, 2),
            'net_amount' => round($payload['net_amount'], 2),
            'status' => 'pending',
            'checkout_url' => $checkoutUrl,
            'pix_qr_code' => $pixQrCode,
            'boleto_url' => $boletoUrl,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Unified webhook processor for Stripe, PayPal, Asaas and PagSeguro.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(
        Church $church,
        string $provider,
        array $payload,
        ?string $signature = null,
    ): ?PaymentTransaction {
        $gateway = ChurchPaymentGateway::query()
            ->where('church_id', $church->id)
            ->where('provider', $provider)
            ->first();

        if (! $gateway) {
            return null;
        }

        $credentials = is_array($gateway->credentials) ? $gateway->credentials : [];
        $webhookSecret = trim((string) ($credentials['webhook_secret'] ?? ''));

        if ($webhookSecret !== '' && $signature !== null && ! hash_equals($webhookSecret, $signature)) {
            abort(403, 'Invalid webhook signature.');
        }

        $reference = (string) (
            data_get($payload, 'data.object.id')
            ?? data_get($payload, 'resource.id')
            ?? data_get($payload, 'payment.id')
            ?? data_get($payload, 'reference_id')
            ?? data_get($payload, 'provider_reference')
            ?? ''
        );

        if ($reference === '') {
            return null;
        }

        $transaction = PaymentTransaction::query()
            ->where('church_id', $church->id)
            ->where('provider', $provider)
            ->where('provider_reference', $reference)
            ->first();

        if (! $transaction) {
            return null;
        }

        $rawStatus = strtolower((string) (
            data_get($payload, 'event')
            ?? data_get($payload, 'type')
            ?? data_get($payload, 'status')
            ?? data_get($payload, 'payment.status')
            ?? data_get($payload, 'charges.0.status')
            ?? ''
        ));

        $normalizedStatus = match (true) {
            str_contains($rawStatus, 'paid'),
            str_contains($rawStatus, 'succeeded'),
            str_contains($rawStatus, 'confirmed'),
            str_contains($rawStatus, 'received'),
            str_contains($rawStatus, 'completed'),
            str_contains($rawStatus, 'captured') => 'paid',
            str_contains($rawStatus, 'refund') => 'refunded',
            str_contains($rawStatus, 'cancel'),
            str_contains($rawStatus, 'expired'),
            str_contains($rawStatus, 'failed'),
            str_contains($rawStatus, 'declined') => 'cancelled',
            default => $transaction->status,
        };

        $previousStatus = $transaction->status;
        $transaction->status = $normalizedStatus;

        if ($normalizedStatus === 'paid' && $transaction->paid_at === null) {
            $transaction->paid_at = now();
        }

        $transaction->metadata = array_merge($transaction->metadata ?? [], [
            'last_webhook_event' => $rawStatus,
            'last_webhook_at' => now()->toIso8601String(),
        ]);
        $transaction->save();

        if ($normalizedStatus === 'paid' && $previousStatus !== 'paid') {
            $this->reconcilePaidTransaction($church, $transaction);
        } elseif (in_array($normalizedStatus, ['cancelled', 'refunded'], true) && $previousStatus !== $normalizedStatus) {
            $this->reconcileCancelledTransaction($transaction);
        }

        return $transaction;
    }

    private function reconcilePaidTransaction(Church $church, PaymentTransaction $transaction): void
    {
        if ($transaction->payable_type === 'store_order') {
            $order = StoreOrder::query()->find($transaction->payable_id);
            if ($order) {
                app(StoreCheckoutService::class)->markOrderPaid($order);
            }

            return;
        }

        if ($transaction->payable_type === 'contribution') {
            $church->contributions()->create([
                'user_id' => data_get($transaction->metadata, 'user_id'),
                'type' => data_get($transaction->metadata, 'contribution_type', ContributionType::OFFERING->value),
                'amount' => $transaction->net_amount,
                'contributor_name' => data_get($transaction->metadata, 'customer_name'),
                'message' => trim((string) data_get($transaction->metadata, 'description', '')).' ['.$transaction->provider.':'.$transaction->provider_reference.']',
                'contributed_at' => $transaction->paid_at ?? now(),
            ]);
        }
    }

    private function reconcileCancelledTransaction(PaymentTransaction $transaction): void
    {
        if ($transaction->payable_type === 'store_order') {
            $order = StoreOrder::query()->find($transaction->payable_id);
            if ($order && ! in_array($order->status, ['cancelled', 'expired'], true)) {
                app(StoreCheckoutService::class)->cancelOrder($order);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function createStripeSession(ChurchPaymentGateway $gateway, array $credentials, array $payload, string $fallbackRef): array
    {
        $secretKey = trim((string) ($credentials['secret_key'] ?? ''));
        if ($secretKey === '') {
            return ['reference' => $fallbackRef];
        }

        $response = Http::withToken($secretKey)
            ->asForm()
            ->timeout(10)
            ->post('https://api.stripe.com/v1/checkout/sessions', [
                'mode' => 'payment',
                'success_url' => (string) ($payload['return_url'] ?? url('/')),
                'cancel_url' => (string) ($payload['return_url'] ?? url('/')),
                'line_items[0][price_data][currency]' => strtolower((string) ($payload['currency'] ?? 'brl')),
                'line_items[0][price_data][product_data][name]' => (string) $payload['description'],
                'line_items[0][price_data][unit_amount]' => (int) round(((float) $payload['net_amount']) * 100),
                'line_items[0][quantity]' => 1,
            ]);

        if (! $response->successful()) {
            return ['reference' => $fallbackRef];
        }

        $data = $response->json();

        return [
            'reference' => (string) ($data['id'] ?? $fallbackRef),
            'checkout_url' => $data['url'] ?? null,
            'raw' => ['id' => $data['id'] ?? null],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function createPayPalOrder(ChurchPaymentGateway $gateway, array $credentials, array $payload, string $fallbackRef): array
    {
        $clientId = trim((string) ($credentials['client_id'] ?? ''));
        $clientSecret = trim((string) ($credentials['client_secret'] ?? ''));
        if ($clientId === '' || $clientSecret === '') {
            return ['reference' => $fallbackRef];
        }

        $baseUrl = $gateway->is_sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
        $tokenResponse = Http::withBasicAuth($clientId, $clientSecret)
            ->asForm()
            ->timeout(10)
            ->post("{$baseUrl}/v1/oauth2/token", ['grant_type' => 'client_credentials']);

        $accessToken = (string) $tokenResponse->json('access_token', '');
        if ($accessToken === '') {
            return ['reference' => $fallbackRef];
        }

        $orderResponse = Http::withToken($accessToken)
            ->timeout(10)
            ->post("{$baseUrl}/v2/checkout/orders", [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $fallbackRef,
                    'description' => (string) $payload['description'],
                    'amount' => [
                        'currency_code' => strtoupper((string) ($payload['currency'] ?? 'BRL')),
                        'value' => number_format((float) $payload['net_amount'], 2, '.', ''),
                    ],
                ]],
            ]);

        if (! $orderResponse->successful()) {
            return ['reference' => $fallbackRef];
        }

        $data = $orderResponse->json();
        $approveLink = collect($data['links'] ?? [])->firstWhere('rel', 'approve');

        return [
            'reference' => (string) ($data['id'] ?? $fallbackRef),
            'checkout_url' => is_array($approveLink) ? ($approveLink['href'] ?? null) : null,
            'raw' => ['id' => $data['id'] ?? null],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function createAsaasCharge(ChurchPaymentGateway $gateway, array $credentials, array $payload, string $fallbackRef): array
    {
        $apiKey = trim((string) ($credentials['api_key'] ?? ''));
        if ($apiKey === '') {
            return ['reference' => $fallbackRef];
        }

        $baseUrl = $gateway->is_sandbox ? 'https://sandbox.asaas.com/api/v3' : 'https://api.asaas.com/v3';
        $billingType = match ($payload['method'] ?? 'pix') {
            'card' => 'CREDIT_CARD',
            'boleto' => 'BOLETO',
            default => 'PIX',
        };

        $response = Http::withHeaders(['access_token' => $apiKey])
            ->timeout(10)
            ->post("{$baseUrl}/payments", [
                'billingType' => $billingType,
                'value' => round((float) $payload['net_amount'], 2),
                'dueDate' => now()->addDays(2)->toDateString(),
                'description' => (string) $payload['description'],
                'externalReference' => $fallbackRef,
            ]);

        if (! $response->successful()) {
            return ['reference' => $fallbackRef];
        }

        $data = $response->json();

        return [
            'reference' => (string) ($data['id'] ?? $fallbackRef),
            'checkout_url' => $data['invoiceUrl'] ?? null,
            'boleto_url' => $data['bankSlipUrl'] ?? null,
            'pix_qr_code' => $data['pixQrCodeId'] ?? null,
            'raw' => ['id' => $data['id'] ?? null],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function createPagSeguroOrder(ChurchPaymentGateway $gateway, array $credentials, array $payload, string $fallbackRef): array
    {
        $token = trim((string) ($credentials['token'] ?? ''));
        if ($token === '') {
            return ['reference' => $fallbackRef];
        }

        $baseUrl = $gateway->is_sandbox ? 'https://sandbox.api.pagseguro.com' : 'https://api.pagseguro.com';
        $response = Http::withToken($token)
            ->timeout(10)
            ->post("{$baseUrl}/orders", [
                'reference_id' => $fallbackRef,
                'items' => [[
                    'name' => (string) $payload['description'],
                    'quantity' => 1,
                    'unit_amount' => (int) round(((float) $payload['net_amount']) * 100),
                ]],
            ]);

        if (! $response->successful()) {
            return ['reference' => $fallbackRef];
        }

        $data = $response->json();

        return [
            'reference' => (string) ($data['id'] ?? $fallbackRef),
            'pix_qr_code' => data_get($data, 'qr_codes.0.text'),
            'checkout_url' => data_get($data, 'links.0.href'),
            'raw' => ['id' => $data['id'] ?? null],
        ];
    }
}
