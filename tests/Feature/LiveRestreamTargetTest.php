<?php

use App\Enums\LiveStreamStatus;
use App\Enums\RestreamPlatform;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\LiveRestreamTarget;
use App\Models\LiveStream;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('media.worker_id', 'worker-test');
    config()->set('media.mediamtx.api_url', 'http://mediamtx:9997');
    config()->set('media.recordings_root', '/recordings');
    config()->set('media.restream.max_targets_per_stream', 2);

    Http::preventStrayRequests();
    Http::fake([
        'http://mediamtx:9997/*' => Http::response([], 200),
    ]);
});

test('media user can manage encrypted restream targets for their church', function () {
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = Church::factory()->create();
    $church->assignMember($user);

    $createResponse = $this->actingAs($user)->postJson('/api/live-restream-targets', [
        'church_id' => $church->id,
        'name' => 'YouTube Principal',
        'platform' => RestreamPlatform::YOUTUBE->value,
        'rtmp_url' => 'rtmp://a.rtmp.youtube.com/live2',
        'stream_key' => 'secret-yt-key-123',
        'is_active' => true,
    ]);

    $createResponse->assertCreated()
        ->assertJsonMissing(['stream_key' => 'secret-yt-key-123'])
        ->assertJsonPath('name', 'YouTube Principal')
        ->assertJsonPath('has_stream_key', true);

    $target = LiveRestreamTarget::query()->firstOrFail();

    expect($target->getRawOriginal('stream_key'))->not->toContain('secret-yt-key-123')
        ->and($target->stream_key)->toBe('secret-yt-key-123');

    // Updating without stream_key preserves the existing secret
    $this->actingAs($user)->patchJson("/api/live-restream-targets/{$target->id}", [
        'name' => 'YouTube Oficial',
        'stream_key' => '',
    ])->assertOk()->assertJsonPath('name', 'YouTube Oficial');

    expect($target->refresh()->stream_key)->toBe('secret-yt-key-123');

    $this->actingAs($user)->getJson('/api/live-restream-targets?church_id='.$church->id)
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonMissing(['stream_key' => 'secret-yt-key-123']);

    $this->actingAs($user)->deleteJson("/api/live-restream-targets/{$target->id}")
        ->assertNoContent();

    expect(LiveRestreamTarget::query()->count())->toBe(0);
});

test('member or media user from another church cannot manage restream targets', function () {
    $member = User::factory()->create(['role' => UserRole::MEMBER]);
    $otherMedia = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = Church::factory()->create();
    $otherChurch = Church::factory()->create();
    $otherChurch->assignMember($otherMedia);

    $target = LiveRestreamTarget::query()->create([
        'church_id' => $church->id,
        'name' => 'Facebook Page',
        'platform' => RestreamPlatform::FACEBOOK,
        'rtmp_url' => 'rtmps://live-api-s.facebook.com:443/rtmp/',
        'stream_key' => 'fb-key',
    ]);

    $this->actingAs($member)->postJson('/api/live-restream-targets', [
        'name' => 'Blocked',
        'platform' => 'custom',
        'rtmp_url' => 'rtmp://example.com/live',
        'stream_key' => 'key',
    ])->assertForbidden();

    $this->actingAs($otherMedia)->patchJson("/api/live-restream-targets/{$target->id}", [
        'name' => 'Hacked',
    ])->assertForbidden();

    $this->actingAs($otherMedia)->deleteJson("/api/live-restream-targets/{$target->id}")
        ->assertForbidden();
});

