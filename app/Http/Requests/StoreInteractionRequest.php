<?php

namespace App\Http\Requests;

use App\Models\RecommendationInteraction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInteractionRequest extends FormRequest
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
            'catalog_version' => ['nullable', 'string', Rule::in(['v0', 'v2'])],
            'interaction_type' => ['required', 'string', Rule::in(RecommendationInteraction::TYPES)],
            'outfit_id' => ['nullable', 'integer', 'exists:outfits,id'],
            'item_identifier' => ['required', 'string', 'max:128'],
            'replacement_item_identifier' => [
                'nullable',
                'required_if:interaction_type,replaced',
                'string',
                'max:128',
                'different:item_identifier',
            ],
            'outfit_type' => ['nullable', 'string', 'max:32'],
            'context_snapshot' => ['nullable', 'array'],
            'attribute_snapshot' => ['nullable', 'array'],
            'replacement_attribute_snapshot' => ['nullable', 'array'],
        ];
    }
}
