<?php

namespace App\Http\Controllers;

use App\Queries\LibraryQuery;
use App\Services\Hymnal\HymnalClient;
use App\Support\ChurchDomainContext;
use Inertia\Inertia;
use Inertia\Response;

final class PublicLibraryController extends Controller
{
    public function __construct(
        private readonly ChurchDomainContext $context,
        private readonly LibraryQuery $library,
        private readonly HymnalClient $hymnal,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Library/Index', $this->library->index($this->context->church())->toArray());
    }

    public function bible(): Response
    {
        $user = request()->user();
        $church = $user !== null && $user->church === null
            ? null
            : $this->context->church();

        return Inertia::render(
            'Library/Bible',
            $this->library->bible(
                $church,
                app()->getLocale(),
                is_array($user?->bible_reading_position) ? $user->bible_reading_position : null,
            )->toArray(),
        );
    }

    public function hymnal(): Response
    {
        $collections = $this->hymnal->collections(app()->getLocale());

        return Inertia::render('Library/Hymnal', [
            'collections' => $collections,
            'defaultCollection' => $collections[0]['id'] ?? 'pt-br-harpa',
        ]);
    }
}
