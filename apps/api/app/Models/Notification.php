<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $source
 * @property string $module
 * @property string $title_key
 * @property array<string, mixed>|null $title_params
 * @property string|null $subject_id
 * @property bool $in_app
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $emailed_at
 * @property Carbon|null $created_at
 */
class Notification extends Model
{
    protected $fillable = ['member_id', 'source', 'module', 'subject_type', 'subject_id', 'title_key', 'title_params', 'dedupe_key', 'read_at', 'emailed_at', 'in_app'];

    protected function casts(): array
    {
        return ['title_params' => 'array', 'read_at' => 'immutable_datetime', 'emailed_at' => 'immutable_datetime', 'in_app' => 'boolean'];
    }
}
