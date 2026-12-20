<?php

namespace App\Http\Requests;

use App\Services\Reminders\ReminderService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:read,dismiss,snooze'],
            'until' => ['exclude_unless:action,snooze', 'required', ...ReminderService::SNOOZE_DATETIME_RULES],
        ];
    }
}
