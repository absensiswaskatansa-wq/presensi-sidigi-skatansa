<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$isPiket = ($user['role'] ?? '') === 'piket';
$pdo = getDB();
$settings = getSettings();
$today = date('Y-m-d');

// Statistik Real-Time Siswa Hari Ini (digabung menjadi 1 query agar cepat di Cloud DB)
$stmtStats = $pdo->prepare(
    "SELECT
        COUNT(s.id) AS total_siswa,
        SUM(CASE WHEN p.status = 'HADIR' THEN 1 ELSE 0 END) AS hadir,
        SUM(CASE WHEN p.status = 'TELAT' THEN 1 ELSE 0 END) AS telat,
        SUM(CASE WHEN p.status IN ('HADIR','TELAT') THEN 1 ELSE 0 END) AS total_masuk,
        SUM(CASE WHEN p.status IN ('IZIN','SAKIT') THEN 1 ELSE 0 END) AS izin_sakit,
        SUM(CASE WHEN p.id IS NULL THEN 1 ELSE 0 END) AS belum_absen
     FROM siswa s
     LEFT JOIN presensi p ON p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal = ?
     WHERE s.is_active = 1"
);
$stmtStats->execute([$today]);
$stat = $stmtStats->fetch() ?: [];

$totalSiswa = (int)($stat['total_siswa'] ?? 0);
$hadir      = (int)($stat['hadir'] ?? 0);
$telat      = (int)($stat['telat'] ?? 0);
$totalMasuk = (int)($stat['total_masuk'] ?? 0);
$izinSakit  = (int)($stat['izin_sakit'] ?? 0);
$belumAbsen = (int)($stat['belum_absen'] ?? 0);

$persentase = $totalSiswa > 0 ? round(($totalMasuk / $totalSiswa) * 100, 1) : 0;

// Initial Belum Absen Page 1 (limit 5 per page)
$perPage = 5;
$stmtBelumList = $pdo->prepare(
    "SELECT s.id, s.nama_siswa, s.nisn, s.foto, k.nama_kelas
     FROM siswa s
     LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE s.is_active = 1
       AND NOT EXISTS (
           SELECT 1 FROM presensi p
           WHERE p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal = ?
       )
     ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
     LIMIT $perPage OFFSET 0"
);
$stmtBelumList->execute([$today]);
$belumList = $stmtBelumList->fetchAll();
$totalBelumPages = max(1, (int)ceil($belumAbsen / $perPage));

// Initial WhatsApp Queue & Pending Izin counts (1 query)
$cntRow = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM whatsapp_queue WHERE status = 'PENDING') AS wa_pending,
        (SELECT COUNT(*) FROM izin_online WHERE status_approval = 'PENDING') AS izin_pending"
)->fetch() ?: [];
$waPendingCount   = (int)($cntRow['wa_pending'] ?? 0);
$pendingIzinCount = (int)($cntRow['izin_pending'] ?? 0);
$waLogs = $pdo->query("SELECT * FROM whatsapp_queue ORDER BY id DESC LIMIT 6")->fetchAll();

