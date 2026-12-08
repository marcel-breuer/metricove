<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UtilityCostSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
        ];
    }

    protected function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $from = $this->input('from');
            $to = $this->input('to');
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::parse(is_string($from) ? $from : now()->startOfYear()->toDateString());
            $end = CarbonImmutable::parse(is_string($to) ? $to : CarbonImmutable::today()->toDateString());
            if ($end->lt($start)) {
                $validator->errors()->add('to', 'The end date must not precede the start date.');
            } elseif ($end->gt($start->addYears(5))) {
                $validator->errors()->add('to', 'The date range may not exceed five years.');
            }
        });
    }
}
