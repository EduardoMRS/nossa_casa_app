<?php

namespace App\Services\Social;

use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MetaGraphClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.meta.app_id')) && filled(config('services.meta.app_secret'));
    }

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        $version = $this->graphVersion();
        $query = http_build_query([
            'client_id' => (string) config('services.meta.app_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'response_type' => 'code',
            'scope' => implode(',', [
                'pages_show_list',
                'pages_read_engagement',
                'pages_manage_posts',
                'instagram_basic',
                'instagram_content_publish',
            ]),
        ]);

        return "https://www.facebook.com/{$version}/dialog/oauth?{$query}";
    }

    /**
     * @return array{access_token: string, expires_at: Carbon|null}
     */
    public function exchangeCodeForLongLivedToken(string $code, string $redirectUri): array
    {
        $shortResponse = $this->graphRequest()
            ->get('/oauth/access_token', [
                'client_id' => (string) config('services.meta.app_id'),
                'client_secret' => (string) config('services.meta.app_secret'),
                'redirect_uri' => $redirectUri,
                'code' => $code,
            ])
            ->throw();

        $shortToken = (string) $shortResponse->json('access_token');

        if ($shortToken === '') {
            throw new RuntimeException('Meta OAuth did not return an access token.');
        }

        $longResponse = $this->graphRequest()
            ->get('/oauth/access_token', [
                'grant_type' => 'fb_exchange_token',
                'client_id' => (string) config('services.meta.app_id'),
                'client_secret' => (string) config('services.meta.app_secret'),
                'fb_exchange_token' => $shortToken,
            ])
            ->throw();

        $longToken = (string) ($longResponse->json('access_token') ?: $shortToken);
        $expiresIn = $longResponse->json('expires_in');

        return [
            'access_token' => $longToken,
            'expires_at' => is_numeric($expiresIn) ? now()->addSeconds((int) $expiresIn) : null,
        ];
    }

    /**
     * @return list<array{id: string, name: string, access_token: string, instagram_business_account: array{id: string, username: string|null, name: string|null}|null}>
     */
    public function fetchManagedPages(string $userAccessToken): array
    {
        $response = $this->graphRequest($userAccessToken)
            ->get('/me/accounts', [
                'fields' => 'id,name,access_token,instagram_business_account{id,username,name}',
            ])
            ->throw();

        return collect($response->json('data', []))
            ->filter(fn (mixed $page): bool => is_array($page) && ! empty($page['id']) && ! empty($page['access_token']))
            ->map(function (array $page): array {
                $ig = is_array($page['instagram_business_account'] ?? null)
                    ? [
                        'id' => (string) $page['instagram_business_account']['id'],
                        'username' => isset($page['instagram_business_account']['username'])
                            ? (string) $page['instagram_business_account']['username']
                            : null,
                        'name' => isset($page['instagram_business_account']['name'])
                            ? (string) $page['instagram_business_account']['name']
                            : null,
                    ]
                    : null;

                return [
                    'id' => (string) $page['id'],
                    'name' => (string) ($page['name'] ?? $page['id']),
                    'access_token' => (string) $page['access_token'],
                    'instagram_business_account' => $ig,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{id: string, permalink: string|null}
     */
    public function publishFacebookPost(
        SocialAccount $account,
        string $message,
        array $imageUrls = [],
        ?Carbon $scheduledAt = null,
    ): array {
        $token = (string) $account->access_token;
        $pageId = $account->external_id;
        $isScheduled = $scheduledAt !== null && $scheduledAt->isFuture();

        if (count($imageUrls) === 1 && ! $isScheduled) {
            $response = $this->graphRequest($token)
                ->post("/{$pageId}/photos", [
                    'url' => $imageUrls[0],
                    'caption' => $message,
                    'published' => true,
                ])
                ->throw();

            $postId = (string) ($response->json('post_id') ?: $response->json('id'));

            return [
                'id' => $postId,
                'permalink' => $this->fetchFacebookPermalink($token, $postId),
            ];
        }

        $attachedMedia = [];

        foreach ($imageUrls as $imageUrl) {
            $photoResponse = $this->graphRequest($token)
                ->post("/{$pageId}/photos", [
                    'url' => $imageUrl,
                    'published' => false,
                ])
                ->throw();

            $photoId = (string) $photoResponse->json('id');
            if ($photoId !== '') {
                $attachedMedia[] = ['media_fbid' => $photoId];
            }
        }

        $payload = ['message' => $message];

        if ($attachedMedia !== []) {
            $payload['attached_media'] = $attachedMedia;
        }

        if ($isScheduled) {
            $payload['published'] = false;
            $payload['scheduled_publish_time'] = $scheduledAt->timestamp;
        }

        $feedResponse = $this->graphRequest($token)
            ->post("/{$pageId}/feed", $payload)
            ->throw();

        $postId = (string) $feedResponse->json('id');

        return [
            'id' => $postId,
            'permalink' => $this->fetchFacebookPermalink($token, $postId),
        ];
    }

    /**
     * @param  list<string>  $imageUrls
     * @return array{id: string, permalink: string|null}
     */
    public function publishInstagramPost(
        SocialAccount $account,
        string $caption,
        array $imageUrls,
    ): array {
        if ($imageUrls === []) {
            throw new RuntimeException(__('social.instagram_requires_media'));
        }

        $token = (string) $account->access_token;
        $igId = $account->external_id;
        $limitedImages = array_slice($imageUrls, 0, 10);

        if (count($limitedImages) === 1) {
            $container = $this->graphRequest($token)
                ->post("/{$igId}/media", [
                    'image_url' => $limitedImages[0],
                    'caption' => $caption,
                ])
                ->throw();

            $creationId = (string) $container->json('id');
        } else {
            $childIds = [];

            foreach ($limitedImages as $imageUrl) {
                $child = $this->graphRequest($token)
                    ->post("/{$igId}/media", [
                        'image_url' => $imageUrl,
                        'is_carousel_item' => true,
                    ])
                    ->throw();

                $childId = (string) $child->json('id');
                if ($childId !== '') {
                    $childIds[] = $childId;
                }
            }

            $carousel = $this->graphRequest($token)
                ->post("/{$igId}/media", [
                    'media_type' => 'CAROUSEL',
                    'children' => implode(',', $childIds),
                    'caption' => $caption,
                ])
                ->throw();

            $creationId = (string) $carousel->json('id');
        }

        $publishResponse = $this->graphRequest($token)
            ->post("/{$igId}/media_publish", [
                'creation_id' => $creationId,
            ])
            ->throw();

        $mediaId = (string) $publishResponse->json('id');
        $permalink = null;

        if ($mediaId !== '') {
            $details = $this->graphRequest($token)
                ->get("/{$mediaId}", ['fields' => 'permalink']);

            if ($details->successful()) {
                $permalink = $details->json('permalink');
            }
        }

        return [
            'id' => $mediaId,
            'permalink' => is_string($permalink) ? $permalink : null,
        ];
    }

    /**
     * @return array{likes: int, comments: int, shares: int}
     */
    public function fetchPostMetrics(SocialAccount $account, string $externalPostId): array
    {
        $token = (string) $account->access_token;

        if ($account->platform === SocialPlatform::INSTAGRAM) {
            $response = $this->graphRequest($token)
                ->get("/{$externalPostId}", [
                    'fields' => 'like_count,comments_count',
                ])
                ->throw();

            return [
                'likes' => (int) $response->json('like_count', 0),
                'comments' => (int) $response->json('comments_count', 0),
                'shares' => 0,
            ];
        }

        $response = $this->graphRequest($token)
            ->get("/{$externalPostId}", [
                'fields' => 'likes.summary(true),comments.summary(true),shares',
            ])
            ->throw();

        return [
            'likes' => (int) $response->json('likes.summary.total_count', 0),
            'comments' => (int) $response->json('comments.summary.total_count', 0),
            'shares' => (int) $response->json('shares.count', 0),
        ];
    }

    public function deletePost(SocialAccount $account, string $externalPostId): void
    {
        $response = $this->graphRequest((string) $account->access_token)
            ->delete("/{$externalPostId}");

        if ($response->failed() && ! $response->notFound()) {
            $response->throw();
        }
    }

    private function fetchFacebookPermalink(string $token, string $postId): ?string
    {
        if ($postId === '') {
            return null;
        }

        $response = $this->graphRequest($token)
            ->get("/{$postId}", ['fields' => 'permalink_url']);

        $permalink = $response->successful() ? $response->json('permalink_url') : null;

        return is_string($permalink) ? $permalink : null;
    }

    private function graphRequest(?string $accessToken = null): PendingRequest
    {
        $request = Http::baseUrl('https://graph.facebook.com/'.$this->graphVersion())
            ->acceptJson()
            ->timeout(20);

        return $accessToken !== null && $accessToken !== ''
            ? $request->withToken($accessToken)
            : $request;
    }

    private function graphVersion(): string
    {
        return (string) config('services.meta.graph_version', 'v22.0');
    }
}
