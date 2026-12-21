<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class EvolutionManagerProxyController extends Controller
{
    private const PROXY_PREFIX = '/manager/evolution';

    public function __invoke(Request $request, string $path = ''): SymfonyResponse
    {
        abort_unless($request->user()?->role === UserRole::SYSTEM, 403);

        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        if ($path === '' && $request->isMethod('GET') && ! $request->expectsJson() && ! $request->ajax()) {
            $query = $request->getQueryString();
            $destination = self::PROXY_PREFIX.'/manager/'.($query ? '?'.$query : '');

            return redirect($destination);
        }

        $baseUrl = rtrim((string) config('services.evolution_go.base_url'), '/');
        $targetUrl = $baseUrl.'/'.ltrim($path, '/');

        if ($request->getQueryString()) {
            $targetUrl .= '?'.$request->getQueryString();
        }

        $headers = [
            'X-Forwarded-Prefix' => self::PROXY_PREFIX,
            'X-Forwarded-Host' => $request->getHttpHost(),
            'X-Forwarded-Proto' => $request->getScheme(),
        ];
        foreach (['Authorization', 'apikey', 'api_access_token', 'Content-Type', 'Accept', 'X-Requested-With'] as $headerName) {
            $value = $request->header($headerName);
            if (is_string($value) && $value !== '') {
                $headers[$headerName] = $value;
            }
        }

        $forwardedCookie = $this->filterUpstreamCookies($request->header('Cookie'));
        if ($forwardedCookie !== '') {
            $headers['Cookie'] = $forwardedCookie;
        }

        $apiKey = (string) config('services.evolution_go.api_key');
        if ($apiKey !== '' && ! isset($headers['apikey']) && ! isset($headers['api_access_token'])) {
            $headers['apikey'] = $apiKey;
        }

        $options = [];
        $rawBody = $request->getContent();
        if ($rawBody !== '') {
            $options['body'] = $rawBody;
        }

        try {
            $upstream = Http::withHeaders($headers)
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(30)
                ->send($request->method(), $targetUrl, $options);
        } catch (ConnectionException|Throwable $exception) {
            Log::warning('Evolution Go proxy unreachable', [
                'url' => $targetUrl,
                'error' => $exception->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response(
                    json_encode([
                        'message' => __('whatsapp.evolution_unreachable', ['url' => $baseUrl]),
                    ]),
                    503,
                )->header('Content-Type', 'application/json');
            }

            $message = e(__('whatsapp.evolution_unreachable', ['url' => $baseUrl]));

            return response(
                "<!doctype html><html lang=\"pt\"><head><meta charset=\"utf-8\"><title>Evolution Go</title><style>body{font-family:system-ui,sans-serif;background:#f8fafc;color:#0f172a;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px}.card{max-width:540px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 4px 20px rgba(15,23,42,.06)}h1{margin:0 0 8px;font-size:20px}p{margin:0 0 16px;color:#475569;font-size:14px;line-height:1.5}a{display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;padding:10px 16px;border-radius:10px;font-weight:700;font-size:13px}</style></head><body><div class=\"card\"><h1>Evolution Go indisponível</h1><p>{$message}</p><a href=\"/dashboard\">Voltar ao Dashboard</a></div></body></html>",
                503,
            )->header('Content-Type', 'text/html; charset=utf-8');
        }

        $contentType = $upstream->header('Content-Type') ?: 'text/html; charset=utf-8';
        $body = $upstream->body();

        if ($upstream->status() >= 400) {
            Log::warning('Evolution Go proxy upstream error', [
                'method' => $request->method(),
                'target_url' => $targetUrl,
                'status' => $upstream->status(),
            ]);
        }

        if (str_contains(strtolower($contentType), 'text/html')) {
            $body = $this->rewriteHtmlRootPaths($body);
        }

        $response = response($body, $upstream->status())
            ->header('Content-Type', $contentType);

        foreach ($upstream->headers()['Set-Cookie'] ?? $upstream->headers()['set-cookie'] ?? [] as $setCookie) {
            $response->headers->set('Set-Cookie', $this->rewriteSetCookieHeader((string) $setCookie), false);
        }

        $location = $upstream->header('Location');
        if (is_string($location) && $location !== '') {
            $response->header('Location', $this->rewriteLocationHeader($location, $baseUrl));
        }

        return $response;
    }

    private function filterUpstreamCookies(?string $cookieHeader): string
    {
        if (! is_string($cookieHeader) || trim($cookieHeader) === '') {
            return '';
        }

        $laravelSessionCookie = (string) config('session.cookie', 'laravel_session');
        $blockedNames = array_filter(['XSRF-TOKEN', $laravelSessionCookie]);

        $parts = array_filter(array_map('trim', explode(';', $cookieHeader)));
        $kept = [];

        foreach ($parts as $part) {
            $name = trim(explode('=', $part, 2)[0]);
            if ($name === '' || in_array($name, $blockedNames, true)) {
                continue;
            }
            $kept[] = $part;
        }

        return implode('; ', $kept);
    }

    private function rewriteSetCookieHeader(string $header): string
    {
        $rewritten = (string) preg_replace('/;\s*Domain=[^;]+/i', '', $header);
        if (preg_match('/;\s*Path=[^;]+/i', $rewritten) === 1) {
            $rewritten = (string) preg_replace('/;\s*Path=[^;]+/i', '; Path=/', $rewritten);
        } else {
            $rewritten .= '; Path=/';
        }

        return $rewritten;
    }

    private function rewriteLocationHeader(string $location, string $baseUrl): string
    {
        if ($baseUrl !== '' && str_starts_with($location, $baseUrl)) {
            $relative = substr($location, strlen($baseUrl));
            $relative = $relative === '' ? '/' : $relative;

            return str_starts_with($relative, self::PROXY_PREFIX)
                ? $relative
                : self::PROXY_PREFIX.'/'.ltrim($relative, '/');
        }

        if (str_starts_with($location, '/') && ! str_starts_with($location, '//') && ! str_starts_with($location, self::PROXY_PREFIX)) {
            return self::PROXY_PREFIX.$location;
        }

        return $location;
    }

    private function rewriteHtmlRootPaths(string $html): string
    {
        return (string) preg_replace(
            '/(href|src|action)=([\'"])\/(?!\/|manager\/evolution(?:\/|$))/i',
            '$1=$2'.self::PROXY_PREFIX.'/',
            $html,
        );
    }
}
