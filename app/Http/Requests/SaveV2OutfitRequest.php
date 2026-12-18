<?php

namespace App\Http\Requests;

use App\Models\Outfit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveV2OutfitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if ($user === null) {
            return false;
        }

        $outfit = $this->route('outfit');
        if ($outfit instanceof Outfit) {
            return $user->can('update', $outfit);
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'v2_product_ids' => ['required', 'array', 'min:1', 'max:3'],
            'v2_product_ids.*' => ['required', 'string', 'distinct', 'exists:v2_products,product_id'],
            'region_code' => ['nullable', 'string', 'exists:regions,adm4_code'],
            'activity' => [
                'required',
                'string',
                Rule::in(['campus_work', 'casual_outdoor', 'indoor_ac', 'light_exercise', 'formal']),
            ],
            'outfit_type' => [
                'required',
                'string',
                Rule::in([
                    'top_bottom',
                    'top_bottom_outer',
                    'one_piece',
                    'one_piece_outer',
                    'top',
                    'bottom',
                    'outer',
                ]),
            ],
            'mode' => ['required', 'string', Rule::in(['browse', 'personalized'])],
            'weather_source_type' => ['required', 'string', Rule::in(['actual', 'fallback_mild'])],
            'weather_tag' => ['nullable', 'string', 'max:32'],
            'weather_snapshot_id' => ['nullable', 'integer', 'exists:weather_snapshots,id'],
            'recommendation_reasons' => ['present', 'array'],
            'recommendation_reasons.*' => ['string'],
            'missing_data' => ['nullable', 'array'],
        ];
    }
}
