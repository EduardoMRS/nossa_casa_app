<?php

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\Classroom;
use App\Models\Comment;
use App\Models\Event;
use App\Models\EventUser;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;
use App\Models\UserProfile;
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

test('dashboard assistant sends explicit portal scope when churchId is null', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Http::fake([
        'https://ai.deveduardomrs.pro/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'O portal não possui loja.']],
            ],
        ], 200),
    ]);

    app(DashboardAiAssistant::class)->respond($user, null, 'Como ativar a loja?');

    Http::assertSent(function (Request $request): bool {
        $systemPrompt = (string) ($request['messages'][0]['content'] ?? '');

        return str_contains($systemPrompt, 'MAIN PLATFORM PORTAL')
            && str_contains($systemPrompt, 'does NOT have a Store')
            && ! str_contains($systemPrompt, 'CHURCH DASHBOARD');
    });
});

test('dashboard assistant sends explicit church routes and allowed actions in church scope', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $church = Church::factory()->create(['name' => 'Igreja Vida']);
    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Http::fake([
        'https://ai.deveduardomrs.pro/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Acesse [Loja](/dashboard/store).']],
            ],
        ], 200),
    ]);

    app(DashboardAiAssistant::class)->respond($user, $church->id, 'Como ativar a loja?');

    Http::assertSent(function (Request $request): bool {
        $systemPrompt = (string) ($request['messages'][0]['content'] ?? '');

        return str_contains($systemPrompt, 'CHURCH DASHBOARD (Igreja Vida)')
            && str_contains($systemPrompt, '/dashboard/store')
            && str_contains($systemPrompt, 'update_branding')
            && str_contains($systemPrompt, 'toggle_whatsapp_ai');
    });
});

test('dashboard assistant stops and flags context limit without calling upstream', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $user = User::factory()->create(['role' => UserRole::SYSTEM]);
    $history = [];
    for ($i = 0; $i < DashboardAiAssistant::MAX_HISTORY_MESSAGES; $i++) {
        $history[] = ['role' => $i % 2 === 0 ? 'user' : 'assistant', 'content' => 'msg '.$i];
    }

    $result = app(DashboardAiAssistant::class)->respond($user, null, 'Outra pergunta', $history);

    expect($result['context_limit_reached'])->toBeTrue()
        ->and($result['reply'])->toBe(__('ai_assistant.context_limit_reached'));

    Http::assertNothingSent();
});

test('dashboard assistant includes scoped post, event, and guest counts in church analytics snapshot', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $church = Church::factory()->create(['name' => 'Igreja Central']);
    $admin = User::factory()->create(['role' => UserRole::SYSTEM]);

    $guestA = User::factory()->create(['role' => UserRole::GUEST]);
    $guestB = User::factory()->create(['role' => UserRole::GUEST]);
    $member = User::factory()->create(['role' => UserRole::MEMBER]);
    UserProfile::query()->updateOrCreate(['user_id' => $guestA->id], ['church_id' => $church->id]);
    UserProfile::query()->updateOrCreate(['user_id' => $guestB->id], ['church_id' => $church->id]);
    UserProfile::query()->updateOrCreate(['user_id' => $member->id], ['church_id' => $church->id]);

    $post = Post::query()->create([
        'title' => 'Devocional da Semana',
        'slug' => 'devocional-da-semana',
        'content' => 'Conteúdo',
        'published_at' => now(),
        'author_id' => $admin->id,
        'church_id' => $church->id,
        'views_count' => 42,
    ]);
    Comment::query()->create([
        'content' => 'Amém!',
        'user_id' => $member->id,
        'commentable_type' => Post::class,
        'commentable_id' => $post->id,
    ]);
    Reaction::query()->create([
        'user_id' => $member->id,
        'type' => 'like',
        'content' => '👍',
        'reactionable_type' => Post::class,
        'reactionable_id' => $post->id,
    ]);

    $event = Event::query()->create([
        'title' => 'Sempre em Frente',
        'slug' => 'sempre-em-frente',
        'description' => 'Conferência',
        'start_time' => now()->addDays(5),
        'end_time' => now()->addDays(6),
        'church_id' => $church->id,
        'author_id' => $admin->id,
    ]);
    EventUser::query()->create([
        'event_id' => $event->id,
        'user_id' => $member->id,
        'status' => 'confirmed',
    ]);
    EventUser::query()->create([
        'event_id' => $event->id,
        'user_id' => $guestA->id,
        'status' => 'pending',
    ]);

    Http::fake([
        'https://ai.deveduardomrs.pro/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Resumo pronto.']],
            ],
        ], 200),
    ]);

    app(DashboardAiAssistant::class)->respond($admin, $church->id, 'Qual o resumo da semana?');

    Http::assertSent(function (Request $request): bool {
        $systemPrompt = (string) ($request['messages'][0]['content'] ?? '');

        return str_contains($systemPrompt, '"views":42')
            && str_contains($systemPrompt, '"reactions":1')
            && str_contains($systemPrompt, '"comments":1')
            && str_contains($systemPrompt, 'Sempre em Frente')
            && str_contains($systemPrompt, '"total_registrations":2')
            && str_contains($systemPrompt, '"confirmed":1')
            && str_contains($systemPrompt, '"pending":1')
            && str_contains($systemPrompt, '"guest":2')
            && ! str_contains($systemPrompt, $guestA->email ?? '__missing__');
    });
});