$menuNavigasi = [
    ['title' => 'SCAN QR',      'url' => 'scan_qr.php',                      'icon' => 'fa-qrcode',           'color' => 'bg-blue-50 text-blue-600 border-blue-100'],
    ['title' => 'SCAN WAJAH',   'url' => 'scan_wajah.php',                   'icon' => 'fa-face-smile',       'color' => 'bg-indigo-50 text-indigo-600 border-indigo-100'],
    ['title' => 'SCAN RFID',    'url' => 'scan_rfid.php',                    'icon' => 'fa-id-card-clip',     'color' => 'bg-cyan-50 text-cyan-600 border-cyan-100'],
    ['title' => 'LAPORAN',      'url' => 'laporan.php',                      'icon' => 'fa-file-excel',       'color' => 'bg-emerald-50 text-emerald-600 border-emerald-100'],
    ['title' => 'INPUT MANUAL', 'url' => 'input_manual.php',                 'icon' => 'fa-pen-to-square',    'color' => 'bg-amber-50 text-amber-600 border-amber-100'],
    ['title' => 'APPROVE IZIN', 'url' => 'input_manual.php#approval-izin',   'icon' => 'fa-clipboard-check',  'color' => 'bg-teal-50 text-teal-600 border-teal-100', 'badge' => $pendingIzinCount],
    ['title' => 'TOKEN',        'url' => 'token.php',                        'icon' => 'fa-key',              'color' => 'bg-purple-50 text-purple-600 border-purple-100'],
    ['title' => 'REKAP',        'url' => 'rekap.php',                        'icon' => 'fa-chart-column',     'color' => 'bg-pink-50 text-pink-600 border-pink-100'],
];
if (!$isPiket) {
    array_splice($menuNavigasi, 7, 0, [
        ['title' => 'SISWA', 'url' => 'siswa.php', 'icon' => 'fa-user-graduate',    'color' => 'bg-sky-50 text-sky-600 border-sky-100'],
        ['title' => 'GURU',  'url' => 'guru.php',  'icon' => 'fa-chalkboard-user',  'color' => 'bg-teal-50 text-teal-600 border-teal-100'],
        ['title' => 'KELAS', 'url' => 'kelas.php', 'icon' => 'fa-school',           'color' => 'bg-orange-50 text-orange-600 border-orange-100'],
    ]);
    array_push(
        $menuNavigasi,
        ['title' => 'USER',      'url' => 'users.php',        'icon' => 'fa-users-gear', 'color' => 'bg-violet-50 text-violet-600 border-violet-100'],
        ['title' => 'SETTING',   'url' => 'pengaturan.php',   'icon' => 'fa-sliders',    'color' => 'bg-slate-100 text-slate-700 border-slate-200'],
        ['title' => 'BACKUP',    'url' => 'api/backup_db.php','icon' => 'fa-database',   'color' => 'bg-rose-50 text-rose-600 border-rose-100'],
        ['title' => 'DEVELOPER', 'url' => 'developer.php',    'icon' => 'fa-code',       'color' => 'bg-lime-50 text-lime-700 border-lime-100']
    );
}

