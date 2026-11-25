<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecommendationRequest extends FormRequest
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
            'region_code' => ['required', 'string', 'exists:regions,adm4_code'],
            'activity' => [
                'required',
                'string',
                Rule::in([
                    'campus_work',
                    'casual_outdoor',
                    'indoor_ac',
                    'light_exercise',
                    'formal',
                ]),
            ],
            'exclude_garment_ids' => ['nullable', 'array'],
            'exclude_garment_ids.*' => ['integer', 'exists:garments,id'],
        ];
    }
}
