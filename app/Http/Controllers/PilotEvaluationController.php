<?php

namespace App\Http\Controllers;

use App\Models\ComfortProfile;
use App\Models\User;
use App\Models\UserAdaptiveWeight;
use App\Services\Normalization\MaterialTextNormalizer;
use App\Services\Recommendation\PreferenceAdaptationService;
use App\Services\Recommendation\V2\V2RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PilotEvaluationController extends Controller
{
    private const SESSION_KEY = 'pilot_eval_session';

    private const ALLOWED_STUDY_PHASES = ['dry_run', 'pilot', 'main_study'];

    private const MASTER_CSV_HEADERS = [
        'respondent_id',
        'consent_given',
        'age_group',
        'scenario_id',
        'presentation_order',
        'shown_mode',
        'mapped_system_variant',
        's3_adaptive_iteration_completed',
        'q1_relevance',
        'q2_expected_comfort',
        'q3_activity_weather_fit',
        'q4_explanation_clarity',
        'q5_control_ease',
        'q6_personalization',
        'selection_time_sec',
        'recommendations_viewed_count',
        'items_replaced_count',
        'items_rejected_count',
        'did_select_outfit',
        'hard_filter_violation_count',
        'pref_more_relevant_shown',
        'pref_more_helpful_shown',
        'pref_more_relevant_unblinded',
        'pref_more_helpful_unblinded',
        'main_reason',
        'improvement_suggestion',
        'facilitator_notes',
    ];

    private const RESPONDENT_CSV_HEADERS = [
        'respondent_id',
        'consent_given',
        'guardian_or_school_consent',
        'age_group',
        'scenario_id',
        'shown_mode',
        'q1_relevance',
        'q2_expected_comfort',
        'q3_activity_weather_fit',
        'q4_explanation_clarity',
        'q5_control_ease',
        'q6_personalization',
        'pref_more_relevant_shown',
        'pref_more_helpful_shown',
        'main_reason',
        'improvement_suggestion',
    ];

    private const UNDER_18_GROUPS = ['di_bawah_15', '15_17'];

    /**
     * Separate Facilitator Setup & Control View (never exposed to respondents).
     * When locked for respondent handoff, returns 403 locked PIN gate with ZERO blinding data and no-store cache headers.
     */
    public function facilitator(Request $request): Response
    {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        $isLocked = is_array($session) && ! empty($session['locked_for_respondent']);

        if ($isLocked) {
            return response()
                ->view('pilot-eval-facilitator', [
                    'isLocked' => true,
                    'studyPhase' => $this->resolveStudyPhase(),
                    'pilotSession' => null,
                    'scenarios' => [],
                    'profile' => null,
                    'adaptiveWeights' => collect(),
                ], 403)
                ->withHeaders($this->noStoreHeaders());
        }

        $evaluationUser = $this->findSessionEvaluationUser($session, $request->user());
        $profile = $evaluationUser
            ? ComfortProfile::where('user_id', $evaluationUser->id)->first()
            : null;
        $weights = $evaluationUser
            ? UserAdaptiveWeight::where('user_id', $evaluationUser->id)
                ->orderBy('attribute_type')
                ->orderBy('attribute_value')
                ->get(['attribute_type', 'attribute_value', 'weight', 'positive_count', 'negative_count'])
            : collect();

        $viewSession = is_array($session) ? $session : null;
        if (is_array($viewSession)) {
            unset($viewSession['unlock_pin_hash'], $viewSession['evaluation_user_id']);
        }

        return response()
            ->view('pilot-eval-facilitator', [
                'isLocked' => false,
                'studyPhase' => $this->resolveStudyPhase(),
                'pilotSession' => $viewSession,
                'scenarios' => config('recommendation.pilot_eval.scenarios', []),
                'profile' => $profile,
                'adaptiveWeights' => $weights,
            ])
            ->withHeaders($this->noStoreHeaders());
    }

    /**
     * Separate Respondent Blinded View.
     * STRICT BLINDING: Never sends mode mapping, variant names, or facilitator notes into HTML/JS.
     */
    public function respondent(Request $request): Response
    {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        $orderedModes = ($session['presentation_order'] ?? 'A->B') === 'B->A'
            ? ['Mode B', 'Mode A']
            : ['Mode A', 'Mode B'];

        $publicScenarios = [];
        foreach (config('recommendation.pilot_eval.scenarios', []) as $id => $sc) {
            $publicScenarios[$id] = [
                'id' => $sc['id'],
                'title' => $sc['title'],
                'description' => $sc['description'],
                'weather_label' => $sc['weather_label'],
                'is_adaptive_iteration' => (bool) ($sc['is_adaptive_iteration'] ?? false),
            ];
        }

        $hasSession = is_array($session) && ! empty($session['respondent_id']);
        $draft = ($hasSession && is_array($session['draft'] ?? null)) ? $session['draft'] : null;

        return response()
            ->view('pilot-eval-respondent', [
                'hasSession' => $hasSession,
                'respondentId' => $hasSession ? (string) $session['respondent_id'] : '',
                'orderedModes' => $orderedModes,
                'scenarios' => $publicScenarios,
                'under18PreVerified' => $hasSession && ! empty($session['under_18_guardian_verified']) && ! empty($session['guardian_consent_ref']),
                'alreadySubmitted' => $hasSession && ! empty($session['submitted']),
                'draft' => $draft,
            ])
            ->withHeaders($this->noStoreHeaders());
    }

    /**
     * Facilitator configures respondent code, A->B / B->A order, server-only Mode A/B mapping,
     * under-18 written-consent verification, and identical ComfortProfile for both modes.
     */
    public function configureSession(
        Request $request,
        MaterialTextNormalizer $normalizer,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $this->guardPilotEnabledAndAuthorized($request);
        $this->guardFacilitatorNotLocked($request);

        $validated = $request->validate([
            'respondent_id' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'presentation_order' => ['required', 'string', Rule::in(['A->B', 'B->A'])],
            'mode_a_variant' => ['required', 'string', Rule::in([
                V2RecommendationService::EVALUATION_MODE_BASELINE,
                V2RecommendationService::EVALUATION_MODE_COMPLETE,
            ])],
            'under_18_guardian_verified' => ['nullable', 'boolean'],
            'guardian_consent_ref' => ['nullable', 'string', 'max:64', 'required_if:under_18_guardian_verified,true'],
            'trigger_preferences' => ['nullable', 'array'],
            'trigger_preferences.*' => ['string', Rule::in(['heat_sensitive', 'rough_texture', 'friction_sensitive', 'stiff_fabric', 'heavy_fabric', 'other'])],
            'fit_preferences' => ['nullable', 'array'],
            'fit_preferences.*' => ['string', Rule::in(['loose', 'regular', 'breathable_cut', 'minimal_seams'])],
            'avoided_fits' => ['nullable', 'array'],
            'avoided_fits.*' => ['string', Rule::in(['fitted', 'regular', 'loose'])],
            'breathability_preference' => ['nullable', 'string', Rule::in(['high', 'standard'])],
            'preferred_materials' => ['nullable', 'array'],
            'preferred_materials.*' => ['string', 'max:64'],
            'avoided_materials' => ['nullable', 'array'],
            'avoided_materials.*' => ['string', 'max:64'],
            'preferred_colors' => ['nullable', 'array'],
            'preferred_colors.*' => ['string', 'max:64'],
            'strict_exclude_all_layers' => ['nullable', 'boolean'],
        ]);

        $modeAVariant = $validated['mode_a_variant'];
        $modeBVariant = $modeAVariant === V2RecommendationService::EVALUATION_MODE_BASELINE
            ? V2RecommendationService::EVALUATION_MODE_COMPLETE
            : V2RecommendationService::EVALUATION_MODE_BASELINE;

        $shouldSaveProfile = array_key_exists('trigger_preferences', $validated)
            || array_key_exists('fit_preferences', $validated)
            || array_key_exists('avoided_materials', $validated)
            || array_key_exists('preferred_materials', $validated);

        $prefMat = $shouldSaveProfile
            ? $normalizer->normalizeList($validated['preferred_materials'] ?? [])['effective_terms']
            : [];
        $avoidMat = $shouldSaveProfile
            ? $normalizer->normalizeList($validated['avoided_materials'] ?? [])['effective_terms']
            : [];

        // Atomically create a dedicated, non-loginable evaluation user and its isolated ComfortProfile.
        // Never reuses or modifies the authenticated facilitator's profile or adaptive weights,
        // and never deletes prior respondents' evaluation users.
        /** @var User $evaluationUser */
        $evaluationUser = DB::transaction(function () use (
            $adaptationService,
            $shouldSaveProfile,
            $validated,
            $prefMat,
            $avoidMat
        ): User {
            $evalUser = User::create([
                'name' => 'Pilot Evaluation Respondent',
                'email' => 'pilot-eval-'.Str::uuid()->toString().'@evaluation.invalid',
                'password' => Str::random(64),
            ]);

            $adaptationService->resetUserWeights($evalUser);

            if ($shouldSaveProfile) {
                ComfortProfile::updateOrCreate(
                    ['user_id' => $evalUser->id],
                    [
                        'trigger_preferences' => $validated['trigger_preferences'] ?? [],
                        'fit_preferences' => $validated['fit_preferences'] ?? [],
                        'avoided_fits' => array_values(array_unique($validated['avoided_fits'] ?? [])),
                        'breathability_preference' => $validated['breathability_preference'] ?? null,
                        'preferred_materials' => $prefMat,
                        'avoided_materials' => $avoidMat,
                        'preferred_colors' => array_values(array_unique(array_map('strtolower', $validated['preferred_colors'] ?? []))),
                        'strict_exclude_all_layers' => (bool) ($validated['strict_exclude_all_layers'] ?? true),
                    ]
                );
            }

            return $evalUser;
        });

        $u18Verified = (bool) ($validated['under_18_guardian_verified'] ?? false);
        $u18Ref = $u18Verified ? trim((string) ($validated['guardian_consent_ref'] ?? '')) : '';

        // Mapping & evaluation_user_id are stored ONLY in server session — never sent to respondent or API responses
        $sessionState = [
            'evaluation_user_id' => $evaluationUser->id,
            'respondent_id' => $validated['respondent_id'],
            'presentation_order' => $validated['presentation_order'],
            'study_phase' => $this->resolveStudyPhase(),
            'mode_map' => [
                'Mode A' => $modeAVariant,
                'Mode B' => $modeBVariant,
            ],
            'under_18_guardian_verified' => $u18Verified && $u18Ref !== '',
            'guardian_consent_ref' => $u18Ref,
            'locked_for_respondent' => false,
            'unlock_pin_hash' => null,
            'submitted' => false,
            'draft' => null,
            's3_reset_completed' => false,
            's3_mode_state' => [],
            'active_s3_mode' => null,
            's3_interactions_log' => [],
            'behavioral_interactions_log' => [],
            's3_round1_top_ids' => [],
            'hard_filter_violations' => [],
            'created_at' => now()->toIso8601String(),
        ];

        $request->session()->put(self::SESSION_KEY, $sessionState);

        return response()->json([
            'status' => 'configured',
            'study_phase' => $sessionState['study_phase'],
            'respondent_id' => $sessionState['respondent_id'],
            'presentation_order' => $sessionState['presentation_order'],
            'mode_map' => $sessionState['mode_map'],
            'under_18_guardian_verified' => $sessionState['under_18_guardian_verified'],
            'respondent_url' => route('pilot-eval.respondent'),
        ]);
    }

    /**
     * Lock browser session for respondent handoff using a facilitator PIN.
     * While locked, facilitator UI/APIs and main app routes return 403.
     */
    public function lockForRespondent(Request $request): JsonResponse
    {
        $this->guardPilotEnabledAndAuthorized($request);
        $this->guardFacilitatorNotLocked($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['respondent_id'])) {
            return response()->json(['message' => 'Konfigurasi sesi responden terlebih dahulu sebelum mengunci.'], 422);
        }

        $validated = $request->validate([
            'unlock_pin' => ['required', 'string', 'min:4', 'max:32'],
        ]);

        $session['locked_for_respondent'] = true;
        $session['unlock_pin_hash'] = Hash::make($validated['unlock_pin']);
        $request->session()->put(self::SESSION_KEY, $session);

        return response()->json([
            'status' => 'locked',
            'respondent_url' => route('pilot-eval.respondent'),
        ]);
    }

    /**
     * Unlock facilitator controls using the PIN set before respondent handoff.
     */
    public function unlockForFacilitator(Request $request): JsonResponse
    {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['locked_for_respondent'])) {
            return response()->json(['status' => 'unlocked']);
        }

        $validated = $request->validate([
            'unlock_pin' => ['required', 'string', 'min:1', 'max:32'],
        ]);

        $hash = (string) ($session['unlock_pin_hash'] ?? '');
        if ($hash === '' || ! Hash::check($validated['unlock_pin'], $hash)) {
            return response()->json(['message' => 'PIN fasilitator tidak valid.'], 403);
        }

        $session['locked_for_respondent'] = false;
        $session['unlock_pin_hash'] = null;
        $request->session()->put(self::SESSION_KEY, $session);

        return response()->json([
            'status' => 'unlocked',
            'facilitator_url' => route('pilot-eval.facilitator'),
        ]);
    }

    /**
     * Facilitator-only reset of adaptive weights before S3 round 1.
     */
    public function resetAdaptive(
        Request $request,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $this->guardPilotEnabledAndAuthorized($request);
        $this->guardFacilitatorNotLocked($request);

        $evaluationUser = $this->resolveEvaluationUserOrFail($request);
        $deleted = $adaptationService->resetUserWeights($evaluationUser);
        $remaining = UserAdaptiveWeight::where('user_id', $evaluationUser->id)->count();

        $session = $request->session()->get(self::SESSION_KEY);
        if (is_array($session)) {
            $session['s3_reset_completed'] = ($remaining === 0);
            $session['s3_mode_state'] = [];
            $session['active_s3_mode'] = null;
            $session['s3_interactions_log'] = [];
            $session['s3_round1_top_ids'] = [];
            $request->session()->put(self::SESSION_KEY, $session);
        }

        return response()->json([
            'status' => 'reset',
            'deleted_count' => $deleted,
            'remaining_count' => $remaining,
        ]);
    }

    /**
     * Facilitator-only inspection of current adaptive weights & S3 audit log.
     */
    public function facilitatorState(Request $request): JsonResponse
    {
        $this->guardPilotEnabledAndAuthorized($request);
        $this->guardFacilitatorNotLocked($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if ($session === null) {
            return response()->json([
                'study_phase' => $this->resolveStudyPhase(),
                'session' => null,
                'adaptive_weights' => [],
            ]);
        }

        $evaluationUser = $this->resolveEvaluationUserOrFail($request);
        $sanitizedSession = $session;
        unset($sanitizedSession['unlock_pin_hash'], $sanitizedSession['evaluation_user_id']);

        $weights = UserAdaptiveWeight::where('user_id', $evaluationUser->id)
            ->orderBy('attribute_type')
            ->orderBy('attribute_value')
            ->get(['attribute_type', 'attribute_value', 'weight', 'positive_count', 'negative_count', 'consecutive_negative_count']);

        return response()->json([
            'study_phase' => $this->resolveStudyPhase(),
            'session' => $sanitizedSession,
            'adaptive_weights' => $weights,
        ]);
    }

    /**
     * Blinded Recommendation Proxy for Respondent View.
     * Resolves Mode A/B -> baseline/complete strictly server-side, enforces automatic per-mode S3 reset,
     * and strips all unblinded hints.
     */
    public function recommend(
        Request $request,
        V2RecommendationService $v2Service,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['mode_map'])) {
            return response()->json(['message' => 'Sesi evaluasi belum dikonfigurasi fasilitator.'], 422);
        }

        $scenarios = config('recommendation.pilot_eval.scenarios', []);
        $validated = $request->validate([
            'scenario_id' => ['required', 'string', Rule::in(array_keys($scenarios))],
            'shown_mode' => ['required', 'string', Rule::in(['Mode A', 'Mode B'])],
            'exclude_product_ids' => ['nullable', 'array'],
            'exclude_product_ids.*' => ['string', 'max:128'],
            'round' => ['nullable', 'integer', Rule::in([1, 2])],
        ]);

        $scId = $validated['scenario_id'];
        $sc = $scenarios[$scId];
        $shownMode = $validated['shown_mode'];
        $round = (int) ($validated['round'] ?? 1);
        $internalVariant = (string) $session['mode_map'][$shownMode];
        $excludeIds = $validated['exclude_product_ids'] ?? [];

        $evaluationUser = $this->resolveEvaluationUserOrFail($request);

        // Enforce strict per-(S3, shown_mode) adaptive weight isolation:
        // Reset adaptive weights automatically when entering S3 Round 1 for a mode (prevents S1/S2 & S3 Mode A->B bleed)
        if ($scId === 'S3') {
            $modeState = $session['s3_mode_state'][$shownMode] ?? null;
            if ($round === 1 && (! is_array($modeState) || ($session['active_s3_mode'] ?? null) !== $shownMode)) {
                $adaptationService->resetUserWeights($evaluationUser);
                $remaining = UserAdaptiveWeight::where('user_id', $evaluationUser->id)->count();
                $session['s3_reset_completed'] = ($remaining === 0);
                $session['active_s3_mode'] = $shownMode;
                $session['s3_mode_state'][$shownMode] = [
                    'reset_completed' => ($remaining === 0),
                    'round1_loaded' => true,
                    'interactions_count' => 0,
                    'round2_loaded' => false,
                ];
            } elseif ($round === 2 && is_array($modeState)) {
                $session['s3_mode_state'][$shownMode]['round2_loaded'] = true;
            }
        }

        $result = $v2Service->getRecommendations(
            $evaluationUser,
            $sc['region_code'],
            $sc['activity'],
            [
                'evaluation_mode' => $internalVariant,
                'exclude_product_ids' => $excludeIds,
            ]
        );

        // Server-side hard-filter audit on returned items
        $profile = ComfortProfile::where('user_id', $evaluationUser->id)->first();
        $hfViolations = $this->countHardFilterViolations($result['recommendations'] ?? [], $profile);
        $key = $scId.'|'.$shownMode;
        $session['hard_filter_violations'][$key] = max((int) ($session['hard_filter_violations'][$key] ?? 0), $hfViolations);

        if ($scId === 'S3' && $round === 1) {
            $session['s3_round1_top_ids'][$shownMode] = array_map(
                static fn (array $r): array => array_column($r['products'] ?? [], 'product_id'),
                $result['recommendations'] ?? []
            );
        }
        $request->session()->put(self::SESSION_KEY, $session);

        // Strip EVERY unblinded indicator before sending payload to respondent browser
        $blindedRecs = [];
        foreach (($result['recommendations'] ?? []) as $rec) {
            $filteredReasons = array_values(array_filter(
                $rec['reasons'] ?? [],
                static function (string $r): bool {
                    $low = strtolower($r);

                    return ! str_contains($low, 'baseline')
                        && ! str_contains($low, 'complete')
                        && ! str_contains($low, 'bobot adaptif')
                        && ! str_contains($low, 'mode pembanding')
                        && ! str_contains($low, 'mode evaluasi');
                }
            ));

            $blindedProducts = [];
            foreach (($rec['products'] ?? []) as $p) {
                $blindedProducts[] = [
                    'product_id' => $p['product_id'],
                    'product_name' => $p['product_name'],
                    'category' => $p['category'],
                    'brand' => $p['brand'],
                    'price_amount' => $p['price_amount'],
                    'price_currency' => $p['price_currency'],
                    'image_urls' => $p['image_urls'] ?? [],
                    'normalized_attributes' => $p['normalized_attributes'] ?? null,
                ];
            }

            $blindedRecs[] = [
                'outfit_type' => $rec['outfit_type'],
                'headline' => "Pilihan {$shownMode} untuk {$sc['title']}",
                'products' => $blindedProducts,
                'reasons' => $filteredReasons,
                'warnings' => $rec['warnings'] ?? [],
                'missing_data' => $rec['missing_data'] ?? [],
                'verification_notice' => $rec['verification_notice'] ?? null,
            ];
        }

        return response()->json([
            'status' => $result['status'] ?? 'empty',
            'scenario_id' => $scId,
            'shown_mode' => $shownMode,
            'round' => $round,
            'weather_tag' => $result['weather_tag'] ?? 'mild',
            'weather_source_type' => $result['weather_source_type'] ?? 'fallback_mild',
            'weather_label' => $sc['weather_label'],
            'recommendations' => $blindedRecs,
        ]);
    }

    /**
     * Blinded Interaction Endpoint for Respondent View (liked, rejected, replaced, selected, disliked).
     * Updates PreferenceAdaptationService ONLY during S3 so S1/S2 cannot contaminate S3 adaptive weights.
     */
    public function interact(
        Request $request,
        PreferenceAdaptationService $adaptationService
    ): JsonResponse {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['respondent_id'])) {
            return response()->json(['message' => 'Sesi evaluasi belum dikonfigurasi fasilitator.'], 422);
        }

        $evaluationUser = $this->resolveEvaluationUserOrFail($request);

        $validated = $request->validate([
            'scenario_id' => ['required', 'string', Rule::in(array_keys(config('recommendation.pilot_eval.scenarios', [])))],
            'shown_mode' => ['required', 'string', Rule::in(['Mode A', 'Mode B'])],
            'interaction_type' => ['required', 'string', Rule::in(['selected', 'replaced', 'rejected', 'liked', 'disliked'])],
            'item_identifier' => ['required', 'string', 'max:128'],
            'replacement_item_identifier' => [
                'nullable',
                'required_if:interaction_type,replaced',
                'string',
                'max:128',
                'different:item_identifier',
            ],
            'attribute_snapshot' => ['nullable', 'array'],
            'replacement_attribute_snapshot' => ['nullable', 'array'],
        ]);

        $scId = $validated['scenario_id'];
        $shownMode = $validated['shown_mode'];
        $updatedWeights = [];

        if ($scId === 'S3') {
            $recorded = $adaptationService->recordInteraction($evaluationUser, [
                'catalog_version' => 'v2',
                'interaction_type' => $validated['interaction_type'],
                'item_identifier' => $validated['item_identifier'],
                'replacement_item_identifier' => $validated['replacement_item_identifier'] ?? null,
                'context_snapshot' => [
                    'pilot_respondent_id' => $session['respondent_id'],
                    'scenario_id' => $scId,
                    'shown_mode' => $shownMode,
                ],
                'attribute_snapshot' => $validated['attribute_snapshot'] ?? null,
                'replacement_attribute_snapshot' => $validated['replacement_attribute_snapshot'] ?? null,
            ]);
            $updatedWeights = $recorded['updated_weights'];

            $session['s3_interactions_log'][] = [
                'scenario_id' => $scId,
                'shown_mode' => $shownMode,
                'interaction_type' => $validated['interaction_type'],
                'item_identifier' => $validated['item_identifier'],
                'replacement_item_identifier' => $validated['replacement_item_identifier'] ?? null,
                'updated_weights' => $updatedWeights,
            ];

            if (! isset($session['s3_mode_state'][$shownMode])) {
                $session['s3_mode_state'][$shownMode] = [
                    'reset_completed' => (bool) ($session['s3_reset_completed'] ?? false),
                    'round1_loaded' => true,
                    'interactions_count' => 0,
                    'round2_loaded' => false,
                ];
            }
            $session['s3_mode_state'][$shownMode]['interactions_count']++;
        } else {
            // Log S1/S2 behavioral action without mutating user_adaptive_weights
            $session['behavioral_interactions_log'][] = [
                'scenario_id' => $scId,
                'shown_mode' => $shownMode,
                'interaction_type' => $validated['interaction_type'],
                'item_identifier' => $validated['item_identifier'],
                'replacement_item_identifier' => $validated['replacement_item_identifier'] ?? null,
            ];
        }

        $request->session()->put(self::SESSION_KEY, $session);

        // Return strictly blinded acknowledgement to respondent browser
        return response()->json([
            'status' => 'recorded',
            'interaction_type' => $validated['interaction_type'],
            'item_identifier' => $validated['item_identifier'],
            'replacement_item_identifier' => $validated['replacement_item_identifier'] ?? null,
        ], 201);
    }

    /**
     * Persist incremental respondent progress in server session so accidental refresh does not lose answers.
     */
    public function saveStepDraft(Request $request): JsonResponse
    {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['respondent_id'])) {
            return response()->json(['message' => 'Sesi evaluasi belum dikonfigurasi fasilitator.'], 422);
        }

        if (! empty($session['submitted'])) {
            return response()->json(['status' => 'already_submitted'], 409);
        }

        $validated = $request->validate([
            'consent_given' => ['nullable', 'string', Rule::in(['Ya', 'Tidak'])],
            'age_group' => ['nullable', 'string', Rule::in(['di_bawah_15', '15_17', '18_20', '21_25', 'di_atas_25'])],
            'current_step_index' => ['required', 'integer', 'min:0', 'max:6'],
            'evaluations' => ['nullable', 'array', 'max:6'],
            'evaluations.*.scenario_id' => ['required_with:evaluations', 'string', Rule::in(['S1', 'S2', 'S3'])],
            'evaluations.*.shown_mode' => ['required_with:evaluations', 'string', Rule::in(['Mode A', 'Mode B'])],
            'evaluations.*.q1_relevance' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q2_expected_comfort' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q3_activity_weather_fit' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q4_explanation_clarity' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q5_control_ease' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q6_personalization' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.selection_time_sec' => ['nullable', 'numeric', 'min:0'],
            'evaluations.*.recommendations_viewed_count' => ['required_with:evaluations', 'integer', 'min:1'],
            'evaluations.*.items_replaced_count' => ['nullable', 'integer', 'min:0'],
            'evaluations.*.items_rejected_count' => ['nullable', 'integer', 'min:0'],
            'evaluations.*.did_select_outfit' => ['nullable', 'boolean'],
        ]);

        $session['draft'] = [
            'consent_given' => $validated['consent_given'] ?? null,
            'age_group' => $validated['age_group'] ?? '',
            'current_step_index' => (int) $validated['current_step_index'],
            'evaluations' => array_values($validated['evaluations'] ?? []),
            'updated_at' => now()->toIso8601String(),
        ];
        $request->session()->put(self::SESSION_KEY, $session);

        return response()->json([
            'status' => 'draft_saved',
            'current_step_index' => $session['draft']['current_step_index'],
            'saved_steps' => count($session['draft']['evaluations']),
        ]);
    }

    /**
     * Save Respondent Blinded Answers + Reconcile Server-Side into Phase-Isolated Facilitator Master CSV.
     * Enforces idempotency (409 on duplicate), immediate stop on consent refusal, and facilitator-verified under-18 consent.
     */
    public function submitResponse(Request $request): JsonResponse
    {
        $this->guardPilotEnabledAndAuthorized($request);

        $session = $request->session()->get(self::SESSION_KEY);
        if (! is_array($session) || empty($session['respondent_id']) || empty($session['mode_map'])) {
            return response()->json(['message' => 'Sesi evaluasi belum dikonfigurasi fasilitator.'], 422);
        }

        $rid = (string) $session['respondent_id'];
        $phaseDir = $this->resolvePhaseOutputDir();
        $respondentCsv = $phaseDir.'/respondent_responses.csv';
        $masterCsv = $phaseDir.'/facilitator_master.csv';

        if (! empty($session['submitted']) || $this->csvContainsRespondentId($masterCsv, $rid)) {
            return response()->json([
                'status' => 'already_submitted',
                'message' => 'Jawaban untuk kode responden ini sudah tersimpan sebelumnya.',
                'respondent_id' => $rid,
            ], 409);
        }

        $validated = $request->validate([
            'consent_given' => ['required', 'string', Rule::in(['Ya', 'Tidak'])],
            'age_group' => ['nullable', 'string', Rule::in(['di_bawah_15', '15_17', '18_20', '21_25', 'di_atas_25'])],
            'evaluations' => ['nullable', 'array'],
            'evaluations.*.scenario_id' => ['required_with:evaluations', 'string', Rule::in(['S1', 'S2', 'S3'])],
            'evaluations.*.shown_mode' => ['required_with:evaluations', 'string', Rule::in(['Mode A', 'Mode B'])],
            'evaluations.*.q1_relevance' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q2_expected_comfort' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q3_activity_weather_fit' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q4_explanation_clarity' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q5_control_ease' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.q6_personalization' => ['required_with:evaluations', 'integer', 'between:1,5'],
            'evaluations.*.selection_time_sec' => ['nullable', 'numeric', 'min:0'],
            'evaluations.*.recommendations_viewed_count' => ['required_with:evaluations', 'integer', 'min:1'],
            'evaluations.*.items_replaced_count' => ['nullable', 'integer', 'min:0'],
            'evaluations.*.items_rejected_count' => ['nullable', 'integer', 'min:0'],
            'evaluations.*.did_select_outfit' => ['nullable', 'boolean'],
            'pref_more_relevant_shown' => ['nullable', 'string', Rule::in(['Mode A', 'Mode B', 'Sama saja'])],
            'pref_more_helpful_shown' => ['nullable', 'string', Rule::in(['Mode A', 'Mode B', 'Sama saja'])],
            'main_reason' => ['nullable', 'string', 'max:1000'],
            'improvement_suggestion' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! is_dir($phaseDir)) {
            mkdir($phaseDir, 0755, true);
        }

        $ageGroup = (string) ($validated['age_group'] ?? '');
        $isUnder18 = in_array($ageGroup, self::UNDER_18_GROUPS, true);
        $u18FacilitatorVerified = ! empty($session['under_18_guardian_verified']) && ! empty($session['guardian_consent_ref']);
        $guardianStatusLabel = $isUnder18
            ? ($u18FacilitatorVerified ? 'facilitator_verified' : 'unverified_blocked')
            : 'tidak_berlaku';

        // Stop immediately if respondent refuses OR is under 18 without FACILITATOR-VERIFIED written consent
        if ($validated['consent_given'] === 'Tidak' || ($isUnder18 && ! $u18FacilitatorVerified)) {
            $reasonNote = $validated['consent_given'] === 'Tidak'
                ? 'consent_refused_terminated_immediately'
                : 'under_18_missing_facilitator_verified_guardian_consent';

            $this->appendCsvRow($respondentCsv, self::RESPONDENT_CSV_HEADERS, [
                $rid, $validated['consent_given'], $guardianStatusLabel, $ageGroup,
                '', '', '', '', '', '', '', '', '', '', '', '',
            ]);
            $this->appendCsvRow($masterCsv, self::MASTER_CSV_HEADERS, [
                $rid, $validated['consent_given'], $ageGroup, '', '', '', '', '',
                '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '',
                $reasonNote,
            ]);

            $session['submitted'] = true;
            $session['draft'] = null;
            $request->session()->put(self::SESSION_KEY, $session);

            return response()->json([
                'status' => 'terminated_without_collection',
                'reason' => $reasonNote,
                'respondent_id' => $rid,
            ]);
        }

        $evaluations = $validated['evaluations'] ?? [];
        if (empty($evaluations)) {
            return response()->json(['message' => 'Data penilaian skenario wajib diisi apabila persetujuan diberikan.'], 422);
        }

        $modeMap = $session['mode_map'];
        $order = (string) $session['presentation_order'];
        $unblindChoice = static function (?string $choice) use ($modeMap): string {
            if ($choice === null || $choice === '') {
                return '';
            }
            if ($choice === 'Sama saja') {
                return 'sama_saja';
            }

            return $modeMap[$choice] ?? '';
        };

        $prefRelShown = $validated['pref_more_relevant_shown'] ?? '';
        $prefHelpShown = $validated['pref_more_helpful_shown'] ?? '';
        $prefRelUnb = $unblindChoice($prefRelShown);
        $prefHelpUnb = $unblindChoice($prefHelpShown);

        $totalRows = count($evaluations);
        $s3ModeState = $session['s3_mode_state'] ?? [];

        foreach ($evaluations as $idx => $ev) {
            $isLast = ($idx === $totalRows - 1);
            $scId = (string) $ev['scenario_id'];
            $shownMode = (string) $ev['shown_mode'];
            $mappedVariant = (string) ($modeMap[$shownMode] ?? '');

            $modeS3 = is_array($s3ModeState[$shownMode] ?? null) ? $s3ModeState[$shownMode] : null;
            $s3ModeCompleted = $scId === 'S3'
                && is_array($modeS3)
                && ! empty($modeS3['reset_completed'])
                && ((int) ($modeS3['interactions_count'] ?? 0) > 0)
                && ! empty($modeS3['round2_loaded']);
            $s3CompletedStr = $s3ModeCompleted ? 'TRUE' : 'FALSE';

            $hfKey = $scId.'|'.$shownMode;
            $hfViol = (int) ($session['hard_filter_violations'][$hfKey] ?? 0);

            // 1. Respondent-safe blinded CSV (ZERO mapped_system_variant, ZERO baseline/complete)
            $this->appendCsvRow($respondentCsv, self::RESPONDENT_CSV_HEADERS, [
                $rid,
                'Ya',
                $guardianStatusLabel,
                $ageGroup,
                $scId,
                $shownMode,
                $ev['q1_relevance'],
                $ev['q2_expected_comfort'],
                $ev['q3_activity_weather_fit'],
                $ev['q4_explanation_clarity'],
                $ev['q5_control_ease'],
                $ev['q6_personalization'],
                $isLast ? $prefRelShown : '',
                $isLast ? $prefHelpShown : '',
                $isLast ? (string) ($validated['main_reason'] ?? '') : '',
                $isLast ? (string) ($validated['improvement_suggestion'] ?? '') : '',
            ]);

            // 2. Facilitator master reconciliation CSV (exact 27-column schema)
            $noteParts = ['phase='.$this->resolveStudyPhase()];
            if ($isUnder18) {
                $noteParts[] = 'under_18_facilitator_verified_ref='.preg_replace('/\s+/', '_', (string) $session['guardian_consent_ref']);
            }
            if ($scId === 'S3') {
                $noteParts[] = 's3_reset='.(! empty($modeS3['reset_completed']) ? 'yes' : 'no');
                $noteParts[] = 's3_mode_interactions='.(int) ($modeS3['interactions_count'] ?? 0);
                $noteParts[] = 's3_round2='.(! empty($modeS3['round2_loaded']) ? 'yes' : 'no');
            }
            $facNote = implode(' ', $noteParts);

            $this->appendCsvRow($masterCsv, self::MASTER_CSV_HEADERS, [
                $rid,
                'Ya',
                $ageGroup,
                $scId,
                $order,
                $shownMode,
                $mappedVariant,
                $s3CompletedStr,
                $ev['q1_relevance'],
                $ev['q2_expected_comfort'],
                $ev['q3_activity_weather_fit'],
                $ev['q4_explanation_clarity'],
                $ev['q5_control_ease'],
                $ev['q6_personalization'],
                $ev['selection_time_sec'] ?? '',
                $ev['recommendations_viewed_count'] ?? '',
                $ev['items_replaced_count'] ?? 0,
                $ev['items_rejected_count'] ?? 0,
                ! empty($ev['did_select_outfit']) ? 'TRUE' : 'FALSE',
                $hfViol,
                $isLast ? $prefRelShown : '',
                $isLast ? $prefHelpShown : '',
                $isLast ? $prefRelUnb : '',
                $isLast ? $prefHelpUnb : '',
                $isLast ? (string) ($validated['main_reason'] ?? '') : '',
                $isLast ? (string) ($validated['improvement_suggestion'] ?? '') : '',
                $facNote,
            ]);
        }

        $session['submitted'] = true;
        $session['draft'] = null;
        $request->session()->put(self::SESSION_KEY, $session);

        return response()->json([
            'status' => 'saved',
            'respondent_id' => $rid,
            'rows_recorded' => $totalRows,
        ], 201);
    }

    /**
     * Enforce feature flag (default false -> 404), auth, and facilitator email allowlist (-> 403).
     */
    protected function guardPilotEnabledAndAuthorized(Request $request): void
    {
        if (! config('recommendation.pilot_eval.enabled', false)) {
            abort(404);
        }

        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        $allowed = config('recommendation.pilot_eval.facilitator_emails', ['pilot@eval.local']);
        $email = strtolower(trim((string) $user->email));
        if (! in_array($email, $allowed, true)) {
            abort(403, 'Akses ditolak: akun ini tidak terdaftar sebagai fasilitator evaluasi pilot.');
        }
    }

    protected function guardFacilitatorNotLocked(Request $request): void
    {
        $session = $request->session()->get(self::SESSION_KEY);
        if (is_array($session) && ! empty($session['locked_for_respondent'])) {
            abort(403, 'Panel fasilitator sedang terkunci untuk sesi responden. Buka kunci dengan PIN fasilitator.');
        }
    }

    /**
     * Resolve the isolated respondent evaluation user strictly from server-side session.
     * Never falls back to the authenticated facilitator account.
     */
    protected function findSessionEvaluationUser(mixed $session, ?User $facilitator = null): ?User
    {
        if (! is_array($session) || ! array_key_exists('evaluation_user_id', $session)) {
            return null;
        }

        $rawId = $session['evaluation_user_id'];
        if (is_int($rawId)) {
            $evalId = $rawId;
        } elseif (is_string($rawId) && ctype_digit($rawId)) {
            $evalId = (int) $rawId;
        } else {
            return null;
        }

        if ($evalId <= 0) {
            return null;
        }

        if ($facilitator !== null && $evalId === $facilitator->id) {
            return null;
        }

        $evaluationUser = User::find($evalId);
        if (! $evaluationUser) {
            return null;
        }

        if (! str_ends_with(strtolower((string) $evaluationUser->email), '.invalid')) {
            return null;
        }

        return $evaluationUser;
    }

    /**
     * Resolve the active session's isolated evaluation user or abort with HTTP 422.
     * Never falls back to $request->user().
     */
    protected function resolveEvaluationUserOrFail(Request $request): User
    {
        $session = $request->session()->get(self::SESSION_KEY);
        $evaluationUser = $this->findSessionEvaluationUser($session, $request->user());

        if (! $evaluationUser) {
            abort(422, 'Sesi evaluasi tidak memiliki akun responden terisolasi yang valid. Konfigurasikan ulang sesi melalui panel fasilitator.');
        }

        return $evaluationUser;
    }

    protected function resolveStudyPhase(): string
    {
        $raw = strtolower(trim((string) config('recommendation.pilot_eval.study_phase', 'dry_run')));

        return in_array($raw, self::ALLOWED_STUDY_PHASES, true) ? $raw : 'dry_run';
    }

    protected function resolvePhaseOutputDir(): string
    {
        $baseDir = rtrim((string) config('recommendation.pilot_eval.output_dir', storage_path('app/pilot-eval')), '/');

        return $baseDir.'/'.$this->resolveStudyPhase();
    }

    /**
     * @return array<string, string>
     */
    protected function noStoreHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }

    protected function csvContainsRespondentId(string $path, string $respondentId): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $fp = @fopen($path, 'r');
        if ($fp === false) {
            return false;
        }

        try {
            $isHeader = true;
            while (($row = fgetcsv($fp)) !== false) {
                if ($isHeader) {
                    $isHeader = false;
                    continue;
                }
                if (($row[0] ?? '') === $respondentId) {
                    return true;
                }
            }
        } finally {
            fclose($fp);
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $recommendations
     */
    protected function countHardFilterViolations(array $recommendations, ?ComfortProfile $profile): int
    {
        if (! $profile) {
            return 0;
        }

        $avoidMats = array_map('strtolower', $profile->avoided_materials ?? []);
        $avoidFits = array_map('strtolower', $profile->avoided_fits ?? []);
        $strictAll = (bool) $profile->strict_exclude_all_layers;
        $violations = 0;

        foreach ($recommendations as $rec) {
            foreach (($rec['products'] ?? []) as $p) {
                $elig = (string) ($p['material_eligibility'] ?? '');
                if (! in_array($elig, ['verified_eligible', 'valid_unverified'], true)) {
                    $violations++;
                }

                $attrs = $p['normalized_attributes'] ?? [];
                $fit = strtolower((string) ($attrs['fit_type'] ?? 'unknown'));
                if ($fit !== 'unknown' && in_array($fit, $avoidFits, true)) {
                    $violations++;
                }

                $mats = is_array($attrs['material'] ?? null) ? array_map('strtolower', $attrs['material']) : [];
                if ($strictAll && ! empty(array_intersect($avoidMats, $mats))) {
                    $violations++;
                }
            }
        }

        return $violations;
    }

    /**
     * Neutralize spreadsheet formula triggers (=, +, -, @, tab, CR) on non-numeric string cells.
     */
    protected function sanitizeCsvCell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '' || is_numeric($value)) {
            return $value;
        }

        $firstChar = $value[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<mixed>  $row
     */
    protected function appendCsvRow(string $path, array $headers, array $row): void
    {
        $isNew = ! is_file($path) || filesize($path) === 0;
        $fp = fopen($path, 'a');
        if ($fp === false) {
            abort(500, 'Gagal membuka file penyimpanan evaluasi.');
        }
        try {
            flock($fp, LOCK_EX);
            if ($isNew) {
                fputcsv($fp, $headers);
            }
            fputcsv($fp, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row));
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
