<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$isRegister = isset($_GET['register']) && $_GET['register'] == '1';
$regTipe    = ($_GET['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
$regId      = (int)($_GET['id'] ?? 0);
$regPerson  = null;

if ($isRegister && $regId > 0) {
    if ($regTipe === 'guru') {
        $st = $pdo->prepare("SELECT id, nip AS kode, nama_guru AS nama, jabatan AS sub FROM guru WHERE id=? LIMIT 1");
    } else {
        $st = $pdo->prepare("SELECT s.id, s.nisn AS kode, s.nama_siswa AS nama, k.nama_kelas AS sub FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.id=? LIMIT 1");
    }
    $st->execute([$regId]);
    $regPerson = $st->fetch();
}

$bioSiswa = $pdo->query("SELECT s.id, s.nama_siswa, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.is_active=1 AND s.status_biometrik=1 ORDER BY s.nama_siswa")->fetchAll();
$bioGuru  = $pdo->query("SELECT id, nama_guru, jabatan FROM guru WHERE is_active=1 AND status_biometrik=1 ORDER BY nama_guru")->fetchAll();

$pageTitle = $isRegister ? 'Registrasi Biometrik Wajah AI' : 'Terminal Scan Wajah AI';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-5">
    <!-- Banner Header -->
    <section class="bg-gradient-to-r from-indigo-600 via-[#2563EB] to-sky-600 rounded-2xl p-5 text-white shadow-xl flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center border border-white/25 shrink-0">
                <i class="fa-solid fa-face-smile text-2xl text-amber-300"></i>
            </div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl sm:text-2xl font-extrabold">
                        <?= $isRegister ? 'Registrasi Biometrik Wajah AI' : 'Terminal Face Recognition AI Real-Time' ?>
                    </h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-400/20 text-emerald-100 border border-emerald-300/40">
                        WebGL Neural Engine 128-D
                    </span>
                </div>
                <p class="text-xs text-blue-100 mt-1">
                    <?php if ($isRegister && $regPerson): ?>
                        Mendaftarkan biometrik AI untuk: <strong><?= e($regPerson['nama']) ?></strong> (<?= e($regPerson['kode']) ?> &bull; <?= e($regPerson['sub']) ?>)
                    <?php else: ?>
                        Deteksi &amp; pencocokan wajah otomatis berkecepatan tinggi dengan WebGL GPU Acceleration.
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <?php if ($isRegister): ?>
                <a href="<?= $regTipe === 'guru' ? 'guru.php' : 'siswa.php' ?>" class="px-4 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-xs font-bold transition">
                    <i class="fa-solid fa-arrow-left mr-1"></i>Kembali
                </a>
            <?php endif; ?>
            <div id="aiStatusPill" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-400/20 border border-amber-300/40 text-xs font-bold text-amber-100">
                <span id="aiStatusSpinner" class="w-3.5 h-3.5 rounded-full border-2 border-amber-200 border-t-transparent animate-spin"></span>
                <span id="aiStatusText">Menyiapkan AI (paralel)...</span>
            </div>
            <div class="live-clock font-mono text-xl font-extrabold bg-white/10 px-4 py-2 rounded-xl"><?= date('H.i.s') ?></div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Kiri: Area Kamera Diperlebar (8-9 kolom) -->
        <div class="lg:col-span-8 xl:col-span-9 bg-white rounded-3xl card-shadow p-4 sm:p-5 border border-slate-100 space-y-4">
            <!-- Toolbar Kamera -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-extrabold text-slate-800 mr-1">Kamera Biometrik HD</h2>
                    <span id="fpsBadge" class="hidden px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-mono font-extrabold">
                        0 ms
                    </span>
                    <span id="dbCountBadge" class="px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-bold">
                        <?= count($bioSiswa) + count($bioGuru) ?> wajah terdaftar
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select id="cameraSelect" onchange="switchCamera(this.value)" class="hidden px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 max-w-[180px]"></select>

                    <?php if (!$isRegister): ?>
                        <button type="button" id="btnToggleAutoScan" onclick="toggleAutoScan()"
                            class="px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 text-xs font-extrabold transition inline-flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse" id="autoScanDot"></span>
                            <span id="autoScanLabel">Auto-Scan: ON</span>
                        </button>
                    <?php endif; ?>

                    <button type="button" onclick="toggleMirror()" title="Balik Tampilan Cermin"
                        class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                        <i class="fa-solid fa-left-right mr-1"></i>Mirror
                    </button>

                    <button type="button" onclick="startFaceCam()"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition">
                        <i class="fa-solid fa-video mr-1.5"></i>Restart Kamera
                    </button>
                </div>
            </div>

            <!-- Viewport Kamera Widescreen Diperlebar -->
            <div class="relative rounded-2xl overflow-hidden bg-slate-950 w-full h-[380px] sm:h-[490px] xl:h-[580px] flex items-center justify-center shadow-inner border border-slate-800">
                <video id="faceVideo" autoplay muted playsinline class="w-full h-full object-cover scale-x-[-1] transition-transform duration-200"></video>
                <canvas id="aiOverlayCanvas" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>

                <!-- Panduan Bingkai Wajah saat belum ada deteksi -->
                <div id="faceGuideFrame" class="absolute inset-0 pointer-events-none flex items-center justify-center">
                    <div class="w-56 h-72 sm:w-64 sm:h-80 rounded-[46%] border-2 border-dashed border-sky-300/60 shadow-[0_0_40px_rgba(56,189,248,0.12)] flex items-end justify-center pb-3">
                        <span class="px-3 py-1 rounded-full bg-slate-900/70 text-[11px] font-bold text-sky-200 backdrop-blur-sm">
                            Posisikan wajah menghadap kamera
                        </span>
                    </div>
                </div>

                <!-- Banner Status Live Deteksi AI di Kiri Atas Kamera -->
                <div id="liveDetectBadge" class="absolute top-3 left-3 px-3.5 py-1.5 rounded-xl bg-slate-900/75 backdrop-blur-md border border-white/15 text-xs font-bold text-slate-200 flex items-center gap-2">
                    <span id="liveDetectDot" class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                    <span id="liveDetectText">Menyalakan kamera...</span>
                </div>

                <!-- Placeholder jika kamera belum diizinkan -->
                <div id="camPlaceholder" class="absolute inset-0 bg-slate-900/90 flex flex-col items-center justify-center text-center px-6 space-y-3">
                    <div class="w-16 h-16 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 flex items-center justify-center text-indigo-300">
                        <i class="fa-solid fa-camera text-2xl"></i>
                    </div>
                    <p class="text-sm font-bold text-white">Mengaktifkan Kamera Biometrik...</p>
                    <p class="text-xs text-slate-400 max-w-sm">Izinkan akses kamera pada browser. Model AI dimuat di latar belakang agar kamera langsung siap tanpa menunggu lama.</p>
                    <button type="button" onclick="startFaceCam()" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-lg">
                        <i class="fa-solid fa-video mr-1.5"></i>Aktifkan Kamera Manual
                    </button>
                </div>
            </div>
            <canvas id="faceCanvas" width="64" height="64" class="hidden"></canvas>

            <!-- Tombol Aksi Bawah Kamera -->
            <div class="flex flex-wrap items-center gap-3">
                <?php if ($isRegister && $regPerson): ?>
                    <button type="button" id="btnRegisterFace" onclick="captureAndRegister()"
                        class="flex-1 py-3.5 px-5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-sm shadow-lg shadow-emerald-600/20 transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-wand-magic-sparkles"></i>
                        <span id="btnRegText">Rekam 3 Sampel AI &amp; Simpan Biometrik Wajah</span>
                    </button>
                <?php else: ?>
                    <button type="button" id="btnRecognizeFace" onclick="captureAndRecognize()"
                        class="flex-1 py-3.5 px-5 rounded-2xl bg-[#2563EB] hover:bg-blue-700 text-white font-extrabold text-sm shadow-lg shadow-blue-600/20 transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-bolt"></i>
                        <span>Pindai &amp; Verifikasi Wajah Sekarang</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kanan: Status Hasil Presensi & Simulasi (3-4 kolom) -->
        <div class="lg:col-span-4 xl:col-span-3 space-y-5">
            <div id="faceResultBox" class="bg-white rounded-3xl card-shadow p-5 border border-slate-100 min-h-[240px] flex flex-col items-center justify-center text-center">
                <div class="w-16 h-16 rounded-2xl bg-blue-50 text-blue-500 flex items-center justify-center mb-3">
                    <i class="fa-solid fa-user-check text-3xl"></i>
                </div>
                <p class="text-sm font-extrabold text-slate-700"><?= $isRegister ? 'Siap Merekam Wajah AI' : 'Siap Memindai Wajah' ?></p>
                <p class="text-xs text-slate-400 mt-1 leading-relaxed">
                    <?= $isRegister
                        ? 'Pastikan pencahayaan cukup lalu klik tombol rekam untuk menyimpan embedding AI 128-dimensi.'
                        : 'Saat Auto-Scan ON, cukup hadapkan wajah ke kamera maka presensi tercatat otomatis dalam < 1 detik.' ?>
                </p>
            </div>

            <!-- Panel Info Teknologi AI -->
            <div class="bg-slate-900 text-white rounded-2xl p-4 space-y-2.5 shadow-lg">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-sky-300">Mesin Pengenalan AI</span>
                    <span id="engineBackendTag" class="px-2 py-0.5 rounded-md bg-white/10 text-[10px] font-mono font-bold text-emerald-300">Init...</span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-[11px]">
                    <div class="p-2.5 rounded-xl bg-white/5 border border-white/10">
                        <div class="text-slate-400">Detector</div>
                        <div class="font-bold text-white mt-0.5">TinyFaceNet</div>
                    </div>
                    <div class="p-2.5 rounded-xl bg-white/5 border border-white/10">
                        <div class="text-slate-400">Embedding</div>
                        <div class="font-bold text-white mt-0.5">128-D Deep Vector</div>
                    </div>
                </div>
            </div>

            <?php if (!$isRegister): ?>
                <div class="bg-white rounded-2xl card-shadow p-5 border border-slate-100 space-y-3">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Simulasi Cepat (Tanpa Kamera)</h3>
                    <div class="space-y-2 max-h-64 overflow-y-auto custom-scrollbar pr-1">
                        <?php foreach ($bioSiswa as $bs): ?>
                            <button type="button" onclick="simulateFace('siswa', <?= (int)$bs['id'] ?>)"
                                class="w-full text-left px-3 py-2 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/40 text-xs flex items-center justify-between gap-2">
                                <span class="truncate"><strong class="text-slate-700"><?= e($bs['nama_siswa']) ?></strong> <span class="text-slate-400">(<?= e($bs['nama_kelas']) ?>)</span></span>
                                <span class="text-blue-600 font-bold shrink-0">Tap</span>
                            </button>
                        <?php endforeach; ?>
                        <?php foreach ($bioGuru as $bg): ?>
                            <button type="button" onclick="simulateFace('guru', <?= (int)$bg['id'] ?>)"
                                class="w-full text-left px-3 py-2 rounded-xl border border-indigo-200 bg-indigo-50/30 hover:border-indigo-400 text-xs flex items-center justify-between gap-2">
                                <span class="truncate"><strong class="text-indigo-800"><?= e($bg['nama_guru']) ?></strong> <span class="text-indigo-400">(<?= e($bg['jabatan']) ?>)</span></span>
                                <span class="text-indigo-600 font-bold shrink-0">Tap</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
const IS_REGISTER = <?= $isRegister ? 'true' : 'false' ?>;
const videoEl = document.getElementById('faceVideo');
const overlayCanvas = document.getElementById('aiOverlayCanvas');
const fallbackCanvas = document.getElementById('faceCanvas');

let currentStream = null;
let streamReady = false;
let isMirrored = true;
let aiReady = false;
let aiFallbackOnly = false;
let autoScanEnabled = !IS_REGISTER;
let detectionRunning = false;
let isSubmitting = false;

let knownProfiles = []; // { tipe, id, label, nama, sub_info, descriptor: Float32Array }
let faceMatcher = null;
let streakLabel = '';
let streakCount = 0;
const cooldownMap = new Map(); // key -> timestamp ms

function setAiStatus(text, state = 'loading') {
    const pill = document.getElementById('aiStatusPill');
    const txt  = document.getElementById('aiStatusText');
    const spin = document.getElementById('aiStatusSpinner');
    txt.textContent = text;
    if (state === 'ready') {
        spin.classList.add('hidden');
        pill.className = 'inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-emerald-400/20 border border-emerald-300/50 text-xs font-bold text-emerald-50';
    } else if (state === 'fallback') {
        spin.classList.add('hidden');
        pill.className = 'inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-sky-400/20 border border-sky-300/50 text-xs font-bold text-sky-50';
    } else {
        spin.classList.remove('hidden');
        pill.className = 'inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-amber-400/20 border border-amber-300/40 text-xs font-bold text-amber-100';
    }
}

function setLiveDetect(text, dotColor = 'bg-amber-400') {
    document.getElementById('liveDetectText').textContent = text;
    document.getElementById('liveDetectDot').className = `w-2.5 h-2.5 rounded-full ${dotColor}`;
}

function toggleMirror() {
    isMirrored = !isMirrored;
    videoEl.classList.toggle('scale-x-[-1]', isMirrored);
}

function toggleAutoScan() {
    autoScanEnabled = !autoScanEnabled;
    const btn = document.getElementById('btnToggleAutoScan');
    const dot = document.getElementById('autoScanDot');
    const lbl = document.getElementById('autoScanLabel');
    if (autoScanEnabled) {
        lbl.textContent = 'Auto-Scan: ON';
        dot.className = 'w-2 h-2 rounded-full bg-emerald-500 animate-pulse';
        btn.className = 'px-3.5 py-2 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 text-xs font-extrabold transition inline-flex items-center gap-1.5';
    } else {
        lbl.textContent = 'Auto-Scan: OFF';
        dot.className = 'w-2 h-2 rounded-full bg-slate-400';
        btn.className = 'px-3.5 py-2 rounded-xl bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200 text-xs font-extrabold transition inline-flex items-center gap-1.5';
    }
}

async function startFaceCam(deviceId = '') {
    try {
        if (currentStream) {
            currentStream.getTracks().forEach(t => t.stop());
        }
        const videoConstraint = deviceId
            ? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
            : { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } };

        currentStream = await navigator.mediaDevices.getUserMedia({ video: videoConstraint, audio: false });
        videoEl.srcObject = currentStream;
        await videoEl.play();
        streamReady = true;
        document.getElementById('camPlaceholder').classList.add('hidden');
        setLiveDetect(aiReady ? 'Kamera aktif • AI memindai...' : 'Kamera aktif • Menunggu AI siap...', 'bg-sky-400');
        populateCameraList();
        if (aiReady && !detectionRunning) {
            startDetectionLoop();
        }
    } catch (err) {
        streamReady = false;
        setLiveDetect('Kamera tidak tersedia / belum diizinkan', 'bg-rose-500');
        showToast('Akses webcam gagal: ' + err.message, 'error');
    }
}

async function populateCameraList() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
    try {
        const devices = await navigator.mediaDevices.enumerateDevices();
        const cams = devices.filter(d => d.kind === 'videoinput');
        const sel = document.getElementById('cameraSelect');
        if (cams.length > 1) {
            sel.innerHTML = cams.map((c, idx) => `<option value="${escapeHtml(c.deviceId)}">${escapeHtml(c.label || 'Kamera ' + (idx + 1))}</option>`).join('');
            sel.classList.remove('hidden');
        }
    } catch (_) {}
}

