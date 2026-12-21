<?php

namespace App\Services\Ingredients;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\Modules\ModuleAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class IngredientCatalogService
{
    private const MODULES = ['recipes', 'shopping', 'pantry'];

    public function __construct(private readonly ModuleAccessService $access) {}

    public static function normalize(string $name): string
    {
        $name = trim($name);
        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name;
        }

        return mb_strtolower(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }

    public function findOrCreate(User $actor, string $name, ?int $ingredientId = null): Ingredient
    {
        if ($ingredientId !== null) {
            $ingredient = Ingredient::query()->find($ingredientId);
            if (! $ingredient instanceof Ingredient) {
                throw ValidationException::withMessages(['ingredient_id' => 'The selected ingredient does not exist.']);
            }

            return $ingredient;
        }

        $displayName = trim($name);
        $normalizedName = self::normalize($displayName);
        if ($displayName === '' || mb_strlen($displayName) > 180 || $normalizedName === '') {
            throw ValidationException::withMessages(['name' => 'Enter a valid ingredient name.']);
        }

        return DB::transaction(function () use ($actor, $displayName, $normalizedName): Ingredient {
            return Ingredient::query()->firstOrCreate(
                ['normalized_name' => $normalizedName],
                ['name' => $displayName, 'created_by_user_id' => $actor->id],
            );
        }, 3);
    }

    /** @return array{ingredient: array<string, mixed>, created: bool} */
    public function create(User $actor, string $name, ?string $category = null): array
    {
        $this->authorizeAny($actor, ModuleCapability::Create, ModuleCapability::Edit, ModuleCapability::Manage);
        $normalized = self::normalize($name);
        if (trim($name) === '' || mb_strlen(trim($name)) > 180 || $normalized === '') {
            throw ValidationException::withMessages(['name' => 'Enter a valid ingredient name.']);
        }

        $ingredient = Ingredient::query()->firstOrCreate(
            ['normalized_name' => $normalized],
            ['name' => trim($name), 'category' => $this->nullableTrim($category), 'created_by_user_id' => $actor->id],
        );

        return ['ingredient' => $this->present($actor, $ingredient), 'created' => $ingredient->wasRecentlyCreated];
    }

