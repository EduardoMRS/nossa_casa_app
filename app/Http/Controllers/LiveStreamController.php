<?php

namespace App\Http\Controllers;

use App\Actions\Media\CreateLiveStream;
use App\Actions\Media\RotateLiveStreamToken;
use App\Actions\Media\StopLiveStream;
use App\Actions\Media\SyncLiveStreamRestreamTargets;
use App\Enums\UserRole;
use App\Http\Requests\Media\StoreLiveStreamRequest;
use App\Http\Requests\Media\SyncLiveStreamRestreamsRequest;
use App\Models\LiveStream;
use App\Support\ChurchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LiveStreamController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $liveStreams = LiveStream::query()
            ->when(
                ! ChurchAccess::isSystem($user),
                fn ($query) => $query->whereIn('church_id', $this->churchAccess()->scopeChurchIds($user)),
            )
            ->withCount('recordings')
            ->latest()
            ->paginate();

        return response()->json($liveStreams);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreLiveStreamRequest $request, CreateLiveStream $createLiveStream): JsonResponse
    {
        $liveStream = $createLiveStream->handle($request->user(), [
            'name' => (string) $request->validated('name'),
            'source_url' => (string) $request->validated('source_url'),
            'input_mode' => $request->validated('mode')
                ?? ($request->filled('source_url') ? 'pull' : 'publisher'),
            'source_on_demand' => $request->boolean('source_on_demand'),
            'record' => $request->boolean('record', true),
            'is_public' => $request->boolean('is_public', true),
            'ends_on_disconnect' => $request->boolean('ends_on_disconnect'),
            'church_id' => $request->validated('church_id'),
            'restream_target_ids' => $request->validated('restream_target_ids', []),
        ]);

        return response()->json($liveStream->load('restreamTargets'), 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, LiveStream $liveStream): JsonResponse
    {
        $this->ensureAccess($request, $liveStream);

        return response()->json($liveStream->load('recordings'));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, LiveStream $liveStream, StopLiveStream $stopLiveStream): Response
    {
        abort_unless($this->churchAccess()->canManageChurch($request->user(), $liveStream->church_id, [UserRole::CHURCH_LEADER]), 403);

        $stopLiveStream->handle($liveStream);
        $liveStream->delete();

        return response()->noContent();
    }

    public function stop(Request $request, LiveStream $liveStream, StopLiveStream $stopLiveStream): Response
    {
        $this->ensureAccess($request, $liveStream);
        $stopLiveStream->handle($liveStream);

        return response()->noContent();
    }

    public function rotateToken(Request $request, LiveStream $liveStream, RotateLiveStreamToken $rotateToken): JsonResponse
    {
        $this->ensureAccess($request, $liveStream);
        $token = $rotateToken->handle($liveStream);

        return response()->json([
            'token' => $token,
            'token_rotated_at' => $liveStream->refresh()->token_rotated_at,
        ]);
    }

    public function syncRestreams(
        SyncLiveStreamRestreamsRequest $request,
        LiveStream $liveStream,
        SyncLiveStreamRestreamTargets $syncRestreams,
    ): JsonResponse {
        $targetIds = $syncRestreams->handle(
            $liveStream,
            $request->validated('restream_target_ids', []),
        );

        return response()->json([
            'restream_target_ids' => $targetIds,
        ]);
    }

    private function ensureAccess(Request $request, LiveStream $liveStream): void
    {
        abort_unless($this->churchAccess()->canManageChurch($request->user(), $liveStream->church_id, [UserRole::MEDIA, UserRole::CHURCH_LEADER]), 403);
    }
}
