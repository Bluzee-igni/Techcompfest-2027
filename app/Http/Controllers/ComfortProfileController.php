<?php

namespace App\Http\Controllers;

use App\Http\Requests\ComfortProfileRequest;
use App\Models\ComfortProfile;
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
                'notes' => $profile->notes,
            ] : null,
        ]);
    }

    /**
     * Update or create the user's comfort profile.
     */
    public function update(ComfortProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        ComfortProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'trigger_preferences' => $validated['trigger_preferences'] ?? [],
                'other_trigger_note' => $validated['other_trigger_note'] ?? null,
                'fit_preferences' => $validated['fit_preferences'] ?? [],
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
