<?php

namespace App\Http\Requests\Media;

use App\Enums\RestreamPlatform;
use App\Enums\UserRole;
use App\Support\ChurchAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiveRestreamTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user?->role === UserRole::SYSTEM) {
            return true;
        }

        return $user !== null && in_array($user->role, [
            UserRole::MEDIA,
            UserRole::CHURCH_LEADER,
        ], true) && $user->church()->exists();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isGlobalAdministrator = $this->user()?->role === UserRole::SYSTEM;
        $scopeChurchIds = app(ChurchAccess::class)->scopeChurchIds($this->user());

        return [
            'name' => ['required', 'string', 'max:120'],
            'platform' => ['required', 'string', Rule::enum(RestreamPlatform::class)],
            'rtmp_url' => ['required', 'string', 'max:2048', 'regex:/\Artmps?:\/\/[^\s]+\z/i'],
            'stream_key' => ['required', 'string', 'max:1024'],
            'is_active' => ['sometimes', 'boolean'],
            'church_id' => [
                Rule::requiredIf($isGlobalAdministrator),
                'nullable',
                'string',
                'exists:churches,id',
                Rule::when(! $isGlobalAdministrator, Rule::in($scopeChurchIds)),
            ],
        ];
    }
}
