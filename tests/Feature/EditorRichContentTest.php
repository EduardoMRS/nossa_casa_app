<?php

use App\Enums\MediaStatus;
use App\Enums\UserRole;
use App\Jobs\OptimizeMediaJob;
use App\Models\Church;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Support\ContentEmbedRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('media');
    Storage::fake((string) config('media.disk'));
});

test('rich content renderer preserves safe html and video embeds while stripping xss vectors', function () {
    $church = Church::create(['name' => 'Igreja Graça', 'slug' => 'igreja-graca', 'status' => 'active']);
    $renderer = app(ContentEmbedRenderer::class);

    $markdown = <<<'MD'
<div style="color: #4f46e5; text-align: center" onclick="alert(1)"><strong>Aviso</strong></div>
<script>alert('xss')</script>
<a href="javascript:alert(1)">Bad link</a>
<iframe src="https://evil.example/embed"></iframe>

[[video:https://www.youtube.com/watch?v=dQw4w9WgXcQ]]
[[video:https://cdn.example.test/sermon.mp4]]
MD;

    $html = $renderer->render($markdown, $church->id);

    expect($html)->toContain('<strong>Aviso</strong>')
        ->and($html)->toContain('color: #4f46e5; text-align: center')
        ->and($html)->toContain('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and($html)->toContain('<video controls preload="metadata" src="https://cdn.example.test/sermon.mp4">')
        ->and($html)->not->toContain('<script')
        ->and($html)->not->toContain('onclick')
        ->and($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('evil.example');
});

test('editor media upload marks record as editor_upload and cleans it up only when unreferenced on save', function () {
    Queue::fake();

    $leader = User::factory()->create(['role' => UserRole::CHURCH_LEADER]);
    $church = Church::create(['name' => 'Igreja Graça', 'slug' => 'igreja-graca', 'status' => 'active']);
    $church->assignMember($leader);

    $uploadResponse = $this->actingAs($leader)
        ->post('/api/editor/media', [
            'file' => UploadedFile::fake()->image('inline-photo.png', 300, 300),
        ])
        ->assertCreated();

    $editorMediaId = $uploadResponse->json('id');
    $editorMedia = Media::query()->findOrFail($editorMediaId);
    $diskName = $editorMedia->disk ?: (string) config('media.disk');

    expect($editorMedia->editor_upload)->toBeTrue()
        ->and($editorMedia->gallery)->toBeFalse()
        ->and($editorMedia->status)->toBe(MediaStatus::APPROVED)
        ->and(Storage::disk($diskName)->exists($editorMedia->file_path))->toBeTrue();

    Queue::assertPushed(OptimizeMediaJob::class, fn (OptimizeMediaJob $job) => $job->mediaId === $editorMedia->id);

    // Gallery media must NEVER be deleted when unlinked from a post
    $galleryPath = 'church/'.$church->id.'/media/gallery-keep.png';
    Storage::disk($diskName)->put($galleryPath, 'keep-me');
    $galleryMedia = Media::query()->create([
        'church_id' => $church->id,
        'uploader_id' => $leader->id,
        'file_path' => $galleryPath,
        'mimetype' => 'image/png',
        'size' => 7,
        'gallery' => true,
        'editor_upload' => false,
        'status' => MediaStatus::APPROVED,
        'disk' => $diskName,
    ]);

    $postA = Post::query()->create([
        'church_id' => $church->id,
        'author_id' => $leader->id,
        'title' => 'Post A',
        'slug' => 'post-a',
        'visibility' => 'public',
        'content' => "Intro\n[[media:{$editorMedia->id}]]\n[[media:{$galleryMedia->id}]]",
        'published_at' => now(),
    ]);

    $postB = Post::query()->create([
        'church_id' => $church->id,
        'author_id' => $leader->id,
        'title' => 'Post B',
        'slug' => 'post-b',
        'visibility' => 'public',
        'content' => "Shared\n[[media:{$editorMedia->id}]]",
        'published_at' => now(),
    ]);

    // Removing from Post A while Post B still references it must keep the editor media alive
    $this->actingAs($leader)
        ->putJson('/api/posts/'.$postA->id, [
            'content' => 'Updated Post A without media',
        ])
        ->assertOk();

    expect(Media::query()->whereKey($editorMedia->id)->exists())->toBeTrue()
        ->and(Media::query()->whereKey($galleryMedia->id)->exists())->toBeTrue()
        ->and(Storage::disk($diskName)->exists($galleryPath))->toBeTrue();

    // Removing the last reference in Post B must delete the editor-uploaded media and its file
    $this->actingAs($leader)
        ->putJson('/api/posts/'.$postB->id, [
            'content' => 'Updated Post B without media',
        ])
        ->assertOk();

    expect(Media::query()->whereKey($editorMedia->id)->exists())->toBeFalse()
        ->and(Storage::disk($diskName)->exists($editorMedia->file_path))->toBeFalse()
        ->and(Media::query()->whereKey($galleryMedia->id)->exists())->toBeTrue();
});
