<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class PlanOverrideRequest extends AdminActionRequest
{
    protected function extraRules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in(array_keys((array) config('plans.plans', [])))],
            'ends_at' => ['required', 'date', 'after:now', 'before:'.now()->addYears(3)->toDateString()],
        ];
    }
}
