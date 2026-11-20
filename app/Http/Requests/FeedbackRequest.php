<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'outfit_id' => ['required', 'integer', 'exists:outfits,id'],
            'comfort_status' => [
                'required',
                'string',
                Rule::in(['comfortable', 'uncomfortable', 'not_worn']),
            ],
            'reason_tags' => ['nullable', 'array'],
            'reason_tags.*' => [
                'string',
                Rule::in(['heat', 'texture', 'friction', 'activity', 'other']),
            ],
        ];
    }
}
