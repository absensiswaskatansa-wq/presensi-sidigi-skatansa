<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();
$today = date('Y-m-d');

// Ambil 5 Absen Terakhir Hari Ini
$stmtRecent = $pdo->prepare(
    "SELECT
        p.id,
        p.tipe,
        p.jam_masuk,
        p.jam_pulang,
        p.status,
        CASE WHEN p.tipe = 'siswa' THEN s.nama_siswa ELSE g.nama_guru END AS nama,
        CASE WHEN p.tipe = 'siswa' THEN k.nama_kelas ELSE g.jabatan END AS sub_info,
        CASE WHEN p.tipe = 'siswa' THEN s.foto ELSE g.foto END AS foto
     FROM presensi p
     LEFT JOIN siswa s ON p.tipe = 'siswa' AND s.id = p.ref_id
     LEFT JOIN kelas k ON k.id = s.kelas_id
     LEFT JOIN guru g ON p.tipe = 'guru' AND g.id = p.ref_id
     WHERE p.tanggal = ? AND (p.jam_masuk IS NOT NULL OR p.jam_pulang IS NOT NULL)
     ORDER BY COALESCE(p.jam_pulang, p.jam_masuk) DESC, p.updated_at DESC, p.id DESC
     LIMIT 5"
);
$stmtRecent->execute([$today]);
$recentList = $stmtRecent->fetchAll();

// Sample kartu untuk simulasi cepat di modal
$sampleSiswa = $pdo->query("SELECT uid_rfid, nama_siswa, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE uid_rfid IS NOT NULL LIMIT 4")->fetchAll();
$sampleGuru  = $pdo->query("SELECT uid_rfid, nama_guru, jabatan FROM guru WHERE uid_rfid IS NOT NULL LIMIT 3")->fetchAll();

$pageTitle = 'Scan RFID - ' . $settings['nama_sekolah'];
include __DIR__ . '/includes/header.php';

// Format nama sekolah berspasi seperti desain (S M K   T U N A S   B A N G S A)
$sekolahUpper = mb_strtoupper($settings['nama_sekolah'], 'UTF-8');
$tanggalTanpaNol = hariIndo((int)date('w')) . ', ' . (int)date('j') . ' ' . bulanIndo((int)date('n')) . ' ' . date('Y');
$tanggalTanpaNolUpper = mb_strtoupper($tanggalTanpaNol, 'UTF-8');
?>

<!-- Top Navigation Bar Biru Sesuai Desain Terminal RFID -->
<header class="bg-[#1A65EE] text-white shadow-md sticky top-0 z-40">
    <div class="max-w-full mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
        <!-- Kiri: Logo Bulat + Nama Sekolah -->
        <?php $logoUrl = getSchoolLogoUrl($settings); ?>
        <a href="dashboard_admin.php" class="flex items-center gap-3 group">
            <div class="w-9 h-9 rounded-full bg-white text-[#1A65EE] flex items-center justify-center shadow-sm border-2 border-blue-200/80 shrink-0 overflow-hidden">
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain p-0.5">
                <?php else: ?>
                    <i class="fa-solid fa-graduation-cap text-base"></i>
                <?php endif; ?>
            </div>
            <span class="text-base sm:text-lg font-extrabold tracking-wide uppercase"><?= e($settings['nama_sekolah']) ?></span>
        </a>

        <!-- Kanan: Menu Navigasi + Tombol Speaker Kuning -->
        <div class="flex items-center gap-1 sm:gap-2">
            <nav class="hidden lg:flex items-center gap-1 mr-2 text-[13px] font-semibold">
                <a href="dashboard_admin.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                    <i class="fa-solid fa-gauge-high text-xs"></i>
                    <span>Dashboard</span>
                </a>
                <a href="siswa.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                    <i class="fa-solid fa-users text-xs"></i>
                    <span>Siswa</span>
                </a>
                <a href="guru.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                    <i class="fa-solid fa-user-tie text-xs"></i>
                    <span>Guru</span>
                </a>
                <!-- E-Kantin Dropdown -->
                <div class="relative group">
                    <button type="button" onclick="document.getElementById('rfidEkantinDrop').classList.toggle('hidden')"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                        <i class="fa-solid fa-store text-xs"></i>
                        <span>E-Kantin</span>
                        <i class="fa-solid fa-caret-down text-[10px]"></i>
                    </button>
                    <div id="rfidEkantinDrop" class="hidden group-hover:block absolute right-0 top-full w-48 bg-white text-slate-700 rounded-xl shadow-xl border border-slate-100 py-1.5 z-50 text-xs">
                        <a href="ekantin.php?tab=pos" class="block px-4 py-2 hover:bg-blue-50 font-semibold">POS Kasir Kantin</a>
                        <a href="ekantin.php?tab=topup" class="block px-4 py-2 hover:bg-blue-50 font-semibold">Top-Up Saldo</a>
                        <a href="ekantin.php?tab=riwayat" class="block px-4 py-2 hover:bg-blue-50 font-semibold">Riwayat Transaksi</a>
                    </div>
                </div>
                <a href="laporan.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                    <i class="fa-solid fa-chart-column text-xs"></i>
                    <span>Laporan</span>
                </a>
                <a href="pengaturan.php" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-blue-100 hover:text-white hover:bg-white/10 transition">
                    <i class="fa-solid fa-gear text-xs"></i>
                    <span>Pengaturan</span>
                </a>
                <a href="logout.php" onclick="return confirm('Keluar dari aplikasi?')"
                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-amber-300 hover:text-amber-200 hover:bg-white/10 font-bold transition">
                    <i class="fa-solid fa-right-from-bracket text-xs"></i>
                    <span>Keluar</span>
                </a>
            </nav>

            <!-- Tombol Suara / Speaker Kuning -->
            <button type="button" id="soundToggleBtn" onclick="toggleSound()" title="Suara Notifikasi Aktif/Nonaktif"
                class="w-10 h-10 rounded-xl bg-[#FFC107] hover:bg-amber-400 text-slate-900 flex items-center justify-center shadow-md transition">
                <i id="soundToggleIcon" class="fa-solid fa-volume-high text-sm"></i>
            </button>

            <!-- Mobile Back/Menu -->
            <a href="dashboard_admin.php" class="lg:hidden px-3 py-2 rounded-xl bg-white/15 text-xs font-bold">Menu</a>
        </div>
    </div>