function switchCamera(deviceId) {
    if (deviceId) startFaceCam(deviceId);
}

function loadScriptWithTimeout(src, timeoutMs = 10000) {
    return new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.async = true;
        const timer = setTimeout(() => {
            s.remove();
            reject(new Error('Timeout memuat ' + src));
        }, timeoutMs);
        s.onload = () => { clearTimeout(timer); resolve(); };
        s.onerror = () => { clearTimeout(timer); s.remove(); reject(new Error('Gagal memuat ' + src)); };
        document.head.appendChild(s);
    });
}

async function preloadKnownDescriptors() {
    try {
        const res = await fetch('api/scan_face.php?action=descriptors');
        const data = await res.json();
        if (!data.success || !Array.isArray(data.items)) return;

        knownProfiles = data.items;
        const ai128 = data.items.filter(x => x.dim === 128 && Array.isArray(x.descriptor));
        document.getElementById('dbCountBadge').textContent = `${data.items.length} wajah (${ai128.length} AI 128-D)`;

        if (window.faceapi && ai128.length > 0) {
            const labeled = ai128.map(item => new faceapi.LabeledFaceDescriptors(
                item.label,
                [new Float32Array(item.descriptor)]
            ));
            faceMatcher = new faceapi.FaceMatcher(labeled, 0.48);
        }
    } catch (e) {
        console.warn('Gagal preload descriptor:', e);
    }
}

