<?php

namespace App\Actions\Media;

use App\Models\LiveRestreamTarget;
use App\Models\LiveStream;
use App\Services\Media\MediaMtxClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SyncLiveStreamRestreamTargets
{
    public function __construct(private MediaMtxClient $mediaMtx) {}

    /**
     * @param  list<string>  $targetIds
     * @return list<string>
     */
    public function handle(LiveStream $liveStream, array $targetIds, bool $syncMediaMtx = true): array
    {
        $uniqueIds = array_values(array_unique(array_filter($targetIds, fn (mixed $id): bool => is_string($id) && $id !== '')));
        $maxTargets = max(1, (int) config('media.restream.max_targets_per_stream', LiveStream::MAX_RESTREAM_TARGETS));

        if (count($uniqueIds) > $maxTargets) {
            throw ValidationException::withMessages([
                'restream_target_ids' => __('livestream.restream_limit_reached', ['max' => $maxTargets]),
            ]);
        }

        if ($uniqueIds !== []) {
            $validCount = LiveRestreamTarget::query()
                ->where('church_id', $liveStream->church_id)
                ->where('is_active', true)
                ->whereIn('id', $uniqueIds)
                ->count();

            if ($validCount !== count($uniqueIds)) {
                throw ValidationException::withMessages([
                    'restream_target_ids' => __('livestream.restream_invalid_target'),
                ]);
            }
        }

        DB::transaction(function () use ($liveStream, $uniqueIds): void {
            $liveStream->restreamTargets()->sync($uniqueIds);
        });

        if ($syncMediaMtx && $liveStream->active_slot !== null) {
            $this->mediaMtx->patchPath($liveStream);
        }

        return $uniqueIds;
    }
}