test('dashboard assistant allows creating and editing post, event, and classroom via actions', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $church = Church::factory()->create(['name' => 'Igreja Ação']);
    $user = User::factory()->create(['role' => UserRole::SYSTEM]);

    Http::fakeSequence()
        ->push(['choices' => [['message' => ['content' => 'Post criado! <<<ACTION {"type":"create_post","title":"Aviso Novo","content":"Texto do aviso","visibility":"public","publish_now":true} ACTION>>>']]]])
        ->push(['choices' => [['message' => ['content' => 'Evento criado! <<<ACTION {"type":"create_event","title":"Vigília","description":"Oração","start_time":"2026-12-30 20:00:00","price":0} ACTION>>>']]]])
        ->push(['choices' => [['message' => ['content' => 'Sala criada! <<<ACTION {"type":"create_classroom","name":"Kids 5-8","min_age":5,"max_age":8,"is_kids":true,"max_members":20} ACTION>>>']]]]);

    $assistant = app(DashboardAiAssistant::class);

    $postResult = $assistant->respond($user, $church->id, 'Crie um post');
    $eventResult = $assistant->respond($user, $church->id, 'Crie um evento');
    $roomResult = $assistant->respond($user, $church->id, 'Crie uma sala');

    expect($postResult['action_applied'])->toBeTrue()
        ->and($postResult['action_summary'])->toBe('post_created')
        ->and(Post::query()->where('church_id', $church->id)->where('title', 'Aviso Novo')->exists())->toBeTrue()
        ->and($eventResult['action_applied'])->toBeTrue()
        ->and($eventResult['action_summary'])->toBe('event_created')
        ->and(Event::query()->where('church_id', $church->id)->where('title', 'Vigília')->exists())->toBeTrue()
        ->and($roomResult['action_applied'])->toBeTrue()
        ->and($roomResult['action_summary'])->toBe('classroom_created')
        ->and(Classroom::query()->where('church_id', $church->id)->where('name', 'Kids 5-8')->exists())->toBeTrue();
});

test('dashboard assistant includes matched user contact info for authorized user lookup', function () {
    config()->set('services.ai.api_key', 'router-token');
    config()->set('services.ai.api_url', 'https://ai.deveduardomrs.pro');

    $church = Church::factory()->create(['name' => 'Igreja Contato']);
    $admin = User::factory()->create(['role' => UserRole::SYSTEM]);
    $member = User::factory()->create([
        'first_name' => 'Maria',
        'last_name' => 'Oliveira',
        'email' => 'maria.oliveira@example.test',
        'birth_date' => '1992-05-14',
        'role' => UserRole::MEMBER,
    ]);
    UserProfile::query()->updateOrCreate(['user_id' => $member->id], [
        'church_id' => $church->id,
        'phone' => '+5511999998888',
    ]);

    Http::fake([
        'https://ai.deveduardomrs.pro/v1/chat/completions' => Http::response([
            'choices' => [
                ['message' => ['content' => 'Maria Oliveira - +5511999998888']],
            ],
        ], 200),
    ]);

    app(DashboardAiAssistant::class)->respond($admin, $church->id, 'Qual o telefone e nascimento da Maria Oliveira?');

    Http::assertSent(function (Request $request): bool {
        $systemPrompt = (string) ($request['messages'][0]['content'] ?? '');

        return str_contains($systemPrompt, 'Maria Oliveira')
            && str_contains($systemPrompt, 'maria.oliveira@example.test')
            && str_contains($systemPrompt, '+5511999998888')
            && str_contains($systemPrompt, '1992-05-14');
    });
});
