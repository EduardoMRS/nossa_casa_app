<?php

namespace App\Jobs;

use App\Enums\SocialPlatform;
use App\Enums\SocialPostStatus;
use App\Models\SocialPostPublication;
use App\Services\Social\MetaGraphClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class PublishPostToMetaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $publicationId) {}

    public function handle(MetaGraphClient $meta): void
    {
        $publication = SocialPostPublication::query()
            ->with(['post.medias', 'socialAccount'])
            ->find($this->publicationId);

        if (! $publication || ! $publication->post || ! $publication->socialAccount) {
            return;
        }

        if (! $publication->socialAccount->is_active) {
            $publication->update([
                'status' => SocialPostStatus::FAILED,
                'error_message' => __('social.account_inactive'),
            ]);

            return;
        }

        $post = $publication->post;
        $account = $publication->socialAccount;

        $plainBody = trim(strip_tags((string) $post->content));
        $message = trim($post->title.($plainBody !== '' ? "\n\n".$plainBody : ''));

        $imageUrls = $post->medias
            ->filter(fn ($media): bool => str_starts_with((string) $media->mimetype, 'image/'))
            ->map(function ($media): string {
                $url = (string) $media->url;

                return str_starts_with($url, 'http://') || str_starts_with($url, 'https://')
                    ? $url
                    : url($url);
            })
            ->values()
            ->all();

        try {
            if ($publication->platform === SocialPlatform::INSTAGRAM) {
                $result = $meta->publishInstagramPost($account, $message, $imageUrls);
                $status = SocialPostStatus::PUBLISHED;
                $publishedAt = now();
            } else {
                $isScheduled = $publication->scheduled_at !== null && $publication->scheduled_at->isFuture();
                $result = $meta->publishFacebookPost($account, $message, $imageUrls, $publication->scheduled_at);
                $status = $isScheduled ? SocialPostStatus::SCHEDULED : SocialPostStatus::PUBLISHED;
                $publishedAt = $isScheduled ? null : now();
            }

            $publication->update([
                'external_post_id' => $result['id'],
                'permalink' => $result['permalink'],
                'status' => $status,
                'published_at' => $publishedAt,
                'error_message' => null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $publication->update([
                'status' => SocialPostStatus::FAILED,
                'error_message' => Str::limit($exception->getMessage(), 500),
            ]);
        }
    }
}
