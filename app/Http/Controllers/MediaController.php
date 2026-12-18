<?php

namespace App\Http\Controllers;

use App\Enums\CategoryType;
use App\Enums\MediaStatus;
use App\Http\Requests\Media\StoreMediaRequest;
use App\Http\Requests\Media\UpdateMediaRequest;
use App\Http\Requests\Media\UpdateMediaStatusRequest;
use App\Jobs\OptimizeMediaJob;
use App\Models\Church;
use App\Models\Media;
use App\Support\ChurchDomainContext;
use App\Support\ChurchStorageManager;
use App\Traits\ManagesChurchCategories;
use App\Traits\UploadsMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class MediaController extends Controller
{
    use ManagesChurchCategories;
    use UploadsMedia;

    public function index()
    {
        $churchId = app(ChurchDomainContext::class)->churchId();

        return response()->json(Media::query()
            ->visible()
            ->where('gallery', true)
            ->when($churchId, fn (Builder $query): Builder => $query->where('church_id', $churchId))
            ->with(['church:id,domain', 'uploader:id,first_name,last_name'])
            ->paginate(15));
    }

    public function show(Media $media)
    {
        $churchId = app(ChurchDomainContext::class)->churchId();

        abort_unless($media->status === MediaStatus::APPROVED && $media->gallery, 404);
        abort_if($churchId && $media->church_id !== $churchId, 404);
        $media->load(['categories', 'comments.user']);
        $media->categories->each->localize();

        return response()->json($media);
    }

    public function store(StoreMediaRequest $request)
    {
        $validated = $request->validated();

        $church = Church::query()->findOrFail($this->managedChurchId($request, missingMessage: __('church.membership_upload_media_required')));

        $fileInput = $request->file('file') ?? $request->file('file_path') ?? $request->input('file_path');

        if (! $fileInput) {
            return response()->json(['error' => __('media.no_file_provided')], 422);
        }

        $storageManager = app(ChurchStorageManager::class);
        $fileData = getFileMetadata($fileInput);
        $incomingSize = (int) ($validated['size'] ?? ($fileInput instanceof UploadedFile ? $fileInput->getSize() : ($fileData['size'] ?? 0)));
        $storageManager->ensureWithinPublicQuota($church, $incomingSize);
        $diskName = $storageManager->diskNameFor($church);
        $mediaPath = $this->handleMediaUpload($fileInput, "church/{$church->id}/media", null, $diskName);
        $fileName = $fileInput instanceof UploadedFile ? $fileInput->getClientOriginalName() : $fileData['name'];
        $title = filled($validated['title'] ?? null) ? $validated['title'] : null;

        $media = Media::create([
            'title' => $title,
            'original_filename' => $fileName,
            'description' => $validated['description'] ?? null,
            'file_path' => $mediaPath,
            'mimetype' => $validated['mimetype'] ?? ($fileData['mime_type'] ?? null),
            'size' => $validated['size'] ?? ($fileData['size'] ?? null),
            'gallery' => $validated['gallery'] ?? false,
            'uploader_id' => $request->user()->id,
            'church_id' => $church->id,
            'status' => MediaStatus::PENDING,
            'disk' => $diskName,
        ]);
        $media->categories()->sync($this->syncChurchCategories($request, CategoryType::MEDIA->value, $church->id));
        OptimizeMediaJob::dispatch($media->id);

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.media_submitted')]);

            return back();
        }

        return response()->json($media, 201);
    }

    public function update(UpdateMediaRequest $request, Media $media)
    {
        $this->ensureChurchAccess($request, $media->church_id);
        $this->ensureOwnerOrModerator($request, $media->uploader_id);
        $validated = $request->validated();

        $media->update(Arr::only($validated, [
            'title',
            'description',
            'gallery',
            'status',
        ]));

        if ($request->has('category_ids')) {
            $media->categories()->sync($this->syncChurchCategories($request, CategoryType::MEDIA->value, $media->church_id));
        }

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.media_updated')]);

            return back();
        }

        return response()->json($media);
    }

    public function destroy(Request $request, Media $media)
    {
        $this->ensureChurchAccess($request, $media->church_id);
        $this->ensureOwnerOrModerator($request, $media->uploader_id);

        if ($media->file_path) {
            Storage::disk($media->disk ?: (string) config('media.disk'))->delete($media->file_path);
        }

        $media->delete();

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.media_deleted')]);

            return back();
        }

        return response()->noContent();
    }

    public function pending(Request $request)
    {
        $churchId = app(ChurchDomainContext::class)->churchId() ?? $request->user()->church?->id;

        abort_unless($churchId, 422, __('church.membership_media_moderate_required'));

        return response()->json(Media::pending()
            ->where('church_id', $churchId)
            ->with(['church:id,domain', 'uploader:id,first_name,last_name'])
            ->paginate(15));
    }

    public function updateStatus(UpdateMediaStatusRequest $request, Media $media)
    {
        $this->ensureChurchAccess($request, $media->church_id);
        $validated = $request->validated();

        $media->update(['status' => $validated['status']]);

        if ($request->header('X-Inertia')) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('common.notifications.media_moderated')]);

            return back();
        }

        return response()->json($media);
    }
}
