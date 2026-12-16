<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComfortProfileRequest;
use App\Http\Requests\InterpretPreferenceRequest;
use App\Models\ComfortProfile;
use App\Models\Region;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Services\Normalization\MaterialTextNormalizer;
use App\Services\Normalization\PreferenceInterpretationService;
use App\Services\Recommendation\PreferenceAdaptationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ComfortProfileController extends Controller
{
    /**
     * Show the form for editing the user's comfort profile.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('comfort-profile/edit', [
            'profile' => $this->serializeProfile($user->comfortProfile),
            'regions' => Region::orderBy('province_name')->orderBy('city_name')->get(),
        ]);
    }

    /**
     * Show the gamified click-only onboarding wizard for new or returning users.
     */
    public function onboarding(Request $request): Response
    {
        $user = $request->user();
        $profile = $user->comfortProfile;

        return Inertia::render('onboarding/comfort-quest', [
            'profile' => $this->serializeProfile($profile),
            'regions' => Region::orderBy('province_name')->orderBy('city_name')->get(),
            'hasComfortProfile' => $profile !== null,
        ]);
    }

    /**
     * Update or create the user's comfort profile.
     */
    public function update(ComfortProfileRequest $request, MaterialTextNormalizer $normalizer): RedirectResponse
    {
        $this->persistProfile($request->user(), $request->validated(), $normalizer);
        $message = 'Profil preferensi kenyamanan berhasil diperbarui.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('status', $message);
    }

    /**
     * Persist onboarding answers and redirect user straight to the V2 outfit planner.
     */
    public function storeOnboarding(ComfortProfileRequest $request, MaterialTextNormalizer $normalizer): RedirectResponse
    {
        $this->persistProfile($request->user(), $request->validated(), $normalizer);
        $message = 'Profil kenyamanan & wilayah cuacamu berhasil disimpan!';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()
            ->route('outfits.planner-v2')
            ->with('status', $message);
    }

    private function serializeProfile(?ComfortProfile $profile): ?array
    {
        if (! $profile) {
            return null;
        }

        return [
            'id' => $profile->id,
            'trigger_preferences' => $profile->trigger_preferences ?? [],
            'other_trigger_note' => $profile->other_trigger_note,
            'fit_preferences' => $profile->fit_preferences ?? [],
            'avoided_fits' => $profile->avoided_fits ?? [],
            'breathability_preference' => $profile->breathability_preference,
            'preferred_materials' => $profile->preferred_materials ?? [],
            'avoided_materials' => $profile->avoided_materials ?? [],
            'preferred_colors' => $profile->preferred_colors ?? [],
            'max_price' => $profile->max_price,
            'strict_price_filter' => (bool) $profile->strict_price_filter,
            'strict_exclude_all_layers' => (bool) $profile->strict_exclude_all_layers,
            'notes' => $profile->notes,
            'default_region_code' => $profile->default_region_code,
            'catalog_scope' => $profile->catalog_scope ?? 'all',
        ];
    }

    /**
     * Shared persistence helper preserving omitted partial-update fields.
     *
     * @param  array<string, mixed>  $validated
     */
    private function persistProfile(User $user, array $validated, MaterialTextNormalizer $normalizer): ComfortProfile
    {
        $existing = ComfortProfile::where('user_id', $user->id)->first();

        $preferredMaterials = array_key_exists('preferred_materials', $validated)
            ? $normalizer->normalizeList($validated['preferred_materials'] ?? [])['effective_terms']
            : ($existing?->preferred_materials ?? []);

        $avoidedMaterials = array_key_exists('avoided_materials', $validated)
            ? $normalizer->normalizeList($validated['avoided_materials'] ?? [])['effective_terms']
            : ($existing?->avoided_materials ?? []);

        $avoidedFits = array_key_exists('avoided_fits', $validated)
            ? array_values(array_unique($validated['avoided_fits'] ?? []))
            : ($existing?->avoided_fits ?? []);

        $breathabilityPreference = array_key_exists('breathability_preference', $validated)
            ? $validated['breathability_preference']
            : $existing?->breathability_preference;

        $preferredColors = array_key_exists('preferred_colors', $validated)
            ? array_values(array_unique(array_map('strtolower', $validated['preferred_colors'] ?? [])))
            : ($existing?->preferred_colors ?? []);

        $maxPrice = array_key_exists('max_price', $validated)
            ? $validated['max_price']
            : $existing?->max_price;

        $strictPriceFilter = array_key_exists('strict_price_filter', $validated)
            ? (bool) $validated['strict_price_filter']
            : (bool) ($existing?->strict_price_filter ?? false);

        $strictExcludeAllLayers = array_key_exists('strict_exclude_all_layers', $validated)
            ? (bool) $validated['strict_exclude_all_layers']
            : (bool) ($existing?->strict_exclude_all_layers ?? false);

        $otherTriggerNote = array_key_exists('other_trigger_note', $validated)
            ? $validated['other_trigger_note']
            : $existing?->other_trigger_note;

        $notes = array_key_exists('notes', $validated)
            ? $validated['notes']
            : $existing?->notes;

        $defaultRegionCode = array_key_exists('default_region_code', $validated)
            ? ($validated['default_region_code'] ?: null)
            : $existing?->default_region_code;

        $catalogScope = array_key_exists('catalog_scope', $validated)
            ? ($validated['catalog_scope'] ?: 'all')
            : ($existing?->catalog_scope ?? 'all');

        return ComfortProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'trigger_preferences' => $validated['trigger_preferences'] ?? [],
                'other_trigger_note' => $otherTriggerNote,
                'fit_preferences' => $validated['fit_preferences'] ?? [],
                'avoided_fits' => $avoidedFits,
                'breathability_preference' => $breathabilityPreference,
                'preferred_materials' => $preferredMaterials,
                'avoided_materials' => $avoidedMaterials,
                'preferred_colors' => $preferredColors,
                'max_price' => $maxPrice,
                'strict_price_filter' => $strictPriceFilter,
                'strict_exclude_all_layers' => $strictExcludeAllLayers,
                'notes' => $notes,
                'default_region_code' => $defaultRegionCode,
                'catalog_scope' => $catalogScope,
            ]
        );
    }

    /**
     * Stateless AI-4 interpretation endpoint: returns structured candidate attributes
     * for user confirmation/correction without persisting to database.
     */
    public function interpret(
        InterpretPreferenceRequest $request,
        PreferenceInterpretationService $interpreter
    ): JsonResponse {
        $result = $interpreter->interpret((string) $request->validated()['text']);

        return response()->json($result);
    }

    /**
     * Inspect current bounded adaptive preference weights for user transparency (AI-2).
     */
    public function adaptiveWeights(Request $request): JsonResponse
    {
        $weights = UserAdaptiveWeight::where('user_id', $request->user()->id)
            ->orderBy('attribute_type')
            ->orderBy('attribute_value')
            ->get([
                'attribute_type',
                'attribute_value',
                'weight',
                'positive_count',
                'negative_count',
                'consecutive_negative_count',
                'last_interacted_at',
            ]);

        return response()->json([
            'weights' => $weights,
            'bounds' => [
                'min_weight' => (float) config('recommendation.adaptive_weights.min_weight', -3.0),
                'max_weight' => (float) config('recommendation.adaptive_weights.max_weight', 3.0),
            ],
        ]);
    }

    /**
     * Reset all adaptive preference weights manually without touching explicit ComfortProfile (AI-2).
     */
    public function resetAdaptiveWeights(
        Request $request,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $deleted = $adaptationService->resetUserWeights($request->user());

        return response()->json([
            'status' => 'reset',
            'deleted_count' => $deleted,
        ]);
    }

    /**
     * Reset/delete the user's comfort profile.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->comfortProfile) {
            $user->comfortProfile->delete();
        }
        $message = 'Profil preferensi kenyamanan telah direset.';
        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back()->with('status', $message);
    }
}
