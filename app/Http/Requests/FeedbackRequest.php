<?php

namespace App\Http\Requests;

use App\Enums\FeedbackComfortStatus;
use App\Enums\FeedbackReasonTag;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'outfit_id' => ['required', 'integer', 'exists:outfits,id'],
            'comfort_status' => [
                'required',
                'string',
                Rule::enum(FeedbackComfortStatus::class),
            ],
            'reason_tags' => ['nullable', 'array'],
            'reason_tags.*' => [
                'string',
                Rule::enum(FeedbackReasonTag::class),
            ],
        ];
    }
}
