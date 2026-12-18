<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FaceProfile extends Model
{
    use HasFactory, HasUlids;

    public const string SUBJECT_CHILD = 'child';

    public const string SUBJECT_GUARDIAN = 'guardian';

    public const string SUBJECT_USER = 'user';

    protected $fillable = [
        'church_id',
        'subject_type',
        'subject_id',
        'display_name',
        'descriptor',
        'photo_path',
        'consent_given_at',
        'is_active',
    ];

    protected $hidden = [
        'descriptor',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'descriptor' => 'encrypted:array',
            'consent_given_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }
}
