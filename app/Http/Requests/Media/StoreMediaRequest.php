<?php

namespace App\Http\Requests\Media;

use App\Enums\MediaType;
use Illuminate\Foundation\Http\FormRequest;

class StoreMediaRequest extends FormRequest
{
    /**
     * Role checks happen in the controller (they need the current workspace).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Allowed mime types come from config('media.types'); the size limit
     * depends on whether the upload is an image or a video.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mimes = collect(config('media.types'))->pluck('mimes')->flatten()->all();

        $type = $this->file('file')?->getMimeType() !== null
            ? MediaType::fromMime((string) $this->file('file')->getMimeType())
            : null;

        $maxKb = $type !== null
            ? (int) config("media.types.{$type->value}.max_kb")
            : (int) collect(config('media.types'))->max('max_kb');

        return [
            'file' => ['required', 'file', 'mimetypes:'.implode(',', $mimes), 'max:'.$maxKb],
        ];
    }
}
