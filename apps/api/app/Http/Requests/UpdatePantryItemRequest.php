<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdatePantryItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['name', 'location'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $this->merge([$field => $field === 'location' && $value === '' ? null : $value]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expected_version' => ['required', 'integer', 'min:1'],
            'name' => ['sometimes', 'required', 'string', 'max:180'],
            'ingredient_id' => ['sometimes', 'nullable', 'integer', 'exists:ingredients,id'],
            'min_quantity' => ['sometimes', 'nullable', 'string', 'regex:/\A(?:0|[1-9]\d{0,10})(?:\.\d{1,3})?\z/'],
            'location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'best_before_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['name', 'ingredient_id', 'location', 'best_before_on', 'min_quantity'])) {
                $validator->errors()->add('item', 'Change at least one pantry detail.');
            }
        });
    }
}
