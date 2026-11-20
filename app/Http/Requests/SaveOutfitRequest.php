<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOutfitRequest extends FormRequest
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
            'garment_ids' => ['required', 'array', 'min:1'],
            'garment_ids.*' => ['integer', 'exists:garments,id'],
            'weather_snapshot_id' => ['nullable', 'integer', 'exists:weather_snapshots,id'],
            'recommendation_reasons' => ['required', 'array'],
            'missing_data' => ['nullable', 'array'],
        ];
    }
}
