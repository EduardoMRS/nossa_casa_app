<?php

namespace App\Http\Controllers;

use App\Enums\PaymentProvider;
use App\Models\Church;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, Church $church, string $provider, PaymentGatewayManager $manager): JsonResponse
    {
        abort_unless(PaymentProvider::tryFrom($provider) !== null, 404);

        $signature = $request->header('X-Webhook-Signature')
            ?? $request->header('Stripe-Signature')
            ?? $request->header('asaas-access-token')
            ?? $request->header('x-pagseguro-signature');

        $transaction = $manager->handleWebhook(
            $church,
            $provider,
            $request->all(),
            is_string($signature) ? $signature : null,
        );

        return response()->json([
            'received' => true,
            'matched' => $transaction !== null,
            'status' => $transaction?->status,
        ]);
    }
}
