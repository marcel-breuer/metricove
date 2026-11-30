<?php

namespace App\Console\Commands;

use App\Models\Ingredient;
use App\Services\Ingredients\IngredientCatalogService;
use Illuminate\Console\Command;

class ReportIngredientDuplicatesCommand extends Command
{
    protected $signature = 'ingredients:report';

    protected $description = 'Report possible ingredient name duplicates for human review';

    public function handle(): int
    {
        $groups = Ingredient::query()->orderBy('normalized_name')->get(['id', 'name', 'normalized_name'])
            ->groupBy(fn (Ingredient $ingredient): string => $this->heuristicKey($ingredient->normalized_name))
            ->filter(fn ($group): bool => $group->pluck('normalized_name')->unique()->count() > 1);

        if ($groups->isEmpty()) {
            $this->info('No possible duplicate ingredient names found.');

            return self::SUCCESS;
        }

        foreach ($groups as $items) {
            $this->line($items->map(fn (Ingredient $ingredient): string => '#'.$ingredient->id.' '.$ingredient->name)->implode(' | '));
        }

        $this->comment('Report only; no catalog entries were changed.');

        return self::SUCCESS;
    }

    private function heuristicKey(string $name): string
    {
        $words = explode(' ', IngredientCatalogService::normalize($name));
        $last = (string) array_pop($words);
        foreach (['n', 'en', 's'] as $suffix) {
            if (mb_strlen($last) > mb_strlen($suffix) + 2 && str_ends_with($last, $suffix)) {
                $last = mb_substr($last, 0, -mb_strlen($suffix));
                break;
            }
        }
        $words[] = $last;

        return implode(' ', $words);
    }
}
