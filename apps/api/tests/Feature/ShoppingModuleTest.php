<?php

namespace Tests\Feature;

use App\Enums\ModuleCapability;
use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\User;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleManagementService;
use App\Services\Modules\ModuleStateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShoppingModuleTest extends TestCase
{
    use RefreshDatabase;

    private int $memberSequence = 0;

    public function test_shopping_runs_without_other_food_modules_and_restores_checked_items_with_history(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, true);

        $states = app(ModuleStateService::class);
        $this->assertFalse($states->isEnabled('recipes'));
        $this->assertFalse($states->isEnabled('meal_planning'));

        $list = $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Weekend shop'])
            ->assertCreated()->assertJsonPath('list.visibility', 'private')->assertJsonPath('list.can_add_items', true);
        $listId = (int) $list->json('list.id');
        $first = $this->addItem($owner, $listId, 'Apples', '1.5', 'kg')
            ->assertCreated()->assertJsonPath('item.quantity', '1.500')->assertJsonPath('item.unit', 'kg');
        $firstId = (int) $first->json('item.id');
        $second = $this->addItem($owner, $listId, 'Oat milk')
            ->assertCreated()->assertJsonPath('item.quantity', null)->assertJsonPath('item.unit', null);
        $secondId = (int) $second->json('item.id');

        $this->actingAs($owner, 'web')->postJson("/api/shopping/items/{$secondId}/move", [
            'expected_version' => 1, 'direction' => 'up',
        ])->assertOk();
        $this->actingAs($owner, 'web')->getJson("/api/shopping/lists/{$listId}")
            ->assertOk()->assertJsonPath('items.0.name', 'Oat milk')->assertJsonPath('items.1.name', 'Apples');

        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$firstId}/checked", [
            'expected_version' => 2, 'checked' => true,
        ])->assertOk()->assertJsonPath('item.is_checked', true)->assertJsonPath('item.version', 3);
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$firstId}/checked", [
            'expected_version' => 2, 'checked' => false,
        ])->assertStatus(409);
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$firstId}/checked", [
            'expected_version' => 3, 'checked' => false,
        ])->assertOk()->assertJsonPath('item.is_checked', false)->assertJsonPath('item.version', 4);
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$firstId}", [
            'expected_version' => 3, 'name' => 'Stale item update',
        ])->assertStatus(409);
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$firstId}", [
            'expected_version' => 4, 'name' => 'Green apples',
        ])->assertOk()->assertJsonPath('item.name', 'Green apples')->assertJsonPath('item.version', 5);

        $this->addItem($owner, $listId, 'Missing unit', '2', null)->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->addItem($owner, $listId, 'Zero quantity', '0', 'kg')->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->actingAs($owner, 'web')->deleteJson("/api/shopping/items/{$secondId}")->assertOk();
        $history = $this->actingAs($owner, 'web')->getJson("/api/shopping/lists/{$listId}/history")->assertOk()->json('events');
        $types = collect($history)->pluck('type');
        $this->assertContains('item_checked', $types);
        $this->assertContains('item_unchecked', $types);
        $this->assertContains('item_reordered', $types);
        $this->assertNotContains('item_deleted', $types);
        $this->assertNotContains($secondId, collect($history)->pluck('item_id'));
        $this->assertSoftDeleted('shopping_items', ['id' => $secondId]);
        $this->assertDatabaseHas('shopping_items', ['id' => $firstId, 'is_checked' => false, 'quantity' => '1.500']);
    }

    public function test_custom_units_up_to_forty_characters_are_preserved(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        $this->enable($admin, true);
        $listId = (int) $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Long unit'])->assertCreated()->json('list.id');
        foreach ([str_repeat('u', 33), str_repeat('v', 40)] as $unit) {
            $item = $this->addItem($owner, $listId, 'Long unit item', '1', $unit)->assertCreated()->assertJsonPath('item.unit', $unit);
            $this->assertDatabaseHas('shopping_items', ['id' => $item->json('item.id'), 'unit' => $unit]);
            $this->actingAs($owner, 'web')->patchJson('/api/shopping/items/'.$item->json('item.id'), [
                'expected_version' => 1, 'unit' => $unit,
            ])->assertOk()->assertJsonPath('item.unit', $unit);
        }
    }

    public function test_private_lists_and_activity_require_ownership_or_exact_resource_grants(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $viewer = $this->member();
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->grant($viewer, ['view' => true, 'edit' => true]);
        $this->enable($admin, true);
        $listId = (int) $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', [
            'name' => 'Private supplies',
        ])->assertCreated()->json('list.id');
        $itemId = (int) $this->addItem($owner, $listId, 'Private tea')->assertCreated()->json('item.id');

        $this->actingAs($admin, 'web')->getJson('/api/shopping/lists')->assertOk()->assertJsonCount(0, 'lists');
        $this->actingAs($admin, 'web')->getJson("/api/shopping/lists/{$listId}")->assertNotFound();
        $this->actingAs($viewer, 'web')->getJson('/api/shopping/lists')->assertOk()->assertJsonCount(0, 'lists');

        $list = ShoppingList::query()->findOrFail($listId);
        $access = app(ModuleAccessService::class);
        $access->grantPrivateResourceAccess($owner, $list, $viewer, ModuleCapability::View);
        $this->actingAs($viewer, 'web')->getJson('/api/shopping/lists')->assertOk()
            ->assertJsonCount(1, 'lists')->assertJsonPath('lists.0.can_edit', false);
        $this->actingAs($viewer, 'web')->getJson("/api/shopping/lists/{$listId}/history")->assertOk();
        $this->actingAs($viewer, 'web')->patchJson("/api/shopping/items/{$itemId}", [
            'expected_version' => 1, 'name' => 'No edit grant',
        ])->assertNotFound();

        $access->grantPrivateResourceAccess($owner, $list, $viewer, ModuleCapability::Edit);
        $this->actingAs($viewer, 'web')->getJson('/api/shopping/lists')->assertOk()->assertJsonPath('lists.0.can_edit', true);
        $this->actingAs($viewer, 'web')->patchJson("/api/shopping/items/{$itemId}", [
            'expected_version' => 1, 'name' => 'Shared by exact edit grant',
        ])->assertOk()->assertJsonPath('item.name', 'Shared by exact edit grant');
        $this->actingAs($admin, 'web')->getJson('/api/shopping/lists')->assertOk()->assertJsonCount(0, 'lists');
    }

    public function test_checked_items_are_added_to_pantry_only_after_an_authorized_explicit_request(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'pantry', true);
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $owner->id, 'module_key' => 'pantry'],
            ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => false],
        );

        $listId = (int) $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Groceries'])
            ->assertCreated()->json('list.id');
        $itemId = (int) $this->addItem($owner, $listId, 'Oat milk')->assertCreated()->json('item.id');

        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 1, 'checked' => true,
        ])->assertOk()->assertJsonPath('item.pantry_received', false)->assertJsonPath('item.version', 2);
        $this->assertDatabaseCount('pantry_items', 0);

        $this->actingAs($owner, 'web')->postJson("/api/shopping/items/{$itemId}/pantry-receipt", [
            'expected_version' => 2,
        ])->assertOk()->assertJsonPath('item.pantry_received', true)->assertJsonPath('item.version', 3);
        $this->assertDatabaseHas('pantry_items', [
            'owner_user_id' => $owner->id, 'is_private' => true, 'name' => 'Oat milk', 'quantity' => '1.000', 'unit' => 'piece',
        ]);

        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 3, 'checked' => false,
        ])->assertOk()->assertJsonPath('item.pantry_received', true);
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 4, 'checked' => true,
        ])->assertOk()->assertJsonPath('item.pantry_received', true);
        $this->assertDatabaseCount('pantry_items', 1);
    }

    public function test_pantry_receipt_requires_checked_item_and_pantry_create_permission(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'pantry', true);
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $owner->id, 'module_key' => 'pantry'],
            ['can_view' => true, 'can_create' => false, 'can_edit' => true, 'can_manage' => false],
        );
        $listId = (int) $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Groceries'])
            ->assertCreated()->json('list.id');
        $itemId = (int) $this->addItem($owner, $listId, 'Rice')->assertCreated()->json('item.id');
        $this->actingAs($owner, 'web')->postJson("/api/shopping/items/{$itemId}/pantry-receipt", [
            'expected_version' => 1,
        ])->assertUnprocessable();
        $this->actingAs($owner, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 1, 'checked' => true,
        ])->assertOk();
        $this->actingAs($owner, 'web')->postJson("/api/shopping/items/{$itemId}/pantry-receipt", [
            'expected_version' => 2,
        ])->assertForbidden();
        $this->assertDatabaseCount('pantry_items', 0);
    }

    public function test_household_list_allows_members_with_item_edit_but_not_view_only_members(): void
    {
        $admin = $this->member(true);
        $editor = $this->member();
        $reader = $this->member();
        $this->enable($admin, true);
        $this->grant($admin, ['view' => true, 'manage' => true]);
        $this->grant($editor, ['view' => true, 'create' => true, 'edit' => true]);
        $this->grant($reader, ['view' => true]);

        $this->actingAs($editor, 'web')->postJson('/api/shopping/lists', [
            'name' => 'Unauthorized shared list', 'visibility' => 'household',
        ])->assertForbidden();
        $list = $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', [
            'name' => 'Household groceries', 'visibility' => 'household',
        ])->assertCreated()->assertJsonPath('list.can_edit', true);
        $listId = (int) $list->json('list.id');
        $itemId = (int) $this->addItem($editor, $listId, 'Bread', '2', 'loaves')
            ->assertCreated()->assertJsonPath('item.can_edit', true)->json('item.id');

        $this->actingAs($reader, 'web')->getJson("/api/shopping/lists/{$listId}")
            ->assertOk()->assertJsonPath('list.can_edit', false)->assertJsonCount(1, 'items');
        $this->actingAs($reader, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 1, 'checked' => true,
        ])->assertForbidden();
        $this->actingAs($admin, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 1, 'checked' => true,
        ])->assertOk()->assertJsonPath('item.is_checked', true);
        $this->actingAs($editor, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 2, 'checked' => false,
        ])->assertOk()->assertJsonPath('item.is_checked', false);
    }

    public function test_disabling_shopping_blocks_api_and_preserves_lists_items_and_history(): void
    {
        $admin = $this->member(true);
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, true);
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', [
            'name' => 'Saved for later',
        ])->assertCreated()->json('list.id');
        $itemId = (int) $this->addItem($admin, $listId, 'Pasta')->assertCreated()->json('item.id');

        $this->enable($admin, false);
        $this->actingAs($admin, 'web')->getJson('/api/shopping/lists')->assertNotFound();
        $this->actingAs($admin, 'web')->patchJson("/api/shopping/items/{$itemId}/checked", [
            'expected_version' => 1, 'checked' => true,
        ])->assertNotFound();
        $this->assertDatabaseHas('shopping_lists', ['id' => $listId, 'name' => 'Saved for later']);
        $this->assertDatabaseHas('shopping_items', ['id' => $itemId, 'name' => 'Pasta']);
        $this->assertDatabaseHas('shopping_list_events', ['shopping_list_id' => $listId, 'event_type' => 'item_added']);

        $this->enable($admin, true);
        $this->actingAs($admin, 'web')->getJson("/api/shopping/lists/{$listId}")
            ->assertOk()->assertJsonPath('items.0.name', 'Pasta');
    }

    public function test_category_suggestions_and_versioned_undo_follow_live_items(): void
    {
        $owner = $this->member(true);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        $this->enable($owner, true);
        $this->actingAs($owner, 'web');
        $list = $this->postJson('/api/shopping/lists', ['name' => 'Groceries'])->assertCreated()->json('list.id');
        $otherList = $this->postJson('/api/shopping/lists', ['name' => 'Other groceries'])->assertCreated()->json('list.id');
        $this->postJson("/api/shopping/lists/{$otherList}/items", ['name' => 'Flour', 'category' => 'Baking'])->assertCreated();
        $id = $this->postJson("/api/shopping/lists/{$list}/items", ['name' => 'Beans', 'category' => '  Dry   goods  '])
            ->assertCreated()->assertJsonPath('item.category', 'Dry goods')->json('item.id');
        $this->postJson("/api/shopping/lists/{$list}/items", ['name' => 'Overlong category', 'category' => str_repeat('a', 41)])
            ->assertUnprocessable()->assertJsonValidationErrors('category');
        $path = "/api/shopping/items/{$id}";
        $this->patchJson($path, ['expected_version' => 1, 'category' => ''])
            ->assertOk()->assertJsonPath('item.category', null);
        $this->patchJson($path, ['expected_version' => 2, 'category' => 'Canned'])
            ->assertOk()->assertJsonPath('item.category', 'Canned');
        $this->getJson("/api/shopping/lists/{$list}")
            ->assertOk()->assertJsonPath('list.categories', ['Canned'])->assertJsonPath('list.item_count', 1);

        $version = $this->deleteJson($path)->assertOk()->assertJsonPath('deleted_version', 4)->json('deleted_version');
        $this->getJson("/api/shopping/lists/{$list}")
            ->assertOk()->assertJsonPath('list.categories', [])->assertJsonPath('list.item_count', 0)
            ->assertJsonPath('list.open_item_count', 0)->assertJsonCount(0, 'items');
        $this->getJson("/api/shopping/lists/{$list}/history")->assertOk()->assertJsonCount(1, 'events');
        $this->patchJson($path, ['expected_version' => $version, 'category' => 'Hidden'])->assertNotFound();
        $this->postJson("{$path}/restore", ['expected_version' => $version])
            ->assertOk()->assertJsonPath('item.category', 'Canned')->assertJsonPath('item.version', 5);
        $this->getJson("/api/shopping/lists/{$list}/history")->assertOk()
            ->assertJsonPath('events.0.type', 'item_restored')->assertJsonPath('events.0.after.category', 'Canned');
        $this->deleteJson($path)->assertOk()->assertJsonPath('deleted_version', 6);
        $this->postJson("{$path}/restore", ['expected_version' => $version])->assertConflict();
        $this->assertSoftDeleted('shopping_items', ['id' => $id]);
    }

    public function test_deleted_items_require_the_same_permissions_to_restore_as_to_delete(): void
    {
        $owner = $this->member(true);
        $reader = $this->member();
        $otherEditor = $this->member();
        $this->enable($owner, true);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->grant($reader, ['view' => true]);
        $this->grant($otherEditor, ['view' => true, 'edit' => true]);
        $this->actingAs($owner, 'web');
        $private = $this->postJson('/api/shopping/lists', ['name' => 'Private'])->assertCreated()->json('list.id');
        $shared = $this->postJson('/api/shopping/lists', ['name' => 'Shared', 'visibility' => 'household'])->assertCreated()->json('list.id');
        $privateId = $this->addItem($owner, $private, 'Tea')->assertCreated()->json('item.id');
        $sharedId = $this->addItem($owner, $shared, 'Coffee')->assertCreated()->json('item.id');
        $this->deleteJson("/api/shopping/items/{$privateId}")->assertOk();
        $this->deleteJson("/api/shopping/items/{$sharedId}")->assertOk();

        $payload = ['expected_version' => 2];
        $this->actingAs($otherEditor, 'web')->postJson("/api/shopping/items/{$privateId}/restore", $payload)->assertNotFound();
        $this->actingAs($reader, 'web')->postJson("/api/shopping/items/{$sharedId}/restore", $payload)->assertForbidden();
        $this->enable($owner, false);
        $this->actingAs($owner, 'web')->postJson("/api/shopping/items/{$privateId}/restore", $payload)->assertNotFound();
        $this->enable($owner, true);
        $this->actingAs($otherEditor, 'web')->postJson("/api/shopping/items/{$sharedId}/restore", $payload)->assertOk();
        $this->assertSoftDeleted('shopping_items', ['id' => $privateId]);
    }

    public function test_prune_permanently_removes_only_expired_deleted_items(): void
    {
        $owner = $this->member(true);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        $this->enable($owner, true);
        $list = $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Groceries'])->assertCreated()->json('list.id');
        $old = $this->addItem($owner, $list, 'Old')->assertCreated()->json('item.id');
        $new = $this->addItem($owner, $list, 'New')->assertCreated()->json('item.id');
        $active = $this->addItem($owner, $list, 'Active')->assertCreated()->json('item.id');
        $this->deleteJson("/api/shopping/items/{$old}")->assertOk();
        $this->deleteJson("/api/shopping/items/{$new}")->assertOk();
        ShoppingItem::withTrashed()->whereKey($old)->update(['deleted_at' => now()->subDays(31)]);

        $this->artisan('shopping:prune-deleted-items')->expectsOutput('Pruned 1 deleted shopping items.')->assertSuccessful();
        $this->assertDatabaseMissing('shopping_items', ['id' => $old]);
        $this->assertSoftDeleted('shopping_items', ['id' => $new]);
        $this->assertDatabaseHas('shopping_items', ['id' => $active, 'deleted_at' => null]);
        $this->postJson("/api/shopping/items/{$old}/restore", ['expected_version' => 2])->assertNotFound();
        $this->getJson("/api/shopping/lists/{$list}/history")->assertOk()->assertJsonCount(2, 'events');
    }

    private function addItem(User $member, int $listId, string $name, ?string $quantity = null, ?string $unit = null)
    {
        return $this->actingAs($member, 'web')->postJson("/api/shopping/lists/{$listId}/items", [
            'name' => $name, 'quantity' => $quantity, 'unit' => $unit,
        ]);
    }

    public function test_showing_a_list_loads_who_checked_items_in_one_query(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, true);
        $listId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Weekly'])->assertCreated()->json('list.id');
        $addChecked = fn (int $order) => ShoppingItem::query()->create([
            'shopping_list_id' => $listId, 'created_by_user_id' => $admin->id, 'name' => "Item {$order}", 'sort_order' => $order,
            'is_checked' => true, 'checked_at' => now(), 'checked_by_user_id' => $this->member()->id, 'version' => 1,
        ]);
        $queries = function () use ($listId): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/shopping/lists/{$listId}")->assertOk()->assertJsonPath('items.0.checked_by', fn (?string $name): bool => $name !== null);

            return count(DB::getQueryLog());
        };

        $addChecked(1);
        $one = $queries();
        $addChecked(2);
        $addChecked(3);

        $this->assertSame($one, $queries());
    }

    private function member(bool $admin = false): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);
        $this->memberSequence++;

        return User::factory()->create([
            'name' => 'Shopping Member '.$this->memberSequence,
            'email' => 'shopping-'.$this->memberSequence.'@example.test',
            'is_admin' => $admin,
            'is_active' => true,
        ]);
    }

    /** @param array{view?: bool, create?: bool, edit?: bool, manage?: bool} $capabilities */
    private function grant(User $member, array $capabilities): void
    {
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $member->id, 'module_key' => 'shopping'],
            [
                'can_view' => $capabilities['view'] ?? false,
                'can_create' => $capabilities['create'] ?? false,
                'can_edit' => $capabilities['edit'] ?? false,
                'can_manage' => $capabilities['manage'] ?? false,
            ],
        );
    }

    private function enable(User $admin, bool $enabled): void
    {
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', $enabled);
    }
}
