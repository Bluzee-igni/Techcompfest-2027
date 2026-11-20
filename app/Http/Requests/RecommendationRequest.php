<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecommendationRequest extends FormRequest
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
        ];
    }
}
