<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ingredients\IngredientCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class IngredientCatalogController extends Controller
{
    /**
     * List and search the shared ingredient catalog.
     *
     * @queryParam q string Search by ingredient name. Example: tomato
     * @queryParam usage string Filter by visible usage: used or unused. Example: used
     * @queryParam sort string Sort by ingredient name, asc or desc. Example: desc
     * @queryParam limit integer Maximum results from 1 to 100. Example: 50
     * @queryParam page integer Page number, starting at 1. Example: 2
     */
    public function index(Request $request, IngredientCatalogService $catalog): JsonResponse
    {
        $query = $request->query('q');
        if ($query !== null && (! is_string($query) || mb_strlen($query) > 180)) {
            throw ValidationException::withMessages(['q' => 'The search query must be a string of at most 180 characters.']);
        }
        $usage = $request->query('usage');
        if ($usage !== null && (! is_string($usage) || ! in_array($usage, ['used', 'unused'], true))) {
            throw ValidationException::withMessages(['usage' => 'The usage filter must be used or unused.']);
        }
        $sort = $request->query('sort', 'asc');
        if (! is_string($sort) || ! in_array($sort, ['asc', 'desc'], true)) {
            throw ValidationException::withMessages(['sort' => 'The sort order must be asc or desc.']);
        }
        $limit = filter_var($request->query('limit', 50), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 100) {
            throw ValidationException::withMessages(['limit' => 'The result limit must be between 1 and 100.']);
        }
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT);
        if ($page === false || $page < 1) {
            throw ValidationException::withMessages(['page' => 'The page number must be at least 1.']);
        }

        $actor = $this->actor($request);

        return response()->json($catalog->index($actor, $query, $limit, $usage, $sort, $page));
    }

    public function store(Request $request, IngredientCatalogService $catalog): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'category' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $result = $catalog->create($this->actor($request), $data['name'], $data['category'] ?? null);

        return response()->json(['ingredient' => $result['ingredient']], $result['created'] ? 201 : 200);
    }

    public function update(Request $request, int $ingredient, IngredientCatalogService $catalog): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'category' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);
        $item = $catalog->update($this->actor($request), $ingredient, $data);

        return response()->json(['ingredient' => $catalog->present($this->actor($request), $item)]);
    }

    public function merge(Request $request, int $ingredient, IngredientCatalogService $catalog): JsonResponse
    {
        $data = $request->validate(['target_id' => ['required', 'integer', 'exists:ingredients,id']]);
        $item = $catalog->merge($this->actor($request), $ingredient, (int) $data['target_id']);

        return response()->json(['ingredient' => $catalog->present($this->actor($request), $item)]);
    }

    public function destroy(Request $request, int $ingredient, IngredientCatalogService $catalog): JsonResponse
    {
        $catalog->delete($this->actor($request), $ingredient);

        return response()->json(['message' => 'Ingredient deleted.']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
