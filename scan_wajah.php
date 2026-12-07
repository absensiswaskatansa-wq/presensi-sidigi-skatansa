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

$pageTitle = $isRegister ? 'Registrasi Biometrik Wajah' : 'Terminal Scan Wajah (Face Recognition)';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-gradient-to-r from-indigo-600 to-[#2563EB] rounded-2xl p-6 text-white shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-white/15 flex items-center justify-center border border-white/25">
                <i class="fa-solid fa-face-smile text-3xl text-amber-300"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold">
                    <?= $isRegister ? 'Registrasi Biometrik Wajah' : 'Terminal Face Recognition Real-Time' ?>
                </h1>
                <p class="text-xs text-blue-100 mt-1">
                    <?php if ($isRegister && $regPerson): ?>
                        Mendaftarkan biometrik untuk: <strong><?= e($regPerson['nama']) ?></strong> (<?= e($regPerson['kode']) ?> &bull; <?= e($regPerson['sub']) ?>)
                    <?php else: ?>
                        Pindai wajah melalui kamera untuk presensi masuk/pulang otomatis terintegrasi WhatsApp.
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <?php if ($isRegister): ?>
                <a href="<?= $regTipe === 'guru' ? 'guru.php' : 'siswa.php' ?>" class="px-4 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-xs font-bold">
                    <i class="fa-solid fa-arrow-left mr-1"></i>Kembali
                </a>
            <?php endif; ?>
            <div class="live-clock font-mono text-2xl font-extrabold bg-white/10 px-4 py-2 rounded-2xl"><?= date('H.i.s') ?></div>
        </div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Kiri: Webcam Preview -->
        <div class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-extrabold text-slate-800">Kamera Biometrik</h2>
                <button type="button" onclick="startFaceCam()" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">
                    <i class="fa-solid fa-video mr-1.5"></i>Aktifkan Webcam
                </button>
            </div>

            <div class="relative rounded-2xl overflow-hidden bg-slate-900 aspect-video flex items-center justify-center">
                <video id="faceVideo" autoplay muted playsinline class="w-full h-full object-cover"></video>
                <div class="absolute inset-0 pointer-events-none flex items-center justify-center">
                    <div class="w-52 h-64 rounded-full border-4 border-dashed border-amber-300/70"></div>
                </div>
                <div id="camPlaceholder" class="absolute text-slate-400 text-xs text-center px-6">
                    Klik "Aktifkan Webcam" untuk memulai kamera pemindaian wajah.
                </div>
            </div>
            <canvas id="faceCanvas" width="64" height="64" class="hidden"></canvas>

            <div class="flex flex-wrap gap-3">
                <?php if ($isRegister && $regPerson): ?>
                    <button type="button" onclick="captureAndRegister()"
                        class="flex-1 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-sm shadow-md">
                        <i class="fa-solid fa-camera mr-1.5"></i>Ambil Sampel &amp; Simpan Biometrik Wajah
                    </button>
                <?php else: ?>
                    <button type="button" onclick="captureAndRecognize()"
                        class="flex-1 py-3 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white font-extrabold text-sm shadow-md">
                        <i class="fa-solid fa-expand mr-1.5"></i>Pindai &amp; Verifikasi Wajah Sekarang
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kanan: Status & Simulasi Biometrik -->
        <div class="lg:col-span-5 space-y-6">
            <div id="faceResultBox" class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 min-h-[200px] flex flex-col items-center justify-center text-center">
                <i class="fa-solid fa-user-check text-4xl text-slate-300 mb-3"></i>
                <p class="text-sm font-bold text-slate-600"><?= $isRegister ? 'Siap Merekam Wajah' : 'Menunggu Pemindaian Wajah...' ?></p>
                <p class="text-xs text-slate-400 mt-1">Posisikan wajah di dalam bingkai oval pada kamera.</p>
            </div>

            <?php if (!$isRegister): ?>
                <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-400">Simulasi Verifikasi Wajah (Terdaftar)</h3>
                    <p class="text-[11px] text-slate-400">Gunakan tombol berikut jika perangkat pengujian tidak memiliki webcam.</p>
                    <div class="space-y-2 max-h-60 overflow-y-auto custom-scrollbar">
                        <?php foreach ($bioSiswa as $bs): ?>
                            <button type="button" onclick="simulateFace('siswa', <?= (int)$bs['id'] ?>)"
                                class="w-full text-left px-3.5 py-2.5 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/40 text-xs flex items-center justify-between">
                                <span><strong class="text-slate-700"><?= e($bs['nama_siswa']) ?></strong> <span class="text-slate-400">(<?= e($bs['nama_kelas']) ?>)</span></span>
                                <span class="text-blue-600 font-bold">Verifikasi</span>
                            </button>
                        <?php endforeach; ?>
                        <?php foreach ($bioGuru as $bg): ?>
                            <button type="button" onclick="simulateFace('guru', <?= (int)$bg['id'] ?>)"
                                class="w-full text-left px-3.5 py-2.5 rounded-xl border border-indigo-200 bg-indigo-50/30 hover:border-indigo-400 text-xs flex items-center justify-between">
                                <span><strong class="text-indigo-800"><?= e($bg['nama_guru']) ?></strong> <span class="text-indigo-400">(<?= e($bg['jabatan']) ?>)</span></span>
                                <span class="text-indigo-600 font-bold">Verifikasi</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
const videoEl = document.getElementById('faceVideo');
const canvasEl = document.getElementById('faceCanvas');
let streamReady = false;

async function startFaceCam() {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: 640, height: 480 } });
        videoEl.srcObject = stream;
        streamReady = true;
        document.getElementById('camPlaceholder').classList.add('hidden');
        showToast('Webcam aktif!', 'info');
    } catch (err) {
        showToast('Gagal mengakses webcam: ' + err.message, 'error');
    }
}