test('creating a live stream with up to two restream targets configures mediamtx tee relay', function () {
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = Church::factory()->create();
    $church->assignMember($user);

    $yt = LiveRestreamTarget::query()->create([
        'church_id' => $church->id,
        'name' => 'YouTube',
        'platform' => RestreamPlatform::YOUTUBE,
        'rtmp_url' => 'rtmp://a.rtmp.youtube.com/live2',
        'stream_key' => 'yt-key',
    ]);

    $fb = LiveRestreamTarget::query()->create([
        'church_id' => $church->id,
        'name' => 'Facebook',
        'platform' => RestreamPlatform::FACEBOOK,
        'rtmp_url' => 'rtmps://live-api-s.facebook.com:443/rtmp/',
        'stream_key' => 'fb-key',
    ]);

    $response = $this->actingAs($user)->postJson('/api/live-streams', [
        'name' => 'Culto Domingo',
        'mode' => 'publisher',
        'church_id' => $church->id,
        'restream_target_ids' => [$yt->id, $fb->id],
    ]);

    $response->assertCreated();
    $liveStream = LiveStream::query()->firstOrFail();

    expect($liveStream->restreamTargets()->count())->toBe(2);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://mediamtx:9997/v3/config/paths/add/'.$liveStream->path
        && $request['runOnReadyRestart'] === true
        && is_string($request['runOnReady'])
        && str_contains($request['runOnReady'], 'rtmp://a.rtmp.youtube.com/live2/yt-key')
        && str_contains($request['runOnReady'], 'rtmps://live-api-s.facebook.com:443/rtmp/fb-key'));
});

test('a live stream cannot attach more than two simultaneous restream targets', function () {
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = Church::factory()->create();
    $church->assignMember($user);

    $targets = collect([1, 2, 3])->map(fn (int $i) => LiveRestreamTarget::query()->create([
        'church_id' => $church->id,
        'name' => "Target {$i}",
        'platform' => RestreamPlatform::CUSTOM,
        'rtmp_url' => "rtmp://stream{$i}.example.com/live",
        'stream_key' => "key-{$i}",
    ]));

    $this->actingAs($user)->postJson('/api/live-streams', [
        'name' => 'Culto',
        'mode' => 'publisher',
        'church_id' => $church->id,
        'restream_target_ids' => $targets->pluck('id')->all(),
    ])->assertUnprocessable()->assertJsonValidationErrors('restream_target_ids');

    $liveStream = LiveStream::factory()->create([
        'church_id' => $church->id,
        'status' => LiveStreamStatus::READY,
        'active_slot' => 1,
    ]);

    $this->actingAs($user)->postJson("/api/live-streams/{$liveStream->id}/restreams", [
        'restream_target_ids' => $targets->pluck('id')->all(),
    ])->assertUnprocessable()->assertJsonValidationErrors('restream_target_ids');
});

test('syncing restreams on an active live stream patches mediamtx path dynamically', function () {
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church = Church::factory()->create();
    $church->assignMember($user);

    $target = LiveRestreamTarget::query()->create([
        'church_id' => $church->id,
        'name' => 'Instagram',
        'platform' => RestreamPlatform::INSTAGRAM,
        'rtmp_url' => 'rtmps://live-upload.instagram.com:443/rtmp/',
        'stream_key' => 'ig-key',
    ]);

    $liveStream = LiveStream::factory()->create([
        'church_id' => $church->id,
        'status' => LiveStreamStatus::LIVE,
        'active_slot' => 1,
    ]);

    $this->actingAs($user)->postJson("/api/live-streams/{$liveStream->id}/restreams", [
        'restream_target_ids' => [$target->id],
    ])->assertOk()->assertJsonPath('restream_target_ids', [$target->id]);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
        && $request->url() === 'http://mediamtx:9997/v3/config/paths/patch/'.$liveStream->path
        && $request['runOnReadyRestart'] === true
        && str_contains((string) $request['runOnReady'], 'ig-key'));

    $this->actingAs($user)->postJson("/api/live-streams/{$liveStream->id}/restreams", [
        'restream_target_ids' => [],
    ])->assertOk()->assertJsonPath('restream_target_ids', []);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
        && $request->url() === 'http://mediamtx:9997/v3/config/paths/patch/'.$liveStream->path
        && $request['runOnReady'] === ''
        && $request['runOnReadyRestart'] === false);
});