async function initFaceAI() {
    setAiStatus('Memuat library AI WebGL...', 'loading');
    const scriptCdns = [
        'https://cdn.jsdelivr.net/npm/@vladmandic/face-api/dist/face-api.js',
        'https://unpkg.com/@vladmandic/face-api/dist/face-api.js'
    ];
    let loadedLib = false;
    for (const url of scriptCdns) {
        try {
            await loadScriptWithTimeout(url, 12000);
            if (window.faceapi) { loadedLib = true; break; }
        } catch (_) {}
    }

    if (!loadedLib) {
        aiFallbackOnly = true;
        document.getElementById('engineBackendTag').textContent = 'Visual Fallback';
        setAiStatus('Mode Cepat Standar (CDN AI offline)', 'fallback');
        return;
    }

    // Aktifkan akselerasi WebGL GPU bila tersedia
    try {
        if (faceapi.tf && faceapi.tf.setBackend) {
            await faceapi.tf.setBackend('webgl').catch(() => faceapi.tf.setBackend('cpu'));
            await faceapi.tf.ready();
        }
        const backend = faceapi.tf && faceapi.tf.getBackend ? faceapi.tf.getBackend() : 'webgl';
        document.getElementById('engineBackendTag').textContent = String(backend).toUpperCase() + ' GPU';
    } catch (_) {
        document.getElementById('engineBackendTag').textContent = 'CPU/WASM';
    }

    const modelCdns = [
        'https://cdn.jsdelivr.net/npm/@vladmandic/face-api/model',
        'https://unpkg.com/@vladmandic/face-api/model'
    ];
    let loadedModels = false;
    setAiStatus('Memuat model AI (TinyFace + 128-D)...', 'loading');

    for (const base of modelCdns) {
        try {
            await Promise.race([
                Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri(base),
                    faceapi.nets.faceLandmark68TinyNet.loadFromUri(base),
                    faceapi.nets.faceRecognitionNet.loadFromUri(base),
                ]),
                new Promise((_, rej) => setTimeout(() => rej(new Error('Model load timeout')), 15000))
            ]);
            loadedModels = true;
            break;
        } catch (err) {
            console.warn('Model CDN gagal:', base, err);
        }
    }

    if (!loadedModels) {
        aiFallbackOnly = true;
        document.getElementById('engineBackendTag').textContent = 'Visual Fallback';
        setAiStatus('Mode Cepat Standar (Model Timeout)', 'fallback');
        return;
    }

    aiReady = true;
    await preloadKnownDescriptors();
    setAiStatus('AI Siap • WebGL Real-Time', 'ready');
    if (streamReady) {
        setLiveDetect('AI aktif memindai wajah...', 'bg-emerald-400');
        startDetectionLoop();
    }
}