// Mengekstrak 64-dimensi descriptor ternormalisasi dari pusat frame video
function extractFaceDescriptor() {
    const ctx = canvasEl.getContext('2d');
    if (streamReady && videoEl.videoWidth > 0) {
        const vw = videoEl.videoWidth;
        const vh = videoEl.videoHeight;
        const size = Math.min(vw, vh) * 0.6;
        const sx = (vw - size) / 2;
        const sy = (vh - size) / 2;
        ctx.drawImage(videoEl, sx, sy, size, size, 0, 0, 64, 64);
    } else {
        // Fallback descriptor sintetis deterministik jika kamera tidak aktif saat registrasi
        ctx.fillStyle = '#3b82f6';
        ctx.fillRect(0, 0, 64, 64);
    }

    const imgData = ctx.getImageData(0, 0, 64, 64).data;
    const vector = [];
    // Bagi 64x64 menjadi grid 8x8 blok (64 nilai rata-rata grayscale ternormalisasi)
    for (let by = 0; by < 8; by++) {
        for (let bx = 0; bx < 8; bx++) {
            let sum = 0;
            for (let y = 0; y < 8; y++) {
                for (let x = 0; x < 8; x++) {
                    const px = ((by * 8 + y) * 64 + (bx * 8 + x)) * 4;
                    const lum = (0.299 * imgData[px] + 0.587 * imgData[px + 1] + 0.114 * imgData[px + 2]) / 255;
                    sum += lum;
                }
            }
            vector.push(Number((sum / 64).toFixed(4)));
        }
    }

    let photoData = null;
    if (streamReady && videoEl.videoWidth > 0) {
        const snap = document.createElement('canvas');
        snap.width = 240;
        snap.height = 240;
        snap.getContext('2d').drawImage(videoEl, 0, 0, 240, 240);
        photoData = snap.toDataURL('image/jpeg', 0.8);
    }
    return { vector, photoData };
}

async function captureAndRegister() {
    const { vector, photoData } = extractFaceDescriptor();
    const res = await fetch('api/scan_face.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'register',
            tipe: <?= json_encode($regTipe) ?>,
            id: <?= (int)$regId ?>,
            descriptor: vector,
            photo_data: photoData
        })
    });
    const data = await res.json();
    if (data.success) {
        document.getElementById('faceResultBox').innerHTML = `
            <div class="text-emerald-600 space-y-2">
                <i class="fa-solid fa-circle-check text-4xl"></i>
                <div class="font-extrabold text-base">${escapeHtml(data.message)}</div>
                <a href="<?= $regTipe === 'guru' ? 'guru.php' : 'siswa.php' ?>" class="inline-block mt-2 px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold">Kembali ke Daftar</a>
            </div>
        `;
        showToast(data.message, 'success');
    } else {
        showToast(data.message, 'error');
    }
}

async function captureAndRecognize() {
    if (!streamReady) {
        return showToast('Aktifkan webcam terlebih dahulu atau gunakan Simulasi Verifikasi.', 'warning');
    }
    const { vector } = extractFaceDescriptor();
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
        box.innerHTML = `
            <div class="w-full text-left space-y-3">
                <div class="flex items-center justify-between">
                    <span class="px-3 py-1 rounded-full text-xs font-extrabold text-white ${c}">${escapeHtml(data.mode)} &bull; ${escapeHtml(data.status)}</span>
                    <span class="font-mono text-2xl font-extrabold text-blue-600">${escapeHtml(data.jam)} WIB</span>
                </div>
                <div class="flex items-center gap-3.5">
                    ${fotoHtml}
                    <div>
                        <div class="text-xl font-extrabold text-slate-800">${escapeHtml(data.nama)}</div>
                        <div class="text-xs font-semibold text-slate-500 uppercase">${escapeHtml(data.tipe)} &bull; ${escapeHtml(data.sub_info)}</div>
                    </div>
                </div>
                <div class="pt-2 border-t border-slate-100 flex justify-between text-xs">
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
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

