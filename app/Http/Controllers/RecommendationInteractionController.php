<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInteractionRequest;
use App\Models\Outfit;
use App\Services\Recommendation\PreferenceAdaptationService;
use App\Services\Recommendation\InteractionEventConflictException;
use Illuminate\Http\JsonResponse;

class RecommendationInteractionController extends Controller
{
    /**
     * Record a recommendation interaction (selected, replaced, rejected, liked, disliked)
     * and update bounded adaptive preference weights for the authenticated user.
     */
    public function store(
        StoreInteractionRequest $request,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $user = $request->user();
        $validated = $request->validated();

        if (! empty($validated['outfit_id'])) {
            $outfit = Outfit::findOrFail($validated['outfit_id']);
            if ($outfit->user_id !== $user->id) {
                abort(403, 'Akses ditolak: Anda tidak memiliki akses ke outfit ini.');
            }
        }

        try {
            $result = $adaptationService->recordInteraction($user, $validated);
        } catch (InteractionEventConflictException $e) {
            return response()->json([
                'status' => 'event_id_conflict',
                'message' => 'event_id sudah digunakan dengan payload interaksi yang berbeda.',
            ], 409);
        }

        return response()->json([
            'status' => 'recorded',
            'interaction_id' => $result['interaction']->id,
            'interaction_type' => $result['interaction']->interaction_type,
            'item_identifier' => $result['interaction']->item_identifier,
            'replacement_item_identifier' => $result['interaction']->replacement_item_identifier,
            'updated_weights' => $result['updated_weights'],
            'deduplicated' => $result['deduplicated'] ?? false,
        ], 201);
    }
}
