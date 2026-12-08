<?php

namespace App\Services\Recipes;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\MealPlanSlot;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Services\Modules\ModuleAccessService;
use App\Services\Pantry\PantryService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use UnexpectedValueException;

class RecipeCookingService
{
    public function __construct(
        private readonly RecipeService $recipes,
        private readonly ModuleAccessService $access,
        private readonly PantryService $pantry,
    ) {}

    /** @param array{servings?: int, meal_plan_slot_id?: ?int, idempotency_key: string} $data
     * @return array{recipe_id: int, servings: int, pantry_skipped: bool, ingredients: list<array<string, mixed>>}
     */
    public function cook(User $actor, int $recipeId, array $data): array
    {
        try {
            return DB::transaction(function () use ($actor, $recipeId, $data): array {
                $recipe = $this->recipes->findForMealPlan($actor, $recipeId)->load('ingredients.ingredient');
                $key = $data['idempotency_key'];
                $prior = DB::table('recipe_cookings')->where('user_id', $actor->id)->where('idempotency_key', $key)->lockForUpdate()->first();
                if ($prior !== null) {
                    return $this->replay($prior, $recipeId, $data);
                }

                $this->assertCookable($recipe);

                $slot = null;
                if (isset($data['meal_plan_slot_id'])) {
                    $slot = $this->visibleSlots($actor, MealPlanSlot::query())->whereKey($data['meal_plan_slot_id'])->lockForUpdate()->firstOrFail();
                    $this->access->authorize($actor, 'meal_planning', ModuleCapability::Edit, $slot);
                    if ((int) $slot->recipe_id !== $recipeId) {
                        throw new AuthorizationException('The meal plan slot does not reference this recipe.');
                    }
                    if ($slot->cooked_at !== null) {
                        throw new ConflictHttpException('This meal plan slot has already been cooked.');
                    }
                }

                if ($recipe->servings === null && (isset($data['servings']) || $slot instanceof MealPlanSlot)) {
                    throw ValidationException::withMessages(['servings' => 'Recipe serving count is missing.']);
                }
                $servings = $data['servings'] ?? ($slot->servings ?? $recipe->servings ?? 1);
                if ($servings < 1 || $servings > 1000) {
                    throw ValidationException::withMessages(['servings' => 'Choose a serving count from 1 to 1000.']);
                }
                $scaled = $this->scaledIngredients($recipe, $servings);
                $pantrySkipped = false;
                try {
                    $results = $this->pantry->deductForCooking($actor, $scaled);
                } catch (ModuleDisabled|ModuleNotFound|AuthorizationException) {
                    $pantrySkipped = true;
                    $results = array_map(fn (array $ingredient): array => $ingredient + [
                        'deducted' => '0.000', 'shortfall' => $ingredient['quantity'], 'reason' => 'no_permission',
                    ], $scaled);
                }

                if ($slot instanceof MealPlanSlot) {
                    $slot->cooked_at = now();
                    $slot->save();
                }
                $result = ['recipe_id' => $recipeId, 'servings' => $servings, 'pantry_skipped' => $pantrySkipped, 'ingredients' => $results];
                DB::table('recipe_cookings')->insert([
                    'user_id' => $actor->id,
                    'recipe_id' => $recipeId,
                    'meal_plan_slot_id' => $slot?->id,
                    'idempotency_key' => $key,
                    'request_hash' => hash('sha256', json_encode([$recipeId, $data['servings'] ?? null, $data['meal_plan_slot_id'] ?? null], JSON_THROW_ON_ERROR)),
                    'result' => json_encode($result, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $result;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $prior = DB::table('recipe_cookings')->where('user_id', $actor->id)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($prior === null) {
                throw $exception;
            }

            return $this->replay($prior, $recipeId, $data);
        }
    }

    /** @return array{recipe_id: int, servings: int, pantry_skipped: bool, ingredients: list<array<string, mixed>>} */
    public function preview(User $actor, int $recipeId, ?int $servings = null, ?int $mealPlanSlotId = null): array
    {
        $recipe = $this->recipes->findForMealPlan($actor, $recipeId)->load('ingredients');
        $slot = null;
        if ($mealPlanSlotId !== null) {
            $slot = $this->visibleSlots($actor, MealPlanSlot::query())->findOrFail($mealPlanSlotId);
            $this->access->authorize($actor, 'meal_planning', ModuleCapability::Edit, $slot);
            if ((int) $slot->recipe_id !== $recipeId) {
                throw new AuthorizationException('The meal plan slot does not reference this recipe.');
            }
            if ($slot->cooked_at !== null) {
                throw new ConflictHttpException('This meal plan slot has already been cooked.');
            }
        }
        $this->assertCookable($recipe);
        if ($recipe->servings === null && ($servings !== null || $slot instanceof MealPlanSlot)) {
            throw ValidationException::withMessages(['servings' => 'Recipe serving count is missing.']);
        }
        $servings ??= $slot->servings ?? $recipe->servings ?? 1;
        $scaled = $this->scaledIngredients($recipe, $servings);
        try {
            $ingredients = $this->pantry->deductForCooking($actor, $scaled, false);
            $pantrySkipped = false;
        } catch (ModuleDisabled|ModuleNotFound|AuthorizationException) {
            $ingredients = array_map(fn (array $ingredient): array => $ingredient + [
                'deducted' => '0.000', 'shortfall' => $ingredient['quantity'], 'reason' => 'no_permission',
            ], $scaled);
            $pantrySkipped = true;
        }

        return ['recipe_id' => $recipeId, 'servings' => $servings, 'pantry_skipped' => $pantrySkipped, 'ingredients' => $ingredients];
    }

    /** @return list<array{ingredient_id: ?int, name: string, quantity: string, unit: string}> */
    private function scaledIngredients(Recipe $recipe, int $servings): array
    {
        /** @var Collection<int, RecipeIngredient> $ingredients */
        $ingredients = $recipe->ingredients;

        return $ingredients->map(fn (RecipeIngredient $ingredient): array => [
            'ingredient_id' => $ingredient->ingredient_id === null ? null : (int) $ingredient->ingredient_id,
            'name' => $ingredient->name,
            'quantity' => self::scaleQuantity((string) $ingredient->quantity, $servings, $recipe->servings === null ? 1 : (int) $recipe->servings),
            'unit' => (string) $ingredient->unit,
        ])->all();
    }

    private function assertCookable(Recipe $recipe): void
    {
        /** @var Collection<int, RecipeIngredient> $ingredients */
        $ingredients = $recipe->ingredients;
        foreach ($ingredients as $position => $ingredient) {
            if ($ingredient->quantity === null || $ingredient->unit === null || trim($ingredient->unit) === '') {
                throw ValidationException::withMessages(["ingredients.{$position}" => 'Each ingredient needs a quantity and unit before cooking.']);
            }
        }
    }

    private static function scaleQuantity(string $quantity, int $servings, int $recipeServings): string
    {
        return BigDecimal::of($quantity)
            ->multipliedBy($servings)
            ->dividedBy($recipeServings, 3, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * @param  array{servings?: int, meal_plan_slot_id?: ?int, idempotency_key: string}  $data
     * @return array{recipe_id: int, servings: int, pantry_skipped: bool, ingredients: list<array<string, mixed>>}
     */
    private function replay(stdClass $prior, int $recipeId, array $data): array
    {
        $requestHash = hash('sha256', json_encode([$recipeId, $data['servings'] ?? null, $data['meal_plan_slot_id'] ?? null], JSON_THROW_ON_ERROR));
        if ((int) $prior->recipe_id !== $recipeId || ($prior->meal_plan_slot_id === null ? null : (int) $prior->meal_plan_slot_id) !== ($data['meal_plan_slot_id'] ?? null) || ! hash_equals((string) $prior->request_hash, $requestHash)) {
            throw new ConflictHttpException('This idempotency key was already used for a different cooking action.');
        }

        $result = json_decode((string) $prior->result, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            throw new UnexpectedValueException('Stored recipe cooking result is invalid.');
        }

        /** @var array{recipe_id: int, servings: int, pantry_skipped: bool, ingredients: list<array<string, mixed>>} $result */
        return $result;
    }

    /** @param Builder<MealPlanSlot> $query
     * @return Builder<MealPlanSlot>
     */
    private function visibleSlots(User $actor, Builder $query): Builder
    {
        $morphType = (new MealPlanSlot)->getMorphClass();

        return $query->where(function (Builder $visible) use ($actor, $morphType): void {
            $visible->where('is_private', false)->orWhere('owner_user_id', $actor->id)->orWhereExists(function (QueryBuilder $permissions) use ($actor, $morphType): void {
                $permissions->selectRaw('1')->from('resource_user_permissions')
                    ->whereColumn('resource_user_permissions.resource_id', 'meal_plan_slots.id')
                    ->where('resource_user_permissions.resource_type', $morphType)
                    ->where('resource_user_permissions.user_id', $actor->id)
                    ->whereIn('resource_user_permissions.capability', [ModuleCapability::Edit->value, ModuleCapability::Manage->value]);
            });
        });
    }
}
