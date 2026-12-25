<?php

namespace App\Services\Search;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\HouseholdTask;
use App\Models\PantryItem;
use App\Models\PersonalNote;
use App\Models\Recipe;
use App\Models\ShoppingList;
use App\Models\TrackerDefinition;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\Vehicle;
use App\Services\Modules\ModuleAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class HouseholdSearchService
{
    private const SOURCES = [
        ['tasks', HouseholdTask::class, 'title', '/modules/tasks', 'is_private'],
        ['notes', PersonalNote::class, 'title', '/modules/notes/%d', 'shared_with_household'],
        ['recipes', Recipe::class, 'title', '/modules/recipes/%d', 'is_private'],
        ['vehicles', Vehicle::class, 'name', '/modules/vehicles/%d', 'is_private'],
        ['utilities', UtilityMeter::class, 'name', '/modules/utilities/%d', 'is_private'],
        ['tracking', TrackerDefinition::class, 'name', '/modules/tracking/%d', 'is_private'],
        ['shopping', ShoppingList::class, 'name', '/modules/shopping', 'is_private'],
        ['pantry', PantryItem::class, 'name', '/modules/pantry', 'is_private'],
    ];

    public function __construct(private readonly ModuleAccessService $access) {}

    /** @return list<array{type: string, id: int, title: string, url: string}> */
    public function search(User $actor, string $query): array
    {
        $needle = addcslashes(mb_strtolower(trim($query)), '\\%_');
        if (mb_strlen($needle) < 2) {
            return [];
        }

        $results = [];
        foreach (self::SOURCES as [$module, $modelClass, $titleColumn, $url, $sharingColumn]) {
            try {
                $this->access->authorize($actor, $module, ModuleCapability::View);
            } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
                continue;
            }

            $model = new $modelClass;
            $table = $model->getTable();
            $morphType = $model->getMorphClass();
            $records = $modelClass::query()
                ->whereRaw("LOWER({$table}.{$titleColumn}) LIKE ? ESCAPE ?", ['%'.$needle.'%', '\\'])
                ->where(function (Builder $visible) use ($actor, $module, $table, $morphType, $sharingColumn): void {
                    if ($module === 'notes') {
                        $visible->where('owner_user_id', $actor->id)
                            ->orWhere(fn (Builder $shared) => $shared->where($sharingColumn, true)->whereNull('archived_at'));

                        return;
                    }

                    $visible->where($sharingColumn, false)
                        ->orWhere('owner_user_id', $actor->id)
                        ->orWhereExists(function (QueryBuilder $permissions) use ($actor, $table, $morphType): void {
                            $permissions->selectRaw('1')->from('resource_user_permissions')
                                ->whereColumn('resource_user_permissions.resource_id', $table.'.id')
                                ->where('resource_user_permissions.resource_type', $morphType)
                                ->where('resource_user_permissions.user_id', $actor->id)
                                ->where('resource_user_permissions.capability', ModuleCapability::View->value);
                        });
                })
                ->when($module === 'notes', fn (Builder $notes) => $notes->whereNull('archived_at'))
                ->orderBy($titleColumn)
                ->limit(8)
                ->get(['id', $titleColumn]);

            foreach ($records as $record) {
                $results[] = [
                    'type' => $module,
                    'id' => (int) $record->id,
                    'title' => (string) $record->getAttribute($titleColumn),
                    'url' => str_contains($url, '%d') ? sprintf($url, (int) $record->id) : $url,
                ];
            }
        }

        usort($results, static fn (array $a, array $b): int => strcasecmp($a['title'], $b['title']));

        return array_slice($results, 0, 50);
    }
}
