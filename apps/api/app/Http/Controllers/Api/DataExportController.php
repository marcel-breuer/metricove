<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use App\Services\Exports\DataExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportController
{
    public function __construct(private readonly DataExportService $exports) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user('web');

        return response()->json(['datasets' => $this->exports->datasets($actor)]);
    }

    public function download(Request $request, string $dataset): StreamedResponse
    {
        $validated = $request->validate(['format' => ['required', Rule::in(['csv', 'json'])]]);
        /** @var User $actor */
        $actor = $request->user('web');

        return $this->exports->download($actor, $dataset, (string) $validated['format']);
    }
}
