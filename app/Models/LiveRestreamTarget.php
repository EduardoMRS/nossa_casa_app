<?php

namespace App\Models;

use App\Enums\RestreamPlatform;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LiveRestreamTarget extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'church_id',
        'name',
        'platform',
        'rtmp_url',
        'stream_key',
        'is_active',
    ];

    protected $hidden = [
        'stream_key',
    ];

    protected $appends = [
        'has_stream_key',
    ];

    protected $attributes = [
        'platform' => RestreamPlatform::CUSTOM->value,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'platform' => RestreamPlatform::class,
            'stream_key' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsToMany<LiveStream, $this> */
    public function liveStreams(): BelongsToMany
    {
        return $this->belongsToMany(LiveStream::class, 'live_stream_restream_target')
            ->withTimestamps();
    }

    public function getHasStreamKeyAttribute(): bool
    {
        $raw = $this->attributes['stream_key'] ?? null;

        return is_string($raw) && $raw !== '';
    }

    public function destinationUrl(): string
    {
        return rtrim($this->rtmp_url, '/').'/'.ltrim((string) $this->stream_key, '/');
    }

    /**
     * @return array{id: string, church_id: string, name: string, platform: string, rtmp_url: string, is_active: bool, has_stream_key: bool}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'church_id' => $this->church_id,
            'name' => $this->name,
            'platform' => $this->platform instanceof RestreamPlatform ? $this->platform->value : (string) $this->platform,
            'rtmp_url' => $this->rtmp_url,
            'is_active' => (bool) $this->is_active,
            'has_stream_key' => $this->has_stream_key,
        ];
    }
}
