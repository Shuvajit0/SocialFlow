<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Every super-admin action needs a reason (422 without one). Access is
 * decided by the `super-admin` middleware, not here.
 */
class AdminActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:'.config('admin.reason_min', 5), 'max:'.config('admin.reason_max', 1000)],
            ...$this->extraRules(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraRules(): array
    {
        return [];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
