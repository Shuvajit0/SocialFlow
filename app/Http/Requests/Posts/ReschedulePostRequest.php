<?php

namespace App\Http\Requests\Posts;

use App\Enums\PostStatus;
use App\Models\Post;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * Calendar drag and drop: a new wall-clock time in the given timezone.
 */
class ReschedulePostRequest extends FormRequest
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
        return [
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Post $post */
                $post = $this->route('post');

                // A draft may sit at any time; anything that will publish must be in the future.
                if ($post->status !== PostStatus::Draft && $this->scheduledAtUtc()->lessThanOrEqualTo(now())) {
                    $validator->errors()->add('scheduled_at', 'Pick a time in the future.');
                }
            },
        ];
    }

    public function scheduledAtUtc(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('scheduled_at'), (string) $this->input('timezone'))->utc();
        } catch (Throwable) {
            return CarbonImmutable::now()->subYear();
        }
    }
}