// Hitung transformasi koordinat object-cover video -> overlayCanvas agar kotak pas meski video lebar di-crop
function getVideoCoverMetrics() {
    const cw = overlayCanvas.clientWidth;
    const ch = overlayCanvas.clientHeight;
    const vw = videoEl.videoWidth || 1280;
    const vh = videoEl.videoHeight || 720;
    const scale = Math.max(cw / vw, ch / vh);
    const drawW = vw * scale;
    const drawH = vh * scale;
    const offsetX = (cw - drawW) / 2;
    const offsetY = (ch - drawH) / 2;
    return { cw, ch, vw, vh, scale, offsetX, offsetY };
}

function drawCornerBox(ctx, x, y, w, h, color, labelText = '') {
    const len = Math.min(26, w * 0.22, h * 0.22);
    ctx.strokeStyle = color;
    ctx.lineWidth = 3.5;
    ctx.lineCap = 'round';
    ctx.beginPath();
    // Top-Left
    ctx.moveTo(x, y + len); ctx.lineTo(x, y); ctx.lineTo(x + len, y);
    // Top-Right
    ctx.moveTo(x + w - len, y); ctx.lineTo(x + w, y); ctx.lineTo(x + w, y + len);
    // Bottom-Right
    ctx.moveTo(x + w, y + h - len); ctx.lineTo(x + w, y + h); ctx.lineTo(x + w - len, y + h);
    // Bottom-Left
    ctx.moveTo(x + len, y + h); ctx.lineTo(x, y + h); ctx.lineTo(x, y + h - len);
    ctx.stroke();

    ctx.fillStyle = color === '#10B981' ? 'rgba(16,185,129,0.08)' : 'rgba(56,189,248,0.06)';
    ctx.fillRect(x, y, w, h);

    if (labelText) {
        ctx.font = 'bold 13px "Plus Jakarta Sans", sans-serif';
        const padX = 10;
        const tw = ctx.measureText(labelText).width;
        const boxW = tw + padX * 2;
        const boxH = 26;
        const bx = Math.max(4, x);
        const by = Math.max(4, y - boxH - 6);
        ctx.fillStyle = color === '#10B981' ? 'rgba(5,150,105,0.92)' : 'rgba(15,23,42,0.85)';
        if (typeof ctx.roundRect === 'function') {
            ctx.beginPath();
            ctx.roundRect(bx, by, boxW, boxH, 8);
            ctx.fill();
        } else {
            ctx.fillRect(bx, by, boxW, boxH);
        }
        ctx.fillStyle = '#ffffff';
        ctx.fillText(labelText, bx + padX, by + 17);
    }
}

