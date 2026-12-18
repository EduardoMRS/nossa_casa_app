<?php

namespace App\Jobs;

use App\Models\Media;
use App\Services\MediaOptimizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class OptimizeMediaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $mediaId) {}

    public function handle(): void
    {
        $media = Media::query()->find($this->mediaId);

        if (! $media || ! $media->file_path) {
            return;
        }

        $diskName = $media->disk ?: (string) config('media.disk', 'media');
        $mime = strtolower((string) $media->mimetype);
        $optimizedPath = null;

        if (str_starts_with($mime, 'image/')) {
            $optimizedPath = MediaOptimizer::createPreview($diskName, $media->file_path);
        } elseif (str_starts_with($mime, 'video/')) {
            $optimizedPath = MediaOptimizer::compressVideo($diskName, $media->file_path);
        }

        if ($optimizedPath !== null) {
            $media->update(['optimized_path' => $optimizedPath]);
        }
    }
}
