<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CookRecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'servings' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'meal_plan_slot_id' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
