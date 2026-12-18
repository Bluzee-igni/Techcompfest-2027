<?php

namespace App\Http\Controllers;

use App\Models\Outfit;
use App\Models\V2Product;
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

        $paginator = Outfit::where('user_id', $user->id)
            ->with(['weatherSnapshot', 'region', 'feedback'])
            ->latest()
            ->paginate(10);

        $v2Ids = $paginator->getCollection()
            ->flatMap(fn (Outfit $outfit) => ($outfit->catalog_version ?? 'v0') === 'v2' ? ($outfit->selected_v2_product_ids ?? []) : [])
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();

        $v2ProductsMap = empty($v2Ids)
            ? collect()
            : V2Product::with('sections.components')
                ->whereIn('product_id', $v2Ids)
                ->get(['id', 'product_id', 'product_name', 'category', 'image_urls'])
                ->keyBy('product_id');

        $outfits = $paginator
            ->through(function (Outfit $outfit) use ($v2ProductsMap) {
                $v2Summaries = ($outfit->catalog_version ?? 'v0') === 'v2'
                    ? collect($outfit->selected_v2_product_ids ?? [])
                        ->map(function (string $pid) use ($v2ProductsMap) {
                            $p = $v2ProductsMap->get($pid);
                            if (! $p) {
                                return null;
                            }

                            return [
                                'product_id' => $p->product_id,
                                'product_name' => $p->product_name,
                                'category' => $p->category,
                                'image_url' => is_array($p->image_urls) ? ($p->image_urls[0] ?? null) : null,
                                'materials' => $p->sections
                                    ->flatMap(fn ($s) => $s->components->pluck('canonical_material'))
                                    ->filter(fn ($m) => is_string($m) && $m !== '' && $m !== 'unknown')
                                    ->unique()
                                    ->values()
                                    ->all(),
                            ];
                        })
                        ->filter()
                        ->values()
                        ->all()
                    : [];

                return [
                    'id' => $outfit->id,
                    'catalog_version' => $outfit->catalog_version ?? 'v0',
                    'activity' => $outfit->activity,
                    'selected_v2_product_ids' => $outfit->selected_v2_product_ids ?? [],
                    'v2_product_summaries' => $v2Summaries,
                    'v2_context' => $outfit->v2_context,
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
                    'has_missing_data' => collect($outfit->missing_data ?? [])->contains(function ($entry): bool {
                        $text = is_string($entry)
                            ? $entry
                            : (is_array($entry) ? (string) ($entry['message'] ?? $entry['field'] ?? '') : '');
                        $lower = strtolower(trim($text));
                        if ($lower === '') {
                            return false;
                        }

                        return ! str_contains($lower, 'fit_type')
                            && ! str_contains($lower, 'atribut potongan')
                            && ! str_contains($lower, 'informasi harga')
                            && ! str_contains($lower, 'mata uang')
                            && ! str_contains($lower, 'price_')
                            && $lower !== 'brand';
                    }),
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
                'catalog_version' => $outfit->catalog_version ?? 'v0',
                'activity' => $outfit->activity,
                'selected_v2_product_ids' => $outfit->selected_v2_product_ids ?? [],
                'v2_context' => $outfit->v2_context,
                'v2_products' => ($outfit->catalog_version === 'v2')
                    ? $outfit->v2_products->map(function ($p) {
                        return [
                            'product_id' => $p->product_id,
                            'product_name' => $p->product_name,
                            'category' => $p->category,
                            'brand' => $p->brand,
                            'price_amount' => $p->price_amount,
                            'material_eligibility' => $p->material_eligibility,
                            'formal_verification_status' => $p->formal_verification_status,
                            'source_url' => $p->source_url,
                            'image_urls' => $p->image_urls ?? [],
                            'sections' => $p->sections->map(fn ($s) => [
                                'section_id' => $s->section_id,
                                'section_name' => $s->section_name,
                                'section_role' => $s->section_role,
                                'contact_likelihood' => $s->contact_likelihood,
                                'components' => $s->components->map(fn ($c) => [
                                    'canonical_material' => $c->canonical_material,
                                    'base_fiber' => $c->base_fiber,
                                    'percentage' => $c->percentage,
                                    'sourcing_modifier' => $c->sourcing_modifier,
                                    'treatment_modifier' => $c->treatment_modifier,
                                    'fiber_variant_modifier' => $c->fiber_variant_modifier,
                                ])->values(),
                            ])->values(),
                        ];
                    })->values()
                    : [],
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
        $message = 'Kombinasi busana berhasil dihapus dari riwayat.';
        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return redirect()->route('outfits.history')
            ->with('status', $message);
    }
}
