<?php

namespace App\Http\Requests;

use App\Services\Utilities\DecimalValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreUtilityTariffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'valid_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'unit_price' => ['required'],
            'base_fee_monthly' => ['nullable'],
            'advance_payment_monthly' => ['nullable'],
            'note' => ['nullable', 'string', 'max:2000'],
            'version' => $this->route('tariff') ? ['required', 'integer', 'min:1'] : ['prohibited'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['unit_price', 'base_fee_monthly', 'advance_payment_monthly'] as $field) {
                $value = $this->input($field);
                $valid = $field === 'unit_price'
                    ? DecimalValue::normalize($value) !== null
                    : (is_string($value) || is_int($value)) && preg_match('/\A(?:0|[1-9]\d{0,13})(?:\.\d{1,2})?\z/', trim((string) $value)) === 1;
                if ($value !== null && $value !== '' && ! $valid) {
                    $validator->errors()->add($field, 'Enter a valid non-negative decimal with the supported precision.');
                }
            }
        });
    }
}
