<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RecentItem;
use App\Models\User;
use App\Services\Search\HouseholdSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HouseholdSearchController extends Controller
{
    public function recent(Request $request, HouseholdSearchService $search): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User && $actor->is_active, 401);
        $items = RecentItem::query()->where('user_id', $actor->id)->orderByDesc('opened_at')->limit(10)->get();
        $visible = [];
        foreach ($items as $item) {
            $match = collect($search->search($actor, $item->title))->first(fn (array $record): bool => $record['type'] === $item->module && $record['url'] === $item->url);
            if ($match) {
                $visible[] = array_diff_key($match, ['id' => true]);
            } else {
                $item->delete();
            }
        }

        return response()->json(['results' => $visible]);
    }

    public function remember(Request $request, HouseholdSearchService $search): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User && $actor->is_active, 401);
        $data = $request->validate(['module' => ['required', 'string', 'in:tasks,notes,recipes,vehicles,utilities,tracking,shopping,pantry'], 'title' => ['required', 'string', 'max:255'], 'url' => ['required', 'string', 'max:255']]);
        $match = collect($search->search($actor, $data['title']))->first(fn (array $record): bool => $record['type'] === $data['module'] && $record['url'] === $data['url'] && $record['title'] === $data['title']);
        abort_unless($match !== null, 404);
        DB::transaction(function () use ($actor, $data): void {
            RecentItem::query()->updateOrCreate(['user_id' => $actor->id, 'module' => $data['module'], 'subject_id' => $data['url']], ['title' => $data['title'], 'url' => $data['url'], 'opened_at' => now()]);
            $keep = RecentItem::query()->where('user_id', $actor->id)->orderByDesc('opened_at')->limit(10)->pluck('id');
            RecentItem::query()->where('user_id', $actor->id)->whereNotIn('id', $keep)->delete();
        });

        return response()->json(['saved' => true], 201);
    }

    /**
     * Search visible household records by title. Results never include record content.
     *
     * @queryParam q string required Search phrase, at least two characters and at most 100. Example: tomato
     * @queryParam modules[] string Filter to visible modules. Repeat the parameter to select multiple modules.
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
