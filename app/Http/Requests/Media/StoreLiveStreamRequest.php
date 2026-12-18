<?php

namespace App\Http\Requests\Media;

use App\Enums\UserRole;
use App\Models\LiveStream;
use App\Support\ChurchAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLiveStreamRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isGlobalAdministrator = $this->user()?->role === UserRole::SYSTEM;
        $scopeChurchIds = app(ChurchAccess::class)->scopeChurchIds($this->user());

        return [
            'name' => ['required', 'string', 'max:255'],
            'mode' => ['sometimes', Rule::in(['publisher', 'pull'])],
            'source_url' => ['nullable', 'required_if:mode,pull', 'string', 'max:2048', 'regex:/\Artsp(s)?:\/\/[^\s]+\z/i'],
            'source_on_demand' => ['sometimes', 'boolean'],
            'record' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'ends_on_disconnect' => ['sometimes', 'boolean'],
            'church_id' => [
                Rule::requiredIf($isGlobalAdministrator),
                'nullable',
                'string',
                'exists:churches,id',
                Rule::when(! $isGlobalAdministrator, Rule::in($scopeChurchIds)),
            ],
            'restream_target_ids' => ['sometimes', 'array', 'max:'.max(1, (int) config('media.restream.max_targets_per_stream', LiveStream::MAX_RESTREAM_TARGETS))],
            'restream_target_ids.*' => ['string', 'exists:live_restream_targets,id'],
        ];
    }
}
