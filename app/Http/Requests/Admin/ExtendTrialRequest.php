<?php

namespace App\Http\Requests\Admin;

class ExtendTrialRequest extends AdminActionRequest
{
    protected function extraRules(): array
    {
        return ['days' => ['required', 'integer', 'min:1', 'max:90']];
    }
}
