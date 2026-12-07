<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$settings = getSettings();

$pageTitle = 'Developer & Dokumentasi API';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-2xl p-6 text-white shadow-xl">
        <div class="flex items-center gap-3">
            <div class="w-12 h-12 rounded-2xl bg-blue-600 flex items-center justify-center"><i class="fa-solid fa-code text-xl"></i></div>
            <div>
                <h1 class="text-xl font-extrabold">Developer &amp; API Endpoint Reference</h1>
                <p class="text-xs text-slate-300">Dokumentasi integrasi hardware RFID Reader, QR Scanner, Face Recognition, dan WhatsApp Gateway.</p>
            </div>
        </div>
    </section>

    <section class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
            <span class="px-2.5 py-1 rounded-lg bg-blue-100 text-blue-700 font-mono text-xs font-extrabold">POST api/scan_rfid.php</span>
            <h3 class="font-bold text-slate-800">Endpoint Scan RFID Hardware / ESP32</h3>
            <p class="text-xs text-slate-500">Menerima payload JSON atau form-data <code>uid_rfid</code>, mendeteksi siswa/guru, mencatat jam masuk/pulang otomatis, dan mengirim WhatsApp.</p>
            <pre class="bg-slate-900 text-emerald-400 p-3 rounded-xl text-xs overflow-x-auto">{"uid_rfid": "1001002001"}</pre>
        </div>

        <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
            <span class="px-2.5 py-1 rounded-lg bg-purple-100 text-purple-700 font-mono text-xs font-extrabold">POST api/scan_qr.php</span>
            <h3 class="font-bold text-slate-800">Endpoint Scan QR Code</h3>
            <p class="text-xs text-slate-500">Menerima kode QR kartu pelajar (<code>SISWA:0081234501</code> / <code>GURU:TB-2026-0001</code>) atau token QR dinamis.</p>
            <pre class="bg-slate-900 text-emerald-400 p-3 rounded-xl text-xs overflow-x-auto">{"qr_code": "SISWA:0081234501"}</pre>
        </div>

        <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
            <span class="px-2.5 py-1 rounded-lg bg-indigo-100 text-indigo-700 font-mono text-xs font-extrabold">POST api/scan_face.php</span>
            <h3 class="font-bold text-slate-800">Endpoint Biometrik Face Recognition</h3>
            <p class="text-xs text-slate-500">Menyimpan vektor biometrik wajah (128-d descriptor / signature) dan mencocokkan jarak Euclidean saat absensi kamera.</p>
            <pre class="bg-slate-900 text-emerald-400 p-3 rounded-xl text-xs overflow-x-auto">{"action": "recognize", "descriptor": [0.12, ...]}</pre>
        </div>

        <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-3">
            <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-700 font-mono text-xs font-extrabold">GET api/wa_status.php</span>
            <h3 class="font-bold text-slate-800">Polling Antrean WhatsApp Real-Time</h3>
            <p class="text-xs text-slate-500">Mengembalikan jumlah antrean <code>PENDING</code> dan 6 log pengiriman terbaru untuk dashboard admin setiap 3 detik.</p>
            <div class="text-xs text-slate-600 pt-1">PHP Version: <strong><?= phpversion() ?></strong> &bull; Timezone: <strong><?= date_default_timezone_get() ?></strong></div>
        </div>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

