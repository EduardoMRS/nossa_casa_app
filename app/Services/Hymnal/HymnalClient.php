<?php

namespace App\Services\Hymnal;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class HymnalClient
{
    /** @return list<array{id: string, name: string, abbreviation: string, language: string, language_code: string, description: string, offline_available: bool}> */
    public function collections(?string $language = null): array
    {
        $configured = config('hymnal.collections', []);
        if (! is_array($configured)) {
            return [];
        }

        $userLang = request()?->user()?->profile?->location_lang;
        $preferredLanguages = array_values(array_unique(array_filter(array_map(
            fn (?string $locale): string => strtolower(explode('-', str_replace('_', '-', trim((string) $locale)))[0]),
            array_merge(
                [$language, $userLang, app()->getLocale()],
                request()?->getLanguages() ?: [],
            ),
        ))));

        $items = [];
        foreach ($configured as $id => $collection) {
            if (! is_array($collection)) {
                continue;
            }

            $items[] = [
                'id' => (string) $id,
                'name' => (string) ($collection['name'] ?? $id),
                'abbreviation' => (string) ($collection['abbreviation'] ?? Str::upper((string) $id)),
                'language' => (string) ($collection['language'] ?? ''),
                'language_code' => (string) ($collection['language_code'] ?? ''),
                'description' => (string) ($collection['description'] ?? ''),
                'offline_available' => (bool) ($collection['offline_available'] ?? true),
            ];
        }

        usort($items, function (array $a, array $b) use ($preferredLanguages): int {
            $pa = $this->languagePriority($a, $preferredLanguages);
            $pb = $this->languagePriority($b, $preferredLanguages);

            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $items;
    }

    /** @return list<array{number: int, title: string, chorus: string|null, verses: list<string>}> */
    public function hymns(string $collectionId): array
    {
        $config = config("hymnal.collections.{$collectionId}");
        if (! is_array($config)) {
            throw new RuntimeException('Hymnal collection not found.');
        }

        $sourceUrl = trim((string) ($config['source_url'] ?? ''));
        if ($sourceUrl === '') {
            return $this->normalizeFallbackHymns($config['fallback_hymns'] ?? []);
        }

        $ttl = max(300, (int) config('hymnal.cache_ttl', 86400 * 7));

        return Cache::remember("hymnal.{$collectionId}.v1", $ttl, function () use ($sourceUrl, $config): array {
            try {
                $response = Http::acceptJson()
                    ->connectTimeout(4)
                    ->timeout((float) config('hymnal.timeout', 12))
                    ->retry(2, 150)
                    ->get($sourceUrl)
                    ->throw();

                $body = preg_replace('/^\xEF\xBB\xBF/', '', $response->body()) ?: '';
                $payload = json_decode($body, true);

                if (! is_array($payload)) {
                    return $this->normalizeFallbackHymns($config['fallback_hymns'] ?? []);
                }

                return $this->parsePayload($payload);
            } catch (Throwable $exception) {
                report($exception);

                return $this->normalizeFallbackHymns($config['fallback_hymns'] ?? []);
            }
        });
    }

    /** @param array<mixed> $payload
     *  @return list<array{number: int, title: string, chorus: string|null, verses: list<string>}> */
    private function parsePayload(array $payload): array
    {
        $hymns = [];

        foreach ($payload as $key => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $number = isset($entry['number'])
                ? (int) $entry['number']
                : (is_numeric($key) ? (int) $key : 0);

            $rawTitle = (string) ($entry['title'] ?? $entry['hino'] ?? '');
            if ($number <= 0 && preg_match('/^\s*(\d+)\s*[-–:.]/', $rawTitle, $m)) {
                $number = (int) $m[1];
            }

            $title = trim((string) preg_replace('/^\s*\d+\s*[-–:.]\s*/', '', $rawTitle));
            if ($number <= 0 || $title === '') {
                continue;
            }

            $chorusRaw = $entry['chorus'] ?? $entry['coro'] ?? null;
            $chorus = is_string($chorusRaw) && trim($chorusRaw) !== ''
                ? $this->cleanLyrics($chorusRaw)
                : null;

            $rawVerses = $entry['verses'] ?? [];
            $verses = [];
            if (is_array($rawVerses)) {
                foreach ($rawVerses as $verseText) {
                    if (is_string($verseText) && trim($verseText) !== '') {
                        $verses[] = $this->cleanLyrics($verseText);
                    }
                }
            }

            $hymns[] = [
                'number' => $number,
                'title' => $title,
                'chorus' => $chorus,
                'verses' => $verses,
            ];
        }

        usort($hymns, fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        return $hymns;
    }

    /** @param mixed $fallback
     *  @return list<array{number: int, title: string, chorus: string|null, verses: list<string>}> */
    private function normalizeFallbackHymns(mixed $fallback): array
    {
        return is_array($fallback) ? $this->parsePayload($fallback) : [];
    }

    private function cleanLyrics(string $text): string
    {
        $normalized = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $normalized = strip_tags($normalized);

        return trim(html_entity_decode($normalized, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param  array{id: string, language: string, language_code: string}  $item
     * @param  list<string>  $preferredLanguages
     */
    private function languagePriority(array $item, array $preferredLanguages): int
    {
        $langCode = strtolower(explode('-', str_replace('_', '-', $item['language_code']))[0]);
        $langName = strtolower($item['language']);
        $idPrefix = strtolower(explode('-', str_replace('_', '-', $item['id']))[0]);

        foreach ($preferredLanguages as $index => $reqLang) {
            $matches = match ($reqLang) {
                'pt' => in_array($langCode, ['por', 'pt'], true) || $idPrefix === 'pt' || str_contains($langName, 'portugu'),
                'en' => in_array($langCode, ['eng', 'en'], true) || $idPrefix === 'en' || str_contains($langName, 'english'),
                'es' => in_array($langCode, ['spa', 'es'], true) || $idPrefix === 'es' || str_contains($langName, 'spanish') || str_contains($langName, 'espa'),
                default => $langCode === $reqLang || $idPrefix === $reqLang,
            };

            if ($matches) {
                return $index;
            }
        }

        return 9999;
    }
}
