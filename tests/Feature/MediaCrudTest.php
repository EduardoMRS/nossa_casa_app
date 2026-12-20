<?php

use App\Enums\MediaStatus;
use App\Enums\UserRole;
use App\Jobs\OptimizeMediaJob;
use App\Models\Church;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->originalFilesystemDisks = config('filesystems.disks');
    $this->originalMetadataDisks = config('filesystems.metadata_disks');
    Storage::fake('public');
    Storage::fake('media');
    Storage::fake((string) config('media.disk'));
});

afterEach(function () {
    config()->set('filesystems.disks', $this->originalFilesystemDisks);
    config()->set('filesystems.metadata_disks', $this->originalMetadataDisks);
});

test('file metadata skips unavailable filesystem adapters', function () {
    config()->set('filesystems.disks', [
        'unavailable' => ['driver' => 'unavailable'],
    ]);
    config()->set('filesystems.metadata_disks', ['unavailable']);

    $metadata = getFileMetadata('gallery/missing.jpg');

    expect($metadata['exists'])->toBeFalse()
        ->and($metadata['path'])->toBe('')
        ->and($metadata['handler'])->toBeNull();
});

test('file metadata resolves files from an available local disk', function () {
    config()->set('filesystems.metadata_disks', ['public']);
    Storage::disk('public')->put('gallery/sample.txt', 'sample');

    $metadata = getFileMetadata('gallery/sample.txt');

    expect($metadata['exists'])->toBeTrue()
        ->and($metadata['origin'])->toBe('local')
        ->and($metadata['size'])->toBe(6)
        ->and($metadata['name'])->toBe('sample.txt');
});

test('file metadata ignores disks that are not configured for metadata lookup', function () {
    Storage::disk('public')->put('gallery/not-searchable.txt', 'sample');
    config()->set('filesystems.metadata_disks', ['media']);

    $metadata = getFileMetadata('gallery/not-searchable.txt');

    expect($metadata['exists'])->toBeFalse();
});

test('stored files are served only through encrypted temporary signed urls', function () {
    Storage::disk('media')->put('gallery/private.txt', 'private content');

    $url = genUrl('gallery/private.txt', 'media');

    expect($url)->toContain('/d/')
        ->and(strlen($url))->toBeLessThan(200);

    $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="private.txt"');

    $this->get($url.'tampered')->assertForbidden();
});

