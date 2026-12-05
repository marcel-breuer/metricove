<?php

namespace Tests\Feature;

use App\Models\HouseholdAuditEvent;
use App\Models\MeasurementUnit;
use App\Models\ModuleUserPermission;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Modules\ModuleManagementService;
use App\Services\Settings\MeasurementUnitSettings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MeasurementUnitSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_and_reset_household_measurement_units(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);

        $this->actingAs($admin, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => [' pcs ', 'g']])
            ->assertOk()->assertJsonPath('measurement_units.units', ['pcs', 'g'])->assertJsonPath('measurement_units.is_default', false);

        $this->assertSame(['unit_count' => 2], HouseholdAuditEvent::query()->where('action', 'household.measurement_units_changed')->sole()->details);
        $this->actingAs($admin, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => null])
            ->assertOk()->assertJsonPath('measurement_units.units', MeasurementUnitSettings::DEFAULTS)->assertJsonPath('measurement_units.is_default', true);
    }

    public function test_only_active_admins_can_update_units_and_guests_are_unauthenticated(): void
    {
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->actingAs($member, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => ['g']])->assertForbidden();
        auth('web')->logout();
        $this->patchJson('/api/admin/settings/measurement-units', ['units' => ['g']])->assertUnauthorized();
    }

    public function test_units_validation_rejects_empty_duplicates_case_collisions_and_values_over_40_characters(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        foreach ([[[], 'units'], [['g', ' G '], 'units.0'], [['TSP'], 'units.0'], [[str_repeat('x', 41)], 'units.0']] as [$units, $errorKey]) {
            $this->actingAs($admin, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => $units])
                ->assertUnprocessable()->assertJsonValidationErrors([$errorKey]);
        }
    }

    public function test_session_exposes_ordered_household_units_to_members_and_profile_ignores_legacy_field(): void
    {
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        MeasurementUnit::query()->delete();
        MeasurementUnit::query()->create(['key' => 'bunch', 'position' => 0]);
        MeasurementUnit::query()->create(['key' => 'can', 'position' => 1]);

        $this->actingAs($member, 'web')->getJson('/api/auth/session')->assertOk()
            ->assertJsonPath('household.measurement_units', ['bunch', 'can']);
        $this->actingAs($member, 'web')->patchJson('/api/profile', [
            'name' => $member->name, 'email' => $member->email, 'recipe_units' => ['private-unit'],
        ])->assertOk()->assertJsonMissingPath('user.recipe_units');
        $this->assertFalse(Schema::hasColumn('users', 'recipe_units'));
    }

    public function test_units_are_a_case_insensitive_primary_key_and_recipe_references_prevent_removal(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $recipe = Recipe::query()->create([
            'owner_user_id' => $admin->id, 'created_by_user_id' => $admin->id, 'is_private' => true,
            'title' => 'Test', 'instructions' => '', 'servings' => 2,
        ]);
        $recipe->ingredients()->create(['position' => 0, 'name' => 'Flour', 'quantity' => '200.0000', 'unit' => 'g']);

        $this->actingAs($admin, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => ['G']])
            ->assertUnprocessable()->assertJsonValidationErrors(['units.0']);
        $this->actingAs($admin, 'web')->patchJson('/api/admin/settings/measurement-units', ['units' => ['kg']])
            ->assertUnprocessable()->assertJsonValidationErrors(['units']);
        $this->actingAs($admin, 'web')->getJson('/api/admin/settings')->assertOk()
            ->assertJsonPath('measurement_units.in_use_counts.g', 1);
        $this->assertDatabaseHas('recipe_ingredients', ['unit' => 'g', 'quantity' => '200.0000']);

        try {
            DB::transaction(static function (): void {
                MeasurementUnit::query()->create(['key' => 'G', 'position' => 99]);
            });
            $this->fail('The lower-case unique index must reject case variants.');
        } catch (QueryException) {
            $this->assertDatabaseCount('measurement_units', count(MeasurementUnitSettings::DEFAULTS));
        }
    }

    public function test_recipe_unit_validation_rejects_units_not_in_household_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'recipes', true);
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $admin->id, 'module_key' => 'recipes'], ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => true]);
        $this->actingAs($admin, 'web')->postJson('/api/recipes', [
            'title' => 'Test', 'servings' => 2, 'ingredients' => [['name' => 'Flour', 'quantity' => '2', 'unit' => 'Prise']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['ingredients.0.unit']);
    }

    public function test_initial_migration_unions_legacy_lists_before_dropping_personal_lists(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->dropForeign(['unit']);
        });
        $migration = require database_path('migrations/2026_12_05_000001_create_measurement_units.php');
        $migration->down();
        $this->assertSame(MeasurementUnitSettings::DEFAULTS, json_decode(DB::table('users')->where('id', $admin->id)->value('recipe_units'), true));
        $this->assertSame(MeasurementUnitSettings::DEFAULTS, json_decode(DB::table('users')->where('id', $member->id)->value('recipe_units'), true));
        DB::table('users')->where('id', $admin->id)->update(['recipe_units' => json_encode([' cup ', ' Scoop ', 'G', 'SCOOP', '', 12])]);
        DB::table('users')->where('id', $member->id)->update(['recipe_units' => json_encode(['scoop', 'Custom', ' KG ', 'custom'])]);

        $migration->up();

        $this->assertSame([...MeasurementUnitSettings::DEFAULTS, 'Scoop', 'Custom'], app(MeasurementUnitSettings::class)->current());
        $this->assertFalse(Schema::hasColumn('users', 'recipe_units'));
    }

    public function test_initial_migration_preserves_recipe_units_without_profile_preferences(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $recipe = Recipe::query()->create([
            'owner_user_id' => $admin->id, 'created_by_user_id' => $admin->id, 'is_private' => true,
            'title' => 'Legacy recipe', 'instructions' => '', 'servings' => 2,
        ]);
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->dropForeign(['unit']);
        });
        $migration = require database_path('migrations/2026_12_05_000001_create_measurement_units.php');
        $migration->down();
        DB::table('users')->where('id', $admin->id)->update(['recipe_units' => null]);
        $ids = [];
        foreach ([['piece', '1.0000'], ['bunch', '2.5000'], ['Piece', '3.2500'], ['Custom unit', '4.0000']] as [$unit, $quantity]) {
            $ids[] = DB::table('recipe_ingredients')->insertGetId([
                'recipe_id' => $recipe->id, 'position' => count($ids), 'name' => 'Ingredient',
                'quantity' => $quantity, 'unit' => $unit,
            ]);
        }

        $migration->up();
        $move = require database_path('migrations/2026_12_05_000002_move_legacy_recipe_ingredient_units.php');
        $move->up();
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->foreign('unit')->references('key')->on('measurement_units')->restrictOnDelete()->cascadeOnUpdate();
        });

        $this->assertSame([...MeasurementUnitSettings::DEFAULTS, 'piece', 'bunch', 'Custom unit'], app(MeasurementUnitSettings::class)->current());
        foreach ($ids as $index => $id) {
            $this->assertDatabaseHas('recipe_ingredients', [
                'id' => $id, 'unit' => $index === 2 ? 'piece' : ['piece', 'bunch', 'Custom unit'][$index < 2 ? $index : 2],
                'quantity' => ['1.0000', '2.5000', '3.2500', '4.0000'][$index],
            ]);
        }
    }

    public function test_initial_migration_preserves_recipe_units_when_profile_preferences_column_is_absent(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $recipe = Recipe::query()->create([
            'owner_user_id' => $admin->id, 'created_by_user_id' => $admin->id, 'is_private' => true,
            'title' => 'Legacy recipe without profile units', 'instructions' => '', 'servings' => 2,
        ]);
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->dropForeign(['unit']);
        });
        $migration = require database_path('migrations/2026_12_05_000001_create_measurement_units.php');
        $migration->down();
        Schema::table('users', static function ($table): void {
            $table->dropColumn('recipe_units');
        });
        $ids = [];
        foreach ([['piece', '1.0000'], ['bunch', '2.5000']] as [$unit, $quantity]) {
            $ids[] = DB::table('recipe_ingredients')->insertGetId([
                'recipe_id' => $recipe->id, 'position' => count($ids), 'name' => 'Ingredient',
                'quantity' => $quantity, 'unit' => $unit,
            ]);
        }

        $migration->up();
        $move = require database_path('migrations/2026_12_05_000002_move_legacy_recipe_ingredient_units.php');
        $move->up();
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->foreign('unit')->references('key')->on('measurement_units')->restrictOnDelete()->cascadeOnUpdate();
        });

        $this->assertSame([...MeasurementUnitSettings::DEFAULTS, 'piece', 'bunch'], app(MeasurementUnitSettings::class)->current());
        $this->assertDatabaseHas('recipe_ingredients', ['id' => $ids[0], 'unit' => 'piece', 'quantity' => '1.0000']);
        $this->assertDatabaseHas('recipe_ingredients', ['id' => $ids[1], 'unit' => 'bunch', 'quantity' => '2.5000']);
    }

    public function test_initial_migration_rejects_overlong_legacy_units_without_dropping_them(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->dropForeign(['unit']);
        });
        $migration = require database_path('migrations/2026_12_05_000001_create_measurement_units.php');
        $migration->down();
        $legacy = str_repeat('x', 41);
        DB::table('users')->where('id', $admin->id)->update(['recipe_units' => json_encode([$legacy])]);

        try {
            $migration->up();
            $this->fail('Overlong legacy units must stop the migration before the source column is dropped.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('exceeds 40 characters', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('users', 'recipe_units'));
        $this->assertSame([$legacy], json_decode(DB::table('users')->where('id', $admin->id)->value('recipe_units'), true));
    }

    public function test_food_unit_migration_refuses_to_shrink_long_stored_values(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $unit = str_repeat('u', 40);
        $now = now();
        $listId = DB::table('shopping_lists')->insertGetId([
            'owner_user_id' => $admin->id, 'created_by_user_id' => $admin->id, 'is_private' => true,
            'name' => 'Long units', 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('shopping_items')->insert([
            'shopping_list_id' => $listId, 'created_by_user_id' => $admin->id, 'name' => 'Long unit',
            'quantity' => '1.000', 'unit' => $unit, 'sort_order' => 0, 'is_checked' => false, 'version' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $pantryId = DB::table('pantry_items')->insertGetId([
            'owner_user_id' => $admin->id, 'created_by_user_id' => $admin->id, 'is_private' => true,
            'name' => 'Long unit', 'quantity' => '1.000', 'unit' => $unit, 'version' => 1,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('pantry_stock_movements')->insert([
            'pantry_item_id' => $pantryId, 'actor_user_id' => $admin->id, 'movement_type' => 'initial',
            'quantity_before' => '0.000', 'quantity_delta' => '1.000', 'quantity_after' => '1.000', 'unit' => $unit,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        $migration = require database_path('migrations/2026_12_05_000004_widen_food_measurement_unit_columns.php');
        try {
            $migration->down();
            $this->fail('Rollback must refuse to narrow columns while long values remain.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('values longer than 32 characters exist', $exception->getMessage());
        }

        $this->assertSame($unit, DB::table('shopping_items')->value('unit'));
        $this->assertSame($unit, DB::table('pantry_items')->value('unit'));
        $this->assertSame($unit, DB::table('pantry_stock_movements')->value('unit'));
    }

    public function test_migration_preserves_existing_notes_while_adding_localized_review_markers(): void
    {
        $german = User::factory()->create(['language' => 'de']);
        $english = User::factory()->create(['language' => 'en']);
        $deRecipe = Recipe::query()->create(['owner_user_id' => $german->id, 'created_by_user_id' => $german->id, 'is_private' => true, 'title' => 'Alt', 'instructions' => '', 'servings' => 2]);
        $enRecipe = Recipe::query()->create(['owner_user_id' => $english->id, 'created_by_user_id' => $english->id, 'is_private' => true, 'title' => 'Old', 'instructions' => '', 'servings' => 2]);
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->dropForeign(['unit']);
        });
        $canonical = DB::table('recipe_ingredients')->insertGetId(['recipe_id' => $deRecipe->id, 'position' => 0, 'name' => 'Mehl', 'quantity' => '100.0000', 'unit' => 'g', 'note' => null]);
        $caseVariant = DB::table('recipe_ingredients')->insertGetId(['recipe_id' => $deRecipe->id, 'position' => 1, 'name' => 'Mehl', 'quantity' => '50.0000', 'unit' => 'G', 'note' => 'Keep note']);
        $bunch = DB::table('recipe_ingredients')->insertGetId(['recipe_id' => $deRecipe->id, 'position' => 2, 'name' => 'Koriander', 'quantity' => '1.0000', 'unit' => 'bunch', 'note' => null]);
        $custom = DB::table('recipe_ingredients')->insertGetId(['recipe_id' => $enRecipe->id, 'position' => 0, 'name' => 'Salz', 'quantity' => '1.0000', 'unit' => 'Prise', 'note' => 'to taste']);
        $overflow = DB::table('recipe_ingredients')->insertGetId(['recipe_id' => $enRecipe->id, 'position' => 1, 'name' => 'Pfeffer', 'quantity' => '1.0000', 'unit' => 'Prise', 'note' => str_repeat('x', 159)]);

        $migration = require database_path('migrations/2026_12_05_000002_move_legacy_recipe_ingredient_units.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('recipe_ingredients', ['id' => $canonical, 'unit' => 'g', 'quantity' => '100.0000', 'note' => null]);
        $this->assertDatabaseHas('recipe_ingredients', ['id' => $caseVariant, 'unit' => 'g', 'quantity' => '50.0000', 'note' => 'Keep note']);
        $this->assertDatabaseHas('recipe_ingredients', ['id' => $bunch, 'unit' => null, 'quantity' => '1.0000', 'note' => 'Einheit prüfen: Bund']);
        $this->assertDatabaseHas('recipe_ingredients', ['id' => $custom, 'unit' => null, 'quantity' => '1.0000', 'note' => 'to taste · Check unit: Prise']);
        $overflowNote = DB::table('recipe_ingredients')->where('id', $overflow)->value('note');
        $this->assertSame(str_repeat('x', 159).' · Check unit: Prise', $overflowNote);
        $this->assertGreaterThan(160, mb_strlen($overflowNote));
        $this->assertSame(MeasurementUnitSettings::DEFAULTS, app(MeasurementUnitSettings::class)->current());
        Schema::table('recipe_ingredients', static function ($table): void {
            $table->foreign('unit')->references('key')->on('measurement_units')->restrictOnDelete()->cascadeOnUpdate();
        });
    }
}