$pageTitle = 'Dashboard Admin';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header Banner (Welcome Card) -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4 relative overflow-hidden">
        <div class="absolute right-0 top-0 h-full w-48 bg-gradient-to-l from-blue-50/70 to-transparent pointer-events-none"></div>
        <div class="relative z-10 space-y-2">
            <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight">
                    Halo, <?= match ($user['role']) { 'admin' => 'Admin', 'piket' => 'Petugas Piket', default => 'Operator' } ?>! ✨
                </h1>
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200/80">
                    <i class="fa-solid fa-circle-check text-blue-600"></i>
                    <?= e($user['nama_lengkap']) ?><?= $user['gelar'] ? ', ' . e($user['gelar']) : '' ?>
                </span>
            </div>
            <p class="text-sm text-slate-500 font-medium">
                Pantau kehadiran siswa &amp; guru secara real-time melalui RFID, QR Code, dan Face Recognition.
            </p>
        </div>

        <div class="relative z-10 text-left md:text-right bg-slate-50 md:bg-transparent px-4 py-3 md:p-0 rounded-2xl border md:border-0 border-slate-200/70">
            <div class="live-clock font-mono text-3xl sm:text-4xl font-extrabold text-[#2563EB] tracking-wider leading-none">
                <?= date('H.i.s') ?>
            </div>
            <div class="live-date-upper text-xs font-bold text-slate-500 tracking-widest mt-1.5">
                <?= e(formatTanggalIndo(null, true)) ?>
            </div>
        </div>
    </section>

    <!-- 5 Kartu Statistik Utama -->
    <section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
        <!-- 1. TOTAL SISWA (Gradasi Biru) -->
        <div class="relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-500/20">
            <i class="fa-solid fa-users absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-blue-100">TOTAL SISWA</div>
            <div class="text-3xl font-extrabold mt-2"><?= $totalSiswa ?></div>
            <div class="text-[11px] text-blue-100 mt-1 font-medium">Kuota: <?= $totalSiswa ?>/<?= (int)$settings['kuota_siswa'] ?> Siswa</div>
        </div>

        <!-- 2. HADIR (Gradasi Hijau - Klik untuk Pop-up) -->
        <button type="button" onclick="openStatPopup('HADIR')"
            class="text-left group relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-500 to-green-600 shadow-lg shadow-emerald-500/20 hover:scale-[1.02] active:scale-[0.99] transition-all cursor-pointer focus:outline-none">
            <i class="fa-solid fa-user-check absolute -right-3 -bottom-3 text-7xl text-white/15 group-hover:scale-110 transition-transform"></i>
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-emerald-100">HADIR</span>
                <span class="text-[10px] font-bold bg-white/20 px-2 py-0.5 rounded-full opacity-90 group-hover:opacity-100">Lihat <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i></span>
            </div>
            <div class="text-3xl font-extrabold mt-2"><?= $hadir ?></div>
            <div class="text-[11px] text-emerald-100 mt-1 font-medium">Tepat waktu hari ini</div>
        </button>

        <!-- 3. TELAT (Gradasi Ungu - Klik untuk Pop-up) -->
        <button type="button" onclick="openStatPopup('TELAT')"
            class="text-left group relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-purple-500 to-indigo-700 shadow-lg shadow-purple-500/20 hover:scale-[1.02] active:scale-[0.99] transition-all cursor-pointer focus:outline-none">
            <i class="fa-solid fa-clock absolute -right-3 -bottom-3 text-7xl text-white/15 group-hover:scale-110 transition-transform"></i>
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-purple-100">TELAT</span>
                <span class="text-[10px] font-bold bg-white/20 px-2 py-0.5 rounded-full opacity-90 group-hover:opacity-100">Lihat <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i></span>
            </div>
            <div class="text-3xl font-extrabold mt-2"><?= $telat ?></div>
            <div class="text-[11px] text-purple-100 mt-1 font-medium">Batas <?= e(substr($settings['batas_telat'], 0, 5)) ?> WIB</div>
        </button>

        <!-- 4. BELUM ABSEN (Gradasi Merah - Klik untuk Pop-up) -->
        <button type="button" onclick="openStatPopup('BELUM_ABSEN')"
            class="text-left group relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-rose-500 to-red-600 shadow-lg shadow-rose-500/20 hover:scale-[1.02] active:scale-[0.99] transition-all cursor-pointer focus:outline-none">
            <i class="fa-solid fa-user-xmark absolute -right-3 -bottom-3 text-7xl text-white/15 group-hover:scale-110 transition-transform"></i>
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-rose-100">BELUM ABSEN</span>
                <span class="text-[10px] font-bold bg-white/20 px-2 py-0.5 rounded-full opacity-90 group-hover:opacity-100">Lihat <i class="fa-solid fa-arrow-up-right-from-square ml-0.5 text-[9px]"></i></span>
            </div>
            <div class="text-3xl font-extrabold mt-2"><?= $belumAbsen ?></div>
            <div class="text-[11px] text-rose-100 mt-1 font-medium">Izin/Sakit: <?= $izinSakit ?> siswa</div>
        </button>

        <!-- 5. PERSENTASE (Gradasi Oranye/Kuning) -->
        <div class="col-span-2 sm:col-span-1 relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-amber-400 via-orange-500 to-amber-600 shadow-lg shadow-amber-500/20">
            <i class="fa-solid fa-chart-pie absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-amber-50">PERSENTASE</div>
            <div class="text-3xl font-extrabold mt-2"><?= $persentase ?>%</div>
            <div class="text-[11px] text-amber-50 mt-1 font-medium"><?= $totalMasuk ?> dari <?= $totalSiswa ?> hadir</div>
        </div>
    </section>

    <!-- Konten Utama 2 Kolom (Kiri 65% & Kanan 35%) -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Kolom Kiri (65% -> ~8/12) : MENU NAVIGASI -->
        <div class="lg:col-span-8 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <div class="flex items-center justify-between mb-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                        <i class="fa-solid fa-grid-2 text-sm"></i>
                        <i class="fa-solid fa-table-cells-large text-sm"></i>
                    </span>
                    <div>
                        <h2 class="text-base font-extrabold text-slate-800 tracking-wide">MENU NAVIGASI</h2>
                        <p class="text-xs text-slate-400">Akses cepat modul presensi, manajemen data, dan utilitas sistem</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
                <?php foreach ($menuNavigasi as $item): ?>
                    <a href="<?= e($item['url']) ?>"
                        class="relative group flex flex-col items-center justify-center p-4 rounded-2xl border border-slate-100 bg-slate-50/50 hover:bg-white hover:border-blue-200 hover:shadow-lg hover:shadow-blue-500/10 transition-all duration-200 text-center">
                        <?php if (!empty($item['badge'])): ?>
                            <span class="absolute top-2.5 right-2.5 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-500 text-white shadow-sm animate-pulse">
                                <?= (int)$item['badge'] ?>
                            </span>
                        <?php endif; ?>
                        <div class="w-12 h-12 rounded-2xl border <?= e($item['color']) ?> flex items-center justify-center mb-2.5 group-hover:scale-110 transition-transform">
                            <i class="fa-solid <?= e($item['icon']) ?> text-lg"></i>
                        </div>
                        <span class="text-xs font-extrabold tracking-wide text-slate-700 group-hover:text-blue-600">
                            <?= e($item['title']) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Kolom Kanan (35% -> ~4/12) : PANEL "BELUM ABSEN" -->
        <div class="lg:col-span-4 bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse"></span>
                    <h2 class="text-base font-extrabold text-slate-800 tracking-wide">BELUM ABSEN</h2>
                </div>
                <span id="belumAbsenCountBadge" class="px-2.5 py-1 rounded-full text-xs font-extrabold bg-rose-100 text-rose-600">
                    <?= $belumAbsen ?> Siswa
                </span>
            </div>

            <div id="belumAbsenList" class="space-y-2.5 min-h-[310px]">
                <?php if (empty($belumList)): ?>
                    <div class="text-center py-12 text-slate-400">
                        <i class="fa-solid fa-circle-check text-4xl text-emerald-400 mb-2"></i>
                        <p class="text-sm font-semibold text-slate-600">Semua siswa sudah presensi hari ini!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($belumList as $b): ?>
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-50/80 border border-slate-100 border-l-4 border-l-rose-500 hover:bg-rose-50/30 transition">
                            <?= renderAvatar($b['nama_siswa'], $b['foto'], 'w-10 h-10', 'bg-rose-100 text-rose-700') ?>
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-bold text-slate-800 truncate"><?= e($b['nama_siswa']) ?></div>
                                <div class="text-xs text-slate-500 font-medium flex items-center gap-2">
                                    <span class="text-rose-600 font-bold"><?= e($b['nama_kelas'] ?? '-') ?></span>
                                    <span>&bull;</span>
                                    <span><?= e($b['nisn']) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Pagination (< 1 2 3 >) -->
            <div id="belumAbsenPagination" class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                <span class="text-slate-400 font-medium">Hal <span id="belumCurrentPage">1</span> / <span id="belumTotalPages"><?= $totalBelumPages ?></span></span>
                <div class="flex items-center gap-1" id="belumPageButtons">
                    <!-- Rendered dynamically -->
                </div>
            </div>
        </div>
    </section>

    <!-- Footer Panel: AKTIVITAS WHATSAPP -->
    <section class="bg-white rounded-2xl card-shadow p-5 border border-slate-100">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-slate-100">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-500 text-white flex items-center justify-center shadow-md shadow-emerald-500/25">
                    <i class="fa-brands fa-whatsapp text-xl"></i>
                </div>
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-sm font-extrabold text-slate-800 tracking-wide">AKTIVITAS WHATSAPP</h2>
                        <span id="waQueueBadge" class="px-2.5 py-0.5 rounded-full text-xs font-bold <?= $waPendingCount > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>">
                            <?= $waPendingCount ?> Pesan Antre
                        </span>
                    </div>
                    <p class="text-xs text-slate-400">Monitor antrean &amp; status pengiriman otomatis real-time (update tiap 3 detik)</p>
                </div>
            </div>

            <?php if (!$isPiket): ?>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="processWaQueue()"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition">
                        <i class="fa-solid fa-paper-plane mr-1"></i>Kirim Antrean
                    </button>
                    <button type="button" onclick="clearWaLogs()"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-rose-50 text-rose-600 hover:bg-rose-100 transition">
                        <i class="fa-solid fa-broom mr-1"></i>Bersihkan
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div id="waActivityList" class="mt-3 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 max-h-48 overflow-y-auto custom-scrollbar">
            <?php if (empty($waLogs)): ?>
                <div class="col-span-full text-center py-4 text-xs text-slate-400">Belum ada aktivitas pengiriman WhatsApp.</div>
            <?php else: ?>
                <?php foreach ($waLogs as $log):
                    $stClass = $log['status'] === 'SENT' ? 'bg-emerald-100 text-emerald-700' : ($log['status'] === 'FAILED' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                ?>
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs flex flex-col justify-between gap-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700 truncate"><?= e($log['nama_penerima'] ?: $log['no_tujuan']) ?></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $stClass ?>"><?= e($log['status']) ?></span>
                        </div>
                        <p class="text-slate-500 line-clamp-2"><?= e($log['pesan']) ?></p>
                        <div class="flex items-center justify-between text-[10px] text-slate-400">
                            <span><i class="fa-brands fa-whatsapp text-emerald-500 mr-1"></i><?= e($log['no_tujuan']) ?></span>
                            <span><?= e(date('H:i:s', strtotime($log['created_at']))) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

</main>

<script>
// Pagination Belum Absen via AJAX
let currentBelumPage = 1;
let totalBelumPages = <?= $totalBelumPages ?>;

function renderBelumPagination() {
    const container = document.getElementById('belumPageButtons');
    document.getElementById('belumCurrentPage').textContent = currentBelumPage;
    document.getElementById('belumTotalPages').textContent = totalBelumPages;

    let html = '';
    html += `<button type="button" onclick="loadBelumAbsen(${currentBelumPage - 1})" ${currentBelumPage <= 1 ? 'disabled' : ''} class="w-7 h-7 rounded-lg border border-slate-200 flex items-center justify-center hover:bg-slate-100 disabled:opacity-40"><i class="fa-solid fa-chevron-left text-[10px]"></i></button>`;

    let start = Math.max(1, currentBelumPage - 1);
    let end = Math.min(totalBelumPages, start + 2);
    if (end - start < 2) start = Math.max(1, end - 2);

    for (let i = start; i <= end; i++) {
        const active = i === currentBelumPage ? 'bg-blue-600 text-white border-blue-600' : 'border-slate-200 text-slate-600 hover:bg-slate-100';
        html += `<button type="button" onclick="loadBelumAbsen(${i})" class="w-7 h-7 rounded-lg border font-bold ${active}">${i}</button>`;
    }

    html += `<button type="button" onclick="loadBelumAbsen(${currentBelumPage + 1})" ${currentBelumPage >= totalBelumPages ? 'disabled' : ''} class="w-7 h-7 rounded-lg border border-slate-200 flex items-center justify-center hover:bg-slate-100 disabled:opacity-40"><i class="fa-solid fa-chevron-right text-[10px]"></i></button>`;
    container.innerHTML = html;
}

async function loadBelumAbsen(page) {
    if (page < 1 || page > totalBelumPages) return;
    try {
        const res = await fetch(`api/belum_absen.php?page=${page}`);
        const data = await res.json();
        if (!data.success) return;

        currentBelumPage = data.page;
        totalBelumPages = data.total_pages;
        document.getElementById('belumAbsenCountBadge').textContent = `${data.total} Siswa`;

        const list = document.getElementById('belumAbsenList');
        if (data.items.length === 0) {
            list.innerHTML = `<div class="text-center py-12 text-slate-400"><i class="fa-solid fa-circle-check text-4xl text-emerald-400 mb-2"></i><p class="text-sm font-semibold text-slate-600">Semua siswa sudah presensi hari ini!</p></div>`;
        } else {
            list.innerHTML = data.items.map(b => `
                <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-50/80 border border-slate-100 border-l-4 border-l-rose-500 hover:bg-rose-50/30 transition">
                    ${b.foto ? `<img src="${escapeHtml(b.foto)}" alt="${escapeHtml(b.nama_siswa)}" class="w-10 h-10 rounded-full object-cover border border-slate-200 shadow-sm shrink-0">` : `<div class="w-10 h-10 rounded-full bg-rose-100 text-rose-700 flex items-center justify-center font-bold text-xs border border-white shadow-sm shrink-0">${escapeHtml(b.initials)}</div>`}
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-bold text-slate-800 truncate">${escapeHtml(b.nama_siswa)}</div>
                        <div class="text-xs text-slate-500 font-medium flex items-center gap-2">
                            <span class="text-rose-600 font-bold">${escapeHtml(b.nama_kelas || '-')}</span>
                            <span>&bull;</span>
                            <span>${escapeHtml(b.nisn)}</span>
                        </div>
                    </div>
                </div>
            `).join('');
        }
        renderBelumPagination();
    } catch (e) {
        console.error(e);
    }
}

renderBelumPagination();

// Polling Real-Time WhatsApp Queue setiap 3 detik
async function fetchWaStatus() {
    try {
        const res = await fetch('api/wa_status.php');
        const data = await res.json();
        if (!data.success) return;

        const badge = document.getElementById('waQueueBadge');
        badge.textContent = `${data.pending_count} Pesan Antre`;
        badge.className = `px-2.5 py-0.5 rounded-full text-xs font-bold ${data.pending_count > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'}`;

        const list = document.getElementById('waActivityList');
        if (data.logs.length === 0) {
            list.innerHTML = `<div class="col-span-full text-center py-4 text-xs text-slate-400">Belum ada aktivitas pengiriman WhatsApp.</div>`;
        } else {
            list.innerHTML = data.logs.map(log => {
                const stClass = log.status === 'SENT' ? 'bg-emerald-100 text-emerald-700'
                    : (log.status === 'FAILED' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                return `
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs flex flex-col justify-between gap-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-slate-700 truncate">${escapeHtml(log.nama_penerima || log.no_tujuan)}</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${stClass}">${escapeHtml(log.status)}</span>
                        </div>
                        <p class="text-slate-500 line-clamp-2">${escapeHtml(log.pesan)}</p>
                        <div class="flex items-center justify-between text-[10px] text-slate-400">
                            <span><i class="fa-brands fa-whatsapp text-emerald-500 mr-1"></i>${escapeHtml(log.no_tujuan)}</span>
                            <span>${escapeHtml(log.waktu)}</span>
                        </div>
                    </div>
                `;
            }).join('');
        }
    } catch (e) {
        // silent polling fallback
    }
}

async function clearWaLogs() {
    if (!confirm('Bersihkan semua riwayat log WhatsApp yang sudah terkirim/gagal?')) return;
    const res = await fetch('api/wa_status.php?action=clear', { method: 'POST' });
    const data = await res.json();
    if (data.success) {
        showToast('Log aktivitas WhatsApp berhasil dibersihkan.', 'success');
        fetchWaStatus();
    }
}

async function processWaQueue() {
    const res = await fetch('api/wa_status.php?action=process', { method: 'POST' });
    const data = await res.json();
    if (data.success) {
        showToast(`Diproses: ${data.processed} pesan antrean.`, 'info');
        fetchWaStatus();
    }
}

setInterval(fetchWaStatus, 3000);

// Pop-up Daftar Siswa untuk Kartu HADIR, TELAT, BELUM ABSEN
let statModalItems = [];
let statModalCurrentType = 'HADIR';

async function openStatPopup(statusType) {
    statModalCurrentType = statusType;
    const header = document.getElementById('statModalHeader');
    const titleEl = document.getElementById('statModalTitle');
    const countEl = document.getElementById('statModalCount');
    const bodyEl = document.getElementById('statModalBody');
    const searchEl = document.getElementById('statModalSearch');
    const kelasEl = document.getElementById('statModalKelas');

    const themes = {
        HADIR:       { bg: 'bg-gradient-to-r from-emerald-500 to-green-600', title: 'Siswa Sudah Hadir (Tepat Waktu)' },
        TELAT:       { bg: 'bg-gradient-to-r from-purple-500 to-indigo-700', title: 'Siswa Terlambat Hari Ini' },
        BELUM_ABSEN: { bg: 'bg-gradient-to-r from-rose-500 to-red-600',     title: 'Siswa Belum Absen Hari Ini' }
    };
    const cfg = themes[statusType] || themes.HADIR;
    header.className = `px-6 py-4 text-white flex items-center justify-between ${cfg.bg}`;
    titleEl.textContent = cfg.title;
    countEl.textContent = '...';
    searchEl.value = '';
    kelasEl.innerHTML = '<option value="">Semua Kelas</option>';
    bodyEl.innerHTML = `<div class="py-12 text-center text-slate-400 text-sm"><i class="fa-solid fa-spinner fa-spin mr-2"></i>Memuat daftar siswa...</div>`;
    openModal('modalStatDetail');

    try {
        const res = await fetch(`api/dashboard_stat_detail.php?status=${encodeURIComponent(statusType)}`);
        const data = await res.json();
        if (!data.success) {
            bodyEl.innerHTML = `<div class="py-10 text-center text-rose-500 text-sm font-semibold">${escapeHtml(data.message || 'Gagal memuat data')}</div>`;
            return;
        }
        statModalItems = data.items || [];
        countEl.textContent = `${data.count} Siswa`;

        // Isi opsi kelas unik
        const kelasSet = [...new Set(statModalItems.map(i => i.nama_kelas).filter(Boolean))].sort();
        kelasEl.innerHTML = '<option value="">Semua Kelas</option>' + kelasSet.map(k => `<option value="${escapeHtml(k)}">${escapeHtml(k)}</option>`).join('');

        renderStatModalList();
    } catch (e) {
        bodyEl.innerHTML = `<div class="py-10 text-center text-rose-500 text-sm font-semibold">Terjadi kesalahan saat memuat data.</div>`;
    }
}

function renderStatModalList() {
    const bodyEl = document.getElementById('statModalBody');
    const q = (document.getElementById('statModalSearch').value || '').toLowerCase().trim();
    const kf = document.getElementById('statModalKelas').value;

    const filtered = statModalItems.filter(item => {
        const matchKelas = !kf || item.nama_kelas === kf;
        const matchQ = !q ||
            (item.nama_siswa || '').toLowerCase().includes(q) ||
            (item.nisn || '').toLowerCase().includes(q) ||
            (item.nama_kelas || '').toLowerCase().includes(q);
        return matchKelas && matchQ;
    });

    if (!filtered.length) {
        bodyEl.innerHTML = `
            <div class="py-12 text-center text-slate-400">
                <i class="fa-regular fa-folder-open text-3xl mb-2"></i>
                <p class="text-sm font-semibold text-slate-500">Tidak ada data siswa yang ditampilkan.</p>
            </div>`;
        return;
    }

    const badgeStyle = statModalCurrentType === 'HADIR'
        ? 'bg-emerald-100 text-emerald-700'
        : (statModalCurrentType === 'TELAT' ? 'bg-purple-100 text-purple-700' : 'bg-rose-100 text-rose-700');

    bodyEl.innerHTML = `
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold sticky top-0">
                <tr>
                    <th class="px-4 py-2.5">No</th>
                    <th class="px-4 py-2.5">Siswa</th>
                    <th class="px-4 py-2.5">Kelas</th>
                    <th class="px-4 py-2.5">${statModalCurrentType === 'BELUM_ABSEN' ? 'Keterangan / WA' : 'Jam Masuk'}</th>
                    <th class="px-4 py-2.5 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                ${filtered.map((item, idx) => {
                    const avatar = item.foto
                        ? `<img src="${escapeHtml(item.foto)}" class="w-9 h-9 rounded-full object-cover border border-slate-200 shrink-0">`
                        : `<div class="w-9 h-9 rounded-full bg-slate-100 text-slate-700 flex items-center justify-center font-bold text-xs shrink-0">${escapeHtml(item.initials)}</div>`;
                    const infoCol = statModalCurrentType === 'BELUM_ABSEN'
                        ? `<span class="text-xs text-slate-500">${escapeHtml(item.keterangan)}</span>`
                        : `<div class="font-mono font-extrabold text-blue-600 text-xs">${escapeHtml(item.jam_masuk)} WIB</div><div class="text-[10px] text-slate-400">Via ${escapeHtml(item.metode)}${item.jam_pulang !== '-' ? ' &bull; Pulang ' + escapeHtml(item.jam_pulang) : ''}</div>`;
                    return `
                        <tr class="hover:bg-slate-50/80">
                            <td class="px-4 py-2.5 text-xs font-bold text-slate-400">${idx + 1}</td>
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-2.5">
                                    ${avatar}
                                    <div>
                                        <div class="font-bold text-slate-800 text-xs sm:text-sm">${escapeHtml(item.nama_siswa)}</div>
                                        <div class="text-[11px] text-slate-400">${escapeHtml(item.nisn)}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border border-blue-200 bg-blue-50 text-blue-700">${escapeHtml(item.nama_kelas)}</span>
                            </td>
                            <td class="px-4 py-2.5">${infoCol}</td>
                            <td class="px-4 py-2.5 text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold ${badgeStyle}">${escapeHtml(item.status)}</span>
                            </td>
                        </tr>
                    `;
                }).join('')}
            </tbody>
        </table>
    `;
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeModal('modalStatDetail');
});
</script>

<!-- MODAL POP-UP: Detail Siswa Hadir / Telat / Belum Absen -->
<div id="modalStatDetail" onclick="if(event.target===this) closeModal('modalStatDetail')"
    class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-3xl w-full overflow-hidden flex flex-col max-h-[88vh]">
        <div id="statModalHeader" class="px-6 py-4 bg-emerald-600 text-white flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h3 id="statModalTitle" class="font-extrabold text-base">Daftar Siswa</h3>
                <span id="statModalCount" class="px-3 py-0.5 rounded-full text-xs font-extrabold bg-white/20">0 Siswa</span>
            </div>
            <button type="button" onclick="closeModal('modalStatDetail')" class="text-white/80 hover:text-white">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        <div class="px-6 py-3.5 bg-slate-50 border-b border-slate-100 flex flex-col sm:flex-row gap-2.5">
            <div class="relative flex-1">
                <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                <input type="text" id="statModalSearch" oninput="renderStatModalList()" placeholder="Cari nama siswa, NISN, atau kelas..."
                    class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium focus:outline-none focus:border-blue-500">
            </div>
            <select id="statModalKelas" onchange="renderStatModalList()"
                class="px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 focus:outline-none focus:border-blue-500">
                <option value="">Semua Kelas</option>
            </select>
        </div>

        <div id="statModalBody" class="flex-1 overflow-y-auto custom-scrollbar"></div>

        <div class="px-6 py-3 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-xs">
            <a href="laporan.php" class="font-bold text-blue-600 hover:underline">
                <i class="fa-solid fa-file-lines mr-1"></i>Buka Laporan Lengkap
            </a>
            <button type="button" onclick="closeModal('modalStatDetail')" class="px-4 py-2 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold">
                Tutup
            </button>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

