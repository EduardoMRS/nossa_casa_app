<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Media;
use App\Models\Post;
use Illuminate\Support\Facades\Storage;

class EditorMediaCleaner
{
    /**
     * Extract all Media ULIDs referenced via [[media:ULID]] or #media=ULID.
     *
     * @return array<int, string>
     */
    public function extractMediaIds(?string $content): array
    {
        if (! is_string($content) || trim($content) === '') {
            return [];
        }

        $ids = [];

        if (preg_match_all('/\[\[media:([0-9A-HJKMNP-TV-Z]{26})\]\]/i', $content, $embedMatches)) {
            foreach ($embedMatches[1] as $id) {
                $ids[] = strtoupper($id);
            }
        }

        if (preg_match_all('/#media=([0-9A-HJKMNP-TV-Z]{26})/i', $content, $hashMatches)) {
            foreach ($hashMatches[1] as $id) {
                $ids[] = strtoupper($id);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Delete editor-uploaded media that were removed from content and are no longer referenced anywhere.
     */
    public function cleanupRemoved(string $churchId, ?string $previousContent, ?string $newContent): int
    {
        $previousIds = $this->extractMediaIds($previousContent);
        if ($previousIds === []) {
            return 0;
        }

        $currentIds = $this->extractMediaIds($newContent);
        $removedIds = array_values(array_diff($previousIds, $currentIds));

        if ($removedIds === []) {
            return 0;
        }

        $deleted = 0;

        $candidates = Media::query()
            ->where('church_id', $churchId)
            ->where('editor_upload', true)
            ->where('gallery', false)
            ->whereIn('id', $removedIds)
            ->get();

        foreach ($candidates as $media) {
            if ($this->isStillReferenced($churchId, $media->id)) {
                continue;
            }

            $diskName = $media->disk ?: (string) config('media.disk', 'public');
            $disk = Storage::disk($diskName);

            if ($media->file_path && ! str_starts_with($media->file_path, 'http://') && ! str_starts_with($media->file_path, 'https://')) {
                $disk->delete($media->file_path);
            }

            if ($media->optimized_path) {
                $disk->delete($media->optimized_path);
            }

            $media->delete();
            $deleted++;
        }

        return $deleted;
    }

    private function isStillReferenced(string $churchId, string $mediaId): bool
    {
        $pattern = '%'.$mediaId.'%';

        $inPosts = Post::query()
            ->where('church_id', $churchId)
            ->where('content', 'like', $pattern)
            ->exists();

        if ($inPosts) {
            return true;
        }

        return Event::query()
            ->where('church_id', $churchId)
            ->where('description', 'like', $pattern)
            ->exists();
    }
}
