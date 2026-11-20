<?php

namespace App\Http\Controllers;

use App\Models\Outfit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OutfitHistoryController extends Controller
{
    /**
     * Display a listing of user's saved outfits.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        $outfits = Outfit::where('user_id', $user->id)
            ->with(['weatherSnapshot', 'region', 'feedback'])
            ->latest()
            ->paginate(10)
            ->through(function (Outfit $outfit) {
                return [
                    'id' => $outfit->id,
                    'activity' => $outfit->activity,
                    'region' => $outfit->region ? [
                        'adm4_code' => $outfit->region->adm4_code,
                        'village_name' => $outfit->region->village_name,
                        'city_name' => $outfit->region->city_name,
                    ] : null,
                    'weather' => $outfit->weatherSnapshot ? [
                        'temperature' => $outfit->weatherSnapshot->temperature,
                        'humidity' => $outfit->weatherSnapshot->humidity,
                        'weather_desc' => $outfit->weatherSnapshot->weather_desc,
                    ] : null,
                    'garments' => $outfit->garments->map(function ($g) {
                        return [
                            'id' => $g->id,
                            'name' => $g->name,
                            'category' => $g->category,
                            'fit_type' => $g->fit_type,
                            'image_url' => $g->image_url,
                            'material' => $g->material ? [
                                'name' => $g->material->name,
                                'texture' => $g->material->texture,
                                'weight_class' => $g->material->weight_class,
                            ] : null,
                        ];
                    }),
                    'reasons_count' => count($outfit->recommendation_reasons ?? []),
                    'has_missing_data' => ! empty($outfit->missing_data),
                    'feedback' => $outfit->feedback ? [
                        'id' => $outfit->feedback->id,
                        'comfort_status' => $outfit->feedback->comfort_status,
                        'reason_tags' => $outfit->feedback->reason_tags,
                    ] : null,
                    'created_at' => $outfit->created_at?->format('d M Y, H:i'),
                ];
            });

        return Inertia::render('outfits/history', [
            'outfits' => $outfits,
        ]);
    }

    /**
     * Display the specified saved outfit.
     */
    public function show(Request $request, Outfit $outfit): Response
    {
        Gate::authorize('view', $outfit);

        $outfit->load(['weatherSnapshot', 'region', 'feedback']);

        return Inertia::render('outfits/show', [
            'outfit' => [
                'id' => $outfit->id,
                'activity' => $outfit->activity,
                'region' => $outfit->region ? [
                    'adm4_code' => $outfit->region->adm4_code,
                    'village_name' => $outfit->region->village_name,
                    'city_name' => $outfit->region->city_name,
                    'province_name' => $outfit->region->province_name,
                ] : null,
                'weather' => $outfit->weatherSnapshot ? [
                    'temperature' => $outfit->weatherSnapshot->temperature,
                    'humidity' => $outfit->weatherSnapshot->humidity,
                    'weather_desc' => $outfit->weatherSnapshot->weather_desc,
                    'wind_speed' => $outfit->weatherSnapshot->wind_speed,
                ] : null,
                'garments' => $outfit->garments->map(function ($g) {
                    return [
                        'id' => $g->id,
                        'name' => $g->name,
                        'category' => $g->category,
                        'fit_type' => $g->fit_type,
                        'image_url' => $g->image_url,
                        'material' => $g->material ? [
                            'name' => $g->material->name,
                            'composition' => $g->material->composition,
                            'texture' => $g->material->texture,
                            'weight_class' => $g->material->weight_class,
                            'breathability_note' => $g->material->breathability_note,
                            'care_notes' => $g->material->care_notes,
                            'source_url' => $g->material->source_url,
                            'source_conflict_note' => $g->material->source_conflict_note,
                        ] : null,
                    ];
                }),
                'recommendation_reasons' => $outfit->recommendation_reasons ?? [],
                'missing_data' => $outfit->missing_data ?? [],
                'feedback' => $outfit->feedback ? [
                    'id' => $outfit->feedback->id,
                    'comfort_status' => $outfit->feedback->comfort_status,
                    'reason_tags' => $outfit->feedback->reason_tags,
                ] : null,
                'created_at' => $outfit->created_at?->format('d M Y, H:i'),
            ],
        ]);
    }

    /**
     * Remove the specified outfit from storage.
     */
    public function destroy(Request $request, Outfit $outfit): RedirectResponse
    {
        Gate::authorize('delete', $outfit);

        $outfit->delete();

        return redirect()->route('outfits.history')
            ->with('status', 'Kombinasi busana berhasil dihapus dari riwayat.');
    }
}
