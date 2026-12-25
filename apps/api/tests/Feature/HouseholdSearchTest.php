<?php

namespace Tests\Feature;

use App\Enums\ModuleCapability;
use App\Models\HouseholdSettings;
use App\Models\ModuleState;
use App\Models\ModuleUserPermission;
use App\Models\RecentItem;
use App\Models\Recipe;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HouseholdSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_returns_titles_visible_to_the_member_without_record_content(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grantNotes($admin);
        $this->grantNotes($owner);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);

        $noteId = (int) $this->actingAs($owner, 'web')->postJson('/api/notes', [
            'title' => 'Private weekend plan',
            'body' => 'secret medical detail',
        ])->assertCreated()->json('note.id');

        $this->actingAs($admin, 'web')->getJson('/api/search?q=weekend')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($owner, 'web')->getJson('/api/search?q=weekend')->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.type', 'notes')
            ->assertJsonPath('results.0.title', 'Private weekend plan')
            ->assertJsonPath('results.0.url', "/modules/notes/{$noteId}")
            ->assertJsonMissingPath('results.0.id')
            ->assertJsonMissingPath('results.0.body');

        $this->actingAs($owner, 'web')->getJson('/api/search?q=medical')->assertOk()->assertExactJson(['results' => []]);
    }

    public function test_search_skips_modules_the_member_cannot_view_and_validates_the_query(): void
    {
        $member = $this->member();

        $this->actingAs($member, 'web')->getJson('/api/search?q=tomato')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($member, 'web')->getJson('/api/search?q=x')->assertUnprocessable();
        $this->actingAs($member, 'web')->getJson('/api/search?q%5B%5D=tomato')->assertUnprocessable();
        $this->actingAs($member, 'web')->getJson('/api/search')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/search?q=tomato')->assertUnauthorized();
    }

    public function test_search_works_with_every_searchable_module_enabled(): void
    {
        $admin = $this->member(true);
        foreach (['tasks', 'notes', 'recipes', 'vehicles', 'utilities', 'tracking', 'shopping', 'pantry'] as $module) {
            ModuleUserPermission::query()->create(['user_id' => $admin->id, 'module_key' => $module, 'can_view' => true]);
            ModuleState::query()->create(['module_key' => $module, 'is_enabled' => true]);
        }
        Recipe::query()->create(['created_by_user_id' => $admin->id, 'is_private' => false, 'title' => 'Tomato soup', 'instructions' => 'Cook.', 'servings' => 2]);

        $this->actingAs($admin, 'web')->getJson('/api/search?q=tomato')->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.type', 'recipes')
            ->assertJsonPath('results.0.title', 'Tomato soup');
    }

    public function test_recent_search_routes_require_authentication_and_validate_module_names(): void
    {
        $member = $this->member();
        $this->actingAs($member, 'web')->getJson('/api/search/recent')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($member, 'web')->postJson('/api/search/recent', ['module' => 'unknown', 'title' => 'Private title', 'url' => '/modules/notes/1'])->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/search/recent')->assertUnauthorized();
        $this->postJson('/api/search/recent', [])->assertUnauthorized();
    }

    public function test_recent_records_are_member_scoped_deduplicated_capped_and_dropped_when_no_longer_visible(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $other = $this->member();
        foreach ([$admin, $owner, $other] as $member) {
            $this->grantNotes($member);
        }
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        $ids = [];
        foreach (range(1, 11) as $number) {
            $ids[$number] = (int) $this->actingAs($owner, 'web')->postJson('/api/notes', ['title' => "Recent note {$number}", 'body' => 'x'])->assertCreated()->json('note.id');
        }

        foreach ([1, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11] as $number) {
            $this->actingAs($owner, 'web')->postJson('/api/search/recent', [
                'module' => 'notes', 'title' => "Recent note {$number}", 'url' => "/modules/notes/{$ids[$number]}",
            ])->assertCreated();
        }
        $this->assertSame(10, RecentItem::query()->where('user_id', $owner->id)->count());
        $recent = $this->actingAs($owner, 'web')->getJson('/api/search/recent')->assertOk()->assertJsonCount(10, 'results')
            ->assertJsonPath('results.0.title', 'Recent note 11')->assertJsonMissingPath('results.0.id');
        $this->assertNotContains('Recent note 1', array_column($recent->json('results'), 'title'));

        // Another member never sees these and cannot plant a record they cannot view.
        $this->actingAs($other, 'web')->getJson('/api/search/recent')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($other, 'web')->postJson('/api/search/recent', [
            'module' => 'notes', 'title' => 'Recent note 11', 'url' => "/modules/notes/{$ids[11]}",
        ])->assertNotFound();
        $this->assertSame(0, RecentItem::query()->where('user_id', $other->id)->count());
        $this->actingAs($owner, 'web')->postJson('/api/search/recent', [
            'module' => 'notes', 'title' => 'Recent note 11', 'url' => '/modules/notes/999999',
        ])->assertNotFound();

        // Disabling the module hides the entries and removes the stale rows.
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', false);
        $this->actingAs($owner, 'web')->getJson('/api/search/recent')->assertOk()->assertExactJson(['results' => []]);
        $this->assertSame(0, RecentItem::query()->where('user_id', $owner->id)->count());
    }

    public function test_module_filter_accepts_repeated_modules_and_rejects_unknown_ones(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->grantNotes($admin);
        $this->grantNotes($owner);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        $this->actingAs($owner, 'web')->postJson('/api/notes', ['title' => 'Filter probe', 'body' => 'x'])->assertCreated();

        $this->actingAs($owner, 'web')->getJson('/api/search?q=probe&modules[]=notes&modules[]=tasks')->assertOk()->assertJsonCount(1, 'results');
        $this->actingAs($owner, 'web')->getJson('/api/search?q=probe&modules[]=tasks')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($owner, 'web')->getJson('/api/search?q=probe&modules[]=bogus')->assertUnprocessable();
    }

    public function test_search_respects_explicit_private_record_view_grants(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $viewer = $this->member();
        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', true);
        $this->grantModule($admin, 'vehicles', true);
        $this->grantModule($owner, 'vehicles', true, true);
        $this->grantModule($viewer, 'vehicles', true);

        $vehicleId = (int) $this->actingAs($owner, 'web')->postJson('/api/vehicles', [
            'name' => 'Private blue bicycle',
            'make' => 'Metricove',
            'model' => 'City',
            'fuel_type' => 'other',
            'odometer_unit' => 'km',
            'visibility' => 'private',
        ])->assertCreated()->json('vehicle.id');

        $access = app(ModuleAccessService::class);
        $access->grantPrivateResourceAccess($owner, Vehicle::query()->findOrFail($vehicleId), $viewer, ModuleCapability::View);

        $this->actingAs($viewer, 'web')->getJson('/api/search?q=bicycle')->assertOk()
            ->assertJsonPath('results.0.title', 'Private blue bicycle');
        $this->actingAs($admin, 'web')->getJson('/api/search?q=bicycle')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($viewer, 'web')->getJson('/api/search?q=bicycle&module=vehicles')->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.title', 'Private blue bicycle');
        $this->actingAs($viewer, 'web')->getJson('/api/search?q=bicycle&module=notes')->assertOk()->assertExactJson(['results' => []]);
        $this->actingAs($viewer, 'web')->getJson('/api/search?q=bicycle&module=unknown')->assertUnprocessable();
    }

    private function member(bool $admin = false): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create([
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'is_admin' => $admin,
            'is_active' => true,
        ]);
    }

    private function grantNotes(User $member): void
    {
        $this->grantModule($member, 'notes', true, true);
    }

    private function grantModule(User $member, string $module, bool $view, bool $manage = false): void
    {
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $member->id, 'module_key' => $module],
            ['can_view' => $view, 'can_create' => true, 'can_edit' => true, 'can_manage' => $manage],
        );
    }
}
