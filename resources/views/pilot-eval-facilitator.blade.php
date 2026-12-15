<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ !empty($isLocked) ? 'Sesi Terkunci — Evaluasi Outfit' : 'Panel Fasilitator — Pilot Evaluation Harness' }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; padding: 24px; line-height: 1.5; }
        .container { max-width: 1024px; margin: 0 auto; }
        .banner { background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-weight: 500; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 20px; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(0,0,0,0.04); }
        h1 { font-size: 1.4rem; margin: 0 0 8px; }
        h2 { font-size: 1.1rem; margin: 0 0 12px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; }
        label { display: block; font-size: 0.9rem; font-weight: 600; margin-bottom: 4px; }
        input[type="text"], input[type="password"], select { width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.92rem; }
        .checks { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
        .checks label { font-weight: 400; display: inline-flex; align-items: center; gap: 6px; margin-bottom: 0; }
        .btn { display: inline-block; padding: 9px 16px; border-radius: 6px; border: none; font-weight: 600; cursor: pointer; font-size: 0.92rem; text-decoration: none; }
        .btn-primary { background: #1d4ed8; color: #fff; }
        .btn-danger { background: #b91c1c; color: #fff; }
        .btn-secondary { background: #334155; color: #fff; }
        .btn-success { background: #047857; color: #fff; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 16px; align-items: center; }
        .status-box { margin-top: 12px; padding: 10px 12px; border-radius: 6px; background: #f1f5f9; font-size: 0.9rem; white-space: pre-wrap; }
        table { width: 100%; border-collapse: collapse; font-size: 0.88rem; margin-top: 10px; }
        th, td { border: 1px solid #e2e8f0; padding: 8px; text-align: left; }
        th { background: #f8fafc; }
        .muted { color: #64748b; font-size: 0.85rem; }
        .phase-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 0.82rem; font-weight: 700; background: #dbeafe; color: #1e40af; }
        code { background: #e2e8f0; padding: 2px 5px; border-radius: 4px; font-size: 0.85rem; }
    </style>
</head>
<body>
<div class="container">
@if(!empty($isLocked))
    <div class="card" style="max-width: 520px; margin: 40px auto;">
        <h1>Sesi Perangkat Sedang Terkunci</h1>
        <p class="muted">Halaman pengaturan sedang dikunci selama sesi responden berlangsung. Masukkan PIN fasilitator untuk membuka kembali.</p>
        <form id="unlock-form" style="margin-top: 16px;">
            <label for="unlock_pin">PIN Fasilitator</label>
            <input type="password" id="unlock_pin" name="unlock_pin" required minlength="4" maxlength="32" autocomplete="off">
            <div class="actions">
                <button type="submit" class="btn btn-primary">Buka Kunci Fasilitator</button>
                <a href="{{ route('pilot-eval.respondent') }}" class="btn btn-secondary">Kembali ke Halaman Responden</a>
            </div>
            <div id="unlock-status" class="status-box" style="display:none;"></div>
        </form>
    </div>
    <script>
    (function () {
        const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        document.getElementById('unlock-form').addEventListener('submit', async function (e) {
            e.preventDefault();
            const box = document.getElementById('unlock-status');
            box.style.display = 'block';
            box.textContent = 'Memeriksa PIN...';
            const res = await fetch('{{ route("pilot-eval.unlock") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ unlock_pin: document.getElementById('unlock_pin').value }),
            });
            const data = await res.json();
            if (res.ok && data.facilitator_url) {
                window.location.href = data.facilitator_url;
            } else {
                box.textContent = data.message || 'Gagal membuka kunci.';
            }
        });
    })();
    </script>
@else
    <h1>Panel Fasilitator — Pilot Human User Evaluation <span class="phase-badge">FASE: {{ strtoupper($studyPhase ?? 'dry_run') }}</span></h1>
    <p class="muted">TECHCOMFEST 2027 · Harness Terpisah &amp; Terisolasi · Output CSV dipisah per fase (<code>{{ $studyPhase ?? 'dry_run' }}/</code>).</p>

    <div class="banner">
        WAJIB KUNCI SEBELUM SERAH TERIMA: Setelah menyimpan konfigurasi sesi, klik <strong>"Kunci Sesi &amp; Buka Halaman Responden"</strong> dengan PIN fasilitator. Selama terkunci, seluruh halaman/API fasilitator dan route aplikasi utama mengembalikan <code>403</code>.
    </div>

    <div class="card">
        <h2>1. Konfigurasi Sesi Responden &amp; Profil Kenyamanan Identik</h2>
        <form id="session-form">
            <div class="grid">
                <div>
                    <label for="respondent_id">Kode Responden (tanpa PII, mis. R01)</label>
                    <input type="text" id="respondent_id" name="respondent_id" required
                           value="{{ $pilotSession['respondent_id'] ?? 'R01' }}" pattern="[A-Za-z0-9_\-]+">
                </div>
                <div>
                    <label for="presentation_order">Urutan Penyajian (Target 50:50)</label>
                    <select id="presentation_order" name="presentation_order">
                        <option value="A->B" @selected(($pilotSession['presentation_order'] ?? 'A->B') === 'A->B')>A→B (Mode A dahulu)</option>
                        <option value="B->A" @selected(($pilotSession['presentation_order'] ?? '') === 'B->A')>B→A (Mode B dahulu)</option>
                    </select>
                </div>
                <div>
                    <label for="mode_a_variant">Pemetaan Internal Mode A (Mode B otomatis lawan)</label>
                    <select id="mode_a_variant" name="mode_a_variant">
                        <option value="baseline_weather_activity" @selected(($pilotSession['mode_map']['Mode A'] ?? '') === 'baseline_weather_activity')>Mode A = baseline_weather_activity (Mode B = complete)</option>
                        <option value="complete" @selected(($pilotSession['mode_map']['Mode A'] ?? '') === 'complete')>Mode A = complete (Mode B = baseline_weather_activity)</option>
                    </select>
                </div>
            </div>

            <div class="grid" style="margin-top: 14px; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <div>
                    <label style="display:inline-flex; align-items:center; gap:8px;">
                        <input type="checkbox" id="under_18_guardian_verified" @checked(!empty($pilotSession['under_18_guardian_verified']))>
                        Verifikasi Fasilitator: Izin Tertulis Orang Tua/Wali atau Sekolah (&lt; 18 Tahun) Sudah Diperiksa
                    </label>
                    <p class="muted" style="margin:4px 0 0;">Peserta di bawah 18 tahun TIDAK dapat menyetujui sendiri di layar responden tanpa verifikasi fasilitator ini.</p>
                </div>
                <div>
                    <label for="guardian_consent_ref">Kode/Nomor Referensi Formulir Izin Tertulis (wajib jika dicentang)</label>
                    <input type="text" id="guardian_consent_ref" value="{{ $pilotSession['guardian_consent_ref'] ?? '' }}" placeholder="Mis. FORM-WALI-R01">
                </div>
            </div>

            <div class="grid" style="margin-top: 14px;">
                <div>
                    <label>Preferensi Pemicu Kulit/Kenyamanan</label>
                    <div class="checks">
                        @php $savedTriggers = $profile?->trigger_preferences ?? ['heat_sensitive']; @endphp
                        @foreach(['heat_sensitive', 'rough_texture', 'friction_sensitive', 'stiff_fabric', 'heavy_fabric', 'other'] as $tr)
                            <label><input type="checkbox" name="trigger_preferences" value="{{ $tr }}" @checked(in_array($tr, $savedTriggers, true))> {{ $tr }}</label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label>Preferensi Fit</label>
                    <div class="checks">
                        @php $savedFits = $profile?->fit_preferences ?? ['loose', 'breathable_cut']; @endphp
                        @foreach(['loose', 'regular', 'breathable_cut', 'minimal_seams'] as $ft)
                            <label><input type="checkbox" name="fit_preferences" value="{{ $ft }}" @checked(in_array($ft, $savedFits, true))> {{ $ft }}</label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label>Fit Dihindari (Hard Filter)</label>
                    <div class="checks">
                        @php $savedAvoidFits = $profile?->avoided_fits ?? ['fitted']; @endphp
                        @foreach(['fitted', 'regular', 'loose'] as $af)
                            <label><input type="checkbox" name="avoided_fits" value="{{ $af }}" @checked(in_array($af, $savedAvoidFits, true))> {{ $af }}</label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="grid" style="margin-top: 14px;">
                <div>
                    <label for="breathability_preference">Preferensi Sirkulasi Udara</label>
                    <select id="breathability_preference" name="breathability_preference">
                        <option value="high" @selected(($profile?->breathability_preference ?? 'high') === 'high')>high</option>
                        <option value="standard" @selected(($profile?->breathability_preference ?? '') === 'standard')>standard</option>
                    </select>
                </div>
                <div>
                    <label for="preferred_materials">Material Disukai (pisah koma)</label>
                    <input type="text" id="preferred_materials" value="{{ implode(', ', $profile?->preferred_materials ?? ['cotton', 'linen']) }}">
                </div>
                <div>
                    <label for="avoided_materials">Material Dihindari — Hard Filter (pisah koma)</label>
                    <input type="text" id="avoided_materials" value="{{ implode(', ', $profile?->avoided_materials ?? ['wool']) }}">
                </div>
                <div>
                    <label for="preferred_colors">Warna Disukai (pisah koma)</label>
                    <input type="text" id="preferred_colors" value="{{ implode(', ', $profile?->preferred_colors ?? ['navy', 'white']) }}">
                </div>
            </div>

            <div style="margin-top: 12px;">
                <label style="display:inline-flex; align-items:center; gap:8px; font-weight:500;">
                    <input type="checkbox" id="strict_exclude_all_layers" @checked($profile?->strict_exclude_all_layers ?? true)>
                    Strict exclude material dihindari pada seluruh lapisan (hard filter)
                </label>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary">Simpan Konfigurasi Sesi</button>
            </div>
            <div id="session-status" class="status-box" style="display:none;"></div>
        </form>
    </div>

    <div class="card">
        <h2>2. Kunci Sesi &amp; Serah Terima Perangkat ke Responden</h2>
        <p class="muted">Masukkan PIN fasilitator (minimal 4 karakter). Setelah dikunci, browser diarahkan langsung ke halaman responden dan tombol Back/URL fasilitator diblokir server (<code>403</code>).</p>
        <div class="actions">
            <input type="password" id="lock_pin" placeholder="PIN Fasilitator (min 4 karakter)" minlength="4" maxlength="32" style="max-width: 280px;" autocomplete="off">
            <button type="button" id="btn-lock-handoff" class="btn btn-success">Kunci Sesi &amp; Buka Halaman Responden</button>
        </div>
        <div id="lock-status" class="status-box" style="display:none;"></div>
    </div>

    <div class="card">
        <h2>3. Kontrol S3 &amp; Audit Server-Side (Khusus Fasilitator)</h2>
        <p class="muted">Server otomatis me-reset bobot adaptif saat memulai sesi baru maupun saat masuk ke tiap mode pada S3 Putaran 1. Gunakan tombol berikut untuk reset manual atau inspeksi audit.</p>
        <div class="actions">
            <button type="button" id="btn-reset-adaptive" class="btn btn-danger">Reset Bobot Adaptif Manual</button>
            <button type="button" id="btn-refresh-state" class="btn btn-secondary">Muat Ulang State &amp; Audit Bobot</button>
        </div>
        <div id="audit-output" class="status-box">Klik "Muat Ulang State &amp; Audit Bobot" untuk melihat status sesi, bobot adaptif, dan hard-filter audit.</div>
    </div>

    <div class="card">
        <h2>4. Skenario Terkunci (Deterministik)</h2>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Judul</th>
                    <th>Activity</th>
                    <th>Weather Tag</th>
                    <th>Region Code</th>
                    <th>Iterasi Adaptif</th>
                </tr>
            </thead>
            <tbody>
            @foreach($scenarios as $sc)
                <tr>
                    <td><strong>{{ $sc['id'] }}</strong></td>
                    <td>{{ $sc['title'] }}</td>
                    <td><code>{{ $sc['activity'] }}</code></td>
                    <td><code>{{ $sc['weather_tag'] }}</code></td>
                    <td><code>{{ $sc['region_code'] }}</code></td>
                    <td>{{ !empty($sc['is_adaptive_iteration']) ? 'Ya (S3 R1→R2 otomatis reset per mode)' : 'Tidak' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function parseCsvInput(id) {
        const raw = document.getElementById(id).value || '';
        return raw.split(',').map(s => s.trim()).filter(Boolean);
    }

    function checkedValues(name) {
        return Array.from(document.querySelectorAll('input[name="' + name + '"]:checked')).map(el => el.value);
    }

    document.getElementById('session-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const box = document.getElementById('session-status');
        box.style.display = 'block';
        box.textContent = 'Menyimpan konfigurasi sesi...';

        const u18Checked = document.getElementById('under_18_guardian_verified').checked;
        const payload = {
            respondent_id: document.getElementById('respondent_id').value.trim(),
            presentation_order: document.getElementById('presentation_order').value,
            mode_a_variant: document.getElementById('mode_a_variant').value,
            under_18_guardian_verified: u18Checked,
            guardian_consent_ref: u18Checked ? document.getElementById('guardian_consent_ref').value.trim() : null,
            trigger_preferences: checkedValues('trigger_preferences'),
            fit_preferences: checkedValues('fit_preferences'),
            avoided_fits: checkedValues('avoided_fits'),
            breathability_preference: document.getElementById('breathability_preference').value,
            preferred_materials: parseCsvInput('preferred_materials'),
            avoided_materials: parseCsvInput('avoided_materials'),
            preferred_colors: parseCsvInput('preferred_colors'),
            strict_exclude_all_layers: document.getElementById('strict_exclude_all_layers').checked,
        };

        try {
            const res = await fetch('{{ route("pilot-eval.session") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            box.textContent = res.ok
                ? 'Sesi tersimpan: ' + JSON.stringify(data, null, 2)
                : 'Gagal (' + res.status + '): ' + JSON.stringify(data);
        } catch (err) {
            box.textContent = 'Error jaringan: ' + err.message;
        }
    });

    document.getElementById('btn-lock-handoff').addEventListener('click', async function () {
        const box = document.getElementById('lock-status');
        box.style.display = 'block';
        const pin = document.getElementById('lock_pin').value;
        if (!pin || pin.length < 4) {
            box.textContent = 'Masukkan PIN fasilitator minimal 4 karakter.';
            return;
        }
        box.textContent = 'Mengunci sesi...';
        const res = await fetch('{{ route("pilot-eval.lock") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ unlock_pin: pin }),
        });
        const data = await res.json();
        if (res.ok && data.respondent_url) {
            window.location.replace(data.respondent_url);
        } else {
            box.textContent = 'Gagal mengunci (' + res.status + '): ' + (data.message || JSON.stringify(data));
        }
    });

    document.getElementById('btn-reset-adaptive').addEventListener('click', async function () {
        const out = document.getElementById('audit-output');
        out.textContent = 'Mereset bobot adaptif...';
        const res = await fetch('{{ route("pilot-eval.reset-adaptive") }}', {
            method: 'POST',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
        });
        const data = await res.json();
        out.textContent = 'Reset selesai (' + res.status + '):\n' + JSON.stringify(data, null, 2);
    });

    document.getElementById('btn-refresh-state').addEventListener('click', async function () {
        const out = document.getElementById('audit-output');
        out.textContent = 'Memuat state fasilitator...';
        const res = await fetch('{{ route("pilot-eval.facilitator-state") }}', {
            headers: { 'Accept': 'application/json' },
        });
        const data = await res.json();
        out.textContent = JSON.stringify(data, null, 2);
    });
})();
</script>
@endif
</div>
</body>
</html>
