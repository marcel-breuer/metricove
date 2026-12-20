<?php

namespace App\Http\Requests;

use App\Services\Dashboard\TodayLayoutService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** @phpstan-import-type LayoutEntry from TodayLayoutService */
class UpdateTodayLayoutRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'layout' => ['present', 'array', 'list', 'max:'.count(TodayLayoutService::KEYS)],
            'layout.*' => ['required', 'array:key,hidden,size'],
            'layout.*.key' => ['required', 'string', 'distinct:strict', Rule::in(TodayLayoutService::KEYS)],
            'layout.*.hidden' => ['required', 'boolean:strict'],
            'layout.*.size' => ['required', 'string', Rule::in(TodayLayoutService::SIZES)],
        ];
    }

    /** @return list<LayoutEntry> */
    public function layout(): array
    {
        return $this->validated('layout');
    }
}
