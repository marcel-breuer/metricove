<?php

namespace App\Http\Requests;

use App\Services\Vehicles\VehicleDecimalValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class StoreVehicleCostRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper(trim($this->input('currency')))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category' => ['required', 'in:fuel,charging,maintenance,insurance,tax,registration,finance,other'],
            'amount' => ['nullable'],
            'currency' => ['required', 'string', 'regex:/\A[A-Z]{3}\z/'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'period' => ['required', 'in:once,monthly,quarterly,yearly'],
            'description' => ['nullable', 'string', 'max:500'],
            'fuel_liters' => ['nullable', 'regex:/\A\d{1,11}(?:\.\d{1,3})?\z/'],
            'fuel_unit_price' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,4})?\z/'],
            'fuel_odometer_value' => ['nullable', 'regex:/\A\d{1,17}(?:\.\d{1,3})?\z/'],
            'fuel_full_tank' => ['sometimes', 'boolean'],
            'charging_kwh' => ['required_if:category,charging', 'nullable', 'regex:/\A\d{1,11}(?:\.\d{1,3})?\z/'],
            'charging_unit_price' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,4})?\z/'],
            'charging_odometer_value' => ['nullable', 'regex:/\A\d{1,17}(?:\.\d{1,3})?\z/'],
            'charging_charger_type' => ['required_if:category,charging', 'nullable', 'in:home,ac,dc'],
            'charging_start_soc' => ['nullable', 'integer', 'between:0,100'],
            'charging_end_soc' => ['nullable', 'integer', 'between:0,100'],
            'charging_full_charge' => ['sometimes', 'boolean'],
            'charging_location' => ['nullable', 'string', 'max:160'],
            'external_session_id' => ['nullable', 'string', 'max:160'],
            'invoice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:10240'],
            'remove_invoice' => ['sometimes', 'boolean'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fuelFields = ['fuel_liters', 'fuel_unit_price', 'fuel_odometer_value', 'fuel_full_tank'];
            $hasFuelDetails = collect(array_slice($fuelFields, 0, 3))->contains(fn (string $field): bool => $this->input($field) !== null && $this->input($field) !== '')
                || filter_var($this->input('fuel_full_tank', false), FILTER_VALIDATE_BOOL);

            if ($this->input('category') !== 'fuel' && $hasFuelDetails) {
                $validator->errors()->add('category', 'Fuel details are only available for fuel costs.');
            }

            $chargingFields = ['charging_kwh', 'charging_unit_price', 'charging_odometer_value', 'charging_charger_type', 'charging_start_soc', 'charging_end_soc', 'charging_location', 'external_session_id'];
            $hasChargingDetails = collect($chargingFields)->contains(fn (string $field): bool => $this->hasOptionalValue($this->input($field)))
                || filter_var($this->input('charging_full_charge', false), FILTER_VALIDATE_BOOL);
            if ($this->input('category') !== 'charging' && $hasChargingDetails) {
                $validator->errors()->add('category', 'Charging details are only available for charging costs.');
            }

            if ($this->boolean('remove_invoice') && $this->hasFile('invoice')) {
                $validator->errors()->add('invoice', 'Choose an invoice file or remove the existing one, not both.');
            }

            $amount = $this->input('amount');
            if ($this->input('category') === 'fuel') {
                try {
                    VehicleDecimalValue::calculateFuelValues($amount, $this->input('fuel_liters'), $this->input('fuel_unit_price'));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }
            } elseif ($this->input('category') === 'charging') {
                try {
                    VehicleDecimalValue::calculateChargingValues($amount, $this->input('charging_kwh'), $this->input('charging_unit_price'));
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                }
                if ($this->boolean('charging_full_charge') && ($this->input('charging_kwh') === null || $this->input('charging_odometer_value') === null)) {
                    $validator->errors()->add('charging_full_charge', 'A full-charge record needs energy and an odometer reading.');
                }
                if ($this->input('charging_start_soc') !== null && $this->input('charging_end_soc') !== null && (int) $this->input('charging_end_soc') < (int) $this->input('charging_start_soc')) {
                    $validator->errors()->add('charging_end_soc', 'The ending state of charge cannot be below the starting state of charge.');
                }
            } elseif (VehicleDecimalValue::money($amount) === null) {
                $validator->errors()->add('amount', 'Enter a non-negative amount with up to 16 whole and 2 fractional digits.');
            }
        });
    }

    private function hasOptionalValue(mixed $value): bool
    {
        return $value !== null && (! is_string($value) || trim($value) !== '');
    }
}
