<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Search\HouseholdSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HouseholdSearchController extends Controller
{
    /**
     * Search visible household records by title. Results never include record content.
     *
     * @queryParam q string required Search phrase, at least two characters and at most 100. Example: tomato
     */
    public function __invoke(Request $request, HouseholdSearchService $search): JsonResponse
    {
        $input = $request->query('q');
        $query = is_string($input) ? trim($input) : $input;
        $validated = validator([
            'q' => $query,
            'modules' => $request->query('modules', $request->query('module') ? [$request->query('module')] : null),
        ], [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'modules' => ['nullable', 'array', 'max:8'],
            'modules.*' => ['string', 'distinct', 'in:tasks,notes,recipes,vehicles,utilities,tracking,shopping,pantry'],
        ])->validate();
        $actor = $request->user('web');
        abort_unless($actor instanceof User && $actor->is_active, 401);

        $results = $search->search($actor, $validated['q']);
        if (isset($validated['modules'])) {
            $results = array_values(array_filter($results, fn (array $record): bool => in_array($record['type'], $validated['modules'], true)));
        }

        return response()->json(['results' => array_map(fn (array $record): array => array_diff_key($record, ['id' => true]), $results)]);
    }
}
