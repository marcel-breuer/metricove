<?php

namespace App\Services\Shopping;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\HouseholdSettings;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\ShoppingListEvent;
use App\Models\User;
use App\Services\Ingredients\IngredientCatalogService;
use App\Services\Modules\ModuleAccessService;
use App\Services\Pantry\PantryQuantity;
use App\Services\Pantry\PantryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ShoppingService
{
    private const MODULE = 'shopping';

    public function __construct(
        private readonly ModuleAccessService $access,
        private readonly PantryService $pantry,
        private readonly IngredientCatalogService $ingredients,
    ) {}

    /** @return list<array<string, mixed>> */
    public function index(User $actor): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);

        return $this->withCounts($this->visibleLists($actor, [ModuleCapability::View], ShoppingList::query()))
            ->orderByDesc('updated_at')->orderBy('name')->orderBy('id')->limit(100)->get()
            ->map(fn (ShoppingList $list): array => $this->presentList($actor, $list))
            ->all();
    }

    /** @return array{list: array<string, mixed>, items: list<array<string, mixed>>} */
    public function show(User $actor, int $listId): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $list = $this->withCounts($this->visibleLists($actor, [ModuleCapability::View], ShoppingList::query()))
            ->whereKey($listId)->firstOrFail();
        $canEdit = $this->canUse($actor, $list, ModuleCapability::Edit);
        $items = $list->items()->with(['ingredient', 'checkedBy'])->orderBy('is_checked')->orderBy('sort_order')->orderBy('id')->get();

        return [
            'list' => $this->presentList($actor, $list, $canEdit),
            'items' => $items->map(fn (ShoppingItem $item): array => $this->presentItem($item, $canEdit))->all(),
        ];
    }

    public function mealSuggestionListVersion(User $actor, int $listId): int
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $list = $this->visibleLists($actor, [ModuleCapability::View], ShoppingList::query())
            ->whereKey($listId)->firstOrFail();
        $this->authorizeListCapability($actor, $list, ModuleCapability::View);
        $this->authorizeListCapability($actor, $list, ModuleCapability::Create);

        return (int) $list->version;
    }

    /** @param list<array{name: string, quantity: string, unit: string, ingredient_id?: int|null}> $suggestions
     * @return list<array<string, mixed>>
     */
    public function addSuggestedItems(User $actor, int $listId, int $expectedVersion, array $suggestions): array
    {
        $normalized = [];

        foreach ($suggestions as $index => $suggestion) {
            $name = is_string($suggestion['name'] ?? null) ? trim($suggestion['name']) : '';
            if ($name === '' || mb_strlen($name) > 180) {
                throw ValidationException::withMessages(["suggestion_ids.{$index}" => 'A suggested item name is not valid.']);
            }

            $quantity = ShoppingQuantity::normalize($suggestion['quantity'] ?? null, $suggestion['unit'] ?? null);
            $normalized[] = ['name' => $name, 'ingredient_id' => isset($suggestion['ingredient_id']) ? (int) $suggestion['ingredient_id'] : null, ...$quantity];
        }

        [$items, $canEdit] = DB::transaction(function () use ($actor, $listId, $expectedVersion, $normalized): array {
            $list = $this->findListForMutation($actor, $listId, [ModuleCapability::Create, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::View);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Create);
            $this->assertVersion($list->version, $expectedVersion, 'The shopping list changed. Review the meal suggestions again.');

            $sortOrder = ((int) $list->items()->withTrashed()->max('sort_order')) + 100;
            $created = [];
            foreach ($normalized as $suggestion) {
                $ingredient = $this->ingredients->findOrCreate($actor, $suggestion['name'], $suggestion['ingredient_id']);
                $item = $list->items()->create([
                    'created_by_user_id' => $actor->id,
                    'ingredient_id' => $ingredient->id,
                    'name' => $ingredient->name,
                    'quantity' => $suggestion['quantity'],
                    'unit' => $suggestion['unit'],
                    'sort_order' => $sortOrder,
                    'is_checked' => false,
                    'version' => 1,
                ]);
                $sortOrder += 100;
                $created[] = $item;
                $this->recordEvent($list, $item, $actor, 'item_added', null, $this->itemSnapshot($item));
            }

            $this->bumpList($list);

            return [$created, $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return array_map(fn (ShoppingItem $item): array => $this->presentItem($item, $canEdit), $items);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createList(User $actor, array $data): array
    {
        $private = $data['visibility'] === 'private';
        $list = DB::transaction(function () use ($actor, $data, $private): ShoppingList {
            if ($private) {
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Create);
            } else {
                $this->authorizeSharedManagement($actor);
            }

            $list = ShoppingList::query()->create([
                'owner_user_id' => $private ? $actor->id : null,
                'created_by_user_id' => $actor->id,
                'is_private' => $private,
                'name' => trim($data['name']),
                'version' => 1,
            ]);
            $this->recordEvent($list, null, $actor, 'list_created', null, $this->listSnapshot($list));

            return $list;
        }, 3);

        return $this->presentList($actor, $this->withCounts(ShoppingList::query())->findOrFail($list->id));
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateList(User $actor, int $listId, array $data): array
    {
        $list = DB::transaction(function () use ($actor, $listId, $data): ShoppingList {
            $list = $this->findListForMutation($actor, $listId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->assertVersion($list->version, (int) $data['expected_version'], 'This shopping list changed since it was loaded. Refresh it and retry.');
            $before = $this->listSnapshot($list);
            $list->name = trim($data['name']);
            $list->version++;
            $list->save();
            $this->recordEvent($list, null, $actor, 'list_renamed', $before, $this->listSnapshot($list));

            return $list->fresh();
        }, 3);

        return $this->presentList($actor, $this->withCounts(ShoppingList::query())->findOrFail($list->id));
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createItem(User $actor, int $listId, array $data): array
    {
        $quantity = ShoppingQuantity::normalize($data['quantity'] ?? null, $data['unit'] ?? null);
        [$item, $canEdit] = DB::transaction(function () use ($actor, $listId, $data, $quantity): array {
            $list = $this->findListForMutation($actor, $listId, [ModuleCapability::Create, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Create);
            $ingredient = $this->ingredients->findOrCreate($actor, $data['name'], isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : null);
            $item = $this->appendItem($list, $actor, $ingredient->id, $ingredient->name, $quantity['quantity'], $quantity['unit'], $this->normalizeCategory($data['category'] ?? null));

            return [$item, $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return $this->presentItem($item, $canEdit);
    }

    public function automationDestination(User $actor, int $listId): ShoppingList
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $list = $this->findListForMutation($actor, $listId, [ModuleCapability::Create, ModuleCapability::Manage]);
        $this->authorizeListCapability($actor, $list, ModuleCapability::Create);

        return $list;
    }

    /** Add free text without publishing the name to the household ingredient catalogue. */
    public function addAutomationItem(User $actor, int $listId, string $name): void
    {
        DB::transaction(function () use ($actor, $listId, $name): void {
            $list = $this->automationDestination($actor, $listId);
            if ($list->items()->where('is_checked', false)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                return;
            }

            $this->appendItem($list, $actor, null, $name, null, null);
        }, 3);
    }

    /** @return array{item: array<string, mixed>, added: bool} */
    public function suggestPantryItem(User $actor, int $pantryItemId, int $listId): array
    {
        return DB::transaction(function () use ($actor, $pantryItemId, $listId): array {
            $pantryItem = $this->pantry->visibleItemForShoppingSuggestion($actor, $pantryItemId);
            $list = $this->findListForMutation($actor, $listId, [ModuleCapability::Create, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Create);

            if ($pantryItem->min_quantity === null) {
                throw ValidationException::withMessages(['pantry_item' => 'This item has no minimum quantity.']);
            }

            $quantity = PantryQuantity::subtract((string) $pantryItem->min_quantity, (string) $pantryItem->quantity);
            if ($quantity === null || PantryQuantity::compare($quantity, '0.000') <= 0) {
                throw ValidationException::withMessages(['pantry_item' => 'This pantry item is not below its minimum quantity.']);
            }

            $name = $pantryItem->ingredient->name ?? $pantryItem->name;
            $existing = $list->items()->where('is_checked', false)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orderBy('id')->first();
            if ($existing instanceof ShoppingItem) {
                return ['item' => $this->presentItem($existing, $this->canUse($actor, $list, ModuleCapability::Edit)), 'added' => false];
            }

            $item = $this->appendItem($list, $actor, $pantryItem->ingredient_id, $name, $quantity, $pantryItem->unit);

            return ['item' => $this->presentItem($item, $this->canUse($actor, $list, ModuleCapability::Edit)), 'added' => true];
        }, 3);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function updateItem(User $actor, int $itemId, array $data): array
    {
        [$item, $canEdit] = DB::transaction(function () use ($actor, $itemId, $data): array {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->assertVersion($item->version, (int) $data['expected_version'], 'This shopping item changed since it was loaded. Refresh it and retry.');
            $before = $this->itemSnapshot($item);
            $changed = false;

            if (array_key_exists('name', $data) || array_key_exists('ingredient_id', $data)) {
                $ingredient = $this->ingredients->findOrCreate($actor, $data['name'] ?? $item->name, isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : null);
                if ($ingredient->id !== $item->ingredient_id || $ingredient->name !== $item->name) {
                    $item->ingredient_id = $ingredient->id;
                    $item->name = $ingredient->name;
                    $changed = true;
                }
            }
            if (array_key_exists('quantity', $data) || array_key_exists('unit', $data)) {
                $quantity = ShoppingQuantity::normalize(
                    array_key_exists('quantity', $data) ? $data['quantity'] : ($item->quantity === null ? null : (string) $item->quantity),
                    array_key_exists('unit', $data) ? $data['unit'] : $item->unit,
                );
                if ($quantity['quantity'] !== ($item->quantity === null ? null : (string) $item->quantity)
                    || $quantity['unit'] !== $item->unit) {
                    $item->quantity = $quantity['quantity'];
                    $item->unit = $quantity['unit'];
                    $changed = true;
                }
            }
            if (array_key_exists('category', $data)) {
                $category = $this->normalizeCategory($data['category']);
                if ($category !== $item->category) {
                    $item->category = $category;
                    $changed = true;
                }
            }

            $eventType = 'item_updated';
            if (array_key_exists('sort_order', $data) && (int) $data['sort_order'] !== $item->sort_order) {
                $item->sort_order = (int) $data['sort_order'];
                $eventType = $changed ? 'item_updated' : 'item_reordered';
                $changed = true;
            }

            if ($changed) {
                $item->version++;
                $item->save();
                $this->bumpList($list);
                $this->recordEvent($list, $item, $actor, $eventType, $before, $this->itemSnapshot($item));
            }

            return [$item->fresh(), $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return $this->presentItem($item, $canEdit);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function setChecked(User $actor, int $itemId, array $data): array
    {
        [$item, $canEdit] = DB::transaction(function () use ($actor, $itemId, $data): array {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->assertVersion($item->version, (int) $data['expected_version'], 'This shopping item changed since it was loaded. Refresh it and retry.');
            $checked = (bool) $data['checked'];

            if ($item->is_checked === $checked) {
                return [$item, $this->canUse($actor, $list, ModuleCapability::Edit)];
            }

            $before = $this->itemSnapshot($item);
            $item->is_checked = $checked;
            $item->checked_at = $checked ? now() : null;
            $item->checked_by_user_id = $checked ? $actor->id : null;
            $item->version++;
            $item->save();
            $this->bumpList($list);
            $this->recordEvent($list, $item, $actor, $checked ? 'item_checked' : 'item_unchecked', $before, $this->itemSnapshot($item));

            return [$item->fresh(), $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return $this->presentItem($item, $canEdit);
    }

    /** Transfer one checked shopping item to the actor's private pantry after an explicit request. */
    public function receiveCheckedItem(User $actor, int $itemId, int $expectedVersion): array
    {
        [$item, $canEdit] = DB::transaction(function () use ($actor, $itemId, $expectedVersion): array {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->assertVersion($item->version, $expectedVersion, 'This shopping item changed since it was loaded. Refresh it and retry.');

            if (! $item->is_checked) {
                throw ValidationException::withMessages(['item' => 'Check off this item before adding it to the pantry.']);
            }
            $this->access->authorize($actor, 'pantry', ModuleCapability::Create);
            if ($item->pantry_received_at === null) {
                $before = $this->itemSnapshot($item);
                $this->pantry->receiveShoppingPurchase($actor, $item);
                $item->pantry_received_at = now();
                $item->version++;
                $item->save();
                $this->bumpList($list);
                $this->recordEvent($list, $item, $actor, 'item_added_to_pantry', $before, $this->itemSnapshot($item));
            }

            return [$item->fresh(), $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return $this->presentItem($item, $canEdit);
    }

    public function moveItem(User $actor, int $itemId, array $data): void
    {
        DB::transaction(function () use ($actor, $itemId, $data): void {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->assertVersion($item->version, (int) $data['expected_version'], 'This shopping item changed since it was loaded. Refresh it and retry.');
            $items = $list->items()->where('is_checked', $item->is_checked)->where('category', $item->category)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
            $position = $items->search(fn (ShoppingItem $candidate): bool => $candidate->id === $item->id);
            $neighborPosition = $data['direction'] === 'up' ? $position - 1 : $position + 1;
            if ($position === false || ! $items->has($neighborPosition)) {
                return;
            }

            $neighbor = $items->get($neighborPosition);
            $itemBefore = $this->itemSnapshot($item);
            $neighborBefore = $this->itemSnapshot($neighbor);
            [$item->sort_order, $neighbor->sort_order] = [$neighbor->sort_order, $item->sort_order];
            $item->version++;
            $neighbor->version++;
            $item->save();
            $neighbor->save();
            $this->bumpList($list);
            $this->recordEvent($list, $item, $actor, 'item_reordered', $itemBefore, $this->itemSnapshot($item));
            $this->recordEvent($list, $neighbor, $actor, 'item_reordered', $neighborBefore, $this->itemSnapshot($neighbor));
        }, 3);
    }

    public function deleteItem(User $actor, int $itemId): int
    {
        return DB::transaction(function () use ($actor, $itemId): int {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage]);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $this->recordEvent($list, $item, $actor, 'item_deleted', $this->itemSnapshot($item), null);
            $item->version++;
            $item->save();
            $item->delete();
            $this->bumpList($list);

            return $item->version;
        }, 3);
    }

    /** @return array<string, mixed> */
    public function restoreItem(User $actor, int $itemId, int $expectedVersion): array
    {
        [$item, $canEdit] = DB::transaction(function () use ($actor, $itemId, $expectedVersion): array {
            [$list, $item] = $this->lockItemForMutation($actor, $itemId, [ModuleCapability::Edit, ModuleCapability::Manage], withTrashed: true);
            $this->authorizeListCapability($actor, $list, ModuleCapability::Edit);
            $message = 'This shopping item changed since it was removed.';
            $this->assertVersion($item->version, $expectedVersion, $message);
            if (! $item->trashed()) {
                throw new ConflictHttpException($message);
            }
            $item->version++;
            $item->restore();
            $this->bumpList($list);
            $this->recordEvent($list, $item, $actor, 'item_restored', null, $this->itemSnapshot($item));

            return [$item, $this->canUse($actor, $list, ModuleCapability::Edit)];
        }, 3);

        return $this->presentItem($item, $canEdit);
    }

    public function pruneDeletedItems(): int
    {
        return ShoppingItem::onlyTrashed()->where('deleted_at', '<', now()->subDays(30))->forceDelete();
    }

    /** @return list<array<string, mixed>> */
    public function history(User $actor, int $listId): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $list = $this->visibleLists($actor, [ModuleCapability::View], ShoppingList::query())
            ->whereKey($listId)->firstOrFail();

        return $list->events()
            ->where(fn (Builder $events): Builder => $events
                ->whereIn('event_type', ['list_created', 'list_renamed'])
                ->orWhereHas('shoppingItem'))
            ->with('actor')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn (ShoppingListEvent $event): array => [
                'id' => $event->id,
                'type' => $event->event_type,
                'item_id' => $event->shopping_item_id === null ? null : (int) $event->shopping_item_id,
                'actor' => $event->actor?->name,
                'before' => $event->before_state,
                'after' => $event->after_state,
                'created_at' => $event->created_at?->toISOString(),
            ])->all();
    }

    private function findListForMutation(User $actor, int $listId, array $capabilities): ShoppingList
    {
        return $this->visibleLists($actor, $capabilities, ShoppingList::query())
            ->whereKey($listId)->lockForUpdate()->firstOrFail();
    }

    /** @return array{ShoppingList, ShoppingItem} */
    private function lockItemForMutation(User $actor, int $itemId, array $capabilities, bool $withTrashed = false): array
    {
        $list = $this->visibleLists($actor, $capabilities, ShoppingList::query())
            ->whereIn('id', ShoppingItem::withTrashed($withTrashed)->whereKey($itemId)->select('shopping_list_id'))
            ->lockForUpdate()->firstOrFail();
        $item = $list->items()->withTrashed($withTrashed)->whereKey($itemId)->lockForUpdate()->firstOrFail();

        return [$list, $item];
    }

    /** @param list<ModuleCapability> $capabilities */
    private function visibleLists(User $actor, array $capabilities, Builder $query): Builder
    {
        $morphType = (new ShoppingList)->getMorphClass();
        $values = array_map(fn (ModuleCapability $capability): string => $capability->value, $capabilities);

        return $query->where(function (Builder $visible) use ($actor, $morphType, $values): void {
            $visible->where('is_private', false)
                ->orWhere('owner_user_id', $actor->id)
                ->orWhereExists(function (QueryBuilder $permissions) use ($actor, $morphType, $values): void {
                    $permissions->selectRaw('1')->from('resource_user_permissions')
                        ->whereColumn('resource_user_permissions.resource_id', 'shopping_lists.id')
                        ->where('resource_user_permissions.resource_type', $morphType)
                        ->where('resource_user_permissions.user_id', $actor->id)
                        ->whereIn('resource_user_permissions.capability', $values);
                });
        });
    }

    private function authorizeListCapability(User $actor, ShoppingList $list, ModuleCapability $capability): void
    {
        try {
            $this->access->authorize($actor, self::MODULE, $capability, $list);

            return;
        } catch (AuthorizationException $exception) {
            if ($list->isPrivate() || $capability === ModuleCapability::Manage) {
                throw $exception;
            }
        }

        $this->authorizeSharedManagement($actor);
    }

    private function authorizeSharedManagement(User $actor): void
    {
        HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
        $admin = User::query()->whereKey($actor->id)
            ->where('is_admin', true)->where('is_active', true)->lockForUpdate()->first();

        if (! $admin instanceof User) {
            throw new AuthorizationException('Only an active household administrator with Shopping manage access can manage shared lists.');
        }

        $this->access->authorize($admin, self::MODULE, ModuleCapability::Manage);
    }

    private function canUse(User $actor, ShoppingList $list, ModuleCapability $capability): bool
    {
        try {
            $this->authorizeListCapability($actor, $list, $capability);

            return true;
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }

    private function assertVersion(int $actual, int $expected, string $message): void
    {
        if ($actual !== $expected) {
            throw new ConflictHttpException($message);
        }
    }

    private function appendItem(ShoppingList $list, User $actor, ?int $ingredientId, string $name, ?string $quantity, ?string $unit, ?string $category = null): ShoppingItem
    {
        /** @var ShoppingItem $item */
        $item = $list->items()->create([
            'created_by_user_id' => $actor->id,
            'ingredient_id' => $ingredientId,
            'name' => $name,
            'quantity' => $quantity,
            'unit' => $unit,
            'category' => $category,
            'sort_order' => ((int) $list->items()->withTrashed()->max('sort_order')) + 100,
            'is_checked' => false,
            'version' => 1,
        ]);
        $this->bumpList($list);
        $this->recordEvent($list, $item, $actor, 'item_added', null, $this->itemSnapshot($item));

        return $item;
    }

    private function bumpList(ShoppingList $list): void
    {
        $list->version++;
        $list->save();
    }

    private function recordEvent(
        ShoppingList $list,
        ?ShoppingItem $item,
        User $actor,
        string $type,
        ?array $before,
        ?array $after,
    ): ShoppingListEvent {
        return $list->events()->create([
            'shopping_item_id' => $item?->id,
            'actor_user_id' => $actor->id,
            'event_type' => $type,
            'before_state' => $before,
            'after_state' => $after,
        ]);
    }

    /** @return Builder<ShoppingList> */
    private function withCounts(Builder $query): Builder
    {
        return $query->with('itemCategories')->withCount('items')
            ->withCount(['items as open_items_count' => fn (Builder $items): Builder => $items->where('is_checked', false)]);
    }

    /** @return array<string, mixed> */
    private function presentList(User $actor, ShoppingList $list, ?bool $canEdit = null): array
    {
        $canEdit ??= $this->canUse($actor, $list, ModuleCapability::Edit);

        return [
            'id' => $list->id,
            'name' => $list->name,
            'visibility' => $list->isPrivate() ? 'private' : 'household',
            'is_private' => $list->isPrivate(),
            'version' => (int) $list->version,
            'categories' => $list->itemCategories->pluck('category')->all(),
            'item_count' => (int) ($list->items_count ?? $list->items()->count()),
            'open_item_count' => (int) ($list->open_items_count ?? $list->items()->where('is_checked', false)->count()),
            'can_edit' => $canEdit,
            'can_add_items' => $this->canUse($actor, $list, ModuleCapability::Create),
            'created_at' => $list->created_at?->toISOString(),
            'updated_at' => $list->updated_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentItem(ShoppingItem $item, bool $canEdit): array
    {
        return [
            'id' => $item->id,
            'ingredient_id' => $item->ingredient_id === null ? null : (int) $item->ingredient_id,
            'category' => $item->category,
            'name' => $item->ingredient_id !== null ? $item->ingredient->name : $item->name,
            'quantity' => $item->quantity === null ? null : (string) $item->quantity,
            'unit' => $item->unit,
            'sort_order' => (int) $item->sort_order,
            'is_checked' => (bool) $item->is_checked,
            'checked_at' => $item->checked_at?->toISOString(),
            'pantry_received' => $item->pantry_received_at !== null,
            'checked_by' => $item->checkedBy?->name,
            'version' => (int) $item->version,
            'can_edit' => $canEdit,
            'created_at' => $item->created_at?->toISOString(),
            'updated_at' => $item->updated_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function listSnapshot(ShoppingList $list): array
    {
        return [
            'name' => $list->name,
            'visibility' => $list->isPrivate() ? 'private' : 'household',
        ];
    }

    /** @return array<string, mixed> */
    private function itemSnapshot(ShoppingItem $item): array
    {
        return [
            'name' => $item->name,
            'category' => $item->category,
            'quantity' => $item->quantity === null ? null : (string) $item->quantity,
            'unit' => $item->unit,
            'sort_order' => (int) $item->sort_order,
            'is_checked' => (bool) $item->is_checked,
        ];
    }

    private function normalizeCategory(mixed $category): ?string
    {
        $category = is_string($category) ? trim(preg_replace('/\s+/u', ' ', $category) ?? '') : '';

        return $category === '' ? null : $category;
    }
}
