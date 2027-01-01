<?php

namespace App\Http\Requests;

use App\Services\Vehicles\VehicleDecimalValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

class ConfirmReceiptRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => is_string($this->input('currency')) ? strtoupper(trim($this->input('currency'))) : $this->input('currency'),
            'idempotency_key' => $this->header('Idempotency-Key'),
        ]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $file = $this->file('file');
        $fileRules = ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];
        if ($file instanceof UploadedFile && $file->getMimeType() !== 'application/pdf') {
            $fileRules[] = 'image';
            $fileRules[] = 'dimensions:max_width=6000,max_height=6000';
        }

        return [
            'file' => $fileRules,
            'preview_token' => ['required', 'string', 'max:10000'],
            'confirmed' => ['accepted'],
            'idempotency_key' => ['required', 'uuid'],
            'target_type' => ['required', 'in:archive,vehicle'],
            'vehicle_id' => ['required_if:target_type,vehicle', 'nullable', 'integer', 'min:1'],
            'vehicle_category' => ['required_if:target_type,vehicle', 'nullable', 'in:fuel,charging,maintenance,insurance,tax,registration,finance,other'],
            'description' => ['required', 'string', 'max:200'],
            'merchant' => ['nullable', 'string', 'max:200'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'invoice_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable'],
            'currency' => ['required', 'string', 'regex:/\A[A-Z]{3}\z/'],
            'tax_amount' => ['nullable'],
            'fuel_liters' => ['nullable', 'regex:/\A\d{1,11}(?:\.\d{1,3})?\z/'],
            'fuel_unit_price' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,4})?\z/'],
            'fuel_odometer_value' => ['nullable', 'regex:/\A\d{1,17}(?:\.\d{1,3})?\z/'],
            'fuel_full_tank' => ['sometimes', 'boolean'],
            'charging_kwh' => ['nullable', 'regex:/\A\d{1,11}(?:\.\d{1,3})?\z/'],
            'charging_unit_price' => ['nullable', 'regex:/\A\d{1,10}(?:\.\d{1,4})?\z/'],
            'charging_odometer_value' => ['nullable', 'regex:/\A\d{1,17}(?:\.\d{1,3})?\z/'],
            'charging_charger_type' => ['nullable', 'in:home,ac,dc'],
            'charging_start_soc' => ['nullable', 'integer', 'between:0,100'],
            'charging_end_soc' => ['nullable', 'integer', 'between:0,100'],
            'charging_full_charge' => ['sometimes', 'boolean'],
            'reviewed_fields' => ['sometimes', 'array', 'max:9'],
            'reviewed_fields.*' => ['string', 'distinct', 'in:merchant,invoice_number,invoice_date,amount,currency,tax_amount,fuel_liters,fuel_unit_price,fuel_odometer_value'],
            'duplicate_acknowledged' => ['sometimes', 'boolean'],
            'shared_with_household' => ['sometimes', 'boolean'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $taxAmount = $this->input('tax_amount');
            if ($taxAmount !== null && $taxAmount !== '' && VehicleDecimalValue::money($taxAmount) === null) {
                $validator->errors()->add('tax_amount', 'Enter a non-negative tax amount with up to 16 whole and 2 fractional digits.');
            }

            $fuelLiters = $this->input('fuel_liters');
            $fuelUnitPrice = $this->input('fuel_unit_price');
            $fuelOdometerValue = $this->input('fuel_odometer_value');
            $fuelFullTank = filter_var($this->input('fuel_full_tank', false), FILTER_VALIDATE_BOOL);
            $chargingFull = filter_var($this->input('charging_full_charge', false), FILTER_VALIDATE_BOOL);
            if ($fuelFullTank && ($this->input('target_type') !== 'vehicle' || $this->input('vehicle_category') !== 'fuel')) {
                $validator->errors()->add('fuel_full_tank', 'Full-tank details are only available for vehicle fuel costs.');
            }
            if (($this->input('target_type') === 'vehicle' && $this->input('vehicle_category') === 'fuel')
                || ($fuelLiters !== null && $fuelLiters !== '') || ($fuelUnitPrice !== null && $fuelUnitPrice !== '')) {
                try {
                    VehicleDecimalValue::calculateFuelValues($this->input('amount'), $fuelLiters, $fuelUnitPrice);
                } catch (ValidationException $exception) {
                    foreach ($exception->errors() as $field => $messages) {
                        foreach ($messages as $message) {
                            $validator->errors()->add($field, $message);
                        }
                    }
                    if ($this->input('vehicle_category') === 'charging') {
                        try {
                            VehicleDecimalValue::calculateChargingValues($this->input('amount'), $this->input('charging_kwh'), $this->input('charging_unit_price'));
                        } catch (ValidationException $exception) {
                            foreach ($exception->errors() as $field => $messages) {
                                foreach ($messages as $message) {
                                    $validator->errors()->add($field, $message);
                                }
                            }
                        }
                        if ($chargingFull && ($this->input('charging_odometer_value') === null || $this->input('charging_odometer_value') === '')) {
                            $validator->errors()->add('charging_full_charge', 'A full-charge record needs an odometer reading.');
                        }
                        if ($this->input('charging_start_soc') !== null && $this->input('charging_end_soc') !== null && (int) $this->input('charging_end_soc') < (int) $this->input('charging_start_soc')) {
                            $validator->errors()->add('charging_end_soc', 'The ending state of charge cannot be below the starting state of charge.');
                        }
                    }
                }
            } elseif (VehicleDecimalValue::money($this->input('amount')) === null) {
                $validator->errors()->add('amount', 'Enter a non-negative amount with up to 16 whole and 2 fractional digits.');
            }
            if ($fuelOdometerValue !== null && $fuelOdometerValue !== '' && VehicleDecimalValue::distance($fuelOdometerValue) === null) {
                $validator->errors()->add('fuel_odometer_value', 'Enter a non-negative odometer value with up to 17 whole and 3 fractional digits.');
            }
        });
    }
}
