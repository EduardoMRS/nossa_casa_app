<?php

namespace App\Http\Requests\Media;

use App\Enums\RestreamPlatform;
use App\Enums\UserRole;
use App\Models\LiveRestreamTarget;
use App\Support\ChurchAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLiveRestreamTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var LiveRestreamTarget|null $target */
        $target = $this->route('liveRestreamTarget');

        if (! $target instanceof LiveRestreamTarget) {
            return false;
        }

        return app(ChurchAccess::class)->canManageChurch(
            $this->user(),
            $target->church_id,
            [UserRole::MEDIA, UserRole::CHURCH_LEADER],
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'platform' => ['sometimes', 'required', 'string', Rule::enum(RestreamPlatform::class)],
            'rtmp_url' => ['sometimes', 'required', 'string', 'max:2048', 'regex:/\Artmps?:\/\/[^\s]+\z/i'],
            'stream_key' => ['nullable', 'string', 'max:1024'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
