<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class EvolutionManagerProxyController extends Controller
{
    public function __invoke(Request $request, string $path = ''): Response
    {
        abort_unless($request->user()?->role === UserRole::SYSTEM, 403);

        $baseUrl = rtrim((string) config('services.evolution_go.base_url'), '/');
        $targetUrl = $baseUrl.'/'.ltrim($path, '/');

        if ($request->getQueryString()) {
            $targetUrl .= '?'.$request->getQueryString();
        }

        $headers = [];
        $apiKey = (string) config('services.evolution_go.api_key');

        if ($apiKey !== '') {
            $headers['apikey'] = $apiKey;
        }

        if ($request->header('Content-Type')) {
            $headers['Content-Type'] = (string) $request->header('Content-Type');
        }

        if ($request->header('Accept')) {
            $headers['Accept'] = (string) $request->header('Accept');
        }

        $options = [];
        $rawBody = $request->getContent();
        if ($rawBody !== '') {
            $options['body'] = $rawBody;
        }

        try {
            $upstream = Http::withHeaders($headers)
                ->connectTimeout(5)
                ->timeout(30)
                ->send($request->method(), $targetUrl, $options);
        } catch (ConnectionException|Throwable $exception) {
            report($exception);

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

        return response($upstream->body(), $upstream->status())
            ->header('Content-Type', $contentType);
    }
}
