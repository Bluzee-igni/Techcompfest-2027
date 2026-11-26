<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComfortProfileRequest;
use App\Models\ComfortProfile;
use App\Services\Normalization\MaterialTextNormalizer;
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
        $profile = $user->comfortProfile;

        return Inertia::render('comfort-profile/edit', [
            'profile' => $profile ? [
                'id' => $profile->id,
                'trigger_preferences' => $profile->trigger_preferences ?? [],
                'other_trigger_note' => $profile->other_trigger_note,
                'fit_preferences' => $profile->fit_preferences ?? [],
                'preferred_materials' => $profile->preferred_materials ?? [],
                'avoided_materials' => $profile->avoided_materials ?? [],
                'preferred_colors' => $profile->preferred_colors ?? [],
                'max_price' => $profile->max_price,
                'strict_price_filter' => (bool) $profile->strict_price_filter,
                'strict_exclude_all_layers' => (bool) $profile->strict_exclude_all_layers,
                'notes' => $profile->notes,
            ] : null,
        ]);
    }

    /**
     * Update or create the user's comfort profile.
     */
    public function update(ComfortProfileRequest $request, MaterialTextNormalizer $normalizer): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $prefNorm = $normalizer->normalizeList($validated['preferred_materials'] ?? []);
        $avoidNorm = $normalizer->normalizeList($validated['avoided_materials'] ?? []);

        ComfortProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'trigger_preferences' => $validated['trigger_preferences'] ?? [],
                'other_trigger_note' => $validated['other_trigger_note'] ?? null,
                'fit_preferences' => $validated['fit_preferences'] ?? [],
                'preferred_materials' => $prefNorm['effective_terms'],
                'avoided_materials' => $avoidNorm['effective_terms'],
                'preferred_colors' => array_values(array_unique(array_map('strtolower', $validated['preferred_colors'] ?? []))),
                'max_price' => $validated['max_price'] ?? null,
                'strict_price_filter' => (bool) ($validated['strict_price_filter'] ?? false),
                'strict_exclude_all_layers' => (bool) ($validated['strict_exclude_all_layers'] ?? false),
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return back()->with('status', 'Profil preferensi kenyamanan berhasil diperbarui.');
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

        return back()->with('status', 'Profil preferensi kenyamanan telah direset.');
    }
}
