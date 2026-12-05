<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\Ingredient;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Ingredients\IngredientCatalogService;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IngredientCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalization_uses_unicode_canonical_equivalence(): void
    {
        $this->assertSame(
            IngredientCatalogService::normalize("A\u{0308}"),
            IngredientCatalogService::normalize('Ä'),
        );
    }

    public function test_catalog_normalizes_names_and_existing_food_endpoints_keep_accepting_name(): void
    {
        [$admin] = $this->members();

        $created = $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => ' Tomaten  '])->assertCreated();
        $id = (int) $created->json('ingredient.id');
        $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => "tomaten\t"])
            ->assertOk()->assertJsonPath('ingredient.id', $id);
        $this->assertDatabaseCount('ingredients', 1);

        $recipeId = (int) $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Tomato salad', 'instructions' => 'Mix.', 'servings' => 2, 'visibility' => 'private',
            'ingredients' => [['name' => ' tomaten ', 'quantity' => '2', 'unit' => 'g']],
        ])->assertCreated()->assertJsonPath('recipe.ingredients.0.name', 'Tomaten')
            ->assertJsonPath('recipe.ingredients.0.ingredient_id', $id)->json('recipe.id');

        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Shop'])
            ->assertCreated()->json('list.id');
        $itemId = (int) $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'TOMATEN', 'quantity' => '1', 'unit' => 'kg',
        ])->assertCreated()->assertJsonPath('item.ingredient_id', $id)->json('item.id');
        $pantryId = (int) $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'tomaten', 'quantity' => '3', 'unit' => 'piece', 'visibility' => 'private',
        ])->assertCreated()->assertJsonPath('item.ingredient_id', $id)->json('item.id');

        $this->assertDatabaseHas('recipe_ingredients', ['recipe_id' => $recipeId, 'ingredient_id' => $id, 'name' => 'Tomaten']);
        $this->assertDatabaseHas('shopping_items', ['id' => $itemId, 'ingredient_id' => $id, 'name' => 'Tomaten']);
        $this->assertDatabaseHas('pantry_items', ['id' => $pantryId, 'ingredient_id' => $id, 'name' => 'Tomaten']);

        $this->actingAs($admin, 'web')->getJson('/api/ingredients?q=tom&limit=4')->assertOk()
            ->assertJsonPath('ingredients.0.id', $id)
            ->assertJsonPath('ingredients.0.usage_counts.recipes', 0)
            ->assertJsonPath('ingredients.0.usage_counts.shopping', 0)
            ->assertJsonPath('ingredients.0.usage_counts.pantry', 0)
            ->assertJsonMissingPath('ingredients.0.quantity')
            ->assertJsonMissingPath('ingredients.0.location')
            ->assertJsonMissingPath('ingredients.0.owner_user_id');
    }

    public function test_catalog_filters_by_visible_usage_before_limit_and_sorts_in_both_directions(): void
    {
        [$admin] = $this->members();

        foreach (range(1, 101) as $number) {
            $name = sprintf('Ingredient %03d', $number);
            Ingredient::query()->create([
                'name' => $name,
                'normalized_name' => IngredientCatalogService::normalize($name),
                'created_by_user_id' => $admin->id,
            ]);
        }
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Visible use', 'visibility' => 'household'])
            ->assertCreated()->json('list.id');
        $usedId = (int) $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'Zaatar', 'quantity' => '1', 'unit' => 'g',
        ])->assertCreated()->json('item.ingredient_id');

        $this->actingAs($admin, 'web')->getJson('/api/ingredients?usage=used&limit=1')
            ->assertOk()->assertJsonCount(1, 'ingredients')->assertJsonPath('ingredients.0.id', $usedId)
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.last_page', 1)->assertJsonPath('pagination.per_page', 1);
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?q=ingredient&usage=unused&sort=asc&limit=1')
            ->assertOk()->assertJsonPath('ingredients.0.name', 'Ingredient 001');
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?q=ingredient&usage=unused&sort=desc&limit=1')
            ->assertOk()->assertJsonPath('ingredients.0.name', 'Ingredient 101');
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?q=ingredient&usage=unused&sort=asc&limit=10&page=2')
            ->assertOk()->assertJsonCount(10, 'ingredients')->assertJsonPath('ingredients.0.name', 'Ingredient 011')
            ->assertJsonPath('pagination.current_page', 2)->assertJsonPath('pagination.last_page', 11)
            ->assertJsonPath('pagination.total', 101);
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?page=0')
            ->assertUnprocessable()->assertJsonValidationErrors('page');
        $privateList = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Private use'])
            ->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$privateList}/items", [
            'name' => 'Hidden reference', 'quantity' => '1', 'unit' => 'g',
        ])->assertCreated();
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?q=Hidden&usage=used')
            ->assertOk()->assertJsonCount(0, 'ingredients');
        $this->actingAs($admin, 'web')->getJson('/api/ingredients?usage=unknown')
            ->assertUnprocessable()->assertJsonValidationErrors('usage');
    }

    public function test_catalog_rename_collision_merge_and_referenced_delete_are_safe(): void
    {
        [$admin] = $this->members();
        $sourceId = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Coriander leaves'])->assertCreated()->json('ingredient.id');
        $targetId = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Cilantro'])->assertCreated()->json('ingredient.id');
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Merge'])->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'Coriander leaves', 'quantity' => '2', 'unit' => 'bunch',
        ])->assertCreated();
        $recipeId = (int) $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Coriander soup', 'instructions' => 'Cook.', 'servings' => 2, 'visibility' => 'private',
            'ingredients' => [['name' => 'Coriander leaves', 'quantity' => '10', 'unit' => 'g']],
        ])->assertCreated()->json('recipe.id');
        $pantryId = (int) $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'Coriander leaves', 'quantity' => '4.5', 'unit' => 'g', 'location' => 'Top shelf',
            'visibility' => 'private',
        ])->assertCreated()->json('item.id');

        $this->actingAs($admin, 'web')->patchJson("/api/ingredients/{$sourceId}", ['name' => 'CILANTRO'])
            ->assertStatus(409)->assertSee((string) $targetId);
        $this->actingAs($admin, 'web')->patchJson("/api/ingredients/{$sourceId}", [
            'name' => 'Coriander leaf', 'category' => 'Herbs',
        ])->assertOk()->assertJsonPath('ingredient.category', 'Herbs');
        $this->actingAs($admin, 'web')->getJson("/api/recipes/{$recipeId}")->assertOk()
            ->assertJsonPath('recipe.ingredients.0.name', 'Coriander leaf');
        $this->assertDatabaseHas('shopping_items', ['ingredient_id' => $sourceId, 'name' => 'Coriander leaf']);
        $this->actingAs($admin, 'web')->deleteJson("/api/ingredients/{$sourceId}")->assertStatus(409);
        $this->actingAs($admin, 'web')->postJson("/api/ingredients/{$sourceId}/merge", ['target_id' => $targetId])
            ->assertOk()->assertJsonPath('ingredient.id', $targetId);
        $this->assertDatabaseHas('shopping_items', ['ingredient_id' => $targetId, 'name' => 'Cilantro', 'quantity' => '2.000']);
        $this->assertDatabaseHas('recipe_ingredients', ['recipe_id' => $recipeId, 'ingredient_id' => $targetId, 'name' => 'Cilantro', 'quantity' => '10.0000', 'unit' => 'g']);
        $this->assertDatabaseHas('pantry_items', ['id' => $pantryId, 'ingredient_id' => $targetId, 'name' => 'Cilantro', 'quantity' => '4.500', 'unit' => 'g', 'location' => 'Top shelf']);
        $this->assertDatabaseMissing('ingredients', ['id' => $sourceId]);
        $this->actingAs($admin, 'web')->deleteJson("/api/ingredients/{$targetId}")->assertStatus(409);
        $unusedId = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Unused'])->assertCreated()->json('ingredient.id');
        $this->actingAs($admin, 'web')->deleteJson("/api/ingredients/{$unusedId}")->assertOk();
    }

    public function test_food_responses_use_the_catalog_name_for_referenced_ingredients(): void
    {
        [$admin] = $this->members();
        $recipeId = (int) $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Tomato salad', 'instructions' => 'Mix.', 'servings' => 2, 'visibility' => 'private',
            'ingredients' => [['name' => 'Old tomato name', 'quantity' => '2', 'unit' => 'g']],
        ])->assertCreated()->json('recipe.id');
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Shop'])
            ->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'Old tomato name', 'quantity' => '1', 'unit' => 'kg',
        ])->assertCreated();
        $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'Old tomato name', 'quantity' => '3', 'unit' => 'piece', 'visibility' => 'household',
        ])->assertCreated();
        $ingredientId = (int) DB::table('recipe_ingredients')->where('recipe_id', $recipeId)->value('ingredient_id');

        DB::table('ingredients')->where('id', $ingredientId)->update(['name' => 'Canonical tomato']);

        $this->actingAs($admin, 'web')->getJson('/api/recipes')->assertOk()
            ->assertJsonPath('recipes.0.ingredients.0.name', 'Canonical tomato');
        $this->actingAs($admin, 'web')->getJson("/api/shopping/lists/{$listId}")->assertOk()
            ->assertJsonPath('items.0.name', 'Canonical tomato');
        $this->actingAs($admin, 'web')->getJson('/api/pantry')->assertOk()
            ->assertJsonPath('items.0.name', 'Canonical tomato');

        DB::table('recipe_ingredients')->where('recipe_id', $recipeId)->update(['ingredient_id' => null, 'name' => 'Legacy recipe copy']);
        DB::table('shopping_items')->where('ingredient_id', $ingredientId)->update(['ingredient_id' => null, 'name' => 'Legacy shopping copy']);
        DB::table('pantry_items')->where('ingredient_id', $ingredientId)->update(['ingredient_id' => null, 'name' => 'Legacy pantry copy']);
        $this->actingAs($admin, 'web')->getJson("/api/recipes/{$recipeId}")->assertOk()
            ->assertJsonPath('recipe.ingredients.0.name', 'Legacy recipe copy');
        $this->actingAs($admin, 'web')->getJson("/api/shopping/lists/{$listId}")->assertOk()
            ->assertJsonPath('items.0.name', 'Legacy shopping copy');
        $this->actingAs($admin, 'web')->getJson('/api/pantry')->assertOk()
            ->assertJsonPath('items.0.name', 'Legacy pantry copy');
    }

    public function test_catalog_usage_counts_distinct_recipes_and_keeps_optional_modules_isolated(): void
    {
        [$admin] = $this->members();
        $recipeId = (int) $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Tomato salad', 'instructions' => 'Mix.', 'servings' => 2, 'visibility' => 'household',
            'ingredients' => [
                ['name' => 'Tomato', 'quantity' => '2', 'unit' => 'g'],
                ['name' => 'Tomato', 'quantity' => '1', 'unit' => 'g'],
            ],
        ])->assertCreated()->json('recipe.id');
        $ingredientId = (int) DB::table('recipe_ingredients')->where('recipe_id', $recipeId)->value('ingredient_id');
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Shop', 'visibility' => 'household'])
            ->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'Tomato', 'quantity' => '1', 'unit' => 'kg',
        ])->assertCreated();
        $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'Tomato', 'quantity' => '1', 'unit' => 'piece', 'visibility' => 'household',
        ])->assertCreated();

        $this->actingAs($admin, 'web')->getJson('/api/ingredients')->assertOk()
            ->assertJsonPath('ingredients.0.usage_counts.recipes', 1)
            ->assertJsonPath('ingredients.0.usage_counts.shopping', 1)
            ->assertJsonPath('ingredients.0.usage_counts.pantry', 1);

        app(ModuleManagementService::class)->setEnabled($admin, 'recipes', false);
        $this->actingAs($admin, 'web')->getJson('/api/ingredients')->assertOk()
            ->assertJsonPath('ingredients.0.usage_counts.recipes', null)
            ->assertJsonPath('ingredients.0.usage_counts.shopping', 1)
            ->assertJsonPath('ingredients.0.usage_counts.pantry', 1);
    }

    public function test_view_only_member_cannot_rename_catalog_ingredients(): void
    {
        [$admin, $member] = $this->members();
        foreach (['recipes', 'shopping', 'pantry'] as $module) {
            ModuleUserPermission::query()->where('user_id', $member->id)->where('module_key', $module)
                ->update(['can_create' => false, 'can_edit' => false, 'can_manage' => false]);
        }
        $ingredientId = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Salt'])
            ->assertCreated()->json('ingredient.id');

        $this->actingAs($member, 'web')->patchJson("/api/ingredients/{$ingredientId}", ['name' => 'Sea salt'])
            ->assertForbidden();
        $this->assertDatabaseHas('ingredients', ['id' => $ingredientId, 'name' => 'Salt']);
    }

    public function test_members_without_food_module_permissions_cannot_access_the_catalog(): void
    {
        [$admin, $unprivileged] = $this->members(false);
        $this->actingAs($unprivileged, 'web')->getJson('/api/ingredients')->assertForbidden();
        $this->actingAs($unprivileged, 'web')->postJson('/api/ingredients', ['name' => 'Salt'])->assertForbidden();
    }

    public function test_catalog_migration_backfills_existing_names_without_changing_quantities_or_units(): void
    {
        [$admin] = $this->members();
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Legacy'])->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => 'Apples', 'quantity' => '1.250', 'unit' => 'kg',
        ])->assertCreated();
        $shoppingItem = DB::table('shopping_items')->first();
        $recipeId = (int) $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Apple pie', 'instructions' => 'Bake.', 'servings' => 4, 'visibility' => 'private',
            'ingredients' => [['name' => ' apples ', 'quantity' => '2', 'unit' => 'g']],
        ])->assertCreated()->json('recipe.id');
        $pantryId = (int) $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'APPLES', 'quantity' => '3.500', 'unit' => 'piece', 'visibility' => 'private',
        ])->assertCreated()->json('item.id');
        $migration = require base_path('database/migrations/2026_11_30_000001_create_ingredient_catalog.php');

        $migration->down();
        $migration->up();

        $this->assertDatabaseHas('shopping_items', [
            'id' => $shoppingItem->id,
            'name' => 'Apples',
            'quantity' => '1.250',
            'unit' => 'kg',
        ]);
        $ingredientId = DB::table('shopping_items')->where('id', $shoppingItem->id)->value('ingredient_id');
        $this->assertNotNull($ingredientId);
        $this->assertSame($ingredientId, DB::table('recipe_ingredients')->where('recipe_id', $recipeId)->value('ingredient_id'));
        $this->assertSame($ingredientId, DB::table('pantry_items')->where('id', $pantryId)->value('ingredient_id'));
        $this->assertDatabaseHas('recipe_ingredients', ['recipe_id' => $recipeId, 'quantity' => '2.0000', 'unit' => 'g']);
        $this->assertDatabaseHas('pantry_items', ['id' => $pantryId, 'quantity' => '3.500', 'unit' => 'piece']);
        $this->assertDatabaseHas('ingredients', ['normalized_name' => 'apples']);
    }

    public function test_near_duplicate_report_is_dry_run_only(): void
    {
        [$admin] = $this->members();
        $first = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Tomate'])->assertCreated()->json('ingredient.id');
        $second = (int) $this->actingAs($admin, 'web')->postJson('/api/ingredients', ['name' => 'Tomaten'])->assertCreated()->json('ingredient.id');

        $this->artisan('ingredients:report')
            ->expectsOutputToContain('#'.$first.' Tomate | #'.$second.' Tomaten')
            ->expectsOutputToContain('Report only; no catalog entries were changed.')
            ->assertExitCode(0);
        $this->assertDatabaseCount('ingredients', 2);
    }

    /** @return array{User, User} */
    private function members(bool $grantAll = true): array
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);

        foreach (['recipes', 'shopping', 'pantry'] as $module) {
            ModuleUserPermission::query()->updateOrCreate(
                ['user_id' => $admin->id, 'module_key' => $module],
                ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => true],
            );
            app(ModuleManagementService::class)->setEnabled($admin, $module, true);
            ModuleUserPermission::query()->updateOrCreate(
                ['user_id' => $member->id, 'module_key' => $module],
                [
                    'can_view' => $grantAll,
                    'can_create' => $grantAll,
                    'can_edit' => $grantAll,
                    'can_manage' => false,
                ],
            );
        }

        return [$admin, $member];
    }
}
