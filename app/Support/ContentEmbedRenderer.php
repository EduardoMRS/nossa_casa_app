<?php

namespace App\Support;

use App\Models\Event;
use App\Models\Form;
use App\Models\Library;
use App\Models\Media;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ContentEmbedRenderer
{
    public function __construct(
        private readonly RichContentSanitizer $sanitizer = new RichContentSanitizer,
    ) {}

    public function render(string $markdown, string $churchId): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        // Replace video embed tokens [[video:https://...]]
        $html = (string) preg_replace_callback(
            '/(?:<p>)?\[\[video:(https?:\/\/[^\s\]<>"]+)\]\]<\/p>|\[\[video:(https?:\/\/[^\s\]<>"]+)\]\](?!<\/p>)/i',
            fn (array $matches): string => $this->renderVideoEmbed($matches[1] !== '' ? $matches[1] : ($matches[2] ?? '')) ?? $matches[0],
            $html,
        );

        // Replace internal content embeds [[form|media|post|event|library:ULID]]
        $html = (string) preg_replace_callback(
            '/(?:<p>)?\[\[(form|media|post|event|library):([0-9A-HJKMNP-TV-Z]{26})\]\](?:<\/p>)?/i',
            fn (array $matches): string => $this->renderEmbed(strtolower($matches[1]), $matches[2], $churchId) ?? $matches[0],
            $html,
        );

        // Refresh signed URLs for editor-uploaded images referencing #media=ULID
        $html = (string) preg_replace_callback(
            '/src="[^"]*#media=([0-9A-HJKMNP-TV-Z]{26})"/i',
            function (array $matches) use ($churchId): string {
                $media = Media::query()->where('church_id', $churchId)->find($matches[1]);

                return $media ? 'src="'.$this->escape($media->url).'"' : $matches[0];
            },
            $html,
        );

        return $this->sanitizer->sanitize($html);
    }

    private function renderVideoEmbed(string $rawUrl): ?string
    {
        $url = trim(html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $embedSrc = null;

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            $videoId = is_string($query['v'] ?? null) ? $query['v'] : null;

            if (! $videoId && preg_match('#^/(?:embed|shorts|live)/([A-Za-z0-9_-]{6,20})#', $path, $m)) {
                $videoId = $m[1];
            }

            if ($videoId && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $videoId)) {
                $embedSrc = "https://www.youtube-nocookie.com/embed/{$videoId}";
            }
        } elseif ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{6,20})#', $path, $m)) {
            $embedSrc = "https://www.youtube-nocookie.com/embed/{$m[1]}";
        } elseif (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(?:video/)?(\d{4,15})#', $path, $m)) {
            $embedSrc = "https://player.vimeo.com/video/{$m[1]}";
        }

        if ($embedSrc !== null) {
            $safeSrc = $this->escape($embedSrc);

            return "<div class=\"content-embed content-embed-video\"><iframe src=\"{$safeSrc}\" loading=\"lazy\" allow=\"accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture\" allowfullscreen referrerpolicy=\"strict-origin-when-cross-origin\"></iframe></div>";
        }

        if (preg_match('/\.(mp4|webm|ogg|mov)(\?.*)?$/i', $url)) {
            $safeSrc = $this->escape($url);

            return "<figure class=\"content-embed content-embed-media\"><video controls preload=\"metadata\" src=\"{$safeSrc}\"></video></figure>";
        }

        return null;
    }

    private function renderEmbed(string $type, string $id, string $churchId): ?string
    {
        $model = match ($type) {
            'form' => Form::query()->where('church_id', $churchId)->find($id),
            'media' => Media::query()->where('church_id', $churchId)->find($id),
            'post' => Post::query()->where('church_id', $churchId)->where('visibility', 'public')->find($id),
            'event' => Event::query()->where('church_id', $churchId)->find($id),
            'library' => Library::query()->where('church_id', $churchId)->find($id),
            default => null,
        };

        if (! $model) {
            return null;
        }

        if ($model instanceof Media) {
            $url = $this->escape($model->url);
            $title = filled($model->title) ? $this->escape($model->title) : null;
            $caption = $title !== null ? "<figcaption>{$title}</figcaption>" : '';

            return str_starts_with((string) $model->mimetype, 'video/')
                ? "<figure class=\"content-embed content-embed-media\"><video controls preload=\"metadata\" src=\"{$url}\"></video>{$caption}</figure>"
                : "<figure class=\"content-embed content-embed-media\"><img loading=\"lazy\" src=\"{$url}\" alt=\"{$title}\">{$caption}</figure>";
        }

        $title = $this->escape((string) $model->getAttribute('title'));
        $description = $this->escape(Str::limit(strip_tags((string) ($model->getAttribute('description') ?? $model->getAttribute('content'))), 180));
        $url = $this->embedUrl($model);
        $tag = $url ? 'a' : 'div';
        $href = $url ? ' href="'.$this->escape($url).'"' : '';

        return "<{$tag}{$href} class=\"content-embed content-embed-card\"><strong>{$title}</strong><span>{$description}</span></{$tag}>";
    }

    private function embedUrl(Model $model): ?string
    {
        return match (true) {
            $model instanceof Post => route('posts.public.show', $model->slug),
            $model instanceof Event => route('events.show', $model->slug),
            $model instanceof Library => $model->file_url,
            default => null,
        };
    }

    private function escape(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
