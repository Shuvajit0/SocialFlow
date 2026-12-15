<?php

namespace App\Http\Requests\Channels;

use App\Models\Channel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTimeSlotRequest extends FormRequest
{
    /**
     * Role checks happen in the controller (they need the current workspace).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Channel $channel */
        $channel = $this->route('channel');

        return [
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'time' => [
                'required', 'date_format:H:i',
                Rule::unique('time_slots', 'time')
                    ->where('channel_id', $channel->id)
                    ->where('day_of_week', (int) $this->input('day_of_week')),
            ],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'time.unique' => 'This channel already has a slot at that time.',
        ];
    }
}
