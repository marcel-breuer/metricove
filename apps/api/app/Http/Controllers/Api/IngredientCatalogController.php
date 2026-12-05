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
     * @queryParam category string Filter by category. Example: Vegetables
     * @queryParam limit integer Maximum results from 1 to 100. Example: 50
     */
    public function index(Request $request, IngredientCatalogService $catalog): JsonResponse
    {
        $query = $request->query('q');
        if ($query !== null && (! is_string($query) || mb_strlen($query) > 180)) {
            throw ValidationException::withMessages(['q' => 'The search query must be a string of at most 180 characters.']);
        }
        $category = $request->query('category');
        if ($category !== null && (! is_string($category) || mb_strlen($category) > 80)) {
            throw ValidationException::withMessages(['category' => 'The category must be a string of at most 80 characters.']);
        }
        $limit = filter_var($request->query('limit', 50), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 100) {
            throw ValidationException::withMessages(['limit' => 'The result limit must be between 1 and 100.']);
        }

        $actor = $this->actor($request);

        return response()->json([
            'ingredients' => $catalog->index($actor, $query, $limit, $category),
            'categories' => $catalog->categories($actor),
        ]);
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
