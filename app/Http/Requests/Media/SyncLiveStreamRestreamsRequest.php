<?php

namespace App\Http\Requests\Media;

use App\Enums\UserRole;
use App\Models\LiveStream;
use App\Support\ChurchAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SyncLiveStreamRestreamsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var LiveStream|null $liveStream */
        $liveStream = $this->route('liveStream');

        if (! $liveStream instanceof LiveStream) {
            return false;
        }

        return app(ChurchAccess::class)->canManageChurch(
            $this->user(),
            $liveStream->church_id,
            [UserRole::MEDIA, UserRole::CHURCH_LEADER],
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxTargets = max(1, (int) config('media.restream.max_targets_per_stream', LiveStream::MAX_RESTREAM_TARGETS));

        return [
            'restream_target_ids' => ['present', 'array', 'max:'.$maxTargets],
            'restream_target_ids.*' => ['string', 'exists:live_restream_targets,id'],
        ];
    }
}
