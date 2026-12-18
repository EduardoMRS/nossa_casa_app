<?php

use App\Enums\CategoryType;
use App\Enums\MediaStatus;
use App\Enums\SocialPlatform;
use App\Enums\SocialPostStatus;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\SocialPostPublication;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config()->set('services.meta.app_id', 'meta-app-id');
    config()->set('services.meta.app_secret', 'meta-app-secret');
    config()->set('services.meta.graph_version', 'v22.0');
    config()->set('media.disk', 'media');
    Storage::fake('media');
    Http::preventStrayRequests();
});

test('only pastors and media team can access social integration routes', function (UserRole $role, bool $allowed) {
    $church = Church::factory()->create();
    $user = User::factory()->create(['role' => $role]);
    $church->assignMember($user);

    $response = $this->actingAs($user)->get('/dashboard/social?church_id='.$church->id);

    if ($allowed) {
        $response->assertOk();
    } else {
        $response->assertForbidden();
    }
})->with([
    'media' => [UserRole::MEDIA, true],
    'church_leader' => [UserRole::CHURCH_LEADER, true],
    'member' => [UserRole::MEMBER, false],
    'leader' => [UserRole::LEADER, false],
    'superadmin' => [UserRole::SUPERADMIN, false],
]);

test('oauth callback connects facebook page and linked instagram business account with encrypted tokens', function () {
    $church = Church::factory()->create();
    $user = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church->assignMember($user);

    Http::fake([
        'https://graph.facebook.com/v22.0/oauth/access_token*' => Http::sequence()
            ->push(['access_token' => 'short-token'], 200)
            ->push(['access_token' => 'long-user-token', 'expires_in' => 5184000], 200),
        'https://graph.facebook.com/v22.0/me/accounts*' => Http::response([
            'data' => [
                [
                    'id' => 'fb-page-123',
                    'name' => 'Igreja Nossa Casa',
                    'access_token' => 'page-secret-token',
                    'instagram_business_account' => [
                        'id' => 'ig-acc-456',
                        'username' => 'igrejanossacasa',
                        'name' => 'Nossa Casa Oficial',
                    ],
                ],
            ],
        ], 200),
    ]);

    $this->actingAs($user)
        ->withSession([
            'meta_oauth_state' => 'state-xyz',
            'meta_oauth_church_id' => $church->id,
        ])
        ->get('/dashboard/social/oauth/callback?state=state-xyz&code=auth-code-1')
        ->assertRedirect('/dashboard/social?church_id='.$church->id);

    $fb = SocialAccount::query()->where('church_id', $church->id)->where('platform', SocialPlatform::FACEBOOK)->firstOrFail();
    $ig = SocialAccount::query()->where('church_id', $church->id)->where('platform', SocialPlatform::INSTAGRAM)->firstOrFail();

    expect($fb->external_id)->toBe('fb-page-123')
        ->and($fb->getRawOriginal('access_token'))->not->toContain('page-secret-token')
        ->and($fb->access_token)->toBe('page-secret-token')
        ->and($fb->toPublicArray())->not->toHaveKey('access_token')
        ->and($ig->external_id)->toBe('ig-acc-456')
        ->and($ig->username)->toBe('igrejanossacasa');
});

test('media user can publish simultaneously to app, gallery, facebook, and instagram', function () {
    $church = Church::factory()->create();
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church->assignMember($user);

    SocialAccount::query()->create([
        'church_id' => $church->id,
        'platform' => SocialPlatform::FACEBOOK,
        'external_id' => 'fb-page-123',
        'name' => 'Igreja Nossa Casa',
        'page_id' => 'fb-page-123',
        'access_token' => 'fb-token',
    ]);

    SocialAccount::query()->create([
        'church_id' => $church->id,
        'platform' => SocialPlatform::INSTAGRAM,
        'external_id' => 'ig-acc-456',
        'name' => 'Nossa Casa',
        'username' => 'nossacasa',
        'page_id' => 'fb-page-123',
        'access_token' => 'fb-token',
    ]);

    Http::fake([
        'https://graph.facebook.com/v22.0/fb-page-123/photos' => Http::response(['id' => 'fb-photo-1', 'post_id' => 'fb-page-123_999'], 200),
        'https://graph.facebook.com/v22.0/fb-page-123_999*' => Http::response(['permalink_url' => 'https://facebook.com/posts/999'], 200),
        'https://graph.facebook.com/v22.0/ig-acc-456/media' => Http::response(['id' => 'ig-container-1'], 200),
        'https://graph.facebook.com/v22.0/ig-acc-456/media_publish' => Http::response(['id' => 'ig-media-777'], 200),
        'https://graph.facebook.com/v22.0/ig-media-777*' => Http::response(['permalink' => 'https://instagram.com/p/abc'], 200),
    ]);

    $response = $this->actingAs($user)->post('/api/posts', [
        'title' => 'Culto de Celebração',
        'content' => 'Venha participar conosco neste domingo!',
        'church_id' => $church->id,
        'publish_to_app' => true,
        'add_to_gallery' => true,
        'tag_social_category' => true,
        'social_platforms' => ['facebook', 'instagram'],
        'images' => [
            UploadedFile::fake()->image('culto.jpg', 1080, 1080),
        ],
    ]);

    $response->assertCreated();

    $post = Post::query()->firstOrFail();
    $media = Media::query()->firstOrFail();

    expect($post->visibility)->toBe('public')
        ->and($post->categories()->where('slug', 'social-media')->where('type', CategoryType::POST->value)->exists())->toBeTrue()
        ->and($media->gallery)->toBeTrue()
        ->and($media->status)->toBe(MediaStatus::APPROVED)
        ->and($post->medias()->whereKey($media->id)->exists())->toBeTrue();

    $fbPub = SocialPostPublication::query()->where('post_id', $post->id)->where('platform', SocialPlatform::FACEBOOK)->firstOrFail();
    $igPub = SocialPostPublication::query()->where('post_id', $post->id)->where('platform', SocialPlatform::INSTAGRAM)->firstOrFail();

    expect($fbPub->status)->toBe(SocialPostStatus::PUBLISHED)
        ->and($fbPub->permalink)->toBe('https://facebook.com/posts/999')
        ->and($igPub->status)->toBe(SocialPostStatus::PUBLISHED)
        ->and($igPub->permalink)->toBe('https://instagram.com/p/abc');
});

test('instagram publishing requires at least one image', function () {
    $church = Church::factory()->create();
    $user = User::factory()->create(['role' => UserRole::MEDIA]);
    $church->assignMember($user);

    SocialAccount::query()->create([
        'church_id' => $church->id,
        'platform' => SocialPlatform::INSTAGRAM,
        'external_id' => 'ig-acc-456',
        'name' => 'Nossa Casa',
        'access_token' => 'fb-token',
    ]);

    $this->actingAs($user)->postJson('/api/posts', [
        'title' => 'Texto sem foto',
        'content' => 'Conteúdo apenas em texto',
        'church_id' => $church->id,
        'social_platforms' => ['instagram'],
    ])->assertUnprocessable()->assertJsonValidationErrors('social_platforms');
});
