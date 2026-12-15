<?php

namespace App\Services\Normalization;

class PreferenceInterpretationService
{
    public function __construct(
        protected IndonesianTextPreprocessor $preprocessor,
        protected MaterialTextNormalizer $materialNormalizer
    ) {}

    /**
     * Interpret free-text comfort/preference input into structured candidate ComfortProfile attributes.
     * Stateless by design: never writes to database; returns structured evidence and confirmation flags.
     *
     * @return array{
     *     raw_input: string,
     *     preprocessed_text: string,
     *     proposed_attributes: array{
     *         trigger_preferences: list<string>,
     *         fit_preferences: list<string>,
     *         avoided_fits: list<string>,
     *         breathability_preference: ?string,
     *         preferred_materials: list<string>,
     *         avoided_materials: list<string>
     *     },
     *     evidence: list<array{matched_phrase: string, attribute: string, value: string, polarity: string, rule_id: string}>,
     *     ambiguous_segments: list<string>,
     *     unknown_segments: list<string>,
     *     interpretation_status: 'clear'|'needs_confirmation'|'unrecognized',
     *     needs_confirmation: bool,
     *     confirmation_message: ?string
     * }
     */
    public function interpret(string $rawInput): array
    {
        $preprocessed = $this->preprocessor->preprocess($rawInput);

        $proposed = [
            'trigger_preferences' => [],
            'fit_preferences' => [],
            'avoided_fits' => [],
            'breathability_preference' => null,
            'preferred_materials' => [],
            'avoided_materials' => [],
        ];
        $evidence = [];
        $ambiguous = [];
        $unknown = [];

        if ($preprocessed === '') {
            return [
                'raw_input' => $rawInput,
                'preprocessed_text' => '',
                'proposed_attributes' => $proposed,
                'evidence' => [],
                'ambiguous_segments' => [],
                'unknown_segments' => ['Teks input kosong.'],
                'interpretation_status' => 'unrecognized',
                'needs_confirmation' => true,
                'confirmation_message' => 'Masukkan deskripsi preferensi kenyamanan terlebih dahulu agar sistem dapat menginterpretasikannya.',
            ];
        }

        $clauses = $this->preprocessor->splitClauses($preprocessed);
        $rules = config('preference_lexicon.comfort_rules', []);
        $avoidCues = config('preference_lexicon.avoid_cues', []);
        $preferCues = config('preference_lexicon.prefer_cues', []);
        $suspectMaterials = config('preference_lexicon.suspect_material_tokens', []);

        $tightPreferredSeen = false;
        $tightAvoidedSeen = false;

        foreach ($clauses as $clause) {
            $clauseHasAvoidCue = $this->containsAnyPhrase($clause, $avoidCues);
            $clauseHasPreferCue = $this->containsAnyPhrase($clause, $preferCues);

            // 1. Match comfort lexicon rules (longest phrase first within each rule)
            foreach ($rules as $rule) {
                $phrases = $rule['phrases'] ?? [];
                usort($phrases, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

                foreach ($phrases as $phrase) {
                    if (! $this->containsWholePhrase($clause, $phrase)) {
                        continue;
                    }

                    // Contradiction detection for fit_tight (e.g., "suka yang ketat" vs "jangan ketat")
                    if (! empty($rule['supports_contradiction_check'])) {
                        $phrasePos = mb_strpos($clause, $phrase);
                        $before = $phrasePos !== false ? mb_substr($clause, 0, $phrasePos) : '';
                        $negatedBefore = $this->containsAnyPhrase($before, $avoidCues) || $this->containsWholePhrase($before, 'tidak');
                        $preferredBefore = $this->containsAnyPhrase($before, $preferCues);

                        if ($preferredBefore && ! $negatedBefore) {
                            $tightPreferredSeen = true;
                            $ambiguous[] = "Frasa '{$clause}' menyiratkan preferensi ketat; konfirmasi potongan yang diinginkan.";

                            break;
                        }
                        $tightAvoidedSeen = true;
                    }

                    foreach (($rule['attributes'] ?? []) as $attr => $val) {
                        if ($attr === 'breathability_preference') {
                            $proposed['breathability_preference'] = (string) $val;
                            $evidence[] = [
                                'matched_phrase' => $phrase,
                                'attribute' => $attr,
                                'value' => (string) $val,
                                'polarity' => (string) ($rule['polarity'] ?? 'prefer'),
                                'rule_id' => (string) ($rule['id'] ?? 'lexicon'),
                            ];
                        } elseif (is_array($val)) {
                            foreach ($val as $itemVal) {
                                $proposed[$attr][] = (string) $itemVal;
                                $evidence[] = [
                                    'matched_phrase' => $phrase,
                                    'attribute' => $attr,
                                    'value' => (string) $itemVal,
                                    'polarity' => (string) ($rule['polarity'] ?? 'avoid'),
                                    'rule_id' => (string) ($rule['id'] ?? 'lexicon'),
                                ];
                            }
                        }
                    }

                    break; // Matched this rule in this clause
                }
            }

            // 2. Delegate material token detection to strict MaterialTextNormalizer (1-word and 2-word candidates)
            $this->extractMaterialsInClause(
                $clause,
                $clauseHasAvoidCue,
                $clauseHasPreferCue,
                $suspectMaterials,
                $proposed,
                $evidence,
                $ambiguous,
                $unknown
            );
        }

        if ($tightPreferredSeen && $tightAvoidedSeen) {
            $ambiguous[] = 'Terdeteksi sinyal potongan ketat yang saling bertentangan dalam satu input; mohon konfirmasi.';
        }

        // Deduplicate proposed list fields
        foreach (['trigger_preferences', 'fit_preferences', 'avoided_fits', 'preferred_materials', 'avoided_materials'] as $listKey) {
            $proposed[$listKey] = array_values(array_unique($proposed[$listKey]));
        }

        // Check conflict if same material appears in both preferred and avoided
        $matConflict = array_intersect($proposed['preferred_materials'], $proposed['avoided_materials']);
        if (! empty($matConflict)) {
            $ambiguous[] = 'Material muncul sebagai disukai sekaligus dihindari: '.implode(', ', $matConflict).'.';
        }

        $hasAnyDetected = ! empty($proposed['trigger_preferences'])
            || ! empty($proposed['fit_preferences'])
            || ! empty($proposed['avoided_fits'])
            || $proposed['breathability_preference'] !== null
            || ! empty($proposed['preferred_materials'])
            || ! empty($proposed['avoided_materials']);

        $ambiguous = array_values(array_unique($ambiguous));
        $unknown = array_values(array_unique($unknown));

        if (! $hasAnyDetected && empty($ambiguous) && empty($unknown)) {
            $unknown[] = "Tidak ada istilah preferensi terstruktur yang cocok pada teks: '{$rawInput}'.";
        }

        $needsConfirmation = ! empty($ambiguous) || ! empty($unknown) || ! $hasAnyDetected;
        $status = ! $hasAnyDetected
            ? (empty($ambiguous) ? 'unrecognized' : 'needs_confirmation')
            : ($needsConfirmation ? 'needs_confirmation' : 'clear');

        $confirmationMessage = match ($status) {
            'clear' => 'Hasil interpretasi siap dikonfirmasi atau dikoreksi sebelum disimpan ke profil kenyamanan.',
            'needs_confirmation' => 'Terdapat istilah ambigu, bertentangan, atau belum dapat dipastikan secara otomatis. Mohon konfirmasi atau koreksi sebelum menyimpan.',
            'unrecognized' => 'Sistem belum mengenali preferensi spesifik dari teks tersebut dan tidak menebak. Mohon pilih atau perjelas preferensi Anda.',
        };

        return [
            'raw_input' => $rawInput,
            'preprocessed_text' => $preprocessed,
            'proposed_attributes' => $proposed,
            'evidence' => $evidence,
            'ambiguous_segments' => $ambiguous,
            'unknown_segments' => $unknown,
            'interpretation_status' => $status,
            'needs_confirmation' => $needsConfirmation,
            'confirmation_message' => $confirmationMessage,
        ];
    }

    /**
     * @param  list<string>  $suspectMaterials
     * @param  array<string, mixed>  $proposed
     * @param  list<array<string, string>>  $evidence
     * @param  list<string>  $ambiguous
     * @param  list<string>  $unknown
     */
    protected function extractMaterialsInClause(
        string $clause,
        bool $clauseHasAvoidCue,
        bool $clauseHasPreferCue,
        array $suspectMaterials,
        array &$proposed,
        array &$evidence,
        array &$ambiguous,
        array &$unknown
    ): void {
        $tokens = array_values(array_filter(explode(' ', $clause), static fn (string $t): bool => $t !== ''));
        $count = count($tokens);
        $consumed = [];

        // Check bigrams first (e.g., "katun organik", "wol merino", "tencel lyocell", "faux leather")
        for ($i = 0; $i < $count - 1; $i++) {
            $bigram = $tokens[$i].' '.$tokens[$i + 1];
            $norm = $this->materialNormalizer->normalize($bigram);
            if ($norm['normalization_status'] === 'resolved' && $norm['canonical_material'] !== null) {
                $consumed[$i] = true;
                $consumed[$i + 1] = true;
                $this->assignMaterial($norm['canonical_material'], $bigram, $clauseHasAvoidCue, $clauseHasPreferCue, $proposed, $evidence, $ambiguous);
            }
        }

        // Check unigrams
        for ($i = 0; $i < $count; $i++) {
            if (isset($consumed[$i])) {
                continue;
            }
            $tok = $tokens[$i];

            if (in_array($tok, $suspectMaterials, true)) {
                $unknown[] = "Istilah bahan '{$tok}' tidak dikenali secara pasti (kemungkinan salah ketik); sistem tidak menebak bahan demi keamanan.";

                continue;
            }

            $norm = $this->materialNormalizer->normalize($tok);
            if ($norm['normalization_status'] === 'resolved' && $norm['canonical_material'] !== null) {
                $this->assignMaterial($norm['canonical_material'], $tok, $clauseHasAvoidCue, $clauseHasPreferCue, $proposed, $evidence, $ambiguous);
            } elseif ($norm['normalization_status'] === 'ambiguous') {
                $ambiguous[] = "Istilah bahan '{$tok}' bersifat ambigu ({$norm['taxonomy_status']}); mohon tentukan bahan spesifik.";
            }
        }
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @param  list<array<string, string>>  $evidence
     * @param  list<string>  $ambiguous
     */
    protected function assignMaterial(
        string $canonical,
        string $matchedPhrase,
        bool $clauseHasAvoidCue,
        bool $clauseHasPreferCue,
        array &$proposed,
        array &$evidence,
        array &$ambiguous
    ): void {
        if ($clauseHasAvoidCue && ! $clauseHasPreferCue) {
            $proposed['avoided_materials'][] = $canonical;
            $evidence[] = [
                'matched_phrase' => $matchedPhrase,
                'attribute' => 'avoided_materials',
                'value' => $canonical,
                'polarity' => 'avoid',
                'rule_id' => 'material_delegated_avoid',
            ];
        } elseif ($clauseHasAvoidCue && $clauseHasPreferCue) {
            // e.g., "tidak suka wol" contains both "tidak suka" (avoid) and "suka" (prefer) -> avoid wins safely
            $proposed['avoided_materials'][] = $canonical;
            $evidence[] = [
                'matched_phrase' => $matchedPhrase,
                'attribute' => 'avoided_materials',
                'value' => $canonical,
                'polarity' => 'avoid',
                'rule_id' => 'material_delegated_avoid',
            ];
        } else {
            $proposed['preferred_materials'][] = $canonical;
            $evidence[] = [
                'matched_phrase' => $matchedPhrase,
                'attribute' => 'preferred_materials',
                'value' => $canonical,
                'polarity' => 'prefer',
                'rule_id' => 'material_delegated_prefer',
            ];
        }
    }

    /**
     * @param  list<string>  $phrases
     */
    protected function containsAnyPhrase(string $text, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            if ($this->containsWholePhrase($text, $phrase)) {
                return true;
            }
        }

        return false;
    }

    protected function containsWholePhrase(string $text, string $phrase): bool
    {
        return (bool) preg_match('/(?:^|\s)'.preg_quote($phrase, '/').'(?:\s|$)/u', $text);
    }
}
