<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class StoreTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'gpx' => ['required', 'file', 'max:10240'],
            'name' => ['sometimes', 'nullable', 'string', 'max:160'],
        ];
    }
}