async function startDetectionLoop() {
    if (detectionRunning) return;
    detectionRunning = true;
    const opts = new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.45 });

    const step = async () => {
        if (!streamReady || !aiReady || videoEl.paused || videoEl.ended || videoEl.videoWidth === 0) {
            detectionRunning = false;
            return;
        }

        const t0 = performance.now();
        try {
            const det = await faceapi
                .detectSingleFace(videoEl, opts)
                .withFaceLandmarks(true)
                .withFaceDescriptor();

            const dt = Math.round(performance.now() - t0);
            const fpsBadge = document.getElementById('fpsBadge');
            fpsBadge.classList.remove('hidden');
            fpsBadge.textContent = `${dt} ms/frame`;

            const m = getVideoCoverMetrics();
            if (overlayCanvas.width !== m.cw || overlayCanvas.height !== m.ch) {
                overlayCanvas.width = m.cw;
                overlayCanvas.height = m.ch;
            }
            const ctx = overlayCanvas.getContext('2d');
            ctx.clearRect(0, 0, m.cw, m.ch);

            if (det) {
                document.getElementById('faceGuideFrame').classList.add('opacity-20');
                const b = det.detection.box;
                let rx = b.x * m.scale + m.offsetX;
                const ry = b.y * m.scale + m.offsetY;
                const rw = b.width * m.scale;
                const rh = b.height * m.scale;
                if (isMirrored) {
                    rx = m.cw - (rx + rw);
                }

                // Gambar titik landmark wajah ringan
                ctx.fillStyle = 'rgba(56, 189, 248, 0.75)';
                const pts = det.landmarks.positions;
                for (let i = 0; i < pts.length; i += 2) {
                    let px = pts[i].x * m.scale + m.offsetX;
                    const py = pts[i].y * m.scale + m.offsetY;
                    if (isMirrored) px = m.cw - px;
                    ctx.beginPath();
                    ctx.arc(px, py, 1.8, 0, Math.PI * 2);
                    ctx.fill();
                }

                let labelText = IS_REGISTER ? 'Wajah Terdeteksi (Siap Rekam)' : 'Menganalisis wajah...';
                let boxColor = '#38BDF8';

                if (!IS_REGISTER && faceMatcher && det.descriptor) {
                    const match = faceMatcher.findBestMatch(det.descriptor);
                    if (match && match.label !== 'unknown') {
                        const profile = knownProfiles.find(p => p.label === match.label);
                        const pct = Math.max(0, Math.min(99.9, (1 - match.distance / 1.1) * 100)).toFixed(0);
                        labelText = profile ? `${profile.nama} (${pct}%)` : `${match.label} (${pct}%)`;
                        boxColor = '#10B981';
                        setLiveDetect(`Terdeteksi: ${labelText}`, 'bg-emerald-400');

                        if (autoScanEnabled && !isSubmitting && match.distance <= 0.46) {
                            if (streakLabel === match.label) {
                                streakCount++;
                            } else {
                                streakLabel = match.label;
                                streakCount = 1;
                            }
                            if (streakCount >= 2) {
                                const now = Date.now();
                                const lastTap = cooldownMap.get(match.label) || 0;
                                if (now - lastTap > 5500) {
                                    cooldownMap.set(match.label, now);
                                    streakCount = 0;
                                    submitAiMatch(profile, Array.from(det.descriptor));
                                }
                            }
                        }
                    } else {
                        streakLabel = '';
                        streakCount = 0;
                        labelText = 'Wajah Belum Terdaftar';
                        boxColor = '#F59E0B';
                        setLiveDetect('Wajah tidak dikenal di database AI', 'bg-amber-400');
                    }
                } else {
                    setLiveDetect(IS_REGISTER ? 'Wajah terkunci • Klik tombol Rekam' : 'Wajah terdeteksi AI', 'bg-sky-400');
                }

                drawCornerBox(ctx, rx, ry, rw, rh, boxColor, labelText);
            } else {
                document.getElementById('faceGuideFrame').classList.remove('opacity-20');
                streakLabel = '';
                streakCount = 0;
                setLiveDetect('Mencari wajah di kamera...', 'bg-sky-400');
            }
        } catch (err) {
            console.warn('Loop AI:', err);
        }

        setTimeout(() => requestAnimationFrame(step), 80);
    };

    requestAnimationFrame(step);
}

