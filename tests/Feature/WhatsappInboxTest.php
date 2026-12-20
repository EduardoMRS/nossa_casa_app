<?php

use App\Enums\UserRole;
use App\Models\Church;
use App\Models\User;
use App\Models\WhatsappInstance;
use App\Models\WhatsappTicket;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.evolution_go.base_url', 'http://evolution-go:8080');
    config()->set('services.evolution_go.api_key', 'evo-global-key');
    config()->set('services.evolution_go.webhook_secret', 'evo-webhook-secret');
    Http::preventStrayRequests();
});

test('church leader can configure evolution go instance and share with multiple roles', function () {
    $church = Church::factory()->create(['slug' => 'nossa-casa']);
    $pastor = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $treasurer = User::factory()->create(['role' => UserRole::TREASURER]);
    $media = User::factory()->create(['role' => UserRole::MEDIA]);
    $church->assignMember($pastor);
    $church->assignMember($treasurer);
    $church->assignMember($media);

    Http::fake([
        'http://evolution-go:8080/instance/create' => Http::response([
            'instance' => ['instanceName' => 'nossa-casa-evo'],
            'hash' => 'instance-secret-token',
            'qrcode' => ['base64' => 'data:image/png;base64,QR'],
        ], 201),
    ]);

    $this->actingAs($pastor)->postJson('/api/whatsapp/instance', [
        'church_id' => $church->id,
        'allowed_roles' => [UserRole::TREASURER->value, UserRole::LEADER->value],
    ])->assertCreated()->assertJsonPath('instance_name', 'nossa-casa-evo');

    // Treasurer is in allowed_roles, Media is not
    $this->actingAs($treasurer)->get('/dashboard/whatsapp?church_id='.$church->id)->assertOk();
    $this->actingAs($media)->get('/dashboard/whatsapp?church_id='.$church->id)->assertForbidden();
});

test('webhook receives inbound message and users can assume, reply, and forward tickets', function () {
    $church = Church::factory()->create();
    $pastor = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $treasurer = User::factory()->create(['role' => UserRole::TREASURER]);
    $church->assignMember($pastor);
    $church->assignMember($treasurer);

    $instance = WhatsappInstance::query()->create([
        'church_id' => $church->id,
        'instance_name' => 'church-wa-1',
        'status' => 'connected',
        'api_token' => 'inst-token',
        'allowed_roles' => [UserRole::TREASURER->value, UserRole::CHURCH_LEADER->value],
    ]);

    $this->withHeaders(['X-Webhook-Secret' => 'evo-webhook-secret'])
        ->postJson('/api/webhooks/evolution-go/church-wa-1', [
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['id' => 'msg-1', 'fromMe' => false, 'remoteJid' => '5511988887777@s.whatsapp.net'],
                'pushName' => 'João Visitante',
                'message' => ['conversation' => 'Olá, qual o horário do culto?'],
            ],
        ])
        ->assertOk();

    $ticket = WhatsappTicket::query()->firstOrFail();

    expect($ticket->contact_phone)->toBe('5511988887777')
        ->and($ticket->unread_count)->toBe(1)
        ->and($ticket->messages()->count())->toBe(1);

    // Pastor assumes ticket
    $this->actingAs($pastor)->postJson("/api/whatsapp/tickets/{$ticket->id}/assume")
        ->assertOk()
        ->assertJsonPath('assigned_to_id', $pastor->id)
        ->assertJsonPath('status', 'in_progress');

    // Pastor replies via Evolution Go
    Http::fake([
        'http://evolution-go:8080/message/sendText/*' => Http::response(['key' => ['id' => 'out-1']], 200),
    ]);

    $this->actingAs($pastor)->postJson("/api/whatsapp/tickets/{$ticket->id}/messages", [
        'body' => 'Culto às 19h!',
    ])->assertCreated()->assertJsonPath('direction', 'outbound');

    // Pastor forwards ticket to Treasurer with internal note
    $this->actingAs($pastor)->postJson("/api/whatsapp/tickets/{$ticket->id}/forward", [
        'target_user_id' => $treasurer->id,
        'department_role' => UserRole::TREASURER->value,
        'note' => 'Dúvida sobre dízimo',
    ])->assertOk()->assertJsonPath('assigned_to_id', $treasurer->id);

    expect($ticket->messages()->where('direction', 'internal_note')->count())->toBe(1);
});

test('evolution manager proxy is restricted strictly to system users', function (UserRole $role, bool $allowed) {
    Http::fake([
        'http://evolution-go:8080/manager/*' => Http::response(
            '<html><head><link href="/assets/app.css"></head><body>Evolution Manager</body></html>',
            200,
            ['Content-Type' => 'text/html'],
        ),
    ]);

    $user = User::factory()->create(['role' => $role]);
    $rootResponse = $this->actingAs($user)->get('/manager/evolution');

    if ($allowed) {
        $rootResponse->assertRedirect('/manager/evolution/manager/');

        $this->actingAs($user)
            ->get('/manager/evolution/manager/')
            ->assertOk()
            ->assertSee('Evolution Manager')
            ->assertSee('/manager/evolution/assets/app.css', false);

        $this->actingAs($user)
            ->withHeader('X-Inertia', 'true')
            ->get('/manager/evolution')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');
    } else {
        $rootResponse->assertForbidden();
    }
})->with([
    'system' => [UserRole::SYSTEM, true],
    'superadmin' => [UserRole::SUPERADMIN, false],
    'church_leader' => [UserRole::CHURCH_LEADER, false],
    'media' => [UserRole::MEDIA, false],
    'member' => [UserRole::MEMBER, false],
]);

test('only one agent can interact with a locked whatsapp ticket until released', function () {
    $church = Church::factory()->create();
    $leaderA = User::factory()->create(['role' => UserRole::LEADER]);
    $leaderB = User::factory()->create(['role' => UserRole::LEADER]);
    $church->assignMember($leaderA);
    $church->assignMember($leaderB);

    $instance = WhatsappInstance::query()->create([
        'church_id' => $church->id,
        'instance_name' => 'church-wa-lock',
        'label' => 'Secretaria',
        'status' => 'connected',
        'api_token' => 'inst-token',
        'allowed_roles' => [UserRole::LEADER->value],
    ]);

    $ticket = WhatsappTicket::query()->create([
        'church_id' => $church->id,
        'whatsapp_instance_id' => $instance->id,
        'contact_phone' => '5511977776666',
        'contact_name' => 'Visitante',
        'status' => 'open',
    ]);

    $this->actingAs($leaderA)->postJson("/api/whatsapp/tickets/{$ticket->id}/assume")
        ->assertOk()
        ->assertJsonPath('assigned_to_id', $leaderA->id);

    // Second agent is blocked from assuming or replying while locked
    $this->actingAs($leaderB)->postJson("/api/whatsapp/tickets/{$ticket->id}/assume")->assertStatus(409);
    $this->actingAs($leaderB)->postJson("/api/whatsapp/tickets/{$ticket->id}/messages", [
        'body' => 'Tentativa concorrente',
    ])->assertStatus(409);

    // Agent A releases the ticket, allowing Agent B to assume
    $this->actingAs($leaderA)->postJson("/api/whatsapp/tickets/{$ticket->id}/release")
        ->assertOk()
        ->assertJsonPath('assigned_to_id', null);

    $this->actingAs($leaderB)->postJson("/api/whatsapp/tickets/{$ticket->id}/assume")
        ->assertOk()
        ->assertJsonPath('assigned_to_id', $leaderB->id);
});
