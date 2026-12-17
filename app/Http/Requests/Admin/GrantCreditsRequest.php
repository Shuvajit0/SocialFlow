<?php

namespace App\Http\Requests\Admin;

class GrantCreditsRequest extends AdminActionRequest
{
    protected function extraRules(): array
    {
        return ['credits' => ['required', 'integer', 'min:1', 'max:100000']];
    }
}
