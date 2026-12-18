<?php

namespace App\Actions\Media;

use App\Enums\LiveStreamStatus;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\LiveStream;
use App\Models\User;
use App\Services\Media\MediaMtxClient;
use App\Support\ChurchAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateLiveStream
{
    public function __construct(
        private MediaMtxClient $mediaMtx,
        private SyncLiveStreamRestreamTargets $syncRestreams,
    ) {}

    /**
     * @param  array{name: string, source_url: string, input_mode?: string, source_on_demand?: bool, record?: bool, is_public?: bool, ends_on_disconnect?: bool, church_id?: string|null, restream_target_ids?: list<string>}  $data
     */
    public function handle(User $user, array $data): LiveStream
    {
        // An explicit church is only honored inside the user's scope (SYSTEM: any).
        $church = isset($data['church_id'])
            && app(ChurchAccess::class)->canManageChurch($user, $data['church_id'], [UserRole::MEDIA, UserRole::CHURCH_LEADER])
            ? Church::query()->find($data['church_id'])
            : $user->church()->first();

        if (! $church) {
            throw ValidationException::withMessages([
                'church' => __('church.membership_live_stream_create_required'),
            ]);
        }

        try {
            $inputMode = $data['input_mode'] ?? 'pull';
            $liveStream = DB::transaction(function () use ($church, $data, $inputMode, $user): LiveStream {
                Church::query()->whereKey($church->getKey())->lockForUpdate()->firstOrFail();
                $reservedSlots = LiveStream::query()
                    ->where('church_id', $church->getKey())
                    ->whereNotNull('active_slot')
                    ->lockForUpdate()
                    ->pluck('active_slot');
                $activeSlot = collect([1, 2])->first(fn (int $slot): bool => ! $reservedSlots->contains($slot));

                if ($activeSlot === null) {
                    throw ValidationException::withMessages([
                        'church' => __('livestream.active_limit_reached'),
                    ]);
                }

                $liveStream = LiveStream::query()->create([
                    'name' => $data['name'],
                    'source_url' => $inputMode === 'publisher' ? 'publisher' : $data['source_url'],
                    'input_mode' => $inputMode,
                    'publish_token' => $inputMode === 'publisher' ? Str::random(64) : null,
                    'token_rotated_at' => $inputMode === 'publisher' ? now() : null,
                    'source_on_demand' => $data['source_on_demand'] ?? false,
                    'record' => $data['record'] ?? true,
                    'is_public' => $data['is_public'] ?? true,
                    'ends_on_disconnect' => $data['ends_on_disconnect'] ?? false,
                    'church_id' => $church->getKey(),
                    'created_by_id' => $user->id,
                    'path' => 'stream-'.Str::lower((string) Str::ulid()),
                    'status' => LiveStreamStatus::READY,
                    'active_slot' => $activeSlot,
                    'worker_id' => config('media.worker_id'),
                ]);

                if (! empty($data['restream_target_ids'])) {
                    $this->syncRestreams->handle($liveStream, $data['restream_target_ids'], syncMediaMtx: false);
                }

                return $liveStream;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'church' => __('livestream.active_limit_reached'),
            ]);
        }

        try {
            $this->mediaMtx->addPath($liveStream);
        } catch (Throwable $exception) {
            $liveStream->update([
                'status' => LiveStreamStatus::FAILED,
                'last_error' => $exception->getMessage(),
                'active_slot' => null,
            ]);

            throw $exception;
        }

        return $liveStream;
    }
}
