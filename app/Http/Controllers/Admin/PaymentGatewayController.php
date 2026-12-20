<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentProvider;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchPaymentGateway;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PaymentGatewayController extends Controller
{
    public function upsert(Request $request): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManagePayments($request, $church);

        $validated = $request->validate([
            'provider' => ['required', Rule::enum(PaymentProvider::class)],
            'label' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'is_sandbox' => ['boolean'],
            'supported_methods' => ['nullable', 'array'],
            'supported_methods.*' => ['string', Rule::in(['card', 'pix', 'boleto'])],
            'credentials' => ['nullable', 'array'],
            'credentials.api_key' => ['nullable', 'string', 'max:500'],
            'credentials.secret_key' => ['nullable', 'string', 'max:500'],
            'credentials.publishable_key' => ['nullable', 'string', 'max:500'],
            'credentials.client_id' => ['nullable', 'string', 'max:500'],
            'credentials.client_secret' => ['nullable', 'string', 'max:500'],
            'credentials.token' => ['nullable', 'string', 'max:500'],
            'credentials.webhook_secret' => ['nullable', 'string', 'max:500'],
        ]);

        $existing = ChurchPaymentGateway::query()
            ->where('church_id', $church->id)
            ->where('provider', $validated['provider'])
            ->first();

        $existingCredentials = is_array($existing?->credentials) ? $existing->credentials : [];
        $incomingCredentials = array_filter(
            $validated['credentials'] ?? [],
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
        );

        $mergedCredentials = array_merge($existingCredentials, $incomingCredentials);

        ChurchPaymentGateway::query()->updateOrCreate(
            [
                'church_id' => $church->id,
                'provider' => $validated['provider'],
            ],
            [
                'label' => $validated['label'] ?? strtoupper((string) $validated['provider']),
                'is_active' => (bool) ($validated['is_active'] ?? false),
                'is_sandbox' => (bool) ($validated['is_sandbox'] ?? true),
                'supported_methods' => $validated['supported_methods'] ?? ['pix', 'card'],
                'credentials' => $mergedCredentials,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.gateways.saved')]);

        return back();
    }

    public function destroy(Request $request, ChurchPaymentGateway $gateway): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManagePayments($request, $church);
        abort_unless($gateway->church_id === $church->id, 404);

        $gateway->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.gateways.deleted')]);

        return back();
    }

    private function currentChurch(Request $request): Church
    {
        $church = app(ChurchDomainContext::class)->church() ?? $request->user()?->church;
        abort_if($church === null, 404);

        return $church;
    }

    private function ensureCanManagePayments(Request $request, Church $church): void
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $role = ChurchAccess::roleFor($user, $church);
        abort_unless(in_array($role, [
            UserRole::TREASURER,
            UserRole::CHURCH_LEADER,
            UserRole::SUPERADMIN,
            UserRole::SYSTEM,
        ], true), 403);
    }
}
