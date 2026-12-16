<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Services\Material\MaterialMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MaterialController extends Controller
{
    public function __construct(
        protected MaterialMatchingService $materialMatcher
    ) {}

    /**
     * Display the searchable material catalog with user comfort evaluation.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $profile = $user?->comfortProfile;

        $query = trim((string) $request->input('q', ''));
        $statusFilter = (string) $request->input('status', '');
        $textureFilter = (string) $request->input('texture', '');

        $materials = Material::query()
            ->when($query !== '', function ($builder) use ($query) {
                $builder->where(function ($b) use ($query) {
                    $b->where('name', 'like', "%{$query}%")
                        ->orWhere('composition', 'like', "%{$query}%");
                });
            })
            ->when($textureFilter !== '', function ($builder) use ($textureFilter) {
                $builder->where('texture', $textureFilter);
            })
            ->orderBy('name')
            ->get();

        $evaluatedMaterials = $materials->map(function (Material $material) use ($profile) {
            $eval = $this->materialMatcher->evaluateMaterial($material, $profile);

            return [
                'id' => $material->id,
                'name' => $material->name,
                'composition' => $material->composition,
                'texture' => $material->texture,
                'weight_class' => $material->weight_class,
                'breathability_note' => $material->breathability_note,
                'care_notes' => $material->care_notes,
                'image_url' => $material->image_url,
                'image_attribution' => $material->image_attribution,
                'description' => $material->description,
                'source_url' => $material->source_url,
                'source_checked_at' => $material->source_checked_at?->format('Y-m-d'),
                'source_conflict_note' => $material->source_conflict_note,
                'evaluation' => [
                    'status' => $eval['status'],
                    'is_compatible' => $eval['is_compatible'],
                    'avoid_recommended' => $eval['avoid_recommended'],
                    'avoid_reason' => $eval['avoid_reason'],
                    'has_source_conflict' => $eval['has_source_conflict'],
                    'source_conflict_note' => $eval['source_conflict_note'],
                    'reasons' => $eval['reasons'],
                    'missing_data' => $eval['missing_data'],
                ],
            ];
        })
            ->filter(fn ($item) => $item['evaluation']['status'] !== 'insufficient_data')
            ->sortBy(function ($item) {
                return match ($item['evaluation']['status']) {
                    'compatible' => 0,
                    'partial' => 1,
                    'avoid_recommended' => 2,
                    default => 3,
                };
            })
            ->values();

        if ($statusFilter !== '') {
            $evaluatedMaterials = $evaluatedMaterials->filter(function ($item) use ($statusFilter) {
                if ($statusFilter === 'consider') {
                    return in_array($item['evaluation']['status'], ['partial', 'avoid_recommended'], true);
                }
                if ($statusFilter === 'conflict') {
                    return $item['evaluation']['has_source_conflict'] === true;
                }

                return $item['evaluation']['status'] === $statusFilter;
            })->values();
        }

        return Inertia::render('materials/index', [
            'materials' => $evaluatedMaterials,
            'filters' => [
                'q' => $query,
                'status' => $statusFilter,
                'texture' => $textureFilter,
            ],
            'hasComfortProfile' => $profile !== null && (! empty($profile->trigger_preferences) || ! empty($profile->fit_preferences)),
        ]);
    }

    /**
     * Display the detail page for a single material with full user comfort evaluation.
     */
    public function show(Request $request, Material $material): Response
    {
        $user = $request->user();
        $profile = $user?->comfortProfile;
        $eval = $this->materialMatcher->evaluateMaterial($material, $profile);

        return Inertia::render('materials/show', [
            'material' => [
                'id' => $material->id,
                'name' => $material->name,
                'composition' => $material->composition,
                'texture' => $material->texture,
                'weight_class' => $material->weight_class,
                'breathability_note' => $material->breathability_note,
                'care_notes' => $material->care_notes,
                'image_url' => $material->image_url,
                'image_attribution' => $material->image_attribution,
                'description' => $material->description,
                'source_url' => $material->source_url,
                'source_checked_at' => $material->source_checked_at?->format('Y-m-d'),
                'source_conflict_note' => $material->source_conflict_note,
                'evaluation' => [
                    'status' => $eval['status'],
                    'is_compatible' => $eval['is_compatible'],
                    'avoid_recommended' => $eval['avoid_recommended'],
                    'avoid_reason' => $eval['avoid_reason'],
                    'has_source_conflict' => $eval['has_source_conflict'],
                    'source_conflict_note' => $eval['source_conflict_note'],
                    'reasons' => $eval['reasons'],
                    'missing_data' => $eval['missing_data'],
                ],
            ],
            'userTriggers' => $profile?->trigger_preferences ?? [],
            'hasComfortProfile' => $profile !== null && (! empty($profile->trigger_preferences) || ! empty($profile->fit_preferences)),
        ]);
    }

    /**
     * Match a single material against the authenticated user's comfort profile.
     */
    public function match(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'material_id' => ['required', 'integer', 'exists:materials,id'],
        ]);

        $material = Material::findOrFail($validated['material_id']);
        $user = $request->user();
        $eval = $this->materialMatcher->evaluateMaterial($material, $user?->comfortProfile);

        return response()->json([
            'material_id' => $material->id,
            'material' => [
                'id' => $material->id,
                'name' => $material->name,
                'composition' => $material->composition,
                'texture' => $material->texture,
                'weight_class' => $material->weight_class,
                'breathability_note' => $material->breathability_note,
            ],
            'evaluation' => $eval,
        ]);
    }
}
