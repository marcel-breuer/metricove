<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecentItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'module', 'subject_id', 'title', 'url', 'opened_at'];

    protected function casts(): array
    {
        return ['opened_at' => 'immutable_datetime'];
    }
}
