<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$sampleSiswa = $pdo->query("SELECT nisn, nama_siswa, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id LIMIT 4")->fetchAll();
$sampleGuru  = $pdo->query("SELECT nip, nama_guru, jabatan FROM guru LIMIT 2")->fetchAll();

$pageTitle = 'Terminal Scan QR Code';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-gradient-to-r from-[#2563EB] to-cyan-600 rounded-2xl p-6 text-white shadow-xl flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="flex items-center gap-4">
            <div class="w-14 h-14 rounded-2xl bg-white/15 flex items-center justify-center border border-white/25">
                <i class="fa-solid fa-qrcode text-3xl text-amber-300"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold">Terminal Scan QR Code</h1>
                <p class="text-xs text-blue-100 mt-1">Arahkan Kartu Pelajar / Kartu Guru ke kamera webcam atau scan menggunakan barcode/QR scanner.</p>
            </div>
        </div>
        <div class="live-clock font-mono text-2xl font-extrabold bg-white/10 px-4 py-2 rounded-2xl"><?= date('H.i.s') ?></div>
    </section>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Kiri: Kamera QR Scanner -->
        <div class="lg:col-span-6 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-extrabold text-slate-800">Kamera Pemindai QR</h2>
                <button type="button" onclick="startQrCamera()" id="btnStartCam"
                    class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                    <i class="fa-solid fa-camera mr-1.5"></i>Aktifkan Kamera
                </button>
            </div>

            <div id="qrReader" class="w-full rounded-2xl overflow-hidden bg-slate-900 min-h-[260px] flex items-center justify-center text-slate-400 text-xs">
                Klik "Aktifkan Kamera" untuk memindai QR Code dari kartu identitas.
            </div>

            <form id="manualQrForm" class="flex gap-2 pt-2 border-t border-slate-100">
                <input type="text" id="manualQrInput" placeholder="Atau ketik kode QR (misal: SISWA:0081234501)..."
                    class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700">Proses</button>
            </form>
        </div>

        <!-- Kanan: Hasil Scan & Simulasi -->
        <div class="lg:col-span-6 space-y-6">
            <div id="qrResultBox" class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 min-h-[200px] flex flex-col items-center justify-center text-center">
                <i class="fa-solid fa-qrcode text-4xl text-slate-300 mb-3"></i>
                <p class="text-sm font-bold text-slate-600">Menunggu Pemindaian QR Code...</p>
                <p class="text-xs text-slate-400 mt-1">Status presensi &amp; pengiriman WA otomatis muncul di sini.</p>
            </div>

            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-400">Simulasi Scan QR Cepat</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ($sampleSiswa as $s): ?>
                        <button type="button" onclick="processQrCode('SISWA:<?= e($s['nisn']) ?>')"
                            class="text-left p-2.5 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/40 text-xs">
                            <div class="font-bold text-slate-700 truncate"><?= e($s['nama_siswa']) ?></div>
                            <div class="text-[11px] font-mono text-slate-400">SISWA:<?= e($s['nisn']) ?></div>
                        </button>
                    <?php endforeach; ?>
                    <?php foreach ($sampleGuru as $g): ?>
                        <button type="button" onclick="processQrCode('GURU:<?= e($g['nip']) ?>')"
                            class="text-left p-2.5 rounded-xl border border-indigo-200 bg-indigo-50/30 hover:border-indigo-400 text-xs">
                            <div class="font-bold text-indigo-800 truncate"><?= e($g['nama_guru']) ?></div>
                            <div class="text-[11px] font-mono text-indigo-500">GURU:<?= e($g['nip']) ?></div>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<script>
let html5Qr = null;
let lastScanCode = '';
let lastScanTime = 0;

function startQrCamera() {
    if (typeof Html5Qrcode === 'undefined') {
        return showToast('Library QR Camera gagal dimuat. Gunakan input manual.', 'error');
    }
    const readerEl = document.getElementById('qrReader');
    readerEl.innerHTML = '';
    html5Qr = new Html5Qrcode('qrReader');
    html5Qr.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 230, height: 230 } },
        (decodedText) => {
            const now = Date.now();
            if (decodedText === lastScanCode && now - lastScanTime < 4000) return;
            lastScanCode = decodedText;
            lastScanTime = now;
            processQrCode(decodedText);
        },
        () => {}
    ).catch(err => {
        readerEl.innerHTML = `<div class="p-6 text-center text-rose-300">Kamera tidak tersedia atau izin ditolak (${escapeHtml(err)}). Gunakan input manual di bawah.</div>`;
    });
}

document.getElementById('manualQrForm').addEventListener('submit', e => {
    e.preventDefault();
    const val = document.getElementById('manualQrInput').value.trim();
    if (!val) return;
    document.getElementById('manualQrInput').value = '';
    processQrCode(val);
});

async function processQrCode(code) {
    const box = document.getElementById('qrResultBox');
    box.innerHTML = `<div class="text-blue-600 font-bold text-sm"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memvalidasi QR...</div>`;

    const res = await fetch('api/scan_qr.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ qr_code: code })
    });
    const data = await res.json();

    const fotoHtml = data.foto
        ? `<img src="${escapeHtml(data.foto)}" alt="${escapeHtml(data.nama || '')}" class="w-16 h-16 rounded-2xl object-cover border-2 border-slate-200 shadow-sm shrink-0">`
        : (data.nama ? `<div class="w-16 h-16 rounded-2xl bg-blue-100 text-blue-700 flex items-center justify-center font-extrabold text-lg shrink-0">${escapeHtml(data.initials || 'U')}</div>` : '');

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

