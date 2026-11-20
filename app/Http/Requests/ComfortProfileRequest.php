<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ComfortProfileRequest extends FormRequest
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
            'trigger_preferences' => ['present', 'array'],
            'trigger_preferences.*' => [
                'string',
                Rule::in([
                    'heat_sensitive',
                    'rough_texture',
                    'friction_sensitive',
                    'stiff_fabric',
                    'heavy_fabric',
                    'other',
                ]),
            ],
            'other_trigger_note' => ['nullable', 'string', 'max:255'],
            'fit_preferences' => ['present', 'array'],
            'fit_preferences.*' => [
                'string',
                Rule::in([
                    'loose',
                    'regular',
                    'breathable_cut',
                    'minimal_seams',
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
