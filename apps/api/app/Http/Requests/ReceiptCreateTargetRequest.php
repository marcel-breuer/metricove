<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceiptCreateTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_type' => ['required', 'in:vehicle'],
            'vehicle_id' => ['required_if:target_type,vehicle', 'nullable', 'integer', 'min:1'],
            'vehicle_category' => ['required_if:target_type,vehicle', 'nullable', 'in:fuel,charging,maintenance,insurance,tax,registration,finance,other'],
        ];
    }
}
