<?php

namespace App\Models;

use App\Contracts\ModuleResource;
use App\Models\Concerns\HasResourcePermissions;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $quantity
 * @property string|null $min_quantity
 * @property CarbonInterface|null $best_before_on
 * @property int $version
 * @property int|null $ingredient_id
 * @property string $name
 */
class PantryItem extends Model implements ModuleResource
{
    use HasResourcePermissions;

    protected $fillable = [
        'owner_user_id', 'created_by_user_id', 'is_private', 'ingredient_id', 'name', 'quantity', 'unit',
        'location', 'best_before_on', 'min_quantity', 'version',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'quantity' => 'decimal:3',
            'min_quantity' => 'decimal:3',
            'best_before_on' => 'date:Y-m-d',
            'version' => 'integer',
        ];
    }

    /** @return HasMany<PantryStockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(PantryStockMovement::class);
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function moduleKey(): string
    {
        return 'pantry';
    }

    public function ownerUserId(): ?int
    {
        return $this->owner_user_id === null ? null : (int) $this->owner_user_id;
    }

    public function isPrivate(): bool
    {
        return (bool) $this->is_private;
    }
}
