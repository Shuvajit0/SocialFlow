<?php

namespace App\Http\Requests\Posts;

use App\Models\Channel;
use App\Models\Media;
use App\Services\Posts\PostValidator;
use App\Services\Posts\PostWorkflow;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * Composer save (create and update). Drafts only need well-formed input that
 * belongs to the current workspace; scheduling / publishing now also runs the
 * platform rules (PostValidator), so errors show up while saving.
 */
class SavePostRequest extends FormRequest
{
    /**
     * Role checks happen in the controller (they need the current workspace).
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'content' => (string) $this->input('content', ''),
            'channel_ids' => array_values((array) $this->input('channel_ids', [])),
            'media_ids' => array_values((array) $this->input('media_ids', [])),
            'overrides' => (array) $this->input('overrides', []),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspaceId = app(CurrentWorkspace::class)->id();
        $publishing = $this->input('action') !== PostWorkflow::ACTION_DRAFT;

        return [
            'action' => ['required', Rule::in(PostWorkflow::ACTIONS)],
            'content' => ['present', 'string', 'max:65000'],
            'channel_ids' => [$publishing ? 'required' : 'present', 'array', 'max:50'],
            // Rule::exists bypasses the Eloquent scope: constrain the workspace explicitly.
            'channel_ids.*' => ['integer', 'distinct', Rule::exists('channels', 'id')->where('workspace_id', $workspaceId)],
            'overrides' => ['array'],
            'overrides.*' => ['nullable', 'string', 'max:65000'],
            'media_ids' => ['array', 'max:35'],
            'media_ids.*' => [
                'integer', 'distinct',
                Rule::exists('media', 'id')->where('workspace_id', $workspaceId)->whereNull('deleted_at'),
            ],
            'scheduled_at' => [
                Rule::requiredIf($this->input('action') === PostWorkflow::ACTION_SCHEDULE),
                'nullable', 'date_format:Y-m-d\TH:i',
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
            'channel_ids.required' => 'Pick at least one channel.',
            'channel_ids.*.exists' => 'One of the channels was not found in this workspace.',
            'media_ids.*.exists' => 'One of the media items was not found in this workspace.',
            'scheduled_at.required' => 'Pick a date and time.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('action') === PostWorkflow::ACTION_DRAFT) {
                    return;
                }

                if ($this->input('action') === PostWorkflow::ACTION_SCHEDULE) {
                    $at = $this->scheduledAtUtc();

                    if ($at === null || $at->lessThanOrEqualTo(now())) {
                        $validator->errors()->add('scheduled_at', 'Pick a time in the future.');
                    }
                }

                $errors = app(PostValidator::class)->validate(
                    $this->string('content')->toString(),
                    $this->channels(),
                    $this->overrides(),
                    $this->media(),
                );

                foreach ($errors as $key => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($key, $message);
                    }
                }
            },
        ];
    }

    public function action(): string
    {
        return (string) $this->input('action');
    }

    public function scheduledAtUtc(): ?CarbonImmutable
    {
        $local = $this->input('scheduled_at');

        if (! is_string($local) || $local === '') {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, (string) $this->input('timezone'))?->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Selected channels, in the order picked (workspace scoped).
     *
     * @return Collection<int, Channel>
     */
    public function channels(): Collection
    {
        $ids = array_map('intval', (array) $this->input('channel_ids', []));
        $channels = Channel::query()->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $channels->get($id))->filter()->values();
    }

    /**
     * Overrides for selected channels only; blank or same-as-main text -> null.
     *
     * @return array<int, string|null>
     */
    public function overrides(): array
    {
        $content = (string) $this->input('content', '');
        $overrides = [];

        foreach ((array) $this->input('channel_ids', []) as $id) {
            $text = $this->input("overrides.{$id}");
            $overrides[(int) $id] = is_string($text) && trim($text) !== '' && $text !== $content ? $text : null;
        }

        return $overrides;
    }

    /**
     * Selected media, in the given order (workspace scoped).
     *
     * @return Collection<int, Media>
     */
    public function media(): Collection
    {
        $ids = array_map('intval', (array) $this->input('media_ids', []));
        $media = Media::query()->whereKey($ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $media->get($id))->filter()->values();
    }
}
