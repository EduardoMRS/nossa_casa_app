<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Ai\DashboardAiAssistant;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardAssistantController extends Controller
{
    public function __construct(
        private readonly DashboardAiAssistant $assistant,
        private readonly ChurchDomainContext $domainContext,
    ) {}

    public function chat(Request $request): JsonResponse
    {
        abort_unless($this->assistant->isConfigured(), 404);

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'history' => ['sometimes', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $churchId = $this->domainContext->isMainDomain()
            ? null
            : ($this->domainContext->churchId() ?? ChurchAccess::homeChurchId($user));

        $result = $this->assistant->respond(
            $user,
            $churchId,
            $validated['message'],
            $validated['history'] ?? [],
        );

        return response()->json($result);
    }
}
