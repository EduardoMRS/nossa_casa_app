<?php

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\User;
use App\Services\Ai\DashboardAiAssistant;
use App\Services\Whatsapp\WhatsappAiResponder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config()->set('services.ai.api_key', null);
    config()->set('services.ai.api_url', null);
    config()->set('services.ai.model', 'auto');
    Http::preventStrayRequests();
});

test('provider resolver normalizes root domain URL (FreeLLMApi style) to /v1/chat/completions', function () {
    config()->set('services.ai.api_key', 'secret-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $resolved = app(WhatsappAiResponder::class)->resolveProvider();

    expect($resolved)->toBe([
        'provider' => 'openai_compatible',
        'url' => 'https://ai.deveduardomrs.pro/v1/chat/completions',
        'token' => 'secret-token',
        'model' => 'auto',
    ]);
});

test('provider resolver normalizes OpenAI-compatible base /v1 URLs to chat completions', function () {
    config()->set('services.ai.api_key', 'secret-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro/v1/');

    $resolved = app(WhatsappAiResponder::class)->resolveProvider();

    expect($resolved)->toBe([
        'provider' => 'openai_compatible',
        'url' => 'https://ai.deveduardomrs.pro/v1/chat/completions',
        'token' => 'secret-token',
        'model' => 'auto',
    ]);
});

test('provider resolver defaults to OpenRouter with openrouter/auto when AI_API_URL is omitted', function () {
    config()->set('services.ai.api_key', 'or-token');
    config()->set('services.ai.api_url', null);

    $resolved = app(WhatsappAiResponder::class)->resolveProvider();

    expect($resolved)->toBe([
        'provider' => 'openrouter',
        'url' => 'https://openrouter.ai/api/v1/chat/completions',
        'token' => 'or-token',
        'model' => 'openrouter/auto',
    ]);
});

test('dashboard assistant responds when AI_API_URL is a root FreeLLMApi domain with auto model', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $church = Church::factory()->create(['name' => 'Igreja Teste']);
    $user = User::factory()->create([
        'role' => UserRole::SYSTEM,
    ]);

    Http::fake([
        'https://ai.deveduardomrs.pro/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Olá! Como posso ajudar na sua igreja?']],
            ],
        ], 200),
    ]);

    $result = app(DashboardAiAssistant::class)->respond($user, $church->id, 'Olá');

    expect($result['reply'])->toBe('Olá! Como posso ajudar na sua igreja?')
        ->and($result['action_applied'])->toBeFalse();

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://ai.deveduardomrs.pro/v1/chat/completions'
            && $request['model'] === 'auto';
    });
});

test('dashboard assistant retries custom gateway base URL with /chat/completions on 404', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://custom-router.example.test/proxy');

    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Http::fake([
        'https://custom-router.example.test/proxy' => Http::response(['error' => 'Not found'], 404),
        'https://custom-router.example.test/proxy/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Resposta via proxy!']],
            ],
        ], 200),
    ]);

    $result = app(DashboardAiAssistant::class)->respond($user, null, 'Oi');

    expect($result['reply'])->toBe('Resposta via proxy!');
});

test('dashboard assistant retries with minimal payload when router rejects optional parameters with 400', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://strict-router.example.test/v1/chat/completions');

    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Http::fake(function (Request $request) {
        if (isset($request['temperature']) || isset($request['max_tokens'])) {
            return Http::response(['error' => ['message' => 'Unsupported parameter max_tokens']], 400);
        }

        return Http::response([
            'choices' => [
                [
                    'message' => [
                        'content' => [
                            ['type' => 'text', 'text' => 'Resposta em blocos de texto!'],
                        ],
                    ],
                ],
            ],
        ], 200);
    });

    $result = app(DashboardAiAssistant::class)->respond($user, null, 'Oi');

    expect($result['reply'])->toBe('Resposta em blocos de texto!');
    Http::assertSentCount(2);
});

test('dashboard assistant logs diagnostic warning when upstream returns an error status', function () {
    config()->set('services.ai.api_key', 'secret-token-never-logged');
    config()->set('services.ai.api_url', 'https://broken-router.example.test/v1/chat/completions');

    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return str_contains($message, 'unsuccessful HTTP status')
                && $context['provider'] === 'openai_compatible'
                && $context['model'] === 'auto'
                && $context['status'] === 401
                && ! str_contains(json_encode($context), 'secret-token-never-logged');
        });

    Http::fake([
        'https://broken-router.example.test/v1/chat/completions' => Http::response(['error' => 'Invalid API key'], 401),
    ]);

    $result = app(DashboardAiAssistant::class)->respond($user, null, 'Oi');

    expect($result['reply'])->toBe(__('ai_assistant.unavailable'));
});
