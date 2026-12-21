<?php

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Models\WhatsappTicket;
use App\Services\Whatsapp\WhatsappAiResponder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.evolution_go.base_url', 'http://evolution-go:8080');
    config()->set('services.evolution_go.webhook_secret', 'evo-webhook-secret');
    config()->set('services.ai.api_url', 'https://freellmapi.test');
    config()->set('services.ai.api_key', 'test-ai-token');
    config()->set('services.ai.model', 'auto');
    Http::preventStrayRequests();
});

test('ai responder stays disabled when no provider is configured', function () {
    config()->set('services.ai.api_url', null);
    config()->set('services.ai.api_key', null);

    expect(app(WhatsappAiResponder::class)->resolveProvider())->toBeNull();
});

test('whatsapp ai replies to first contact using openai-compatible provider when enabled', function () {
    $church = Church::factory()->create(['name' => 'Igreja Central']);
    $instance = WhatsappInstance::query()->create([
        'church_id' => $church->id,
        'instance_name' => 'wa-ai-1',
        'status' => 'connected',
        'api_token' => 'inst-token',
        'ai_enabled' => true,
        'ai_guide' => 'Cultos aos domingos às 19h.',
        'allowed_roles' => [UserRole::LEADER->value],
    ]);

    Http::fake([
        'https://freellmapi.test/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Nosso culto é domingo às 19h!']],
            ],
        ], 200),
        'http://evolution-go:8080/message/sendText/*' => Http::response(['key' => ['id' => 'ai-out-1']], 200),
    ]);

    $this->withHeaders(['X-Webhook-Secret' => 'evo-webhook-secret'])
        ->postJson('/api/webhooks/evolution-go/wa-ai-1', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['id' => 'in-1', 'fromMe' => false, 'remoteJid' => '5511999990000@s.whatsapp.net'],
                'pushName' => 'Visitante',
                'message' => ['conversation' => 'Qual o horário do culto?'],
            ],
        ])
        ->assertOk();

    $ticket = WhatsappTicket::query()->firstOrFail();

    expect($ticket->messages()->where('direction', 'outbound')->count())->toBe(1)
        ->and($ticket->human_requested)->toBeFalse()
        ->and($ticket->ai_paused)->toBeFalse();
});

test('ai pauses and flags human requested on audio/media or explicit human request', function () {
    $church = Church::factory()->create();
    WhatsappInstance::query()->create([
        'church_id' => $church->id,
        'instance_name' => 'wa-ai-2',
        'status' => 'connected',
        'api_token' => 'inst-token',
        'ai_enabled' => true,
        'allowed_roles' => [UserRole::LEADER->value],
    ]);

    // Case 1: asks for human
    $this->withHeaders(['X-Webhook-Secret' => 'evo-webhook-secret'])
        ->postJson('/api/webhooks/evolution-go/wa-ai-2', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['id' => 'in-h1', 'fromMe' => false, 'remoteJid' => '5511999991111@s.whatsapp.net'],
                'pushName' => 'Maria',
                'message' => ['conversation' => 'Quero falar com um humano por favor'],
            ],
        ])
        ->assertOk();

    $ticket1 = WhatsappTicket::query()->where('contact_phone', '5511999991111')->firstOrFail();
    expect($ticket1->ai_paused)->toBeTrue()->and($ticket1->human_requested)->toBeTrue();

    // Case 2: sends audio message
    $this->withHeaders(['X-Webhook-Secret' => 'evo-webhook-secret'])
        ->postJson('/api/webhooks/evolution-go/wa-ai-2', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['id' => 'in-a1', 'fromMe' => false, 'remoteJid' => '5511999992222@s.whatsapp.net'],
                'pushName' => 'Pedro',
                'message' => ['audioMessage' => ['mimetype' => 'audio/ogg']],
            ],
        ])
        ->assertOk();

    $ticket2 = WhatsappTicket::query()->where('contact_phone', '5511999992222')->firstOrFail();
    expect($ticket2->ai_paused)->toBeTrue()->and($ticket2->human_requested)->toBeTrue();

    Http::assertNothingSent();
});

test('whatsapp link preview blocks private hosts and localhost against SSRF', function () {
    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    $response = $this->actingAs($user)
        ->getJson('/api/whatsapp/link-preview?url='.urlencode('http://127.0.0.1:8080/secret'));

    $response->assertOk()
        ->assertJson([
            'has_preview' => false,
        ]);

    Http::assertNothingSent();
});
