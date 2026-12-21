<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int|null $ingredient_id */
class ShoppingItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'shopping_list_id', 'created_by_user_id', 'checked_by_user_id', 'ingredient_id', 'name',
        'quantity', 'unit', 'category', 'sort_order', 'is_checked', 'checked_at', 'pantry_received_at', 'version',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'sort_order' => 'integer',
            'is_checked' => 'boolean',
            'checked_at' => 'immutable_datetime',
            'pantry_received_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function shoppingList(): BelongsTo
    {
        return $this->belongsTo(ShoppingList::class);
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_user_id');
    }
}
