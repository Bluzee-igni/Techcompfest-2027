<?php

namespace App\Services\Recommendation\V2;

use App\Models\V2Product;

class V2EligibilityGate
{
    /**
     * Fail-closed Eligibility Gate for Material Schema V2.
     *
     * @return array{
     *     eligible: bool,
     *     status: string,
     *     is_verified: bool,
     *     tier_bonus: float,
     *     verification_notice: array{status: string, formal_verification: string, message: string}
     * }
     */
    public function evaluate(V2Product $product): array
    {
        $status = (string) ($product->material_eligibility ?? '');
        $formalStatus = (string) ($product->formal_verification_status ?? 'not_ratified');
        $verifiedBonus = (float) config('recommendation.experimental_weights.verified_tier_bonus', 1000.0);

        if ($status === 'verified_eligible' && $formalStatus === 'ratified') {
            return [
                'eligible' => true,
                'status' => $status,
                'is_verified' => true,
                'tier_bonus' => $verifiedBonus,
                'verification_notice' => [
                    'status' => 'verified_eligible',
                    'formal_verification' => 'ratified',
                    'message' => 'Komposisi material telah diverifikasi secara formal.',
                ],
            ];
        }

        if ($status === 'valid_unverified') {
            return [
                'eligible' => true,
                'status' => $status,
                'is_verified' => false,
                'tier_bonus' => 0.0,
                'verification_notice' => [
                    'status' => 'valid_unverified',
                    'formal_verification' => $formalStatus ?: 'not_ratified',
                    'message' => 'Komposisi diekstrak otomatis dari sumber vendor dan belum diverifikasi secara formal/laboratorium.',
                ],
            ];
        }

        // Fail-closed: verified_eligible without ratification, quarantined_unresolved,
        // insufficient_material_data, requires_schema_support, source_error_blocked, or unknown.
        return [
            'eligible' => false,
            'status' => $status !== '' ? $status : 'unknown',
            'is_verified' => false,
            'tier_bonus' => 0.0,
            'verification_notice' => [
                'status' => $status !== '' ? $status : 'unknown',
                'formal_verification' => $formalStatus ?: 'not_ratified',
                'message' => 'Produk tidak memenuhi Eligibility Gate untuk rekomendasi.',
            ],
        ];
    }

    public function isEligible(V2Product $product): bool
    {
        return $this->evaluate($product)['eligible'];
    }
}
