<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('guru');
$pdo = getDB();
$settings = getSettings();
$guruId = (int)$user['id'];
$today = date('Y-m-d');

// Ambil profil lengkap guru
$stmtG = $pdo->prepare("SELECT * FROM guru WHERE id = ? LIMIT 1");
$stmtG->execute([$guruId]);
$guru = $stmtG->fetch();

// Handle Input Izin/Sakit Siswa oleh Guru
$flashSuccess = '';
$flashError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'input_izin') {
    $siswaId = (int)($_POST['siswa_id'] ?? 0);
    $tanggal = $_POST['tanggal'] ?? $today;
    $jenis   = in_array($_POST['jenis'] ?? '', ['IZIN', 'SAKIT'], true) ? $_POST['jenis'] : 'IZIN';
    $alasan  = trim($_POST['alasan'] ?? '');

    if ($siswaId > 0 && $alasan !== '') {
        // Cek apakah sudah ada presensi
        $chk = $pdo->prepare("SELECT id FROM presensi WHERE tipe='siswa' AND ref_id=? AND tanggal=?");
        $chk->execute([$siswaId, $tanggal]);
        $ex = $chk->fetch();
        if ($ex) {
            $pdo->prepare("UPDATE presensi SET status=?, keterangan=?, metode_masuk='MANUAL' WHERE id=?")
                ->execute([$jenis, $alasan . ' (Input oleh ' . $guru['nama_guru'] . ')', $ex['id']]);
        } else {
            $pdo->prepare("INSERT INTO presensi (tipe, ref_id, tanggal, metode_masuk, status, keterangan) VALUES ('siswa', ?, ?, 'MANUAL', ?, ?)")
                ->execute([$siswaId, $tanggal, $jenis, $alasan . ' (Input oleh ' . $guru['nama_guru'] . ')']);
        }

        // Catat di izin_online juga sebagai DISETUJUI
        $pdo->prepare(
            "INSERT INTO izin_online (tipe, ref_id, tanggal_mulai, tanggal_selesai, jenis, alasan, status_approval, disetujui_oleh)
             VALUES ('siswa', ?, ?, ?, ?, ?, 'DISETUJUI', ?)"
        )->execute([$siswaId, $tanggal, $tanggal, $jenis, $alasan, $guru['nama_guru']]);

        // Kirim notif WA ke ortu
        $stS = $pdo->prepare("SELECT s.nama_siswa, s.no_wa_ortu, s.nama_ortu, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.id=?");
        $stS->execute([$siswaId]);
        $sw = $stS->fetch();
        if ($sw && !empty($sw['no_wa_ortu'])) {
            $msg = "[{$settings['nama_sekolah']}] Info Kehadiran: Ananda *{$sw['nama_siswa']}* ({$sw['nama_kelas']}) tercatat *$jenis* pada $tanggal oleh {$guru['nama_guru']}. Keterangan: $alasan";
            queueAndSendWhatsApp($sw['no_wa_ortu'], $sw['nama_ortu'] ?: $sw['nama_siswa'], $msg, 'IZIN');
        }

        $flashSuccess = "Status $jenis siswa berhasil disimpan dan dinotifikasikan.";
    } else {
        $flashError = 'Pilih siswa dan isi keterangan izin/sakit terlebih dahulu.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve_izin') {
    $izinId = (int)($_POST['izin_id'] ?? 0);
    $decision = ($_POST['decision'] ?? '') === 'DISETUJUI' ? 'DISETUJUI' : 'DITOLAK';
    $res = processIzinApproval($izinId, $decision, $guru['nama_guru']);
    if ($res['success']) {
        $flashSuccess = $res['message'];
    } else {
        $flashError = $res['message'];
    }
}

// Presensi guru hari ini & riwayat 14 hari
$stmtToday = $pdo->prepare("SELECT * FROM presensi WHERE tipe='guru' AND ref_id=? AND tanggal=? LIMIT 1");
$stmtToday->execute([$guruId, $today]);
$presensiHariIni = $stmtToday->fetch();

$stmtHist = $pdo->prepare("SELECT * FROM presensi WHERE tipe='guru' AND ref_id=? ORDER BY tanggal DESC LIMIT 15");
$stmtHist->execute([$guruId]);
$riwayatGuru = $stmtHist->fetchAll();

// Data Kelas & Rekap Kehadiran Siswa per Kelas hari ini
$kelasList = $pdo->query("SELECT * FROM kelas ORDER BY nama_kelas ASC")->fetchAll();
$selectedKelas = (int)($_GET['kelas_id'] ?? ($kelasList[0]['id'] ?? 0));
$selectedTgl = $_GET['tanggal'] ?? $today;

$rekapPerKelas = $pdo->query(
    "SELECT k.id, k.nama_kelas, k.jurusan,
        COUNT(s.id) AS total_siswa,
        SUM(CASE WHEN p.status = 'HADIR' THEN 1 ELSE 0 END) AS hadir,
        SUM(CASE WHEN p.status = 'TELAT' THEN 1 ELSE 0 END) AS telat,
        SUM(CASE WHEN p.status IN ('IZIN','SAKIT') THEN 1 ELSE 0 END) AS izin_sakit
     FROM kelas k
     LEFT JOIN siswa s ON s.kelas_id = k.id AND s.is_active = 1
     LEFT JOIN presensi p ON p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal = " . $pdo->quote($selectedTgl) . "
     GROUP BY k.id, k.nama_kelas, k.jurusan
     ORDER BY k.nama_kelas ASC"
)->fetchAll();

// Detail siswa di kelas terpilih
$siswaKelas = [];
if ($selectedKelas > 0) {
    $stDet = $pdo->prepare(
        "SELECT s.id, s.nisn, s.nama_siswa, p.jam_masuk, p.jam_pulang, p.status, p.keterangan
         FROM siswa s
         LEFT JOIN presensi p ON p.tipe='siswa' AND p.ref_id=s.id AND p.tanggal=?
         WHERE s.kelas_id=? AND s.is_active=1
         ORDER BY s.nama_siswa ASC"
    );
    $stDet->execute([$selectedTgl, $selectedKelas]);
    $siswaKelas = $stDet->fetchAll();
}

$allSiswa = $pdo->query("SELECT s.id, s.nama_siswa, s.nisn, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.is_active=1 ORDER BY k.nama_kelas, s.nama_siswa")->fetchAll();

// Daftar pengajuan izin online siswa (untuk disetujui/ditolak oleh Guru / Wali Kelas)
$stIzinList = $pdo->prepare(
    "SELECT i.*, s.nama_siswa, s.nisn, k.nama_kelas, k.wali_kelas_id
     FROM izin_online i
     JOIN siswa s ON i.tipe='siswa' AND s.id=i.ref_id
     LEFT JOIN kelas k ON k.id=s.kelas_id
     ORDER BY CASE i.status_approval WHEN 'PENDING' THEN 1 WHEN 'DISETUJUI' THEN 2 WHEN 'DITOLAK' THEN 3 ELSE 4 END, CASE WHEN k.wali_kelas_id = ? THEN 0 ELSE 1 END, i.id DESC
     LIMIT 15"
);
$stIzinList->execute([$guruId]);
$izinMasukList = $stIzinList->fetchAll();
$pendingGuruIzin = count(array_filter($izinMasukList, static fn($x) => $x['status_approval'] === 'PENDING'));

$pageTitle = 'Dashboard Guru';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Navbar Guru -->
<nav class="bg-white border-b border-slate-200/80 sticky top-0 z-40 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <?php $logoUrl = getSchoolLogoUrl($settings); ?>
        <div class="flex items-center gap-3">
            <?php if ($logoUrl): ?>
                <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center overflow-hidden shadow-sm">
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain p-0.5">
                </div>
            <?php else: ?>
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-700 text-white flex items-center justify-center shadow-md">
                    <i class="fa-solid fa-chalkboard-user text-lg"></i>
                </div>
            <?php endif; ?>
            <div>
                <div class="text-base font-extrabold text-slate-800 uppercase"><?= e($settings['nama_sekolah']) ?></div>
                <div class="text-[11px] font-semibold text-blue-600">Portal Guru &amp; Wali Kelas</div>
            </div>
        </div>
        <div class="flex items-center gap-4">
            <div class="hidden sm:block text-right">
                <div class="live-clock font-mono font-extrabold text-blue-600 text-base"><?= date('H.i.s') ?></div>
                <div class="text-[11px] text-slate-400"><?= e(formatTanggalIndo()) ?></div>
            </div>
            <a href="logout.php" onclick="return confirm('Keluar dari portal guru?')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 transition">
                <i class="fa-solid fa-right-from-bracket mr-1"></i>Keluar
            </a>
        </div>
    </div>
</nav>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <?php if ($flashSuccess): ?>
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2">
            <i class="fa-solid fa-circle-check"></i><span><?= e($flashSuccess) ?></span>
        </div>
    <?php endif; ?>
    <?php if ($flashError): ?>
        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-2xl text-sm font-semibold flex items-center gap-2">
            <i class="fa-solid fa-circle-xmark"></i><span><?= e($flashError) ?></span>
        </div>
    <?php endif; ?>

    <!-- Profil Guru & Status Presensi Hari Ini -->
    <section class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row items-start sm:items-center gap-5">
            <?= renderAvatar($guru['nama_guru'], $guru['foto'], 'w-20 h-20 text-xl', 'bg-blue-100 text-blue-700') ?>
            <div class="flex-1 space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-800"><?= e($guru['nama_guru']) ?></h1>
                    <span class="px-3 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200"><?= e($guru['jabatan']) ?></span>
                </div>
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500 font-medium pt-1">
                    <span><i class="fa-solid fa-id-badge text-blue-500 mr-1.5"></i>NIP: <strong class="text-slate-700"><?= e($guru['nip']) ?></strong></span>
                    <span><i class="fa-solid fa-wifi text-cyan-500 mr-1.5"></i>RFID: <strong class="text-slate-700"><?= e($guru['uid_rfid'] ?: '-') ?></strong></span>
                    <span><i class="fa-brands fa-whatsapp text-emerald-500 mr-1.5"></i><?= e($guru['no_wa'] ?: '-') ?></span>
                    <span><i class="fa-solid fa-wallet text-emerald-600 mr-1.5"></i>Saldo E-Kantin: <strong class="text-emerald-600"><?= formatRupiah($guru['saldo_ekantin'] ?? 0) ?></strong></span>
                    <span>
                        <?php if ((int)$guru['status_biometrik'] === 1): ?>
                            <span class="text-emerald-600 font-bold"><i class="fa-solid fa-face-smile mr-1"></i>Biometrik Terdaftar</span>
                        <?php else: ?>
                            <span class="text-rose-500 font-bold"><i class="fa-solid fa-face-meh mr-1"></i>Biometrik Belum Terdaftar</span>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="bg-gradient-to-br from-[#2563EB] to-indigo-700 rounded-2xl p-6 text-white shadow-lg shadow-blue-600/20 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold uppercase tracking-wider text-blue-100">Presensi Saya Hari Ini</span>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-white/20">
                    <?= e($presensiHariIni['status'] ?? 'BELUM ABSEN') ?>
                </span>
            </div>
            <div class="grid grid-cols-2 gap-4 my-3">
                <div class="bg-white/10 rounded-xl p-3">
                    <div class="text-[11px] text-blue-100">Jam Masuk</div>
                    <div class="text-xl font-extrabold font-mono mt-0.5"><?= $presensiHariIni && $presensiHariIni['jam_masuk'] ? e(substr($presensiHariIni['jam_masuk'], 0, 5)) : '--:--' ?></div>
                </div>
                <div class="bg-white/10 rounded-xl p-3">
                    <div class="text-[11px] text-blue-100">Jam Pulang</div>
                    <div class="text-xl font-extrabold font-mono mt-0.5"><?= $presensiHariIni && $presensiHariIni['jam_pulang'] ? e(substr($presensiHariIni['jam_pulang'], 0, 5)) : '--:--' ?></div>
                </div>
            </div>
            <div class="text-[11px] text-blue-100">Metode: <?= e($presensiHariIni['metode_masuk'] ?? 'Menunggu Tap') ?></div>
        </div>
    </section>

    <!-- Rekap Kehadiran Siswa Per Kelas -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-5">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <div>
                <h2 class="text-lg font-extrabold text-slate-800">Rekap Kehadiran Siswa per Kelas</h2>
                <p class="text-xs text-slate-400">Ringkasan status hadir, telat, izin/sakit, dan belum absen tiap kelas</p>
            </div>
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <select name="kelas_id" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-slate-50 focus:outline-none focus:border-blue-500">
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= (int)$k['id'] ?>" <?= (int)$k['id'] === $selectedKelas ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="tanggal" value="<?= e($selectedTgl) ?>" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-slate-50">
                <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition">
                    <i class="fa-solid fa-filter mr-1"></i>Tampilkan
                </button>
            </form>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            <?php foreach ($rekapPerKelas as $rk):
                $belum = max(0, (int)$rk['total_siswa'] - ((int)$rk['hadir'] + (int)$rk['telat'] + (int)$rk['izin_sakit']));
                $isSel = ((int)$rk['id'] === $selectedKelas);
            ?>
                <a href="?kelas_id=<?= (int)$rk['id'] ?>&tanggal=<?= e($selectedTgl) ?>"
                    class="p-4 rounded-2xl border transition <?= $isSel ? 'border-blue-500 bg-blue-50/60 shadow-sm' : 'border-slate-100 bg-slate-50/50 hover:bg-white' ?>">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-extrabold text-slate-800"><?= e($rk['nama_kelas']) ?></span>
                        <span class="text-[11px] font-bold text-slate-500"><?= (int)$rk['total_siswa'] ?> Siswa</span>
                    </div>
                    <div class="mt-2.5 flex items-center gap-2 text-[11px] font-bold flex-wrap">
                        <span class="text-emerald-600">H: <?= (int)$rk['hadir'] ?></span>
                        <span class="text-amber-600">T: <?= (int)$rk['telat'] ?></span>
                        <span class="text-blue-600">I/S: <?= (int)$rk['izin_sakit'] ?></span>
                        <span class="text-rose-600">B: <?= $belum ?></span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Tabel Detail Kelas Terpilih -->
        <div class="overflow-x-auto rounded-xl border border-slate-100">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-bold">
                    <tr>
                        <th class="px-4 py-3">No</th>
                        <th class="px-4 py-3">NISN &amp; Nama Siswa</th>
                        <th class="px-4 py-3">Masuk</th>
                        <th class="px-4 py-3">Pulang</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($siswaKelas)): ?>
                        <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Tidak ada data siswa di kelas ini.</td></tr>
                    <?php else: foreach ($siswaKelas as $idx => $sk):
                        $st = $sk['status'] ?? 'BELUM ABSEN';
                        $badge = match($st) {
                            'HADIR' => 'bg-emerald-100 text-emerald-700',
                            'TELAT' => 'bg-amber-100 text-amber-700',
                            'IZIN', 'SAKIT' => 'bg-blue-100 text-blue-700',
                            'ALPHA' => 'bg-rose-100 text-rose-700',
                            default => 'bg-slate-100 text-slate-500',
                        };
                    ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-4 py-3 font-semibold text-slate-500"><?= $idx + 1 ?></td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800"><?= e($sk['nama_siswa']) ?></div>
                                <div class="text-xs text-slate-400"><?= e($sk['nisn']) ?></div>
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-blue-600"><?= $sk['jam_masuk'] ? e(substr($sk['jam_masuk'], 0, 5)) : '-' ?></td>
                            <td class="px-4 py-3 font-mono font-bold text-blue-600"><?= $sk['jam_pulang'] ? e(substr($sk['jam_pulang'], 0, 5)) : '-' ?></td>
                            <td class="px-4 py-3"><span class="px-2.5 py-1 rounded-full text-[11px] font-extrabold <?= $badge ?>"><?= e($st) ?></span></td>
                            <td class="px-4 py-3 text-xs text-slate-500"><?= e($sk['keterangan'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Grid Bawah: Riwayat Presensi Pribadi Guru & Input Izin/Sakit Siswa -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Riwayat Presensi Guru -->
        <div class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Riwayat Presensi Pribadi</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-bold">
                        <tr>
                            <th class="px-4 py-2.5">Tanggal</th>
                            <th class="px-4 py-2.5">Masuk</th>
                            <th class="px-4 py-2.5">Pulang</th>
                            <th class="px-4 py-2.5">Metode</th>
                            <th class="px-4 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($riwayatGuru)): ?>
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada riwayat presensi.</td></tr>
                        <?php else: foreach ($riwayatGuru as $rg):
                            $bg = $rg['status'] === 'HADIR' ? 'bg-emerald-100 text-emerald-700' : ($rg['status'] === 'TELAT' ? 'bg-amber-100 text-amber-700' : 'bg-blue-100 text-blue-700');
                        ?>
                            <tr>
                                <td class="px-4 py-2.5 font-semibold text-slate-700"><?= e(date('d M Y', strtotime($rg['tanggal']))) ?></td>
                                <td class="px-4 py-2.5 font-mono font-bold text-blue-600"><?= $rg['jam_masuk'] ? e(substr($rg['jam_masuk'], 0, 5)) : '-' ?></td>
                                <td class="px-4 py-2.5 font-mono font-bold text-blue-600"><?= $rg['jam_pulang'] ? e(substr($rg['jam_pulang'], 0, 5)) : '-' ?></td>
                                <td class="px-4 py-2.5 text-xs font-semibold text-slate-500"><?= e($rg['metode_masuk'] ?? '-') ?></td>
                                <td class="px-4 py-2.5"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $bg ?>"><?= e($rg['status']) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Form Input Izin / Sakit Siswa -->
        <div class="lg:col-span-5 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-1">Input Izin / Sakit Siswa</h2>
            <p class="text-xs text-slate-400 mb-4">Catat ketidakhadiran siswa secara langsung &amp; kirim notifikasi WA ke orang tua.</p>

            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="input_izin">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Pilih Siswa</label>
                    <select name="siswa_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500">
                        <option value="">-- Pilih Siswa --</option>
                        <?php foreach ($allSiswa as $as): ?>
                            <option value="<?= (int)$as['id'] ?>">[<?= e($as['nama_kelas']) ?>] <?= e($as['nama_siswa']) ?> (<?= e($as['nisn']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Tanggal</label>
                        <input type="date" name="tanggal" value="<?= e($today) ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Jenis</label>
                        <select name="jenis" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                            <option value="IZIN">IZIN</option>
                            <option value="SAKIT">SAKIT</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Alasan / Keterangan</label>
                    <textarea name="alasan" rows="3" required placeholder="Contoh: Sakit demam, surat keterangan orang tua diterima."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500"></textarea>
                </div>

                <button type="submit" class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow-md shadow-blue-600/20 transition">
                    <i class="fa-solid fa-paper-plane mr-1.5"></i>Simpan Izin / Sakit
                </button>
            </form>
        </div>
    </section>

    <!-- Persetujuan Pengajuan Izin / Sakit Online Siswa (Wali Kelas / Guru) -->
    <section id="approval-izin" class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-base font-extrabold text-slate-800">Persetujuan Izin / Sakit Online Siswa</h2>
                <p class="text-xs text-slate-400">Setujui atau tolak pengajuan izin/sakit yang dikirim dari portal Siswa / Orang Tua.</p>
            </div>
            <span class="px-3 py-1 rounded-full text-xs font-extrabold <?= $pendingGuruIzin > 0 ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' ?>">
                <?= $pendingGuruIzin ?> Menunggu Persetujuan
            </span>
        </div>

        <div class="space-y-3 max-h-96 overflow-y-auto custom-scrollbar">
            <?php if (empty($izinMasukList)): ?>
                <p class="text-xs text-slate-400 text-center py-6">Belum ada pengajuan izin/sakit online dari siswa.</p>
            <?php else: foreach ($izinMasukList as $iz):
                $stB = $iz['status_approval'] === 'DISETUJUI' ? 'bg-emerald-100 text-emerald-700' : ($iz['status_approval'] === 'DITOLAK' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                $isWali = ((int)($iz['wali_kelas_id'] ?? 0) === $guruId);
            ?>
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-bold text-slate-800 text-sm"><?= e($iz['nama_siswa']) ?></span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700"><?= e($iz['nama_kelas'] ?? '-') ?></span>
                            <?php if ($isWali): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-700">Kelas Wali Anda</span>
                            <?php endif; ?>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $stB ?>"><?= e($iz['status_approval']) ?></span>
                        </div>
                        <div class="text-xs font-semibold text-slate-600">
                            <?= e($iz['jenis']) ?> &bull; <?= e($iz['tanggal_mulai']) ?> s/d <?= e($iz['tanggal_selesai']) ?>
                        </div>
                        <p class="text-xs text-slate-500"><?= e($iz['alasan']) ?></p>
                        <?= renderIzinLampiranButton($iz['lampiran'] ?? null, $iz['nama_siswa'] . ' - ' . $iz['jenis']) ?>
                    </div>

                    <?php if ($iz['status_approval'] === 'PENDING'): ?>
                        <div class="flex items-center gap-2 shrink-0">
                            <form method="POST">
                                <input type="hidden" name="action" value="approve_izin">
                                <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                <input type="hidden" name="decision" value="DISETUJUI">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm">
                                    <i class="fa-solid fa-check mr-1"></i>Setujui
                                </button>
                            </form>
                            <form method="POST">
                                <input type="hidden" name="action" value="approve_izin">
                                <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                <input type="hidden" name="decision" value="DITOLAK">
                                <button type="submit" class="px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm">
                                    <i class="fa-solid fa-xmark mr-1"></i>Tolak
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