test('leader can upload media from a stored file path string', function () {
    $leader = User::factory()->create(['role' => UserRole::LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($leader);

    $sourcePath = storage_path('app/testing-media.pdf');
    file_put_contents($sourcePath, '%PDF-1.4 test content');

    try {
        $response = $this->actingAs($leader)->postJson('/api/media', [
            'title' => 'Leadership handbook',
            'description' => 'A resource shared with the gallery.',
            'file_path' => $sourcePath,
            'gallery' => true,
        ]);

        $response->assertCreated();

        $media = Media::query()->latest()->firstOrFail();

        expect($media->church_id)->toBe($church->id);
        expect($media->title)->toBe('Leadership handbook');
        expect($media->description)->toBe('A resource shared with the gallery.');
        expect($media->status)->toBe(MediaStatus::PENDING);
        expect($media->file_path)->toStartWith('church/'.$church->id.'/media/');
        expect(Storage::disk((string) config('media.disk'))->exists($media->file_path))->toBeTrue();
    } finally {
        @unlink($sourcePath);
    }
});

test('leader upload keeps the original filename without assigning an automatic title', function () {
    $leader = User::factory()->create(['role' => UserRole::LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($leader);

    $response = $this->actingAs($leader)->postJson('/api/media', [
        'file' => UploadedFile::fake()->create('Sunday service.mp4', 10, 'video/mp4'),
    ]);

    $response->assertCreated();

    $media = Media::query()->latest()->firstOrFail();

    expect($media->title)->toBeNull()
        ->and($media->original_filename)->toBe('Sunday service.mp4');
});

test('member cannot upload media', function () {
    $member = User::factory()->create(['role' => UserRole::MEMBER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($member);

    $sourcePath = storage_path('app/testing-media-member.pdf');
    file_put_contents($sourcePath, '%PDF-1.4 test content');

    try {
        $this->actingAs($member)->postJson('/api/media', [
            'file_path' => $sourcePath,
            'gallery' => true,
        ])->assertForbidden();
    } finally {
        @unlink($sourcePath);
    }
});

test('admin can approve and delete pending media', function () {
    $admin = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($admin);

    Storage::disk((string) config('media.disk'))->put('church/'.$church->id.'/media/sample.pdf', 'sample');

    $media = Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $admin->id,
        'file_path' => 'church/'.$church->id.'/media/sample.pdf',
        'mimetype' => 'application/pdf',
        'size' => 6,
        'gallery' => true,
        'status' => MediaStatus::PENDING,
    ]);

    $this->actingAs($admin)->putJson('/api/admin/media/'.$media->id.'/status', [
        'status' => MediaStatus::APPROVED->value,
    ])->assertSuccessful();

    expect($media->refresh()->status)->toBe(MediaStatus::APPROVED);

    $this->actingAs($admin)->deleteJson('/api/media/'.$media->id)->assertNoContent();

    expect(Storage::disk((string) config('media.disk'))->exists('church/'.$church->id.'/media/sample.pdf'))->toBeFalse();
    expect(Media::query()->whereKey($media->id)->exists())->toBeFalse();
});

test('registered media source cannot be replaced while record data can be edited', function () {
    $admin = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($admin);

    $originalPath = 'church/'.$church->id.'/media/original.jpg';
    Storage::disk((string) config('media.disk'))->put($originalPath, 'original-media');

    $media = Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $admin->id,
        'title' => 'Original title',
        'description' => 'Original description',
        'file_path' => $originalPath,
        'mimetype' => 'image/jpeg',
        'size' => 14,
        'gallery' => true,
        'status' => MediaStatus::PENDING,
    ]);

    $this->actingAs($admin)
        ->withHeader('Accept', 'application/json')
        ->put('/api/media/'.$media->id, [
            'file_path' => 'https://example.test/replacement.jpg',
            'file' => UploadedFile::fake()->create('replacement.jpg', 10, 'image/jpeg'),
            'mimetype' => 'image/png',
            'size' => 999,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file_path', 'file', 'mimetype', 'size']);

    expect($media->refresh())
        ->file_path->toBe($originalPath)
        ->mimetype->toBe('image/jpeg')
        ->size->toBe(14);

    $this->actingAs($admin)->putJson('/api/media/'.$media->id, [
        'title' => 'Updated title',
        'description' => 'Updated description',
        'gallery' => false,
    ])->assertSuccessful();

    expect($media->refresh())
        ->title->toBe('Updated title')
        ->description->toBe('Updated description')
        ->gallery->toBeFalse()
        ->file_path->toBe($originalPath)
        ->mimetype->toBe('image/jpeg')
        ->size->toBe(14);
    expect(Storage::disk((string) config('media.disk'))->exists($originalPath))->toBeTrue();
});

test('authorized moderator can stream and replace a saved image via crop and rotate endpoint', function () {
    Queue::fake();

    $admin = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($admin);

    $diskName = (string) config('media.disk');
    $originalPath = 'church/'.$church->id.'/media/original.png';
    $optimizedPath = 'church/'.$church->id.'/media/original_preview.webp';
    Storage::disk($diskName)->put($originalPath, 'original-png-bytes');
    Storage::disk($diskName)->put($optimizedPath, 'old-preview-bytes');

    $media = Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $admin->id,
        'title' => 'Banner',
        'file_path' => $originalPath,
        'optimized_path' => $optimizedPath,
        'mimetype' => 'image/png',
        'size' => 18,
        'gallery' => true,
        'status' => MediaStatus::APPROVED,
        'disk' => $diskName,
    ]);

    $this->actingAs($admin)
        ->get('/api/media/'.$media->id.'/source')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    $editedImage = UploadedFile::fake()->image('cropped-banner.png', 400, 400);

    $this->actingAs($admin)
        ->post('/api/media/'.$media->id.'/image', [
            'file' => $editedImage,
        ])
        ->assertOk();

    $media->refresh();

    expect($media->file_path)->not->toBe($originalPath)
        ->and($media->optimized_path)->toBeNull()
        ->and($media->mimetype)->toBe('image/png')
        ->and(Storage::disk($diskName)->exists($originalPath))->toBeFalse()
        ->and(Storage::disk($diskName)->exists($optimizedPath))->toBeFalse()
        ->and(Storage::disk($diskName)->exists($media->file_path))->toBeTrue();

    Queue::assertPushed(OptimizeMediaJob::class, fn (OptimizeMediaJob $job) => $job->mediaId === $media->id);
});

test('non-image media cannot be cropped or rotated through the saved image endpoint', function () {
    $admin = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = Church::create(['name' => 'Nossa Casa', 'slug' => 'nossa-casa', 'status' => 'active']);
    $church->assignMember($admin);

    $media = Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $admin->id,
        'file_path' => 'church/'.$church->id.'/media/document.pdf',
        'mimetype' => 'application/pdf',
        'size' => 12,
        'gallery' => false,
        'status' => MediaStatus::APPROVED,
    ]);

    $this->actingAs($admin)
        ->get('/api/media/'.$media->id.'/source')
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->post('/api/media/'.$media->id.'/image', [
            'file' => UploadedFile::fake()->image('attempt.png', 100, 100),
        ])
        ->assertUnprocessable();
});
