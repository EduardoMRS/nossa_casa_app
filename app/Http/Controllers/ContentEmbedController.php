<?php

namespace App\Http\Controllers;

use App\Enums\MediaStatus;
use App\Jobs\OptimizeMediaJob;
use App\Models\Church;
use App\Models\Event;
use App\Models\Form;
use App\Models\Library;
use App\Models\Media;
use App\Models\Post;
use App\Support\ChurchDomainContext;
use App\Support\ChurchStorageManager;
use App\Traits\UploadsMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ContentEmbedController extends Controller
{
    use UploadsMedia;

    public function __invoke(Request $request): JsonResponse
    {
        $churchId = app(ChurchDomainContext::class)->churchId() ?: $request->user()?->church?->id;
        abort_unless($churchId, 403);

        $forms = Form::query()->where('church_id', $churchId)->orderBy('title')->get(['id', 'title', 'description']);
        $media = Media::query()->with('categories:id,name')->where('church_id', $churchId)->where('status', MediaStatus::APPROVED)->latest()->get()->map(fn (Media $media): array => [
            'id' => $media->id,
            'title' => $media->title ?: $media->original_filename ?: basename($media->file_path),
            'description' => $media->description,
            'url' => $media->url,
            'mimetype' => $media->mimetype,
            'categories' => $media->categories->map->only(['id', 'name'])->values(),
        ]);
        $posts = Post::query()->where('church_id', $churchId)->where('visibility', 'public')->latest()->get(['id', 'title', 'slug', 'content']);
        $events = Event::query()->where('church_id', $churchId)->latest('start_time')->get(['id', 'title', 'slug', 'description', 'start_time']);
        $library = Library::query()->with('categories:id,name')->where('church_id', $churchId)->latest()->get()->map(fn (Library $item): array => [
            'id' => $item->id,
            'title' => $item->title,
            'description' => $item->description,
            'type' => $item->type,
            'url' => $item->file_url,
            'categories' => $item->categories->map->only(['id', 'name'])->values(),
        ]);

        return response()->json([
            'form' => $forms,
            'forms' => $forms,
            'media' => $media,
            'post' => $posts,
            'posts' => $posts,
            'event' => $events,
            'events' => $events,
            'library' => $library,
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $churchId = app(ChurchDomainContext::class)->churchId() ?: $request->user()?->church?->id;
        abort_unless($churchId, 403);

        $request->validate([
            'file' => [
                'required',
                'file',
                'mimetypes:image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime,video/ogg',
                'max:51200',
            ],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $church = Church::query()->findOrFail($churchId);
        $storageManager = app(ChurchStorageManager::class);
        $incomingSize = (int) ($file->getSize() ?: 0);
        $storageManager->ensureWithinPublicQuota($church, $incomingSize);

        $diskName = $storageManager->diskNameFor($church);
        $mediaPath = $this->handleMediaUpload($file, "church/{$church->id}/editor", null, $diskName);
        $fileData = getFileMetadata($file);

        $media = Media::query()->create([
            'title' => filled($request->input('title')) ? (string) $request->input('title') : null,
            'original_filename' => $file->getClientOriginalName(),
            'file_path' => $mediaPath,
            'mimetype' => $file->getMimeType() ?: ($fileData['mime_type'] ?? null),
            'size' => $incomingSize ?: ($fileData['size'] ?? null),
            'gallery' => false,
            'editor_upload' => true,
            'uploader_id' => $request->user()->id,
            'church_id' => $church->id,
            'status' => MediaStatus::APPROVED,
            'disk' => $diskName,
        ]);

        OptimizeMediaJob::dispatch($media->id);

        return response()->json([
            'id' => $media->id,
            'url' => $media->url,
            'mimetype' => $media->mimetype,
            'title' => $media->title ?: $media->original_filename,
            'embed_token' => "[[media:{$media->id}]]",
        ], 201);
    }
}