// Fallback descriptor 64-D jika perangkat tidak bisa menjalankan model AI CDN
function extractLegacyDescriptor() {
    const ctx = fallbackCanvas.getContext('2d');
    if (streamReady && videoEl.videoWidth > 0) {
        const vw = videoEl.videoWidth;
        const vh = videoEl.videoHeight;
        const size = Math.min(vw, vh) * 0.6;
        ctx.drawImage(videoEl, (vw - size) / 2, (vh - size) / 2, size, size, 0, 0, 64, 64);
    } else {
        ctx.fillStyle = '#3b82f6';
        ctx.fillRect(0, 0, 64, 64);
    }
    const imgData = ctx.getImageData(0, 0, 64, 64).data;
    const vector = [];
    for (let by = 0; by < 8; by++) {
        for (let bx = 0; bx < 8; bx++) {
            let sum = 0;
            for (let y = 0; y < 8; y++) {
                for (let x = 0; x < 8; x++) {
                    const px = ((by * 8 + y) * 64 + (bx * 8 + x)) * 4;
                    sum += (0.299 * imgData[px] + 0.587 * imgData[px + 1] + 0.114 * imgData[px + 2]) / 255;
                }
            }
            vector.push(Number((sum / 64).toFixed(4)));
        }
    }
    return vector;
}

