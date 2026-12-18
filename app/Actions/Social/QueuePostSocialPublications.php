<?php

namespace App\Actions\Social;

use App\Enums\CategoryType;
use App\Enums\MediaStatus;
use App\Enums\SocialPlatform;
use App\Enums\SocialPostStatus;
use App\Enums\UserRole;
use App\Jobs\OptimizeMediaJob;
use App\Jobs\PublishPostToMetaJob;
use App\Models\Category;
use App\Models\Church;
use App\Models\Media;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\SocialPostPublication;
use App\Models\User;
use App\Services\ChurchStorageManager;
use App\Support\ChurchAccess;
use App\Traits\UploadsMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class QueuePostSocialPublications
{
    use UploadsMedia;

    /**
     * @param  list<UploadedFile>  $images
     * @param  list<string>  $platforms
     */
    public function handle(
        User $user,
        Post $post,
        array $images = [],
        bool $addToGallery = true,
        array $platforms = [],
        bool $tagSocialCategory = true,
        ?Carbon $scheduledAt = null,
    ): void {
        $church = Church::query()->findOrFail($post->church_id);
        $attachedMediaIds = [];

        if ($images !== []) {
            $storageManager = app(ChurchStorageManager::class);
            $totalIncomingBytes = (int) collect($images)->sum(fn (UploadedFile $file): int => (int) ($file->getSize() ?: 0));
            $storageManager->ensureWithinPublicQuota($church, $totalIncomingBytes);
            $diskName = $storageManager->diskNameFor($church);

            foreach ($images as $file) {
                $path = $this->handleMediaUpload($file, "church/{$church->id}/media", null, $diskName);

                if ($path === null) {
                    continue;
                }

                $media = Media::query()->create([
                    'title' => $post->title,
                    'original_filename' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'mimetype' => $file->getMimeType() ?: 'image/jpeg',
                    'size' => $file->getSize() ?: 0,
                    'gallery' => $addToGallery,
                    'uploader_id' => $user->id,
                    'church_id' => $church->id,
                    'status' => MediaStatus::APPROVED,
                    'disk' => $diskName,
                ]);

                $attachedMediaIds[] = $media->id;
                OptimizeMediaJob::dispatch($media->id);
            }

            if ($attachedMediaIds !== []) {
                $post->medias()->syncWithoutDetaching($attachedMediaIds);
            }
        }

        $requestedPlatforms = array_values(array_unique(array_filter(
            $platforms,
            fn (mixed $platform): bool => is_string($platform) && SocialPlatform::tryFrom($platform) !== null,
        )));

        if ($requestedPlatforms === []) {
            return;
        }

        if (! app(ChurchAccess::class)->canManageChurch($user, $church->id, [UserRole::MEDIA, UserRole::CHURCH_LEADER])) {
            abort(403, __('social.unauthorized_role'));
        }

        if (in_array(SocialPlatform::INSTAGRAM->value, $requestedPlatforms, true)) {
            $hasImages = $attachedMediaIds !== []
                || $post->medias()->where('mimetype', 'like', 'image/%')->exists();

            if (! $hasImages) {
                throw ValidationException::withMessages([
                    'social_platforms' => __('social.instagram_requires_media'),
                ]);
            }
        }

        if ($tagSocialCategory) {
            $socialCategory = Category::query()->firstOrCreate(
                [
                    'church_id' => $church->id,
                    'slug' => 'social-media',
                    'type' => CategoryType::POST->value,
                ],
                [
                    'name' => __('social.default_category_name'),
                ],
            );

            $post->categories()->syncWithoutDetaching([$socialCategory->id]);
        }

        $accounts = SocialAccount::query()
            ->where('church_id', $church->id)
            ->where('is_active', true)
            ->whereIn('platform', $requestedPlatforms)
            ->get()
            ->keyBy(fn (SocialAccount $account): string => $account->platform instanceof SocialPlatform
                ? $account->platform->value
                : (string) $account->platform);

        foreach ($requestedPlatforms as $platformValue) {
            $account = $accounts->get($platformValue);

            if (! $account instanceof SocialAccount) {
                throw ValidationException::withMessages([
                    'social_platforms' => __('social.platform_not_connected', ['platform' => ucfirst($platformValue)]),
                ]);
            }

            $publication = SocialPostPublication::query()->create([
                'church_id' => $church->id,
                'post_id' => $post->id,
                'social_account_id' => $account->id,
                'platform' => $platformValue,
                'status' => SocialPostStatus::PENDING,
                'scheduled_at' => $scheduledAt,
            ]);

            PublishPostToMetaJob::dispatch($publication->id);
        }
    }
}
