<?php

namespace App\Http\Controllers;

use App\Services\Hymnal\HymnalClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class HymnalController extends Controller
{
    public function __construct(
        private readonly HymnalClient $hymnal,
    ) {}

    public function collections(Request $request): JsonResponse
    {
        return response()->json([
            'collections' => $this->hymnal->collections(app()->getLocale()),
        ]);
    }

    public function hymns(string $collection): JsonResponse
    {
        $collections = collect($this->hymnal->collections());
        abort_unless($collections->contains('id', $collection), 404);

        try {
            return response()->json([
                'collection' => $collections->firstWhere('id', $collection),
                'hymns' => $this->hymnal->hymns($collection),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => __('bible.service_unavailable')], 503);
        }
    }
}