    /** @return array{ingredients: list<array<string, mixed>>, pagination: array{current_page: int, last_page: int, per_page: int, total: int}} */
    public function index(User $actor, ?string $query, int $limit, ?string $usage = null, string $sort = 'asc', int $page = 1): array
    {
        $this->authorizeAny($actor, ModuleCapability::View);
        $paginator = Ingredient::query()
            ->when($query !== null && trim($query) !== '', fn (Builder $builder) => $builder->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(trim($query)).'%']))
            ->when($usage !== null, function (Builder $builder) use ($actor, $usage): void {
                $builder->where(function (Builder $references) use ($actor, $usage): void {
                    $tables = [];
                    if ($this->can($actor, 'recipes', ModuleCapability::View)) {
                        $tables['recipes'] = fn () => DB::table('recipe_ingredients')
                            ->whereColumn('recipe_ingredients.ingredient_id', 'ingredients.id')
                            ->whereIn('recipe_id', DB::table('recipes')->select('id')->where('is_private', false));
                    }
                    if ($this->can($actor, 'shopping', ModuleCapability::View)) {
                        $tables['shopping'] = fn () => DB::table('shopping_items')
                            ->whereColumn('shopping_items.ingredient_id', 'ingredients.id')
                            ->whereNull('shopping_items.deleted_at')
                            ->whereIn('shopping_list_id', DB::table('shopping_lists')->select('id')->where('is_private', false));
                    }
                    if ($this->can($actor, 'pantry', ModuleCapability::View)) {
                        $tables['pantry'] = fn () => DB::table('pantry_items')
                            ->whereColumn('pantry_items.ingredient_id', 'ingredients.id')->where('is_private', false);
                    }

                    foreach ($tables as $table => $referencesForTable) {
                        if ($usage === 'used') {
                            $references->orWhereExists($referencesForTable());
                        } else {
                            $references->whereNotExists($referencesForTable());
                        }
                    }
                });
            })
            ->orderBy('normalized_name', $sort)->orderBy('id')->paginate($limit, ['*'], 'page', $page);

        return [
            'ingredients' => $paginator->getCollection()->map(fn (Ingredient $ingredient): array => $this->present($actor, $ingredient))->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function update(User $actor, int $id, array $data): Ingredient
    {
        $this->authorizeAny($actor, ModuleCapability::Edit, ModuleCapability::Manage);

        try {
            return DB::transaction(function () use ($id, $data): Ingredient {
                $ingredient = Ingredient::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $name = trim($data['name'] ?? $ingredient->name);
                $normalized = self::normalize($name);
                if ($normalized === '' || mb_strlen($name) > 180) {
                    throw ValidationException::withMessages(['name' => 'Enter a valid ingredient name.']);
                }

                $collision = Ingredient::query()->where('normalized_name', $normalized)->where('id', '<>', $ingredient->id)->first();
                if ($collision instanceof Ingredient) {
                    throw new ConflictHttpException('This name matches an existing ingredient (ID '.$collision->id.').');
                }

                if (array_key_exists('name', $data)) {
                    $ingredient->name = $name;
                    $ingredient->normalized_name = $normalized;
                    foreach (['recipe_ingredients', 'shopping_items', 'pantry_items'] as $table) {
                        DB::table($table)->where('ingredient_id', $ingredient->id)->update(['name' => $name]);
                    }
                }
                if (array_key_exists('category', $data)) {
                    $ingredient->category = $this->nullableTrim($data['category']);
                }
                $ingredient->save();

                return $ingredient;
            }, 3);
        } catch (QueryException $exception) {
            if (isset($data['name'])) {
                $candidate = self::normalize(trim($data['name']));
                $collision = Ingredient::query()->where('normalized_name', $candidate)->where('id', '<>', $id)->first();
                if ($collision instanceof Ingredient) {
                    throw new ConflictHttpException('This name matches an existing ingredient (ID '.$collision->id.').', $exception);
                }
            }

            throw $exception;
        }
    }

    public function merge(User $actor, int $sourceId, int $targetId): Ingredient
    {
        $this->authorizeAny($actor, ModuleCapability::Manage);
        if ($sourceId === $targetId) {
            throw ValidationException::withMessages(['target_id' => 'Choose a different target ingredient.']);
        }

        return DB::transaction(function () use ($sourceId, $targetId): Ingredient {
            $source = Ingredient::query()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
            $target = Ingredient::query()->whereKey($targetId)->lockForUpdate()->firstOrFail();
            foreach (['recipe_ingredients', 'shopping_items', 'pantry_items'] as $table) {
                DB::table($table)->where('ingredient_id', $source->id)->update([
                    'ingredient_id' => $target->id,
                    'name' => $target->name,
                ]);
            }
            $source->delete();

            return $target;
        }, 3);
    }

    public function delete(User $actor, int $id): void
    {
        $this->authorizeAny($actor, ModuleCapability::Manage, ModuleCapability::Edit);
        DB::transaction(function () use ($id): void {
            $ingredient = Ingredient::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $referenced = collect(['recipe_ingredients', 'shopping_items', 'pantry_items'])
                ->contains(fn (string $table): bool => DB::table($table)->where('ingredient_id', $ingredient->id)->exists());
            if ($referenced) {
                throw new ConflictHttpException('This ingredient is still referenced and cannot be deleted.');
            }
            $ingredient->delete();
        }, 3);
    }

    /** @return array<string, mixed> */
    public function present(User $actor, Ingredient $ingredient): array
    {
        $counts = ['recipes' => null, 'shopping' => null, 'pantry' => null];
        foreach ([
            'recipes' => ['recipe_ingredients', 'recipes', 'recipe_id'],
            'shopping' => ['shopping_items', 'shopping_lists', 'shopping_list_id'],
            'pantry' => ['pantry_items', 'pantry_items', 'id'],
        ] as $module => [$table, $parentTable, $parentId]) {
            if (! $this->can($actor, $module, ModuleCapability::View)) {
                continue;
            }
            $query = DB::table($table)->where('ingredient_id', $ingredient->id);
            if ($module === 'recipes') {
                $query->whereIn($parentId, DB::table($parentTable)->where('is_private', false)->select('id'));
            } elseif ($module === 'shopping') {
                $query->whereNull('deleted_at')->whereIn($parentId, DB::table($parentTable)->where('is_private', false)->select('id'));
            } else {
                $query->where('is_private', false);
            }
            $counts[$module] = $module === 'recipes'
                ? $query->distinct()->count($parentId)
                : $query->count();
        }

        return [
            'id' => $ingredient->id,
            'name' => $ingredient->name,
            'category' => $ingredient->category,
            'usage_counts' => $counts,
        ];
    }

    private function authorizeAny(User $actor, ModuleCapability ...$capabilities): void
    {
        foreach (self::MODULES as $module) {
            foreach ($capabilities as $capability) {
                if ($this->can($actor, $module, $capability)) {
                    return;
                }
            }
        }

        $this->access->authorize($actor, 'recipes', $capabilities[0] ?? ModuleCapability::View);
    }

    private function can(User $actor, string $module, ModuleCapability $capability): bool
    {
        try {
            $this->access->authorize($actor, $module, $capability);

            return true;
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }

    private function nullableTrim(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
