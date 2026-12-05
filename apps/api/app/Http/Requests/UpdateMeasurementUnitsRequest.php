<?php

namespace App\Http\Requests;

use App\Models\MeasurementUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateMeasurementUnitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $units = $this->input('units');
        $this->merge(['units' => is_array($units)
            ? array_map(static fn (mixed $unit): mixed => is_string($unit) ? trim($unit) : $unit, $units)
            : $units]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'units' => ['present', 'nullable', 'array', 'min:1', 'max:80'],
            'units.*' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $units = $this->input('units');
            if (! is_array($units)) {
                return;
            }
            foreach ($units as $index => $key) {
                if (! is_string($key) || MeasurementUnit::query()->whereRaw('LOWER("key") = ?', [mb_strtolower($key)])->where('key', '!=', $key)->exists()) {
                    $validator->errors()->add("units.{$index}", 'A unit with this name already exists (case-insensitive).');
                }
            }
        });
    }
}
