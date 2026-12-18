<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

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

        $upstream = Http::withHeaders($headers)
            ->timeout(30)
            ->send($request->method(), $targetUrl, $options);

        $contentType = $upstream->header('Content-Type') ?: 'text/html; charset=utf-8';

        return response($upstream->body(), $upstream->status())
            ->header('Content-Type', $contentType);
    }
}
