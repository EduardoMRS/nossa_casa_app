<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Media\StoreLiveRestreamTargetRequest;
use App\Http\Requests\Media\UpdateLiveRestreamTargetRequest;
use App\Models\Church;
use App\Models\LiveRestreamTarget;
use App\Models\LiveStream;
use App\Services\Media\MediaMtxClient;
use App\Support\ChurchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class LiveRestreamTargetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $churchId = $request->string('church_id')->toString();

        if ($churchId !== '') {
            abort_unless(
                $this->churchAccess()->canManageChurch($user, $churchId, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
                403,
            );
        }

        $targets = LiveRestreamTarget::query()
            ->when(
                $churchId !== '',
                fn ($query) => $query->where('church_id', $churchId),
                fn ($query) => ChurchAccess::isSystem($user)
                    ? $query
                    : $query->whereIn('church_id', $this->churchAccess()->scopeChurchIds($user)),
            )
            ->orderBy('name')
            ->get()
            ->map(fn (LiveRestreamTarget $target): array => $target->toPublicArray());

        return response()->json($targets);
    }

    public function store(StoreLiveRestreamTargetRequest $request): JsonResponse
    {
        $user = $request->user();
        $requestedChurchId = $request->validated('church_id');

        $church = is_string($requestedChurchId) && $requestedChurchId !== ''
            && $this->churchAccess()->canManageChurch($user, $requestedChurchId, [UserRole::MEDIA, UserRole::CHURCH_LEADER])
            ? Church::query()->find($requestedChurchId)
            : $user?->church()->first();

        if (! $church instanceof Church) {
            throw ValidationException::withMessages([
                'church_id' => __('church.context_required'),
            ]);
        }

        $target = LiveRestreamTarget::query()->create([
            'church_id' => $church->id,
            'name' => (string) $request->validated('name'),
            'platform' => (string) $request->validated('platform'),
            'rtmp_url' => (string) $request->validated('rtmp_url'),
            'stream_key' => (string) $request->validated('stream_key'),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return response()->json($target->toPublicArray(), 201);
    }

    public function update(
        UpdateLiveRestreamTargetRequest $request,
        LiveRestreamTarget $liveRestreamTarget,
        MediaMtxClient $mediaMtx,
    ): JsonResponse {
        $payload = [];

        foreach (['name', 'platform', 'rtmp_url'] as $field) {
            if ($request->has($field)) {
                $payload[$field] = (string) $request->validated($field);
            }
        }

        if ($request->has('is_active')) {
            $payload['is_active'] = $request->boolean('is_active');
        }

        $streamKey = $request->validated('stream_key');
        if (is_string($streamKey) && $streamKey !== '') {
            $payload['stream_key'] = $streamKey;
        }

        $liveRestreamTarget->update($payload);

        $this->syncAttachedActiveStreams($liveRestreamTarget, $mediaMtx);

        return response()->json($liveRestreamTarget->refresh()->toPublicArray());
    }

    public function destroy(
        Request $request,
        LiveRestreamTarget $liveRestreamTarget,
        MediaMtxClient $mediaMtx,
    ): Response {
        abort_unless(
            $this->churchAccess()->canManageChurch($request->user(), $liveRestreamTarget->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]),
            403,
        );

        $activeStreams = $liveRestreamTarget->liveStreams()
            ->whereNotNull('active_slot')
            ->get();

        $liveRestreamTarget->delete();

        $activeStreams->each(function (LiveStream $stream) use ($mediaMtx): void {
            $mediaMtx->patchPath($stream);
        });

        return response()->noContent();
    }

    private function syncAttachedActiveStreams(LiveRestreamTarget $target, MediaMtxClient $mediaMtx): void
    {
        $target->liveStreams()
            ->whereNotNull('active_slot')
            ->get()
            ->each(function (LiveStream $stream) use ($mediaMtx): void {
                $mediaMtx->patchPath($stream);
            });
    }
}
