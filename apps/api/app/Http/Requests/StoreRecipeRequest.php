<?php

namespace App\Http\Requests;

use App\Services\Recipes\RecipeQuantity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use JsonException;

class StoreRecipeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->decodeIngredients();

        if ($this->input('visibility') === null) {
            $this->merge(['visibility' => 'private']);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:80'],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'servings' => ['required', 'integer', 'between:1,1000'],
            'preparation_minutes' => ['nullable', 'integer', 'between:1,1440'],
            'visibility' => ['required', 'in:private,household'],
            'ingredients' => ['present', 'array', 'max:100'],
            'ingredients.*' => ['required', 'array:name,ingredient_id,quantity,unit,note'],
            'ingredients.*.name' => ['required', 'string', 'max:180'],
            'ingredients.*.ingredient_id' => ['sometimes', 'nullable', 'integer', 'exists:ingredients,id'],
            'ingredients.*.quantity' => ['nullable'],
            'ingredients.*.unit' => ['nullable', 'string', 'max:40', Rule::exists('measurement_units', 'key')],
            'ingredients.*.note' => ['nullable', 'string', 'max:255'],
            'photo' => $this->photoRules(),
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $ingredients = $this->input('ingredients', []);
            if (! is_array($ingredients)) {
                return;
            }
            foreach ($ingredients as $index => $ingredient) {
                if (! is_array($ingredient)) {
                    continue;
                }
                $quantity = $ingredient['quantity'] ?? null;
                if ($quantity !== null && $quantity !== '' && RecipeQuantity::normalize($quantity) === null) {
                    $validator->errors()->add("ingredients.{$index}.quantity", 'Enter a positive quantity with up to 10 whole and 4 fractional digits.');
                }
            }
        });
    }

    private function decodeIngredients(): void
    {
        $ingredients = $this->input('ingredients');

        if (! is_string($ingredients)) {
            return;
        }

        try {
            $decoded = json_decode($ingredients, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        if (is_array($decoded)) {
            $this->merge(['ingredients' => $decoded]);
        }
    }

    /** @return list<string> */
    private function photoRules(): array
    {
        $file = $this->file('photo');

        if ($file instanceof UploadedFile && $file->getMimeType() === 'application/pdf') {
            return ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'];
        }

        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
    }
}
