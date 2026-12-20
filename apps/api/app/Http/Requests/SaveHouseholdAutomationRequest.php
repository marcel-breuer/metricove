<?php

namespace App\Http\Requests;

use App\Services\Automations\AutomationAction;
use App\Services\Automations\AutomationTrigger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveHouseholdAutomationRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $meter = $this->input('trigger') === AutomationTrigger::MeterOverdue->value;
        $vehicle = $this->input('trigger') === AutomationTrigger::VehicleService->value;
        $shopping = $this->input('action') === AutomationAction::AddShoppingItem->value;
        $pantryRefill = $shopping && $this->input('trigger') === AutomationTrigger::PantryLow->value;

        return [
            'name' => ['required', 'string', 'max:120'],
            'visibility' => ['required', 'in:private,household'],
            'trigger' => ['required', Rule::enum(AutomationTrigger::class)],
            'subject_id' => ['required', 'integer', 'min:1'],
            'trigger_threshold' => [$meter || $vehicle ? 'required' : 'prohibited', 'nullable', 'integer', 'min:1', $meter ? 'max:365' : 'max:1000000'],
            'action' => ['required', Rule::enum(AutomationAction::class)],
            'shopping_list_id' => [$shopping ? 'required' : 'prohibited', 'nullable', 'integer', 'min:1'],
            'action_text' => [$pantryRefill ? 'nullable' : 'required', 'string', 'max:180'],
        ];
    }
}