function captureSnapshotDataUrl() {
    if (!streamReady || videoEl.videoWidth === 0) return null;
    const snap = document.createElement('canvas');
    snap.width = 320;
    snap.height = 320;
    const vw = videoEl.videoWidth;
    const vh = videoEl.videoHeight;
    const side = Math.min(vw, vh);
    const sx = (vw - side) / 2;
    const sy = (vh - side) / 2;
    const sctx = snap.getContext('2d');
    if (isMirrored) {
        sctx.translate(320, 0);
        sctx.scale(-1, 1);
    }
    sctx.drawImage(videoEl, sx, sy, side, side, 0, 0, 320, 320);
    return snap.toDataURL('image/jpeg', 0.85);
}

async function captureAndRegister() {
    const btn = document.getElementById('btnRegisterFace');
    const lbl = document.getElementById('btnRegText');
    btn.disabled = true;

    let finalVector = null;
    const photoData = captureSnapshotDataUrl();

    if (aiReady && streamReady && videoEl.videoWidth > 0) {
        lbl.textContent = 'Mengambil 3 sampel AI 128-D...';
        const opts = new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.45 });
        const samples = [];
        for (let i = 0; i < 5 && samples.length < 3; i++) {
            const det = await faceapi.detectSingleFace(videoEl, opts).withFaceLandmarks(true).withFaceDescriptor();
            if (det && det.descriptor) {
                samples.push(det.descriptor);
            }
            await new Promise(r => setTimeout(r, 120));
        }
        if (samples.length === 0) {
            btn.disabled = false;
            lbl.textContent = 'Rekam 3 Sampel AI & Simpan Biometrik Wajah';
            return showToast('Wajah tidak terdeteksi AI. Dekatkan wajah ke kamera dengan cahaya cukup.', 'error');
        }
        const avg = new Array(128).fill(0);
        for (const s of samples) {
            for (let k = 0; k < 128; k++) avg[k] += s[k];
        }
        for (let k = 0; k < 128; k++) avg[k] = Number((avg[k] / samples.length).toFixed(6));
        finalVector = avg;
    } else {
        finalVector = extractLegacyDescriptor();
    }

    lbl.textContent = 'Menyimpan ke database...';
    try {
        const res = await fetch('api/scan_face.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'register',
                tipe: <?= json_encode($regTipe) ?>,
                id: <?= (int)$regId ?>,
                descriptor: finalVector,
                photo_data: photoData
            })
        });
        const data = await res.json();
        if (data.success) {
            document.getElementById('faceResultBox').innerHTML = `
                <div class="text-emerald-600 space-y-2.5">
                    <i class="fa-solid fa-circle-check text-5xl"></i>
                    <div class="font-extrabold text-base">${escapeHtml(data.message)}</div>
                    <a href="<?= $regTipe === 'guru' ? 'guru.php' : 'siswa.php' ?>" class="inline-block mt-2 px-5 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold shadow">Kembali ke Daftar</a>
                </div>
            `;
            showToast(data.message, 'success');
        } else {
            showToast(data.message, 'error');
        }
    } finally {
        btn.disabled = false;
        lbl.textContent = 'Rekam 3 Sampel AI & Simpan Biometrik Wajah';
    }
}

