<?php

namespace App\Services\Pantry;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\HouseholdSettings;
use App\Models\PantryItem;
use App\Models\PantryStockMovement;
use App\Models\ResourceUserPermission;
use App\Models\ShoppingItem;
use App\Models\User;
use App\Services\Ingredients\IngredientCatalogService;
use App\Services\Modules\ModuleAccessService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PantryService
{
    private const MODULE = 'pantry';

    public function __construct(
        private readonly ModuleAccessService $access,
        private readonly IngredientCatalogService $ingredients,
    ) {}

    /** @return list<array<string, mixed>> */
    public function index(User $actor, ?string $expiry = null): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $today = CarbonImmutable::today();
        $query = $this->visibleItems($actor, [ModuleCapability::View], PantryItem::query())->with('ingredient');

        match ($expiry) {
            'expired' => $query->whereDate('best_before_on', '<', $today->toDateString()),
            'today' => $query->whereDate('best_before_on', '=', $today->toDateString()),
            'soon' => $query->whereDate('best_before_on', '>=', $today->toDateString())
                ->whereDate('best_before_on', '<=', $today->addDays(7)->toDateString()),
            'later' => $query->whereDate('best_before_on', '>', $today->addDays(7)->toDateString()),
            'none' => $query->whereNull('best_before_on'),
            default => null,
        };

        $items = $query->orderByRaw('CASE WHEN best_before_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('best_before_on')->orderBy('name')->orderBy('id')->limit(200)->get();
        $allows = $this->access->resourcePermissions($actor, self::MODULE, [ModuleCapability::Edit], $items);
        $canManageShared = $this->canManageShared($actor);

        return $items->map(fn (PantryItem $item): array => $this->presentItem(
            $actor,
            $item,
            $today,
            $item->isPrivate() ? $allows($item, ModuleCapability::Edit) : $canManageShared,
        ))->all();
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(User $actor, array $data): array
    {
        $quantity = PantryQuantity::quantity($data['quantity'] ?? null)
            ?? throw ValidationException::withMessages(['quantity' => 'Enter a non-negative quantity with up to 11 whole and 3 fractional digits.']);
        $private = $data['visibility'] === 'private';
        $capability = $private ? ModuleCapability::Create : ModuleCapability::Manage;

        $item = DB::transaction(function () use ($actor, $data, $quantity, $private, $capability): PantryItem {
            if ($private) {
                $this->access->authorize($actor, self::MODULE, ModuleCapability::Create);
            } else {
                $this->authorizeSharedManagement($actor);
            }

            $ingredient = $this->ingredients->findOrCreate($actor, $data['name'], isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : null);
            $item = PantryItem::query()->create([
                'owner_user_id' => $private ? $actor->id : null,
                'created_by_user_id' => $actor->id,
                'is_private' => $private,
                'ingredient_id' => $ingredient->id,
                'name' => $ingredient->name,
                'quantity' => $quantity,
                'min_quantity' => isset($data['min_quantity']) ? PantryQuantity::quantity($data['min_quantity']) : null,
                'unit' => trim($data['unit']),
                'location' => $this->nullableTrim($data['location'] ?? null),
                'best_before_on' => $data['best_before_on'] ?? null,
                'version' => 1,
            ]);

            if ($quantity !== '0.000') {
                $this->recordMovement($item, $actor, 'initial', '0.000', $quantity, $quantity, $data['unit'], null);
            }

            $this->access->authorize($actor, self::MODULE, $capability, $item);

            return $item;
        }, 3);

        return $this->presentItem($actor, $item, CarbonImmutable::today());
    }

    /** Add one checked shopping item to the purchaser's private pantry, once per list item. */
    public function receiveShoppingPurchase(User $actor, ShoppingItem $shoppingItem): void
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::Create);

        $quantity = PantryQuantity::quantity($shoppingItem->quantity === null ? '1.000' : (string) $shoppingItem->quantity) ?? '1.000';
        $unit = trim((string) $shoppingItem->unit) ?: 'piece';
        $item = PantryItem::query()->create([
            'owner_user_id' => $actor->id,
            'created_by_user_id' => $actor->id,
            'is_private' => true,
            'ingredient_id' => $shoppingItem->ingredient_id,
            'name' => $shoppingItem->ingredient?->name ?? trim($shoppingItem->name),
            'quantity' => $quantity,
            'unit' => $unit,
            'location' => null,
            'best_before_on' => null,
            'version' => 1,
        ]);

        $this->recordMovement($item, $actor, 'initial', '0.000', $quantity, $quantity, $unit, 'Added from a checked shopping item.');

    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(User $actor, int $itemId, array $data): array
    {
        $item = DB::transaction(function () use ($actor, $itemId, $data): PantryItem {
            $item = $this->findForMutation($actor, $itemId);
            $this->authorizeMutation($actor, $item);
            $this->assertVersion($item, (int) $data['expected_version']);

            if (array_key_exists('name', $data) || array_key_exists('ingredient_id', $data)) {
                $ingredient = $this->ingredients->findOrCreate($actor, $data['name'] ?? $item->name, isset($data['ingredient_id']) ? (int) $data['ingredient_id'] : null);
                $item->ingredient_id = $ingredient->id;
                $item->name = $ingredient->name;
            }
            foreach (['location', 'best_before_on'] as $field) {
                if (array_key_exists($field, $data)) {
                    $item->{$field} = $data[$field];
                }
            }
            if (array_key_exists('min_quantity', $data)) {
                $item->min_quantity = $data['min_quantity'] === null ? null : PantryQuantity::quantity($data['min_quantity']);
            }

            $item->version++;
            $item->save();

            return $item->fresh();
        }, 3);

        return $this->presentItem($actor, $item, CarbonImmutable::today());
    }

    /** @param array<string, mixed> $data */
    public function delete(User $actor, int $itemId, array $data): void
    {
        DB::transaction(function () use ($actor, $itemId, $data): void {
            $item = $this->findForMutation($actor, $itemId);
            $this->authorizeMutation($actor, $item);
            $this->assertVersion($item, (int) $data['expected_version']);

            ResourceUserPermission::query()
                ->where('resource_type', $item->getMorphClass())
                ->where('resource_id', $item->id)->delete();
            $item->delete();
        }, 3);
    }

    /** @param array<string, mixed> $data
     * @return array{item: array<string, mixed>, movement: array<string, mixed>}
     */
    public function adjust(User $actor, int $itemId, array $data): array
    {
        $delta = PantryQuantity::delta($data['quantity_delta'] ?? null)
            ?? throw ValidationException::withMessages(['quantity_delta' => 'Enter a non-zero adjustment with up to 11 whole and 3 fractional digits.']);

        [$item, $movement] = DB::transaction(function () use ($actor, $itemId, $data, $delta): array {
            $item = $this->findForMutation($actor, $itemId);
            $this->authorizeMutation($actor, $item);
            $this->assertVersion($item, (int) $data['expected_version']);

            $before = (string) $item->quantity;
            $after = PantryQuantity::add($before, $delta);

            if ($after === null) {
                throw ValidationException::withMessages(['quantity_delta' => 'This adjustment would make stock negative or exceed the supported quantity.']);
            }

            $item->quantity = $after;
            $item->version++;
            $item->save();

            $movement = $this->recordMovement(
                $item,
                $actor,
                'adjustment',
                $before,
                $delta,
                $after,
                $item->unit,
                $this->nullableTrim($data['note'] ?? null),
            );

            return [$item->fresh(), $movement];
        }, 3);

        return [
            'item' => $this->presentItem($actor, $item, CarbonImmutable::today()),
            'movement' => $this->presentMovement($movement),
        ];
    }

    /** @param list<array{ingredient_id: ?int, name: string, quantity: string, unit: string}> $ingredients
     * @return list<array{ingredient_id: ?int, name: string, quantity: string, unit: string, deducted: string, shortfall: string, reason: ?string}>
     */
    public function deductForCooking(User $actor, array $ingredients, bool $apply = true): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);

        $consumed = [];

        return array_map(function (array $ingredient) use ($actor, $apply, &$consumed): array {
            $base = $ingredient + ['deducted' => '0.000', 'shortfall' => $ingredient['quantity'], 'reason' => null];
            $items = $this->visibleItems($actor, [ModuleCapability::Edit, ModuleCapability::Manage], PantryItem::query())
                ->where(function (Builder $query) use ($ingredient): void {
                    if ($ingredient['ingredient_id'] !== null) {
                        $query->where('ingredient_id', $ingredient['ingredient_id']);
                        $query->orWhere(function (Builder $nameMatch) use ($ingredient): void {
                            $nameMatch->whereNull('ingredient_id')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($ingredient['name']))]);
                        });
                    } else {
                        $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($ingredient['name']))]);
                    }
                })->orderBy('id')->lockForUpdate()->get();
            $authorized = $items->filter(function (PantryItem $candidate) use ($actor): bool {
                try {
                    $this->authorizeMutation($actor, $candidate);

                    return true;
                } catch (AuthorizationException) {
                    return false;
                }
            });
            $matching = $authorized->filter(fn (PantryItem $candidate): bool => $ingredient['ingredient_id'] !== null && $candidate->ingredient_id === $ingredient['ingredient_id']);
            if ($matching->isEmpty()) {
                $matching = $authorized->filter(fn (PantryItem $candidate): bool => mb_strtolower(trim($candidate->name)) === mb_strtolower(trim($ingredient['name'])));
            }
            $item = $matching->first(fn (PantryItem $candidate): bool => self::convertCookingQuantity($ingredient['quantity'], $ingredient['unit'], $candidate->unit) !== null)
                ?? $matching->first();

            if (! $item instanceof PantryItem) {
                $visible = $this->visibleItems($actor, [ModuleCapability::View], PantryItem::query())
                    ->where(function (Builder $query) use ($ingredient): void {
                        if ($ingredient['ingredient_id'] !== null) {
                            $query->where('ingredient_id', $ingredient['ingredient_id']);
                            $query->orWhere(function (Builder $nameMatch) use ($ingredient): void {
                                $nameMatch->whereNull('ingredient_id')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($ingredient['name']))]);
                            });
                        } else {
                            $query->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($ingredient['name']))]);
                        }
                    })->exists();
                $base['reason'] = $visible ? 'no_permission' : 'no_match';

                return $base;
            }

            $amount = self::convertCookingQuantity($ingredient['quantity'], $ingredient['unit'], $item->unit);
            if ($amount === null) {
                $base['reason'] = 'unit_mismatch';

                return $base;
            }
            $available = $consumed[$item->id] ?? (string) $item->quantity;
            $deducted = PantryQuantity::compare($available, $amount) >= 0 ? $amount : $available;
            $consumed[$item->id] = PantryQuantity::subtract($available, $deducted) ?? '0.000';
            if ($apply && PantryQuantity::compare($deducted, '0.000') > 0) {
                $before = (string) $item->quantity;
                $after = PantryQuantity::subtract($before, $deducted);
                $delta = '-'.$deducted;
                if ($after === null) {
                    throw new \LogicException('A pantry cooking deduction cannot make stock negative.');
                }
                $nextVersion = $item->version + 1;
                $updated = PantryItem::query()->whereKey($item->id)->where('version', $item->version)->update([
                    'quantity' => $after,
                    'version' => $nextVersion,
                    'updated_at' => now(),
                ]);
                if ($updated !== 1) {
                    throw new ConflictHttpException('This pantry item changed while cooking. Refresh it and retry.');
                }
                $this->recordMovement($item, $actor, 'cooked', $before, $delta, $after, $item->unit, 'Used for a cooked recipe.');
            }
            $base['unit'] = $item->unit;
            $base['deducted'] = $deducted;
            $base['shortfall'] = PantryQuantity::subtract($amount, $deducted) ?? '0.000';

            return $base;
        }, $ingredients);
    }

    private static function convertCookingQuantity(string $quantity, string $from, string $to): ?string
    {
        $factors = ['g' => ['mass', '1'], 'kg' => ['mass', '1000'], 'pf' => ['mass', '500'], 'dag' => ['mass', '10'], 'oz' => ['mass', '28.349523125'], 'lb' => ['mass', '453.59237'], 'ml' => ['volume', '1'], 'cl' => ['volume', '10'], 'dl' => ['volume', '100'], 'l' => ['volume', '1000'], 'tsp' => ['volume', '5'], 'tbsp' => ['volume', '15']];
        if (preg_match('/\A(?:0|[1-9]\d{0,10})(?:\.\d{1,3})?\z/', $quantity) !== 1) {
            return null;
        }
        if ($from === $to) {
            return PantryQuantity::quantity($quantity);
        }
        if (! isset($factors[$from], $factors[$to]) || $factors[$from][0] !== $factors[$to][0]) {
            return null;
        }

        $converted = BigDecimal::of($quantity)
            ->multipliedBy($factors[$from][1])
            ->dividedBy($factors[$to][1], 3, RoundingMode::HalfUp);

        return PantryQuantity::quantity($converted->__toString());
    }

    /** @return list<array<string, mixed>> */
    public function movements(User $actor, int $itemId): array
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);
        $item = $this->visibleItems($actor, [ModuleCapability::View], PantryItem::query())
            ->whereKey($itemId)->firstOrFail();

        return $item->movements()->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get()
            ->map(fn (PantryStockMovement $movement): array => $this->presentMovement($movement))
            ->all();
    }

    public function visibleItemForShoppingSuggestion(User $actor, int $itemId): PantryItem
    {
        $this->access->authorize($actor, self::MODULE, ModuleCapability::View);

        return $this->visibleItems($actor, [ModuleCapability::View], PantryItem::query())
            ->whereKey($itemId)->lockForUpdate()->firstOrFail();
    }

    private function findForMutation(User $actor, int $itemId): PantryItem
    {
        return $this->visibleItems($actor, [ModuleCapability::Edit, ModuleCapability::Manage], PantryItem::query())
            ->whereKey($itemId)->lockForUpdate()->firstOrFail();
    }

    /** @param list<ModuleCapability> $capabilities */
    /** @param Builder<PantryItem> $query
     * @return Builder<PantryItem>
     */
    private function visibleItems(User $actor, array $capabilities, Builder $query): Builder
    {
        $morphType = (new PantryItem)->getMorphClass();
        $values = array_map(fn (ModuleCapability $capability): string => $capability->value, $capabilities);

        return $query->where(function (Builder $visible) use ($actor, $morphType, $values): void {
            $visible->where('is_private', false)
                ->orWhere('owner_user_id', $actor->id)
                ->orWhereExists(function (QueryBuilder $permissions) use ($actor, $morphType, $values): void {
                    $permissions->selectRaw('1')->from('resource_user_permissions')
                        ->whereColumn('resource_user_permissions.resource_id', 'pantry_items.id')
                        ->where('resource_user_permissions.resource_type', $morphType)
                        ->where('resource_user_permissions.user_id', $actor->id)
                        ->whereIn('resource_user_permissions.capability', $values);
                });
        });
    }

    private function authorizeMutation(User $actor, PantryItem $item): void
    {
        if (! $item->isPrivate()) {
            $this->authorizeSharedManagement($actor);
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Manage, $item);

            return;
        }

        $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $item);
    }

    private function authorizeSharedManagement(User $actor): void
    {
        HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
        $admin = User::query()->whereKey($actor->id)
            ->where('is_admin', true)->where('is_active', true)->lockForUpdate()->first();

        if (! $admin instanceof User) {
            throw new AuthorizationException('Only an active household administrator can manage shared pantry stock.');
        }

        $this->access->authorize($admin, self::MODULE, ModuleCapability::Manage);
    }

    private function assertVersion(PantryItem $item, int $expectedVersion): void
    {
        if ($item->version !== $expectedVersion) {
            throw new ConflictHttpException('This pantry item changed since it was loaded. Refresh it and retry.');
        }
    }

    private function recordMovement(
        PantryItem $item,
        User $actor,
        string $type,
        string $before,
        string $delta,
        string $after,
        string $unit,
        ?string $note,
    ): PantryStockMovement {
        return $item->movements()->create([
            'actor_user_id' => $actor->id,
            'movement_type' => $type,
            'quantity_before' => $before,
            'quantity_delta' => $delta,
            'quantity_after' => $after,
            'unit' => trim($unit),
            'note' => $note,
        ]);
    }

    /** @return array<string, mixed> */
    private function presentItem(User $actor, PantryItem $item, CarbonImmutable $today, ?bool $canEdit = null): array
    {
        $bestBefore = $item->best_before_on;
        $minQuantity = $item->min_quantity === null ? null : (string) $item->min_quantity;
        $daysUntil = null;
        $expiryStatus = 'none';

        if ($bestBefore !== null) {
            $expiry = CarbonImmutable::parse($bestBefore->format('Y-m-d'));
            $daysUntil = (int) ($expiry->lessThan($today)
                ? -$expiry->diffInDays($today)
                : $today->diffInDays($expiry));
            $expiryStatus = match (true) {
                $daysUntil < 0 => 'expired',
                $daysUntil === 0 => 'today',
                $daysUntil <= 7 => 'soon',
                default => 'later',
            };
        }

        return [
            'id' => $item->id,
            'ingredient_id' => $item->ingredient_id === null ? null : (int) $item->ingredient_id,
            'name' => $item->ingredient_id !== null ? $item->ingredient->name : $item->name,
            'quantity' => (string) $item->quantity,
            'min_quantity' => $minQuantity,
            'is_low_stock' => $minQuantity !== null && PantryQuantity::compare((string) $item->quantity, $minQuantity) < 0,
            'unit' => $item->unit,
            'location' => $item->location,
            'best_before_on' => $bestBefore?->format('Y-m-d'),
            'expiry_status' => $expiryStatus,
            'days_until_best_before' => $daysUntil,
            'visibility' => $item->isPrivate() ? 'private' : 'household',
            'is_private' => $item->isPrivate(),
            'version' => (int) $item->version,
            'can_edit' => $canEdit ?? $this->canEdit($actor, $item),
            'created_at' => $item->created_at?->toISOString(),
            'updated_at' => $item->updated_at?->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    private function presentMovement(PantryStockMovement $movement): array
    {
        return [
            'id' => $movement->id,
            'type' => $movement->movement_type,
            'quantity_before' => (string) $movement->quantity_before,
            'quantity_delta' => (string) $movement->quantity_delta,
            'quantity_after' => (string) $movement->quantity_after,
            'unit' => $movement->unit,
            'note' => $movement->note,
            'created_at' => $movement->created_at?->toISOString(),
        ];
    }

    private function canEdit(User $actor, PantryItem $item): bool
    {
        if (! $item->isPrivate()) {
            return $this->canManageShared($actor);
        }

        try {
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Edit, $item);

            return true;
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }

    private function canManageShared(User $actor): bool
    {
        try {
            $this->access->authorize($actor, self::MODULE, ModuleCapability::Manage);

            return User::query()->whereKey($actor->id)->where('is_admin', true)->where('is_active', true)->exists();
        } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
            return false;
        }
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
