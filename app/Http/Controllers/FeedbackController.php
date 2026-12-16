<?php

namespace App\Http\Controllers;

use App\Http\Requests\FeedbackRequest;
use App\Models\Feedback;
use App\Models\Outfit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class FeedbackController extends Controller
{
    /**
     * Store or update a comfort check-in feedback for an outfit.
     */
    public function store(FeedbackRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $outfit = Outfit::findOrFail($validated['outfit_id']);

        // Enforce strict ownership: user can only submit feedback for their own outfits
        if ($outfit->user_id !== $user->id) {
            abort(403, 'Akses ditolak: Anda tidak memiliki akses ke outfit ini.');
        }

        // Prevent accidental duplicates per outfit using updateOrCreate
        $feedback = Feedback::updateOrCreate(
            [
                'user_id' => $user->id,
                'outfit_id' => $outfit->id,
            ],
            [
                'comfort_status' => $validated['comfort_status'],
                'reason_tags' => $validated['reason_tags'] ?? null,
            ]
        );

        $message = 'Feedback tersimpan; kamu dapat memperbarui preferensi jika diperlukan.';

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
                'feedback' => $feedback,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back()->with('status', $message);
    }

    /**
     * Remove the specified feedback.
     */
    public function destroy(Request $request, Feedback $feedback): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $feedback);

        $feedback->delete();

        $message = 'Feedback berhasil dihapus.';

        if ($request->wantsJson()) {
            return response()->json([
                'message' => $message,
            ]);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back()->with('status', $message);
    }
}
