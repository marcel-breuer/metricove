<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int|null $ingredient_id */
class RecipeIngredient extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'ingredient_id', 'name', 'quantity', 'unit', 'note'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'quantity' => 'decimal:4'];
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