</header>

<!-- Main Split Kiosk Area -->
<div class="flex-1 flex flex-col lg:flex-row min-h-[calc(100vh-4rem)]">

    <!-- Kolom Kiri: Area Tap Kartu RFID (Centered Kiosk) -->
    <main id="rfidKioskStage" class="flex-1 bg-[#F4F7FE] relative flex flex-col items-center justify-center px-6 py-10 select-none overflow-hidden">
        <!-- Animated Network / Constellation Background -->
        <canvas id="rfidNetworkCanvas" class="absolute inset-0 w-full h-full pointer-events-none z-0"></canvas>

        <!-- Input Auto-Focus Tersembunyi (untuk USB RFID Reader Keyboard Emulation) -->
        <form id="rfidAutoForm" class="sr-only" aria-hidden="true">
            <input type="text" id="uidRfidInput" autocomplete="off" autofocus>
        </form>

        <!-- Logo Sekolah + Nama Sekolah -->
        <div class="relative z-10 flex flex-col items-center mb-6">
            <div class="w-14 h-14 rounded-full bg-white shadow-sm border border-slate-200 flex items-center justify-center mb-2.5 text-[#1A65EE] overflow-hidden">
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo Sekolah" class="w-full h-full object-contain p-1">
                <?php else: ?>
                    <i class="fa-solid fa-shield-halved text-2xl"></i>
                <?php endif; ?>
            </div>
            <div class="text-[11px] sm:text-xs font-semibold tracking-[0.38em] text-slate-500 uppercase text-center pl-[0.38em]">
                <?= e($sekolahUpper) ?>
            </div>
        </div>

        <!-- 3 Kartu Jam Digital Besar (Flip Clock Style) -->
        <div class="relative z-10 flex items-center justify-center gap-3 sm:gap-5 mb-5">
            <div class="w-24 h-24 sm:w-32 sm:h-32 rounded-2xl bg-[#1D2636] text-white shadow-[0_20px_35px_-10px_rgba(15,23,42,0.35)] flex items-center justify-center border border-slate-700/60">
                <span id="clockHour" class="text-5xl sm:text-6xl font-extrabold tracking-tight tabular-nums"><?= date('H') ?></span>
            </div>
            <div class="w-24 h-24 sm:w-32 sm:h-32 rounded-2xl bg-[#1D2636] text-white shadow-[0_20px_35px_-10px_rgba(15,23,42,0.35)] flex items-center justify-center border border-slate-700/60">
                <span id="clockMinute" class="text-5xl sm:text-6xl font-extrabold tracking-tight tabular-nums"><?= date('i') ?></span>
            </div>
            <div class="w-24 h-24 sm:w-32 sm:h-32 rounded-2xl bg-[#1D2636] text-white shadow-[0_20px_35px_-10px_rgba(15,23,42,0.35)] flex items-center justify-center border border-slate-700/60">
                <span id="clockSecond" class="text-5xl sm:text-6xl font-extrabold tracking-tight tabular-nums"><?= date('s') ?></span>
            </div>
        </div>

        <!-- Tanggal Hari Ini -->
        <div id="kioskDateUpper" class="relative z-10 text-[11px] sm:text-xs font-semibold tracking-[0.28em] text-slate-500 uppercase mb-8 text-center pl-[0.28em]">
            <?= e($tanggalTanpaNolUpper) ?>
        </div>

        <!-- Area Idle: Ikon Ungu + SILAKAN TAP KARTU (atau Feedback Hasil Tap) -->
        <div id="tapIdleState" class="relative z-10 flex flex-col items-center text-center transition-all duration-300">
            <button type="button" onclick="focusRfidInput()"
                class="w-24 h-24 rounded-[26px] bg-gradient-to-br from-[#6366F1] to-[#8B5CF6] text-white flex items-center justify-center shadow-[0_20px_40px_-10px_rgba(124,58,237,0.45)] hover:scale-105 active:scale-95 transition-transform mb-6 cursor-pointer focus:outline-none">
                <i class="fa-solid fa-wifi text-4xl rotate-90"></i>
            </button>

            <h1 class="text-2xl sm:text-3xl font-medium tracking-wide text-slate-800 uppercase">
                SILAKAN TAP KARTU
            </h1>
            <p class="text-xs font-semibold text-slate-500 mt-1.5">
                Scan RFID System - Secure Attendance
            </p>
        </div>

        <!-- Overlay Hasil Tap (muncul otomatis beberapa detik saat kartu di-tap) -->
        <div id="tapFeedbackState" class="relative z-10 hidden w-full max-w-md bg-white rounded-3xl shadow-2xl border border-slate-100 p-6 text-center space-y-3 animate-fadeIn">
            <!-- Diisi via JS -->
        </div>

        <!-- Tombol Kecil Tidak Mencolok di Pojok Kiri Bawah untuk Pengujian / Simulasi Tap -->
        <div class="relative z-10 sm:absolute sm:bottom-4 sm:left-4 mt-8 sm:mt-0 flex items-center gap-2">
            <button type="button" onclick="openSimulasiModal()"
                class="px-3 py-1.5 rounded-full bg-white/80 hover:bg-white text-slate-500 hover:text-blue-600 border border-slate-200/80 shadow-sm text-[11px] font-bold transition flex items-center gap-1.5">
                <i class="fa-solid fa-keyboard"></i>
                <span>Input / Simulasi RFID</span>
            </button>
            <span id="readerReadyDot" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-[10px] font-bold">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                Reader Siap
            </span>
        </div>
    </main>

    <!-- Kolom Kanan: Sidebar "5 ABSEN TERAKHIR" -->
    <aside class="w-full lg:w-[360px] xl:w-[390px] bg-white border-t lg:border-t-0 lg:border-l border-slate-200/80 p-5 sm:p-6 flex flex-col">
        <div class="flex items-center justify-between mb-5">
            <div class="flex items-center gap-2">
                <i class="fa-regular fa-clock text-[#1A65EE] text-sm"></i>
                <h2 class="text-xs font-extrabold tracking-wider text-slate-600 uppercase">5 ABSEN TERAKHIR</h2>
            </div>
            <span class="text-[10px] font-bold text-slate-400">Real-Time</span>
        </div>

        <div id="recentAbsenList" class="space-y-3.5">
            <?php if (empty($recentList)): ?>
                <div class="text-center py-10 text-xs text-slate-400">
                    Belum ada absensi masuk/pulang hari ini.
                </div>
            <?php else: foreach ($recentList as $item):
                $isPulang = !empty($item['jam_pulang']);
                $jamTampil = $isPulang ? substr($item['jam_pulang'], 0, 5) : substr($item['jam_masuk'], 0, 5);
                $labelTampil = $isPulang ? 'PULANG' : 'MASUK';
                $pillClass = $isPulang
                    ? 'bg-rose-50 text-rose-500'
                    : ($item['status'] === 'TELAT' ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600');
                $fotoValid = resolveAssetUrl($item['foto'] ?? null);
            ?>
                <div class="bg-white rounded-2xl border border-slate-100 shadow-[0_4px_16px_-2px_rgba(15,23,42,0.05)] p-3.5 flex items-center gap-3.5 hover:border-blue-200 transition">
                    <?php if ($fotoValid): ?>
                        <img src="<?= e($fotoValid) ?>" alt="<?= e($item['nama']) ?>" class="w-12 h-12 rounded-xl object-cover border border-slate-200 shrink-0">
                    <?php else: ?>
                        <div class="w-12 h-12 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center shrink-0">
                            <i class="fa-solid fa-user text-lg"></i>
                        </div>
                    <?php endif; ?>

                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-extrabold text-slate-800 leading-snug line-clamp-2">
                            <?= e($item['nama']) ?>
                        </div>
                        <div class="text-[11px] font-semibold text-slate-400 mt-0.5 truncate">
                            <?= e($item['sub_info'] ?: '-') ?>
                        </div>
                    </div>

                    <div class="text-right shrink-0 flex flex-col items-end">
                        <span class="px-2.5 py-1 rounded-lg text-xs font-extrabold tabular-nums <?= $pillClass ?>">
                            <?= e($jamTampil) ?>
                        </span>
                        <span class="text-[9px] font-extrabold tracking-wider text-slate-500 uppercase mt-1">
                            <?= e($labelTampil) ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </aside>
</div>

<!-- MODAL: Input Manual & Simulasi Tap Cepat -->
<div id="modalSimulasiRfid" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-[#1A65EE] text-white flex items-center justify-between">
            <h3 class="font-extrabold text-sm"><i class="fa-solid fa-id-card-clip mr-2"></i>Simulasi &amp; Input Manual UID RFID</h3>
            <button type="button" onclick="closeSimulasiModal()" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="p-6 space-y-4">
            <form id="manualRfidForm" class="flex gap-2">
                <input type="text" id="manualUidInput" placeholder="Ketik UID RFID..."
                    class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#1A65EE] text-white text-xs font-bold hover:bg-blue-700">Tap</button>
            </form>

            <div class="space-y-2 pt-2 border-t border-slate-100">
                <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Tap Cepat Data Uji</div>
                <div class="grid grid-cols-1 gap-2 max-h-64 overflow-y-auto custom-scrollbar">
                    <?php foreach ($sampleSiswa as $ss): ?>
                        <button type="button" onclick="triggerSimulatedTap('<?= e($ss['uid_rfid']) ?>')"
                            class="text-left px-3.5 py-2.5 rounded-xl border border-slate-200 hover:border-blue-400 hover:bg-blue-50/50 text-xs flex items-center justify-between">
                            <div>
                                <div class="font-bold text-slate-800"><?= e($ss['nama_siswa']) ?></div>
                                <div class="text-[11px] text-slate-400">Siswa &bull; <?= e($ss['nama_kelas']) ?></div>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-blue-600"><?= e($ss['uid_rfid']) ?></span>
                        </button>
                    <?php endforeach; ?>
                    <?php foreach ($sampleGuru as $sg): ?>
                        <button type="button" onclick="triggerSimulatedTap('<?= e($sg['uid_rfid']) ?>')"
                            class="text-left px-3.5 py-2.5 rounded-xl border border-indigo-200 bg-indigo-50/30 hover:border-indigo-400 text-xs flex items-center justify-between">
                            <div>
                                <div class="font-bold text-indigo-900"><?= e($sg['nama_guru']) ?></div>
                                <div class="text-[11px] text-indigo-500"><?= e($sg['jabatan']) ?></div>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-indigo-700"><?= e($sg['uid_rfid']) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// 1. Update Jam 3-Kotak & Tanggal Tanpa Leading Zero (SENIN, 7 DESEMBER 2026)
(function initKioskFlipClock() {
    const hariArr = ['MINGGU', 'SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'];
    const bulanArr = ['JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
    const pad = n => n < 10 ? '0' + n : '' + n;

    function tick() {
        const now = new Date();
        document.getElementById('clockHour').textContent = pad(now.getHours());
        document.getElementById('clockMinute').textContent = pad(now.getMinutes());
        document.getElementById('clockSecond').textContent = pad(now.getSeconds());
        document.getElementById('kioskDateUpper').textContent =
            `${hariArr[now.getDay()]}, ${now.getDate()} ${bulanArr[now.getMonth()]} ${now.getFullYear()}`;
    }
    tick();
    setInterval(tick, 1000);
})();

// 2. Sound Toggle & Audio Feedback
let soundEnabled = true;
function toggleSound() {
    soundEnabled = !soundEnabled;
    const icon = document.getElementById('soundToggleIcon');
    const btn = document.getElementById('soundToggleBtn');
    if (soundEnabled) {
        icon.className = 'fa-solid fa-volume-high text-sm';
        btn.classList.replace('bg-slate-300', 'bg-[#FFC107]');
        showToast('Suara notifikasi diaktifkan', 'info');
    } else {
        icon.className = 'fa-solid fa-volume-xmark text-sm';
        btn.classList.replace('bg-[#FFC107]', 'bg-slate-300');
        showToast('Suara notifikasi dimatikan', 'warning');
    }
}

function playFeedbackSound(ok = true, sound = null) {
    if (!soundEnabled) return;
    playCustomAttendanceSound(sound, ok);
}

// 3. Auto-Focus USB RFID Reader
const rfidInput = document.getElementById('uidRfidInput');
let modalOpen = false;

function focusRfidInput() {
    if (!modalOpen && document.activeElement !== rfidInput) {
        rfidInput.focus();
    }
}
setInterval(focusRfidInput, 700);
document.addEventListener('click', (e) => {
    if (!modalOpen && !['INPUT', 'BUTTON', 'A'].includes(e.target.tagName)) {
        focusRfidInput();
    }
});

// Tangkap ketikan global langsung ke input RFID jika fokus lepas saat modal tertutup
document.addEventListener('keydown', (e) => {
    if (!modalOpen && document.activeElement !== rfidInput && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
        rfidInput.focus();
    }
});

document.getElementById('rfidAutoForm').addEventListener('submit', e => {
    e.preventDefault();
    const uid = rfidInput.value.trim();
    rfidInput.value = '';
    if (uid) processRfidTap(uid);
});

function openSimulasiModal() {
    modalOpen = true;
    openModal('modalSimulasiRfid');
    setTimeout(() => document.getElementById('manualUidInput').focus(), 100);
}
function closeSimulasiModal() {
    modalOpen = false;
    closeModal('modalSimulasiRfid');
    focusRfidInput();
}

document.getElementById('manualRfidForm').addEventListener('submit', e => {
    e.preventDefault();
    const uid = document.getElementById('manualUidInput').value.trim();
    if (!uid) return;
    document.getElementById('manualUidInput').value = '';
    closeSimulasiModal();
    processRfidTap(uid);
});

function triggerSimulatedTap(uid) {
    closeSimulasiModal();
    processRfidTap(uid);
}

// 4. Proses Tap Kartu ke api/scan_rfid.php
let feedbackTimer = null;

async function processRfidTap(uid) {
    const idleEl = document.getElementById('tapIdleState');
    const fbEl = document.getElementById('tapFeedbackState');

    try {
        const res = await fetch('api/scan_rfid.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ uid_rfid: uid })
        });
        const data = await res.json();

        idleEl.classList.add('hidden');
        fbEl.classList.remove('hidden');

        const renderTapPhoto = (ok, isPulang) => {
            const borderCls = ok ? (isPulang ? 'border-rose-200' : 'border-emerald-200') : 'border-rose-300';
            const badgeBg = ok ? (isPulang ? 'bg-rose-500' : 'bg-emerald-500') : 'bg-rose-600';
            const badgeIcon = ok ? (isPulang ? 'fa-door-open' : 'fa-check') : 'fa-xmark';
            const avatarInner = data.foto
                ? `<img src="${escapeHtml(data.foto)}" alt="${escapeHtml(data.nama || '')}" class="w-24 h-24 rounded-2xl object-cover border-4 ${borderCls} shadow-md">`
                : (data.nama
                    ? `<div class="w-24 h-24 rounded-2xl ${ok ? 'bg-blue-100 text-blue-700' : 'bg-rose-100 text-rose-700'} border-4 ${borderCls} shadow-md flex items-center justify-center text-2xl font-extrabold">${escapeHtml(data.initials || 'U')}</div>`
                    : `<div class="w-20 h-20 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center shadow-sm"><i class="fa-solid fa-ban text-3xl"></i></div>`);
            return `
                <div class="relative inline-block mx-auto">
                    ${avatarInner}
                    <span class="absolute -bottom-1.5 -right-1.5 w-8 h-8 rounded-full ${badgeBg} text-white border-2 border-white shadow flex items-center justify-center text-xs">
                        <i class="fa-solid ${badgeIcon}"></i>
                    </span>
                </div>
            `;
        };

        if (data.success) {
            const isPulang = data.mode === 'PULANG';
            const badgeClass = isPulang
                ? 'bg-rose-50 text-rose-600 border-rose-200'
                : (data.status === 'TELAT' ? 'bg-amber-50 text-amber-600 border-amber-200' : 'bg-emerald-50 text-emerald-600 border-emerald-200');

            fbEl.innerHTML = `
                ${renderTapPhoto(true, isPulang)}
                <div>
                    <span class="inline-block px-3 py-1 rounded-full text-xs font-extrabold border ${badgeClass}">
                        ${escapeHtml(data.mode)} &bull; ${escapeHtml(data.status)} &bull; ${escapeHtml(data.jam)}
                    </span>
                    <h2 class="text-xl font-extrabold text-slate-800 mt-2">${escapeHtml(data.nama)}</h2>
                    <p class="text-xs font-semibold text-slate-500">${escapeHtml(data.sub_info)} &bull; ${escapeHtml(data.identitas)}</p>
                </div>
                <div class="pt-2 border-t border-slate-100 text-xs font-bold text-emerald-600">
                    <i class="fa-brands fa-whatsapp mr-1"></i>Notifikasi WhatsApp: ${escapeHtml(data.wa?.status || 'Diproses')}
                </div>
            `;
            playFeedbackSound(true, data.sound || null);
            refreshRecentAbsen();
        } else {
            fbEl.innerHTML = `
                ${renderTapPhoto(false, false)}
                <h2 class="text-xl font-extrabold text-rose-600 tracking-wide uppercase">ABSENSI GAGAL</h2>
                ${data.nama ? `<div class="text-sm font-bold text-slate-800">${escapeHtml(data.nama)} <span class="text-slate-400 font-medium">(${escapeHtml(data.sub_info || '')})</span></div>` : ''}
                <p class="text-xs font-semibold text-slate-600">${escapeHtml(data.message)}</p>
            `;
            playFeedbackSound(false, data.sound || null);
        }

        clearTimeout(feedbackTimer);
        feedbackTimer = setTimeout(() => {
            fbEl.classList.add('hidden');
            idleEl.classList.remove('hidden');
        }, 4000);

    } catch (err) {
        showToast('Gagal menghubungi server RFID.', 'error');
    }
}

// 5. Refresh Sidebar "5 ABSEN TERAKHIR" secara Real-Time
async function refreshRecentAbsen() {
    try {
        const res = await fetch('api/recent_absen.php');
        const data = await res.json();
        if (!data.success) return;

        const container = document.getElementById('recentAbsenList');
        if (!data.items.length) {
            container.innerHTML = `<div class="text-center py-10 text-xs text-slate-400">Belum ada absensi masuk/pulang hari ini.</div>`;
            return;
        }

        container.innerHTML = data.items.map(item => {
            const pillClass = item.is_pulang
                ? 'bg-rose-50 text-rose-500'
                : (item.status === 'TELAT' ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600');
            const avatar = item.foto
                ? `<img src="${escapeHtml(item.foto)}" alt="${escapeHtml(item.nama)}" class="w-12 h-12 rounded-xl object-cover border border-slate-200 shrink-0">`
                : `<div class="w-12 h-12 rounded-xl bg-slate-100 text-slate-400 flex items-center justify-center shrink-0"><i class="fa-solid fa-user text-lg"></i></div>`;

            return `
                <div class="bg-white rounded-2xl border border-slate-100 shadow-[0_4px_16px_-2px_rgba(15,23,42,0.05)] p-3.5 flex items-center gap-3.5 hover:border-blue-200 transition">
                    ${avatar}
                    <div class="flex-1 min-w-0">
                        <div class="text-sm font-extrabold text-slate-800 leading-snug line-clamp-2">${escapeHtml(item.nama)}</div>
                        <div class="text-[11px] font-semibold text-slate-400 mt-0.5 truncate">${escapeHtml(item.sub_info)}</div>
                    </div>
                    <div class="text-right shrink-0 flex flex-col items-end">
                        <span class="px-2.5 py-1 rounded-lg text-xs font-extrabold tabular-nums ${pillClass}">${escapeHtml(item.jam)}</span>
                        <span class="text-[9px] font-extrabold tracking-wider text-slate-500 uppercase mt-1">${escapeHtml(item.label)}</span>
                    </div>
                </div>
            `;
        }).join('');
    } catch (e) {}
}

setInterval(refreshRecentAbsen, 5000);

// 6. Animasi Background Jaringan (Particle Network Canvas)
(function initNetworkBackground() {
    const canvas = document.getElementById('rfidNetworkCanvas');
    const stage = document.getElementById('rfidKioskStage');
    if (!canvas || !stage) return;

    const ctx = canvas.getContext('2d');
    let width = 0, height = 0, dpr = 1;
    let nodes = [];
    const mouse = { x: null, y: null, radius: 150 };

    function resize() {
        const rect = stage.getBoundingClientRect();
        dpr = Math.min(window.devicePixelRatio || 1, 2);
        width = rect.width;
        height = rect.height;
        canvas.width = Math.floor(width * dpr);
        canvas.height = Math.floor(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

        const targetCount = Math.max(32, Math.min(72, Math.floor((width * height) / 14500)));
        if (nodes.length === 0 || Math.abs(nodes.length - targetCount) > 10) {
            nodes = Array.from({ length: targetCount }, (_, i) => ({
                x: Math.random() * width,
                y: Math.random() * height,
                vx: (Math.random() - 0.5) * 0.65,
                vy: (Math.random() - 0.5) * 0.65,
                r: 2 + Math.random() * 2.2,
                color: i % 3 === 0 ? 'rgba(124, 58, 237, 0.42)' : 'rgba(37, 99, 235, 0.36)'
            }));
        }
    }

    stage.addEventListener('mousemove', (e) => {
        const rect = stage.getBoundingClientRect();
        mouse.x = e.clientX - rect.left;
        mouse.y = e.clientY - rect.top;
    });
    stage.addEventListener('mouseleave', () => {
        mouse.x = null;
        mouse.y = null;
    });

    function animate() {
        ctx.clearRect(0, 0, width, height);
        const maxDist = 145;

        for (let i = 0; i < nodes.length; i++) {
            const n = nodes[i];
            n.x += n.vx;
            n.y += n.vy;

            if (n.x <= 0 || n.x >= width) n.vx *= -1;
            if (n.y <= 0 || n.y >= height) n.vy *= -1;
            n.x = Math.max(0, Math.min(width, n.x));
            n.y = Math.max(0, Math.min(height, n.y));

            // Garis koneksi antar node berdekatan
            for (let j = i + 1; j < nodes.length; j++) {
                const m = nodes[j];
                const dx = n.x - m.x;
                const dy = n.y - m.y;
                const dist = Math.hypot(dx, dy);
                if (dist < maxDist) {
                    const alpha = (1 - dist / maxDist) * 0.22;
                    ctx.beginPath();
                    ctx.moveTo(n.x, n.y);
                    ctx.lineTo(m.x, m.y);
                    ctx.strokeStyle = `rgba(37, 99, 235, ${alpha.toFixed(3)})`;
                    ctx.lineWidth = 1;
                    ctx.stroke();
                }
            }

            // Garis koneksi ke kursor
            if (mouse.x !== null && mouse.y !== null) {
                const dx = n.x - mouse.x;
                const dy = n.y - mouse.y;
                const mDist = Math.hypot(dx, dy);
                if (mDist < mouse.radius) {
                    const alpha = (1 - mDist / mouse.radius) * 0.35;
                    ctx.beginPath();
                    ctx.moveTo(n.x, n.y);
                    ctx.lineTo(mouse.x, mouse.y);
                    ctx.strokeStyle = `rgba(124, 58, 237, ${alpha.toFixed(3)})`;
                    ctx.lineWidth = 1.1;
                    ctx.stroke();
                }
            }

            // Gambar titik node
            ctx.beginPath();
            ctx.arc(n.x, n.y, n.r, 0, Math.PI * 2);
            ctx.fillStyle = n.color;
            ctx.fill();
        }

        requestAnimationFrame(animate);
    }

    resize();
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(resize).observe(stage);
    } else {
        window.addEventListener('resize', resize);
    }
    requestAnimationFrame(animate);
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
