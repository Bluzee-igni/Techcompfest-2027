<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Evaluasi Rekomendasi Outfit — TECHCOMFEST 2027</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 24px; line-height: 1.55; }
        .container { max-width: 960px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 22px; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); }
        h1 { font-size: 1.45rem; margin: 0 0 8px; }
        h2 { font-size: 1.15rem; margin: 0 0 10px; }
        h3 { font-size: 1rem; margin: 0 0 8px; }
        .muted { color: #64748b; font-size: 0.9rem; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.82rem; font-weight: 600; background: #e0f2fe; color: #0369a1; }
        .round-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 0.82rem; font-weight: 600; background: #fef3c7; color: #92400e; }
        .alert { padding: 12px 14px; border-radius: 8px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; margin: 12px 0; }
        .info-box { padding: 12px 14px; border-radius: 8px; background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; margin: 12px 0; }
        .btn { display: inline-block; padding: 9px 16px; border-radius: 6px; border: none; font-weight: 600; cursor: pointer; font-size: 0.9rem; }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-primary { background: #1d4ed8; color: #fff; }
        .btn-secondary { background: #475569; color: #fff; }
        .btn-outline { background: #fff; border: 1px solid #cbd5e1; color: #0f172a; }
        .btn-sm { padding: 5px 10px; font-size: 0.82rem; }
        .outfit-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-top: 14px; }
        .outfit-card { border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px; background: #ffffff; }
        .outfit-card.selected { border-color: #1d4ed8; box-shadow: 0 0 0 2px #bfdbfe; }
        .product-row { border-top: 1px solid #f1f5f9; padding: 8px 0; }
        .product-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
        .likert-row { border-top: 1px solid #f1f5f9; padding: 10px 0; }
        .likert-options { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 6px; }
        .likert-options label { display: inline-flex; align-items: center; gap: 5px; font-weight: 500; cursor: pointer; }
        textarea, select { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.92rem; }
        .hidden { display: none; }
        .progress { font-size: 0.88rem; font-weight: 600; color: #334155; margin-bottom: 10px; }
        ul.reasons { margin: 8px 0; padding-left: 18px; font-size: 0.86rem; color: #334155; }
    </style>
</head>
<body>
<div class="container">
    <h1>Evaluasi Rekomendasi Outfit</h1>
    <p class="muted">Proyek TECHCOMFEST 2027 · Kode Responden: <strong>{{ $hasSession ? $respondentId : 'Belum aktif' }}</strong></p>

    @if(!$hasSession)
        <div class="alert">
            Sesi evaluasi belum dimulai. Mohon minta fasilitator menyiapkan sesi terlebih dahulu sebelum mengisi halaman ini.
        </div>
    @elseif(!empty($alreadySubmitted))
        <div class="card">
            <h2>Jawaban Sudah Tersimpan</h2>
            <p>Seluruh jawaban untuk kode responden <strong>{{ $respondentId }}</strong> telah tercatat. Mohon serahkan perangkat kembali kepada fasilitator.</p>
        </div>
    @else
        <!-- BAGIAN 1: PENGANTAR & PERSETUJUAN -->
        <div id="section-consent" class="card">
            <h2>Pengantar &amp; Persetujuan</h2>
            <p>Anda akan mencoba dua mode rekomendasi outfit (<strong>Mode A</strong> dan <strong>Mode B</strong>) pada tiga skenario singkat. Nilailah keduanya berdasarkan pengalaman Anda, bukan dugaan tentang cara kerja sistem.</p>
            <p class="muted">Keikutsertaan bersifat sukarela. Jawaban dianalisis secara agregat tanpa nama, email, atau informasi pribadi lainnya.</p>

            <div style="margin-top: 14px;">
                <strong>Apakah Anda bersedia mengikuti evaluasi ini?</strong>
                <div class="likert-options" style="margin-top: 8px;">
                    <label><input type="radio" name="consent_given" value="Ya"> Ya, saya bersedia</label>
                    <label><input type="radio" name="consent_given" value="Tidak"> Tidak, saya tidak bersedia</label>
                </div>
            </div>

            <div id="age-wrapper" class="hidden" style="margin-top: 16px;">
                <label for="age_group"><strong>Rentang Usia</strong></label>
                <select id="age_group" style="margin-top: 6px; max-width: 320px;">
                    <option value="">-- Pilih rentang usia --</option>
                    <option value="di_bawah_15">Di bawah 15 tahun</option>
                    <option value="15_17">15–17 tahun</option>
                    <option value="18_20">18–20 tahun</option>
                    <option value="21_25">21–25 tahun</option>
                    <option value="di_atas_25">Di atas 25 tahun</option>
                </select>
            </div>

            <div id="under18-wrapper" class="alert hidden" style="margin-top: 14px;">
                @if(!empty($under18PreVerified))
                    <strong>Status Izin Usia di Bawah 18 Tahun:</strong> Izin tertulis dari orang tua/wali atau pihak sekolah telah dikonfirmasi oleh fasilitator untuk sesi ini.
                @else
                    <strong>Perhatian (Usia di Bawah 18 Tahun):</strong> Keikutsertaan peserta di bawah 18 tahun memerlukan verifikasi izin tertulis orang tua/wali atau sekolah oleh fasilitator sebelum sesi dimulai. Karena izin tertulis belum terverifikasi pada sesi ini, evaluasi akan dihentikan tanpa mengumpulkan jawaban.
                @endif
            </div>

            <div style="margin-top: 18px;">
                <button type="button" id="btn-start-eval" class="btn btn-primary">Lanjutkan</button>
            </div>
            <div id="consent-feedback" class="alert hidden"></div>
        </div>

        <!-- BAGIAN 2: EVALUASI SKENARIO & MODE -->
        <div id="section-eval" class="card hidden">
            <div id="step-progress" class="progress"></div>
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                <h2 id="step-title" style="margin:0;"></h2>
                <div style="display:flex; gap:8px; align-items:center;">
                    <span id="step-round-badge" class="round-badge hidden"></span>
                    <span id="step-mode-badge" class="badge"></span>
                </div>
            </div>
            <p id="step-desc" class="muted"></p>
            <p id="step-weather" class="muted"></p>
            <div id="s3-guide" class="info-box hidden">
                <strong>Panduan Skenario Interaksi:</strong> (1) Klik <em>Muat Rekomendasi</em> untuk Putaran 1, (2) lakukan minimal satu tindakan (<strong>Sukai</strong>, <strong>Tolak</strong>, atau <strong>Ganti Item</strong>), lalu (3) klik <em>Muat Putaran 2</em> untuk melihat penyesuaian sebelum mengisi penilaian.
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom: 12px;">
                <button type="button" id="btn-load-recs" class="btn btn-primary">Muat Rekomendasi</button>
                <button type="button" id="btn-s3-round2" class="btn btn-secondary hidden" disabled>Muat Putaran 2 (Setelah Interaksi)</button>
            </div>

            <div id="interaction-notice" class="info-box hidden"></div>
            <div id="recs-container" class="outfit-grid"></div>

            <div id="likert-wrapper" style="margin-top: 20px;">
                <h3>Penilaian Tahap Ini (1 = Sangat tidak setuju, 2 = Tidak setuju, 3 = Netral, 4 = Setuju, 5 = Sangat setuju)</h3>
                <div id="likert-questions"></div>
                <div style="margin-top: 16px;">
                    <button type="button" id="btn-next-step" class="btn btn-primary">Simpan Penilaian Tahap Ini &amp; Lanjut</button>
                </div>
                <div id="step-error" class="alert hidden"></div>
            </div>
        </div>

        <!-- BAGIAN 3: PERBANDINGAN AKHIR -->
        <div id="section-final" class="card hidden">
            <h2>Perbandingan Akhir Mode A vs Mode B</h2>
            <p class="muted">Jangan menuliskan nama, kontak, atau informasi pribadi lainnya.</p>

            <div style="margin-top: 12px;">
                <label><strong>1. Mode mana yang memberikan rekomendasi lebih relevan?</strong></label>
                <div class="likert-options">
                    <label><input type="radio" name="pref_more_relevant_shown" value="Mode A"> Mode A</label>
                    <label><input type="radio" name="pref_more_relevant_shown" value="Mode B"> Mode B</label>
                    <label><input type="radio" name="pref_more_relevant_shown" value="Sama saja"> Sama saja</label>
                </div>
            </div>

            <div style="margin-top: 14px;">
                <label><strong>2. Mode mana yang lebih membantu memilih outfit?</strong></label>
                <div class="likert-options">
                    <label><input type="radio" name="pref_more_helpful_shown" value="Mode A"> Mode A</label>
                    <label><input type="radio" name="pref_more_helpful_shown" value="Mode B"> Mode B</label>
                    <label><input type="radio" name="pref_more_helpful_shown" value="Sama saja"> Sama saja</label>
                </div>
            </div>

            <div style="margin-top: 14px;">
                <label for="main_reason"><strong>3. Apa alasan utama pilihan Anda? (opsional)</strong></label>
                <textarea id="main_reason" rows="3" maxlength="1000" placeholder="Tuliskan alasan singkat..."></textarea>
            </div>

            <div style="margin-top: 14px;">
                <label for="improvement_suggestion"><strong>4. Apa yang perlu diperbaiki dari sistem rekomendasi ini? (opsional)</strong></label>
                <textarea id="improvement_suggestion" rows="3" maxlength="1000" placeholder="Tuliskan saran perbaikan..."></textarea>
            </div>

            <div style="margin-top: 18px;">
                <button type="button" id="btn-submit-all" class="btn btn-primary">Kirim Seluruh Jawaban</button>
            </div>
            <div id="final-error" class="alert hidden"></div>
        </div>

        <!-- LAYAR SELESAI / DIHENTIKAN -->
        <div id="section-done" class="card hidden">
            <h2 id="done-title">Terima Kasih</h2>
            <p id="done-message"></p>
        </div>
    @endif
</div>

@if($hasSession && empty($alreadySubmitted))
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const scenarios = @json($scenarios);
    const orderedModes = @json($orderedModes);
    const under18PreVerified = @json(!empty($under18PreVerified));
    const savedDraft = @json($draft);
    const scenarioOrder = ['S1', 'S2', 'S3'];

    const steps = [];
    scenarioOrder.forEach(scId => {
        if (!scenarios[scId]) return;
        orderedModes.forEach(modeLabel => {
            steps.push({ scenarioId: scId, shownMode: modeLabel });
        });
    });

    // Verbatim wording aligned with skinfit-ai/docs/AI/EVALUATION.md Section 5.1
    const likertItems = [
        { key: 'q1_relevance', label: 'Q1. Relevansi — Rekomendasi outfit sesuai dengan kebutuhan dan preferensi saya.' },
        { key: 'q2_expected_comfort', label: 'Q2. Kenyamanan — Saya memperkirakan outfit tersebut nyaman digunakan.' },
        { key: 'q3_activity_weather_fit', label: 'Q3. Kesesuaian aktivitas dan cuaca — Outfit sesuai dengan aktivitas dan kondisi cuaca pada skenario.' },
        { key: 'q4_explanation_clarity', label: 'Q4. Kualitas alasan — Alasan yang diberikan sistem membantu saya memahami rekomendasi.' },
        { key: 'q5_control_ease', label: 'Q5. Kemudahan kontrol — Saya mudah mengganti atau menolak item yang tidak saya inginkan.' },
        { key: 'q6_personalization', label: 'Q6. Personalisasi — Rekomendasi mempertimbangkan preferensi dan interaksi saya sebelumnya, termasuk perubahan setelah saya menyukai atau menolak item.' },
    ];

    const outfitTypeLabels = {
        top_bottom: 'Atasan & Bawahan',
        top_bottom_outer: 'Atasan, Bawahan & Luaran',
        one_piece: 'Terusan',
        one_piece_outer: 'Terusan & Luaran',
        top: 'Atasan',
        bottom: 'Bawahan',
        outer: 'Luaran',
    };

    const categoryLabels = {
        top: 'Atasan',
        bottom: 'Bawahan',
        outer: 'Luaran',
        one_piece: 'Terusan',
    };

    const fitLabels = {
        loose: 'Longgar',
        regular: 'Reguler',
        fitted: 'Ketat',
    };

    const actionLabels = {
        liked: 'Disukai',
        rejected: 'Ditolak',
        replaced: 'Diganti',
        selected: 'Dipilih',
        disliked: 'Tidak disukai',
    };

    let currentStepIndex = 0;
    let currentRound = 1;
    let excludedIds = [];
    let currentRecs = [];
    let seenOutfitKeys = new Set();
    let stepStartMs = null;
    let selectionTimeSec = null;
    let viewedCount = 0;
    let replacedCount = 0;
    let rejectedCount = 0;
    let s3StepInteractions = 0;
    let s3Round2Loaded = false;
    let didSelect = false;
    let isSubmittingFinal = false;

    const collectedEvaluations = [];
    let chosenAgeGroup = '';

    const consentRadios = document.querySelectorAll('input[name="consent_given"]');
    const ageWrapper = document.getElementById('age-wrapper');
    const ageSelect = document.getElementById('age_group');
    const under18Wrapper = document.getElementById('under18-wrapper');

    consentRadios.forEach(r => r.addEventListener('change', function () {
        if (this.value === 'Ya') {
            ageWrapper.classList.remove('hidden');
        } else {
            ageWrapper.classList.add('hidden');
            under18Wrapper.classList.add('hidden');
        }
    }));

    ageSelect.addEventListener('change', function () {
        if (this.value === 'di_bawah_15' || this.value === '15_17') {
            under18Wrapper.classList.remove('hidden');
        } else {
            under18Wrapper.classList.add('hidden');
        }
    });

    function showDoneScreen(title, msg) {
        document.getElementById('section-consent').classList.add('hidden');
        document.getElementById('section-eval').classList.add('hidden');
        document.getElementById('section-final').classList.add('hidden');
        document.getElementById('section-done').classList.remove('hidden');
        document.getElementById('done-title').textContent = title;
        document.getElementById('done-message').textContent = msg;
    }

    async function persistDraft() {
        try {
            await fetch('{{ route("pilot-eval.step-draft") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    consent_given: 'Ya',
                    age_group: chosenAgeGroup,
                    current_step_index: currentStepIndex,
                    evaluations: collectedEvaluations,
                }),
            });
        } catch (_) {
            // Non-blocking draft save
        }
    }

    document.getElementById('btn-start-eval').addEventListener('click', async function () {
        const fb = document.getElementById('consent-feedback');
        fb.classList.add('hidden');

        const consentEl = document.querySelector('input[name="consent_given"]:checked');
        if (!consentEl) {
            fb.textContent = 'Mohon pilih persetujuan terlebih dahulu.';
            fb.classList.remove('hidden');
            return;
        }

        if (consentEl.value === 'Tidak') {
            await fetch('{{ route("pilot-eval.responses") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ consent_given: 'Tidak' }),
            });
            showDoneScreen('Evaluasi Dihentikan', 'Anda memilih tidak bersedia. Evaluasi dihentikan tanpa pengumpulan data penilaian.');
            return;
        }

        chosenAgeGroup = ageSelect.value;
        if (!chosenAgeGroup) {
            fb.textContent = 'Mohon pilih rentang usia terlebih dahulu.';
            fb.classList.remove('hidden');
            return;
        }

        const isUnder18 = (chosenAgeGroup === 'di_bawah_15' || chosenAgeGroup === '15_17');
        if (isUnder18 && !under18PreVerified) {
            await fetch('{{ route("pilot-eval.responses") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    consent_given: 'Ya',
                    age_group: chosenAgeGroup,
                }),
            });
            showDoneScreen('Evaluasi Dihentikan', 'Keikutsertaan usia di bawah 18 tahun memerlukan verifikasi izin tertulis orang tua/wali atau sekolah oleh fasilitator sebelum sesi dimulai.');
            return;
        }

        await persistDraft();
        document.getElementById('section-consent').classList.add('hidden');
        document.getElementById('section-eval').classList.remove('hidden');
        renderStep();
    });

    function renderLikertForm() {
        const host = document.getElementById('likert-questions');
        host.innerHTML = '';
        likertItems.forEach(item => {
            const row = document.createElement('div');
            row.className = 'likert-row';
            const lbl = document.createElement('div');
            lbl.textContent = item.label;
            const opts = document.createElement('div');
            opts.className = 'likert-options';
            for (let v = 1; v <= 5; v++) {
                const l = document.createElement('label');
                const inp = document.createElement('input');
                inp.type = 'radio';
                inp.name = item.key;
                inp.value = String(v);
                l.appendChild(inp);
                l.appendChild(document.createTextNode(' ' + v));
                opts.appendChild(l);
            }
            row.appendChild(lbl);
            row.appendChild(opts);
            host.appendChild(row);
        });
    }

    function updateS3Controls() {
        const st = steps[currentStepIndex];
        const sc = scenarios[st.scenarioId];
        const s3Btn = document.getElementById('btn-s3-round2');
        const roundBadge = document.getElementById('step-round-badge');
        const s3Guide = document.getElementById('s3-guide');

        if (sc.is_adaptive_iteration) {
            s3Guide.classList.remove('hidden');
            s3Btn.classList.remove('hidden');
            s3Btn.disabled = !(viewedCount > 0 && s3StepInteractions > 0);
            roundBadge.classList.remove('hidden');
            roundBadge.textContent = s3Round2Loaded ? 'Putaran 2 (Setelah Interaksi)' : 'Putaran 1 (Awal)';
        } else {
            s3Guide.classList.add('hidden');
            s3Btn.classList.add('hidden');
            roundBadge.classList.add('hidden');
        }
    }

    function renderStep() {
        const st = steps[currentStepIndex];
        const sc = scenarios[st.scenarioId];

        currentRound = 1;
        excludedIds = [];
        currentRecs = [];
        seenOutfitKeys = new Set();
        stepStartMs = null;
        selectionTimeSec = null;
        viewedCount = 0;
        replacedCount = 0;
        rejectedCount = 0;
        s3StepInteractions = 0;
        s3Round2Loaded = false;
        didSelect = false;

        document.getElementById('step-progress').textContent = 'Tahap ' + (currentStepIndex + 1) + ' dari ' + steps.length;
        document.getElementById('step-title').textContent = sc.title;
        document.getElementById('step-mode-badge').textContent = st.shownMode;
        document.getElementById('step-desc').textContent = sc.description;
        document.getElementById('step-weather').textContent = 'Kondisi Cuaca Skenario: ' + sc.weather_label;
        document.getElementById('recs-container').innerHTML = '';
        document.getElementById('interaction-notice').classList.add('hidden');
        document.getElementById('step-error').classList.add('hidden');

        updateS3Controls();
        renderLikertForm();
    }

    async function fetchRecommendations(roundNum) {
        const st = steps[currentStepIndex];
        currentRound = roundNum;
        const container = document.getElementById('recs-container');
        container.innerHTML = '<p class="muted">Memuat rekomendasi...</p>';

        const res = await fetch('{{ route("pilot-eval.recommend") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                scenario_id: st.scenarioId,
                shown_mode: st.shownMode,
                exclude_product_ids: excludedIds,
                round: roundNum,
            }),
        });
        const data = await res.json();
        if (!res.ok) {
            container.innerHTML = '<div class="alert">Gagal memuat rekomendasi.</div>';
            return;
        }

        currentRecs = data.recommendations || [];
        currentRecs.forEach(rec => {
            const sig = (rec.outfit_type || '') + ':' + (rec.products || []).map(p => p.product_id).sort().join(',');
            seenOutfitKeys.add(sig);
        });
        viewedCount = seenOutfitKeys.size;
        if (roundNum === 2) {
            s3Round2Loaded = true;
        }

        renderRecommendations();
        // Start stopwatch AFTER recommendations are rendered (excludes server/network fetch latency)
        if (stepStartMs === null && viewedCount > 0) {
            stepStartMs = Date.now();
        }
        updateS3Controls();
    }

    function pickSameCategoryAlternative(targetProd) {
        for (const rec of currentRecs) {
            for (const p of (rec.products || [])) {
                if (p.product_id !== targetProd.product_id && p.category === targetProd.category) {
                    return p;
                }
            }
        }
        return null;
    }

    async function sendInteraction(type, prod, replacementProd) {
        const st = steps[currentStepIndex];
        const body = {
            scenario_id: st.scenarioId,
            shown_mode: st.shownMode,
            interaction_type: type,
            item_identifier: prod.product_id,
            attribute_snapshot: prod.normalized_attributes || null,
        };
        if (replacementProd) {
            body.replacement_item_identifier = replacementProd.product_id;
            body.replacement_attribute_snapshot = replacementProd.normalized_attributes || null;
        }

        const res = await fetch('{{ route("pilot-eval.interact") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        const notice = document.getElementById('interaction-notice');
        if (res.ok) {
            if (scenarios[st.scenarioId].is_adaptive_iteration) {
                s3StepInteractions++;
                updateS3Controls();
            }
            const labelId = actionLabels[type] || type;
            notice.textContent = 'Tindakan "' + labelId + '" tercatat untuk ' + prod.product_name + '.';
            notice.classList.remove('hidden');
        }
    }

    function renderRecommendations() {
        const container = document.getElementById('recs-container');
        container.innerHTML = '';
        if (!currentRecs.length) {
            container.innerHTML = '<div class="alert">Tidak ada rekomendasi tersisa untuk kombinasi saat ini.</div>';
            return;
        }

        currentRecs.forEach((rec, idx) => {
            const card = document.createElement('div');
            card.className = 'outfit-card';

            const title = document.createElement('h3');
            const typeText = outfitTypeLabels[rec.outfit_type] || 'Kombinasi Outfit';
            title.textContent = 'Pilihan #' + (idx + 1) + ' (' + typeText + ')';
            card.appendChild(title);

            (rec.products || []).forEach(p => {
                const row = document.createElement('div');
                row.className = 'product-row';

                const catLabel = categoryLabels[p.category] || 'Item';
                const nameEl = document.createElement('div');
                nameEl.innerHTML = '<strong>' + escapeHtml(p.product_name) + '</strong> <span class="muted">(' + escapeHtml(catLabel) + ')</span>';
                row.appendChild(nameEl);

                const attrs = p.normalized_attributes || {};
                const meta = [];
                if (p.brand) meta.push(p.brand);
                if (Array.isArray(attrs.material) && attrs.material.length) meta.push('Bahan: ' + attrs.material.join(', '));
                if (Array.isArray(attrs.color) && attrs.color.length) meta.push('Warna: ' + attrs.color.join(', '));
                if (attrs.fit_type && attrs.fit_type !== 'unknown') meta.push('Potongan: ' + (fitLabels[attrs.fit_type] || attrs.fit_type));
                const metaEl = document.createElement('div');
                metaEl.className = 'muted';
                metaEl.textContent = meta.join(' · ');
                row.appendChild(metaEl);

                const actBar = document.createElement('div');
                actBar.className = 'product-actions';

                const btnLike = document.createElement('button');
                btnLike.type = 'button';
                btnLike.className = 'btn btn-outline btn-sm';
                btnLike.textContent = 'Sukai';
                btnLike.onclick = () => sendInteraction('liked', p, null);
                actBar.appendChild(btnLike);

                const btnReject = document.createElement('button');
                btnReject.type = 'button';
                btnReject.className = 'btn btn-outline btn-sm';
                btnReject.textContent = 'Tolak';
                btnReject.onclick = async () => {
                    rejectedCount++;
                    if (!excludedIds.includes(p.product_id)) excludedIds.push(p.product_id);
                    await sendInteraction('rejected', p, null);
                    await fetchRecommendations(currentRound);
                };
                actBar.appendChild(btnReject);

                const alt = pickSameCategoryAlternative(p);
                if (alt) {
                    const btnRep = document.createElement('button');
                    btnRep.type = 'button';
                    btnRep.className = 'btn btn-outline btn-sm';
                    btnRep.textContent = 'Ganti Item';
                    btnRep.onclick = async () => {
                        replacedCount++;
                        if (!excludedIds.includes(p.product_id)) excludedIds.push(p.product_id);
                        await sendInteraction('replaced', p, alt);
                        await fetchRecommendations(currentRound);
                    };
                    actBar.appendChild(btnRep);
                }

                row.appendChild(actBar);
                card.appendChild(row);
            });

            if (Array.isArray(rec.reasons) && rec.reasons.length) {
                const ul = document.createElement('ul');
                ul.className = 'reasons';
                rec.reasons.slice(0, 4).forEach(r => {
                    const li = document.createElement('li');
                    li.textContent = r;
                    ul.appendChild(li);
                });
                card.appendChild(ul);
            }

            const btnSelect = document.createElement('button');
            btnSelect.type = 'button';
            btnSelect.className = 'btn btn-primary btn-sm';
            btnSelect.style.marginTop = '8px';
            btnSelect.textContent = 'Pilih Outfit Ini';
            btnSelect.onclick = async () => {
                if (!didSelect && stepStartMs !== null) {
                    selectionTimeSec = Math.round(((Date.now() - stepStartMs) / 1000) * 10) / 10;
                }
                didSelect = true;
                document.querySelectorAll('.outfit-card').forEach(c => c.classList.remove('selected'));
                card.classList.add('selected');
                const lead = (rec.products || [])[0];
                if (lead) {
                    await sendInteraction('selected', lead, null);
                }
            };
            card.appendChild(btnSelect);

            container.appendChild(card);
        });
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, s => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[s]));
    }

    document.getElementById('btn-load-recs').addEventListener('click', () => fetchRecommendations(1));
    document.getElementById('btn-s3-round2').addEventListener('click', () => fetchRecommendations(2));

    document.getElementById('btn-next-step').addEventListener('click', async function () {
        const err = document.getElementById('step-error');
        err.classList.add('hidden');

        const st = steps[currentStepIndex];
        const sc = scenarios[st.scenarioId];

        if (viewedCount < 1) {
            err.textContent = 'Mohon klik "Muat Rekomendasi" dan tinjau hasil terlebih dahulu sebelum mengisi penilaian.';
            err.classList.remove('hidden');
            return;
        }

        if (sc.is_adaptive_iteration && (!s3Round2Loaded || s3StepInteractions < 1)) {
            err.textContent = 'Pada skenario ini, lakukan minimal satu interaksi (Sukai/Tolak/Ganti) lalu klik "Muat Putaran 2" terlebih dahulu.';
            err.classList.remove('hidden');
            return;
        }

        const scores = {};
        for (const item of likertItems) {
            const checked = document.querySelector('input[name="' + item.key + '"]:checked');
            if (!checked) {
                err.textContent = 'Mohon isi seluruh pertanyaan penilaian Q1 sampai Q6.';
                err.classList.remove('hidden');
                return;
            }
            scores[item.key] = parseInt(checked.value, 10);
        }

        if (selectionTimeSec === null && stepStartMs !== null) {
            selectionTimeSec = Math.round(((Date.now() - stepStartMs) / 1000) * 10) / 10;
        }

        collectedEvaluations.push(Object.assign({
            scenario_id: st.scenarioId,
            shown_mode: st.shownMode,
            selection_time_sec: selectionTimeSec,
            recommendations_viewed_count: viewedCount,
            items_replaced_count: replacedCount,
            items_rejected_count: rejectedCount,
            did_select_outfit: didSelect,
        }, scores));

        currentStepIndex++;
        await persistDraft();

        if (currentStepIndex < steps.length) {
            renderStep();
        } else {
            document.getElementById('section-eval').classList.add('hidden');
            document.getElementById('section-final').classList.remove('hidden');
        }
    });

    document.getElementById('btn-submit-all').addEventListener('click', async function () {
        if (isSubmittingFinal) return;
        const btn = this;
        const err = document.getElementById('final-error');
        err.classList.add('hidden');

        const prefRel = document.querySelector('input[name="pref_more_relevant_shown"]:checked');
        const prefHelp = document.querySelector('input[name="pref_more_helpful_shown"]:checked');
        if (!prefRel || !prefHelp) {
            err.textContent = 'Mohon pilih perbandingan Mode A / Mode B / Sama saja pada kedua pertanyaan.';
            err.classList.remove('hidden');
            return;
        }

        isSubmittingFinal = true;
        btn.disabled = true;
        btn.textContent = 'Menyimpan...';

        try {
            const res = await fetch('{{ route("pilot-eval.responses") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    consent_given: 'Ya',
                    age_group: chosenAgeGroup,
                    evaluations: collectedEvaluations,
                    pref_more_relevant_shown: prefRel.value,
                    pref_more_helpful_shown: prefHelp.value,
                    main_reason: document.getElementById('main_reason').value.trim(),
                    improvement_suggestion: document.getElementById('improvement_suggestion').value.trim(),
                }),
            });

            if (res.status === 409) {
                showDoneScreen('Jawaban Sudah Tersimpan', 'Jawaban evaluasi Anda sudah tercatat sebelumnya. Anda dapat menyerahkan perangkat kembali kepada fasilitator.');
                return;
            }

            if (!res.ok) {
                err.textContent = 'Gagal menyimpan jawaban. Mohon hubungi fasilitator.';
                err.classList.remove('hidden');
                isSubmittingFinal = false;
                btn.disabled = false;
                btn.textContent = 'Kirim Seluruh Jawaban';
                return;
            }

            showDoneScreen('Terima Kasih!', 'Seluruh jawaban evaluasi Anda telah tersimpan. Anda dapat menyerahkan perangkat kembali kepada fasilitator.');
        } catch (_) {
            err.textContent = 'Koneksi terputus saat menyimpan. Mohon coba lagi atau hubungi fasilitator.';
            err.classList.remove('hidden');
            isSubmittingFinal = false;
            btn.disabled = false;
            btn.textContent = 'Kirim Seluruh Jawaban';
        }
    });

    // Restore saved server-session draft after accidental page refresh
    if (savedDraft && savedDraft.consent_given === 'Ya' && savedDraft.age_group) {
        chosenAgeGroup = savedDraft.age_group;
        if (Array.isArray(savedDraft.evaluations)) {
            savedDraft.evaluations.forEach(ev => collectedEvaluations.push(ev));
        }
        currentStepIndex = Math.min(steps.length, Math.max(0, parseInt(savedDraft.current_step_index || 0, 10)));
        document.getElementById('section-consent').classList.add('hidden');
        if (currentStepIndex < steps.length) {
            document.getElementById('section-eval').classList.remove('hidden');
            renderStep();
        } else {
            document.getElementById('section-final').classList.remove('hidden');
        }
    }
})();
</script>
@endif
</body>
</html>
