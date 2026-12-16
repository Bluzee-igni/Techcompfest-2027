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
            'avoided_fits' => ['nullable', 'array'],
            'avoided_fits.*' => [
                'string',
                Rule::in([
                    'fitted',
                    'regular',
                    'loose',
                ]),
            ],
            'breathability_preference' => [
                'nullable',
                'string',
                Rule::in(['high', 'standard']),
            ],
            'preferred_materials' => ['nullable', 'array'],
            'preferred_materials.*' => ['string', 'max:64'],
            'avoided_materials' => ['nullable', 'array'],
            'avoided_materials.*' => ['string', 'max:64'],
            'preferred_colors' => ['nullable', 'array'],
            'preferred_colors.*' => ['string', 'max:64'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'strict_price_filter' => ['nullable', 'boolean'],
            'strict_exclude_all_layers' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'default_region_code' => [
                'nullable',
                'string',
                'max:32',
                Rule::exists('regions', 'adm4_code'),
            ],
            'catalog_scope' => [
                'nullable',
                'string',
                Rule::in(['all', 'unisex']),
            ],
        ];
    }
}
