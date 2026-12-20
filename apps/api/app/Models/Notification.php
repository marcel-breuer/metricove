<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $fillable = ['member_id', 'source', 'module', 'subject_type', 'subject_id', 'title_key', 'title_params', 'dedupe_key', 'read_at'];

    protected function casts(): array
    {
        return ['title_params' => 'array', 'read_at' => 'immutable_datetime'];
    }
}