async function submitAiMatch(profile, descriptorArr) {
    if (isSubmitting) return;
    isSubmitting = true;
    try {
        const res = await fetch('api/scan_face.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'recognize',
                matched_tipe: profile ? profile.tipe : '',
                matched_id: profile ? profile.id : 0,
                descriptor: descriptorArr
            })
        });
        renderFaceResult(await res.json());
    } finally {
        isSubmitting = false;
    }
}

async function captureAndRecognize() {
    if (!streamReady) {
        return showToast('Aktifkan webcam terlebih dahulu atau gunakan Simulasi Cepat.', 'warning');
    }

    if (aiReady) {
        const opts = new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.45 });
        const det = await faceapi.detectSingleFace(videoEl, opts).withFaceLandmarks(true).withFaceDescriptor();
        if (!det || !det.descriptor) {
            return showToast('Wajah tidak terdeteksi oleh AI. Pastikan wajah menghadap jelas ke kamera.', 'warning');
        }
        let profile = null;
        if (faceMatcher) {
            const match = faceMatcher.findBestMatch(det.descriptor);
            if (match && match.label !== 'unknown') {
                profile = knownProfiles.find(p => p.label === match.label) || null;
            }
        }
        await submitAiMatch(profile, Array.from(det.descriptor));
        return;
    }

    const vector = extractLegacyDescriptor();
    const res = await fetch('api/scan_face.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'recognize', descriptor: vector })
    });
    renderFaceResult(await res.json());
}

async function simulateFace(tipe, id) {
    const res = await fetch('api/scan_face.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'recognize', tipe: tipe, ref_id: id })
    });
    renderFaceResult(await res.json());
}

function renderFaceResult(data) {
    const box = document.getElementById('faceResultBox');
    const fotoHtml = data.foto
        ? `<img src="${escapeHtml(data.foto)}" alt="${escapeHtml(data.nama || '')}" class="w-16 h-16 rounded-2xl object-cover border-2 border-slate-200 shadow-sm shrink-0">`
        : (data.nama ? `<div class="w-16 h-16 rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center font-extrabold text-lg shrink-0">${escapeHtml(data.initials || 'U')}</div>` : '');

    if (data.success) {
        const c = data.status === 'TELAT' ? 'bg-amber-500' : (data.mode === 'PULANG' ? 'bg-indigo-600' : 'bg-emerald-600');
        const confHtml = data.confidence ? `<span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold">AI ${escapeHtml(String(data.confidence))}%</span>` : '';
        box.innerHTML = `
            <div class="w-full text-left space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold text-white ${c}">${escapeHtml(data.mode)} &bull; ${escapeHtml(data.status)}</span>
                    <span class="font-mono text-xl font-extrabold text-blue-600">${escapeHtml(data.jam)} WIB</span>
                </div>
                <div class="flex items-center gap-3">
                    ${fotoHtml}
                    <div class="min-w-0">
                        <div class="text-lg font-extrabold text-slate-800 truncate">${escapeHtml(data.nama)}</div>
                        <div class="text-xs font-semibold text-slate-500 uppercase truncate">${escapeHtml(data.tipe)} &bull; ${escapeHtml(data.sub_info)}</div>
                        <div class="mt-1">${confHtml}</div>
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-1 text-xs">
                    <span class="text-slate-600">${escapeHtml(data.message)}</span>
                    <span class="text-emerald-600 font-bold"><i class="fa-brands fa-whatsapp mr-1"></i>${escapeHtml(data.wa?.status || 'Queued')}</span>
                </div>
            </div>
        `;
        showToast(data.message, 'success');
        playCustomAttendanceSound(data.sound || null, true);
    } else {
        box.innerHTML = `
            <div class="space-y-2 text-center">
                ${fotoHtml ? `<div class="flex justify-center">${fotoHtml}</div>` : ''}
                <div class="text-rose-600 font-extrabold text-base uppercase">ABSENSI GAGAL</div>
                ${data.nama ? `<div class="text-sm font-bold text-slate-800">${escapeHtml(data.nama)} (${escapeHtml(data.sub_info || '')})</div>` : ''}
                <div class="text-slate-600 font-semibold text-xs">${escapeHtml(data.message)}</div>
            </div>`;
        showToast(data.message, 'error');
        playCustomAttendanceSound(data.sound || null, false);
    }
}

// Jalankan kamera dan pemuatan AI secara paralel agar cepat dan tidak stuck
window.addEventListener('DOMContentLoaded', () => {
    startFaceCam();
    initFaceAI();
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
