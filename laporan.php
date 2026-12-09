<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$pdo = getDB();
$settings = getSettings();

$tipe    = ($_GET['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
$mode    = in_array($_GET['mode'] ?? '', ['HARIAN', 'BULANAN', 'RENTANG'], true) ? $_GET['mode'] : 'HARIAN';
$q       = trim($_GET['q'] ?? '');
$kelasId = (int)($_GET['kelas_id'] ?? 0);
$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$bulan   = $_GET['bulan'] ?? date('Y-m');
$tglAkhir = $_GET['tanggal_akhir'] ?? $tanggal;
$bulananView = ($_GET['view'] ?? 'rekap') === 'log' ? 'log' : 'rekap';
$exportType = $_GET['export'] ?? '';
$export  = $exportType === 'excel';
$isRekapBulanan = ($mode === 'BULANAN' && $bulananView === 'rekap');

$kelasList = $pdo->query("SELECT * FROM kelas ORDER BY nama_kelas ASC")->fetchAll();

// Query Data Laporan
$rows = [];
if ($mode === 'HARIAN') {
    $badgeTanggal = date('d M Y', strtotime($tanggal));
    if ($tipe === 'siswa') {
        $where = ["s.is_active = 1"];
        $params = [$tanggal];
        if ($kelasId > 0) {
            $where[] = "s.kelas_id = ?";
            $params[] = $kelasId;
        }
        if ($q !== '') {
            $where[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like);
        }
        $sql = "SELECT s.id, s.nama_siswa AS nama, s.nisn AS kode, k.nama_kelas AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, COALESCE(p.status, 'ALPHA') AS status
                FROM siswa s
                LEFT JOIN kelas k ON k.id = s.kelas_id
                LEFT JOIN presensi p ON p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal = ?
                WHERE " . implode(' AND ', $where) . "
                ORDER BY k.nama_kelas ASC, s.nama_siswa ASC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
    } else {
        $where = ["g.is_active = 1"];
        $params = [$tanggal];
        if ($q !== '') {
            $where[] = "(g.nama_guru LIKE ? OR g.nip LIKE ? OR g.jabatan LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like, $like);
        }
        $sql = "SELECT g.id, g.nama_guru AS nama, g.nip AS kode, g.jabatan AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, COALESCE(p.status, 'ALPHA') AS status
                FROM guru g
                LEFT JOIN presensi p ON p.tipe = 'guru' AND p.ref_id = g.id AND p.tanggal = ?
                WHERE " . implode(' AND ', $where) . "
                ORDER BY g.id ASC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
    }
} elseif ($mode === 'BULANAN') {
    $badgeTanggal = date('F Y', strtotime($bulan . '-01'));
    $ym = explode('-', $bulan);
    $yr = (int)($ym[0] ?? date('Y'));
    $mo = (int)($ym[1] ?? date('m'));
    $blnMulai = sprintf('%04d-%02d-01', $yr, $mo);
    $blnAkhir = date('Y-m-t', strtotime($blnMulai));

    if ($bulananView === 'rekap') {
        if ($tipe === 'siswa') {
            $where = ["s.is_active = 1"];
            $params = [$blnMulai, $blnAkhir];
            if ($kelasId > 0) {
                $where[] = "s.kelas_id = ?";
                $params[] = $kelasId;
            }
            if ($q !== '') {
                $where[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ?)";
                $like = "%$q%";
                array_push($params, $like, $like);
            }
            $sql = "SELECT s.id, s.nama_siswa AS nama, s.nisn AS kode, k.nama_kelas AS sub,
                           SUM(CASE WHEN p.status = 'HADIR' AND LOWER(COALESCE(p.keterangan,'')) NOT LIKE '%bolos%' THEN 1 ELSE 0 END) AS hadir,
                           SUM(CASE WHEN p.status = 'TELAT' AND LOWER(COALESCE(p.keterangan,'')) NOT LIKE '%bolos%' THEN 1 ELSE 0 END) AS telat,
                           SUM(CASE WHEN p.status IN ('IZIN','SAKIT') THEN 1 ELSE 0 END) AS izin_sakit,
                           SUM(CASE WHEN LOWER(COALESCE(p.keterangan,'')) LIKE '%bolos%' THEN 1 ELSE 0 END) AS bolos,
                           SUM(CASE WHEN p.status = 'ALPHA' THEN 1 ELSE 0 END) AS alpha
                    FROM siswa s
                    LEFT JOIN kelas k ON k.id = s.kelas_id
                    LEFT JOIN presensi p ON p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal BETWEEN ? AND ?
                    WHERE " . implode(' AND ', $where) . "
                    GROUP BY s.id, s.nama_siswa, s.nisn, k.nama_kelas
                    ORDER BY s.nama_siswa ASC, k.nama_kelas ASC";
        } else {
            $where = ["g.is_active = 1"];
            $params = [$blnMulai, $blnAkhir];
            if ($q !== '') {
                $where[] = "(g.nama_guru LIKE ? OR g.nip LIKE ? OR g.jabatan LIKE ?)";
                $like = "%$q%";
                array_push($params, $like, $like, $like);
            }
            $sql = "SELECT g.id, g.nama_guru AS nama, g.nip AS kode, g.jabatan AS sub,
                           SUM(CASE WHEN p.status = 'HADIR' AND LOWER(COALESCE(p.keterangan,'')) NOT LIKE '%bolos%' THEN 1 ELSE 0 END) AS hadir,
                           SUM(CASE WHEN p.status = 'TELAT' AND LOWER(COALESCE(p.keterangan,'')) NOT LIKE '%bolos%' THEN 1 ELSE 0 END) AS telat,
                           SUM(CASE WHEN p.status IN ('IZIN','SAKIT') THEN 1 ELSE 0 END) AS izin_sakit,
                           SUM(CASE WHEN LOWER(COALESCE(p.keterangan,'')) LIKE '%bolos%' THEN 1 ELSE 0 END) AS bolos,
                           SUM(CASE WHEN p.status = 'ALPHA' THEN 1 ELSE 0 END) AS alpha
                    FROM guru g
                    LEFT JOIN presensi p ON p.tipe = 'guru' AND p.ref_id = g.id AND p.tanggal BETWEEN ? AND ?
                    WHERE " . implode(' AND ', $where) . "
                    GROUP BY g.id, g.nama_guru, g.nip, g.jabatan
                    ORDER BY g.nama_guru ASC";
        }
    } elseif ($tipe === 'siswa') {
        $where = ["p.tipe = 'siswa'", "p.tanggal BETWEEN ? AND ?"];
        $params = [$blnMulai, $blnAkhir];
        if ($kelasId > 0) {
            $where[] = "s.kelas_id = ?";
            $params[] = $kelasId;
        }
        if ($q !== '') {
            $where[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like);
        }
        $sql = "SELECT s.nama_siswa AS nama, s.nisn AS kode, k.nama_kelas AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, p.status
                FROM presensi p
                JOIN siswa s ON s.id = p.ref_id
                LEFT JOIN kelas k ON k.id = s.kelas_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.tanggal DESC, k.nama_kelas ASC, s.nama_siswa ASC";
    } else {
        $where = ["p.tipe = 'guru'", "p.tanggal BETWEEN ? AND ?"];
        $params = [$blnMulai, $blnAkhir];
        if ($q !== '') {
            $where[] = "(g.nama_guru LIKE ? OR g.nip LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like);
        }
        $sql = "SELECT g.nama_guru AS nama, g.nip AS kode, g.jabatan AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, p.status
                FROM presensi p
                JOIN guru g ON g.id = p.ref_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.tanggal DESC, g.nama_guru ASC";
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
} else {
    // RENTANG TANGGAL
    if ($tglAkhir < $tanggal) $tglAkhir = $tanggal;
    $badgeTanggal = date('d M Y', strtotime($tanggal)) . ' - ' . date('d M Y', strtotime($tglAkhir));

    if ($tipe === 'siswa') {
        $where = ["p.tipe = 'siswa'", "p.tanggal BETWEEN ? AND ?"];
        $params = [$tanggal, $tglAkhir];
        if ($kelasId > 0) {
            $where[] = "s.kelas_id = ?";
            $params[] = $kelasId;
        }
        if ($q !== '') {
            $where[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like);
        }
        $sql = "SELECT s.nama_siswa AS nama, s.nisn AS kode, k.nama_kelas AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, p.status
                FROM presensi p
                JOIN siswa s ON s.id = p.ref_id
                LEFT JOIN kelas k ON k.id = s.kelas_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.tanggal DESC, k.nama_kelas ASC, s.nama_siswa ASC";
    } else {
        $where = ["p.tipe = 'guru'", "p.tanggal BETWEEN ? AND ?"];
        $params = [$tanggal, $tglAkhir];
        if ($q !== '') {
            $where[] = "(g.nama_guru LIKE ? OR g.nip LIKE ?)";
            $like = "%$q%";
            array_push($params, $like, $like);
        }
        $sql = "SELECT g.nama_guru AS nama, g.nip AS kode, g.jabatan AS sub,
                       p.tanggal, p.jam_masuk, p.jam_pulang, p.status
                FROM presensi p
                JOIN guru g ON g.id = p.ref_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.tanggal DESC, g.nama_guru ASC";
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
}

// Export Excel (.xls HTML Table format agar langsung rapi dibuka di Microsoft Excel)
if ($export) {
    $filename = ($isRekapBulanan ? 'rekap_bulanan_' : 'laporan_presensi_') . $tipe . '_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo '<meta charset="UTF-8">';
    echo '<h3>' . ($isRekapBulanan ? 'REKAP BULANAN PRESENSI ' : 'LAPORAN PRESENSI ') . strtoupper($tipe) . ' - ' . e($settings['nama_sekolah']) . ' (' . e($badgeTanggal) . ')</h3>';
    echo '<table border="1" cellpadding="6" cellspacing="0">';
    if ($isRekapBulanan) {
        echo '<thead><tr style="background:#2563EB;color:#ffffff;font-weight:bold;">
                <th>NO</th><th>NAMA</th><th>' . ($tipe === 'siswa' ? 'NISN' : 'NIP') . '</th>
                <th>' . ($tipe === 'siswa' ? 'KELAS' : 'JABATAN') . '</th><th>HADIR</th><th>TELAT</th><th>IZIN/SKT</th><th>BOLOS</th><th>ALPHA</th>
              </tr></thead><tbody>';
        foreach ($rows as $i => $r) {
            echo '<tr>
                    <td>' . ($i + 1) . '</td>
                    <td>' . e($r['nama']) . '</td>
                    <td>="' . e($r['kode']) . '"</td>
                    <td>' . e($r['sub']) . '</td>
                    <td>' . (int)$r['hadir'] . '</td>
                    <td>' . (int)$r['telat'] . '</td>
                    <td>' . (int)$r['izin_sakit'] . '</td>
                    <td>' . (int)$r['bolos'] . '</td>
                    <td>' . (int)$r['alpha'] . '</td>
                  </tr>';
        }
    } else {
        echo '<thead><tr style="background:#2563EB;color:#ffffff;font-weight:bold;">
                <th>NO</th><th>TANGGAL</th><th>NAMA</th><th>' . ($tipe === 'siswa' ? 'NISN' : 'NIP') . '</th>
                <th>' . ($tipe === 'siswa' ? 'KELAS' : 'JABATAN') . '</th><th>MASUK</th><th>PULANG</th><th>STATUS</th>
              </tr></thead><tbody>';
        foreach ($rows as $i => $r) {
            $tglShow = $r['tanggal'] ?: $tanggal;
            echo '<tr>
                    <td>' . ($i + 1) . '</td>
                    <td>' . e($tglShow) . '</td>
                    <td>' . e($r['nama']) . '</td>
                    <td>="' . e($r['kode']) . '"</td>
                    <td>' . e($r['sub']) . '</td>
                    <td>' . ($r['jam_masuk'] ? e(substr($r['jam_masuk'], 0, 5)) : '-') . '</td>
                    <td>' . ($r['jam_pulang'] ? e(substr($r['jam_pulang'], 0, 5)) : '-') . '</td>
                    <td>' . e($r['status']) . '</td>
                  </tr>';
        }
    }
    echo '</tbody></table>';
    exit;
}

// Mode Print / Fallback PDF A4 Resmi
if ($exportType === 'pdf') {
    $pageTitle = 'Cetak PDF Laporan Presensi';
    include __DIR__ . '/includes/header.php';
    ?>
    <div class="max-w-5xl mx-auto p-6 bg-white min-h-screen">
        <div class="no-print flex justify-between items-center mb-4 pb-3 border-b border-slate-200">
            <a href="laporan.php?<?= e(http_build_query(array_diff_key($_GET, ['export' => '']))) ?>" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">&larr; Kembali</a>
            <button type="button" onclick="window.print()" class="px-5 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold shadow">
                <i class="fa-solid fa-file-pdf mr-1.5"></i>Cetak / Simpan sebagai PDF
            </button>
        </div>
        <div class="border-b-2 border-slate-800 pb-4 mb-5 flex items-center justify-between">
            <div>
                <h1 class="text-xl font-extrabold uppercase text-slate-900"><?= e($settings['nama_sekolah']) ?></h1>
                <p class="text-xs text-slate-600"><?= e($settings['alamat_sekolah']) ?> &bull; Telp: <?= e($settings['telepon_sekolah']) ?></p>
            </div>
            <div class="text-right">
                <div class="text-sm font-extrabold uppercase text-blue-700"><?= $isRekapBulanan ? 'Rekap Bulanan ' : 'Laporan Presensi ' ?><?= e(strtoupper($tipe)) ?></div>
                <div class="text-xs font-semibold text-slate-500">Mode: <?= e($mode) ?> &bull; <?= e($badgeTanggal) ?></div>
            </div>
        </div>
        <table class="w-full text-xs border-collapse border border-slate-300">
            <thead>
                <tr class="bg-blue-600 text-white">
                    <th class="border border-slate-300 px-2.5 py-2 text-left">NO</th>
                    <?php if ($isRekapBulanan): ?>
                        <th class="border border-slate-300 px-2.5 py-2 text-left">NAMA</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-left"><?= $tipe === 'siswa' ? 'NISN' : 'NIP' ?></th>
                        <th class="border border-slate-300 px-2.5 py-2 text-left"><?= $tipe === 'siswa' ? 'KELAS' : 'JABATAN' ?></th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">HADIR</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">TELAT</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">IZIN/SKT</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">BOLOS</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">ALPHA</th>
                    <?php else: ?>
                        <th class="border border-slate-300 px-2.5 py-2 text-left">TANGGAL</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-left">NAMA</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-left"><?= $tipe === 'siswa' ? 'NISN' : 'NIP' ?></th>
                        <th class="border border-slate-300 px-2.5 py-2 text-left"><?= $tipe === 'siswa' ? 'KELAS' : 'JABATAN' ?></th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">MASUK</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">PULANG</th>
                        <th class="border border-slate-300 px-2.5 py-2 text-center">STATUS</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td class="border border-slate-300 px-2.5 py-1.5"><?= $i + 1 ?></td>
                        <?php if ($isRekapBulanan): ?>
                            <td class="border border-slate-300 px-2.5 py-1.5 font-semibold"><?= e($r['nama']) ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 font-mono"><?= e($r['kode']) ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5"><?= e($r['sub'] ?: '-') ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= (int)$r['hadir'] ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= (int)$r['telat'] ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= (int)$r['izin_sakit'] ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= (int)$r['bolos'] ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= (int)$r['alpha'] ?></td>
                        <?php else: ?>
                            <td class="border border-slate-300 px-2.5 py-1.5"><?= e($r['tanggal'] ?: $tanggal) ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 font-semibold"><?= e($r['nama']) ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 font-mono"><?= e($r['kode']) ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5"><?= e($r['sub'] ?: '-') ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-mono"><?= $r['jam_masuk'] ? e(substr($r['jam_masuk'], 0, 5)) : '-' ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-mono"><?= $r['jam_pulang'] ? e(substr($r['jam_pulang'], 0, 5)) : '-' ?></td>
                            <td class="border border-slate-300 px-2.5 py-1.5 text-center font-bold"><?= e($r['status']) ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
    </body></html>
    <?php
    exit;
}

$pageTitle = 'Laporan Presensi';
$activeMenu = 'laporan';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Panel Filter Laporan (Kartu Putih Atas) -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
        <div class="flex items-center justify-between mb-4">
            <div>
                <h1 class="text-xl font-extrabold text-[#2563EB]">Laporan Presensi Digital</h1>
                <p class="text-xs text-slate-400 font-medium">Filter laporan harian, bulanan, atau rentang tanggal untuk Siswa dan Guru</p>
            </div>
        </div>

        <form method="GET" id="filterLaporanForm" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="view" value="<?= e($bulananView) ?>">
            <!-- 1. TIPE -->
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">TIPE</label>
                <select name="tipe" id="filterTipe" onchange="toggleKelasField()"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500">
                    <option value="siswa" <?= $tipe === 'siswa' ? 'selected' : '' ?>>Siswa</option>
                    <option value="guru" <?= $tipe === 'guru' ? 'selected' : '' ?>>Guru</option>
                </select>
            </div>

            <!-- 2. MODE -->
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">MODE</label>
                <select name="mode" id="filterMode" onchange="toggleModeInputs()"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500">
                    <option value="HARIAN" <?= $mode === 'HARIAN' ? 'selected' : '' ?>>HARIAN</option>
                    <option value="BULANAN" <?= $mode === 'BULANAN' ? 'selected' : '' ?>>BULANAN</option>
                    <option value="RENTANG" <?= $mode === 'RENTANG' ? 'selected' : '' ?>>RENTANG TANGGAL</option>
                </select>
            </div>

            <!-- 3. PENCARIAN -->
            <div class="lg:col-span-3">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">PENCARIAN</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari..."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-medium focus:outline-none focus:border-blue-500">
            </div>

            <!-- 4. KELAS -->
            <div class="lg:col-span-2" id="wrapKelas">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">KELAS</label>
                <select name="kelas_id" id="filterKelas"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold text-slate-700 focus:outline-none focus:border-blue-500">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= (int)$k['id'] ?>" <?= (int)$k['id'] === $kelasId ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 5. TANGGAL -->
            <div class="lg:col-span-2" id="wrapTanggalHarian">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5" id="labelTanggal">TANGGAL</label>
                <input type="date" name="tanggal" value="<?= e($tanggal) ?>"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-700 focus:outline-none focus:border-blue-500">
            </div>

            <div class="lg:col-span-2 hidden" id="wrapBulan">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">BULAN</label>
                <input type="month" name="bulan" value="<?= e($bulan) ?>"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-700">
            </div>

            <div class="lg:col-span-2 hidden" id="wrapTanggalAkhir">
                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">SAMPAI TANGGAL</label>
                <input type="date" name="tanggal_akhir" value="<?= e($tglAkhir) ?>"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold text-slate-700">
            </div>

            <!-- 6. Tombol Biru Ikon Filter -->
            <div class="lg:col-span-1 flex justify-end">
                <button type="submit" title="Terapkan Filter"
                    class="w-full h-[42px] rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white font-bold shadow-md shadow-blue-600/25 transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-filter"></i>
                    <span class="lg:hidden text-xs">Muat Data</span>
                </button>
            </div>
        </form>
    </section>

    <!-- Panel Tabel Hasil Laporan (Kartu Putih Bawah) -->
    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <!-- Header -->
        <div class="p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-extrabold bg-sky-100 text-sky-700 border border-sky-200">
                    <i class="fa-regular fa-calendar"></i>
                    <?= e($badgeTanggal) ?>
                </span>
                <span class="text-xs font-bold text-slate-400">Total <?= count($rows) ?> baris</span>

                <?php if ($mode === 'BULANAN'):
                    $rekapTabUrl = 'laporan.php?' . http_build_query([
                        'tipe' => $tipe, 'mode' => 'BULANAN', 'q' => $q, 'kelas_id' => $kelasId, 'bulan' => $bulan, 'view' => 'rekap',
                    ]);
                    $logTabUrl = 'laporan.php?' . http_build_query([
                        'tipe' => $tipe, 'mode' => 'BULANAN', 'q' => $q, 'kelas_id' => $kelasId, 'bulan' => $bulan, 'view' => 'log',
                    ]);
                ?>
                    <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80 ml-1">
                        <a href="<?= e($rekapTabUrl) ?>"
                            class="px-3 py-1 rounded-lg text-xs font-extrabold transition <?= $isRekapBulanan ? 'bg-[#2563EB] text-white shadow-sm' : 'text-slate-600 hover:text-blue-600' ?>">
                            Rekap Bulanan
                        </a>
                        <a href="<?= e($logTabUrl) ?>"
                            class="px-3 py-1 rounded-lg text-xs font-extrabold transition <?= !$isRekapBulanan ? 'bg-[#2563EB] text-white shadow-sm' : 'text-slate-600 hover:text-blue-600' ?>">
                            Log Harian
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <?php
            $baseQuery = [
                'tipe'          => $tipe,
                'mode'          => $mode,
                'q'             => $q,
                'kelas_id'      => $kelasId,
                'tanggal'       => $tanggal,
                'bulan'         => $bulan,
                'tanggal_akhir' => $tglAkhir,
                'view'          => $bulananView,
            ];
            $exportExcelUrl = 'laporan.php?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']));
            $exportPdfUrl   = 'laporan.php?' . http_build_query(array_merge($baseQuery, ['export' => 'pdf']));
            ?>
            <div class="flex flex-wrap items-center gap-2">
                <a href="<?= e($exportExcelUrl) ?>"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-md shadow-emerald-600/20 transition">
                    <i class="fa-solid fa-file-excel text-sm"></i>
                    <span>Export Excel</span>
                </a>
                <button type="button" onclick="exportLaporanPDF()"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold shadow-md shadow-rose-600/20 transition">
                    <i class="fa-solid fa-file-pdf text-sm"></i>
                    <span>Export PDF</span>
                </button>
            </div>
        </div>

        <!-- Tabel -->
        <div class="overflow-x-auto">
            <?php if ($isRekapBulanan): ?>
                <table class="w-full text-sm text-left">
                    <thead class="bg-blue-50/70 text-[11px] uppercase tracking-wider font-extrabold border-b border-slate-100">
                        <tr>
                            <th class="px-6 py-4 text-[#2563EB]"><?= $tipe === 'siswa' ? 'IDENTITAS SISWA' : 'IDENTITAS GURU' ?></th>
                            <th class="px-5 py-4 text-center text-emerald-700 w-24">HADIR</th>
                            <th class="px-5 py-4 text-center text-amber-600 w-24">TELAT</th>
                            <th class="px-5 py-4 text-center text-sky-600 w-28">IZIN/SKT</th>
                            <th class="px-5 py-4 text-center text-slate-800 w-24">BOLOS</th>
                            <th class="px-5 py-4 text-center text-rose-600 w-24">ALPHA</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="6" class="px-6 py-10 text-center text-slate-400">Tidak ada data rekap bulanan untuk filter ini.</td></tr>
                        <?php else: foreach ($rows as $r): ?>
                            <tr class="hover:bg-blue-50/25 transition">
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-slate-800 text-[14px]"><?= e($r['nama']) ?></div>
                                    <div class="text-xs text-slate-400 font-medium mt-0.5">
                                        <?= e($r['kode']) ?> &bull; <?= e($r['sub'] ?: '-') ?>
                                    </div>
                                </td>
                                <td class="px-5 py-4 text-center font-bold text-emerald-600 text-[15px]"><?= (int)$r['hadir'] ?></td>
                                <td class="px-5 py-4 text-center font-bold text-amber-500 text-[15px]"><?= (int)$r['telat'] ?></td>
                                <td class="px-5 py-4 text-center font-bold text-sky-500 text-[15px]"><?= (int)$r['izin_sakit'] ?></td>
                                <td class="px-5 py-4 text-center font-bold text-[#78350F] text-[15px]"><?= (int)$r['bolos'] ?></td>
                                <td class="px-5 py-4 text-center font-bold text-rose-500 text-[15px]"><?= (int)$r['alpha'] ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50/90 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold border-b border-slate-100">
                        <tr>
                            <th class="px-5 py-3.5 w-16">NO</th>
                            <th class="px-5 py-3.5"><?= $tipe === 'siswa' ? 'IDENTITAS SISWA' : 'IDENTITAS GURU' ?></th>
                            <?php if ($mode !== 'HARIAN'): ?>
                                <th class="px-5 py-3.5">TANGGAL</th>
                            <?php endif; ?>
                            <th class="px-5 py-3.5">MASUK</th>
                            <th class="px-5 py-3.5">PULANG</th>
                            <th class="px-5 py-3.5 text-center">STATUS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="<?= $mode !== 'HARIAN' ? 6 : 5 ?>" class="px-6 py-10 text-center text-slate-400">Tidak ada data presensi untuk filter ini.</td></tr>
                        <?php else: foreach ($rows as $idx => $r):
                            $statusBadge = match($r['status']) {
                                'HADIR' => 'bg-emerald-500 text-white',
                                'TELAT' => 'bg-amber-500 text-white',
                                'ALPHA' => 'bg-rose-500 text-white',
                                'IZIN', 'SAKIT' => 'bg-blue-500 text-white',
                                default => 'bg-slate-400 text-white',
                            };
                        ?>
                            <tr class="hover:bg-blue-50/30 transition">
                                <td class="px-5 py-3.5 font-bold text-slate-500"><?= $idx + 1 ?></td>
                                <td class="px-5 py-3.5">
                                    <div class="font-bold text-slate-800"><?= e($r['nama']) ?></div>
                                    <div class="text-xs text-slate-400 font-medium mt-0.5">
                                        <?= e($r['kode']) ?> &bull; <span class="text-slate-600 font-semibold"><?= e($r['sub'] ?: '-') ?></span>
                                    </div>
                                </td>
                                <?php if ($mode !== 'HARIAN'): ?>
                                    <td class="px-5 py-3.5 text-xs font-semibold text-slate-600">
                                        <?= $r['tanggal'] ? e(date('d M Y', strtotime($r['tanggal']))) : '-' ?>
                                    </td>
                                <?php endif; ?>
                                <td class="px-5 py-3.5 font-mono font-extrabold text-[#2563EB]">
                                    <?= $r['jam_masuk'] ? e(substr($r['jam_masuk'], 0, 5)) : '-' ?>
                                </td>
                                <td class="px-5 py-3.5 font-mono font-extrabold text-[#2563EB]">
                                    <?= $r['jam_pulang'] ? e(substr($r['jam_pulang'], 0, 5)) : '-' ?>
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    <span class="inline-flex items-center px-3.5 py-1 rounded-full text-[11px] font-extrabold tracking-wide shadow-sm <?= $statusBadge ?>">
                                        <?= e($r['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</main>

<script>
function toggleKelasField() {
    const tipe = document.getElementById('filterTipe').value;
    document.getElementById('filterKelas').disabled = (tipe === 'guru');
    document.getElementById('wrapKelas').classList.toggle('opacity-50', tipe === 'guru');
}

function toggleModeInputs() {
    const mode = document.getElementById('filterMode').value;
    const h = document.getElementById('wrapTanggalHarian');
    const b = document.getElementById('wrapBulan');
    const a = document.getElementById('wrapTanggalAkhir');
    const lbl = document.getElementById('labelTanggal');

    if (mode === 'HARIAN') {
        h.classList.remove('hidden');
        b.classList.add('hidden');
        a.classList.add('hidden');
        lbl.textContent = 'TANGGAL';
    } else if (mode === 'BULANAN') {
        h.classList.add('hidden');
        b.classList.remove('hidden');
        a.classList.add('hidden');
    } else {
        h.classList.remove('hidden');
        b.classList.add('hidden');
        a.classList.remove('hidden');
        lbl.textContent = 'DARI TANGGAL';
    }
}

toggleKelasField();
toggleModeInputs();

function exportLaporanPDF() {
    if (!window.jspdf || !window.jspdf.jsPDF) {
        window.open(<?= json_encode($exportPdfUrl) ?>, '_blank');
        return;
    }

    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
    const pageW = doc.internal.pageSize.getWidth();

    const sekolah = <?= json_encode((string)$settings['nama_sekolah']) ?>;
    const alamat  = <?= json_encode((string)($settings['alamat_sekolah'] ?? '')) ?>;
    const telp    = <?= json_encode((string)($settings['telepon_sekolah'] ?? '')) ?>;
    const tipeLbl = <?= json_encode(strtoupper($tipe)) ?>;
    const kodeLbl = <?= json_encode($tipe === 'siswa' ? 'NISN' : 'NIP') ?>;
    const subLbl  = <?= json_encode($tipe === 'siswa' ? 'KELAS' : 'JABATAN') ?>;
    const modeLbl = <?= json_encode($mode) ?>;
    const periode = <?= json_encode($badgeTanggal) ?>;
    const isRekap = <?= $isRekapBulanan ? 'true' : 'false' ?>;
    const rawRows = <?= json_encode(array_values(array_map(static function ($r) use ($tanggal, $isRekapBulanan) {
        if ($isRekapBulanan) {
            return [
                'nama'       => (string)$r['nama'],
                'kode'       => (string)$r['kode'],
                'sub'        => (string)($r['sub'] ?: '-'),
                'hadir'      => (int)$r['hadir'],
                'telat'      => (int)$r['telat'],
                'izin_sakit' => (int)$r['izin_sakit'],
                'bolos'      => (int)$r['bolos'],
                'alpha'      => (int)$r['alpha'],
            ];
        }
        return [
            'tanggal' => $r['tanggal'] ?: $tanggal,
            'nama'    => (string)$r['nama'],
            'kode'    => (string)$r['kode'],
            'sub'     => (string)($r['sub'] ?: '-'),
            'masuk'   => $r['jam_masuk'] ? substr((string)$r['jam_masuk'], 0, 5) : '-',
            'pulang'  => $r['jam_pulang'] ? substr((string)$r['jam_pulang'], 0, 5) : '-',
            'status'  => (string)$r['status'],
        ];
    }, $rows)), JSON_UNESCAPED_UNICODE) ?>;

    if (!rawRows.length) {
        showToast('Tidak ada data untuk diekspor ke PDF.', 'error');
        return;
    }

    // Header / Kop Laporan
    doc.setFillColor(37, 99, 235);
    doc.rect(14, 12, pageW - 28, 22, 'F');
    doc.setTextColor(255, 255, 255);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(13);
    doc.text(sekolah.toUpperCase(), 19, 20);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.5);
    doc.text(`${alamat}${telp ? ' | Telp: ' + telp : ''}`, 19, 25.5, { maxWidth: pageW - 95 });
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(10);
    doc.text(`${isRekap ? 'REKAP BULANAN' : 'LAPORAN PRESENSI'} ${tipeLbl}`, pageW - 19, 20, { align: 'right' });
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.5);
    doc.text(`Mode: ${modeLbl} | ${periode}`, pageW - 19, 25.5, { align: 'right' });

    if (isRekap) {
        const sum = rawRows.reduce((acc, r) => {
            acc.hadir += r.hadir; acc.telat += r.telat; acc.izin += r.izin_sakit; acc.bolos += r.bolos; acc.alpha += r.alpha;
            return acc;
        }, { hadir: 0, telat: 0, izin: 0, bolos: 0, alpha: 0 });
        doc.setTextColor(51, 65, 85);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text(
            `Total: ${rawRows.length} ${tipeLbl.toLowerCase()}   |   Hadir: ${sum.hadir}   |   Telat: ${sum.telat}   |   Izin/Skt: ${sum.izin}   |   Bolos: ${sum.bolos}   |   Alpha: ${sum.alpha}`,
            14,
            40
        );

        doc.autoTable({
            startY: 43,
            head: [['NO', 'NAMA', kodeLbl, subLbl, 'HADIR', 'TELAT', 'IZIN/SKT', 'BOLOS', 'ALPHA']],
            body: rawRows.map((r, i) => [String(i + 1), r.nama, r.kode, r.sub, String(r.hadir), String(r.telat), String(r.izin_sakit), String(r.bolos), String(r.alpha)]),
            theme: 'grid',
            styles: { fontSize: 8, cellPadding: 2.2, textColor: [30, 41, 59], valign: 'middle' },
            headStyles: { fillColor: [37, 99, 235], textColor: [255, 255, 255], fontStyle: 'bold', halign: 'center' },
            alternateRowStyles: { fillColor: [248, 250, 252] },
            columnStyles: {
                0: { halign: 'center', cellWidth: 10 },
                2: { cellWidth: 24 },
                4: { halign: 'center', cellWidth: 14, fontStyle: 'bold', textColor: [5, 150, 105] },
                5: { halign: 'center', cellWidth: 14, fontStyle: 'bold', textColor: [217, 119, 6] },
                6: { halign: 'center', cellWidth: 17, fontStyle: 'bold', textColor: [2, 132, 199] },
                7: { halign: 'center', cellWidth: 14, fontStyle: 'bold', textColor: [120, 53, 15] },
                8: { halign: 'center', cellWidth: 14, fontStyle: 'bold', textColor: [225, 29, 72] },
            },
            didDrawPage: function (data) {
                const pageCount = doc.internal.getNumberOfPages();
                doc.setFontSize(7.5);
                doc.setTextColor(100, 116, 139);
                doc.text(`Dicetak pada ${new Date().toLocaleString('id-ID')} WIB`, 14, doc.internal.pageSize.getHeight() - 8);
                doc.text(`Halaman ${data.pageNumber} dari ${pageCount}`, pageW - 14, doc.internal.pageSize.getHeight() - 8, { align: 'right' });
            }
        });
    } else {
        const counts = { HADIR: 0, TELAT: 0, IZIN: 0, SAKIT: 0, ALPHA: 0 };
        rawRows.forEach(r => { if (counts[r.status] !== undefined) counts[r.status]++; });
        doc.setTextColor(51, 65, 85);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.text(
            `Total: ${rawRows.length} data   |   Hadir: ${counts.HADIR}   |   Telat: ${counts.TELAT}   |   Izin: ${counts.IZIN}   |   Sakit: ${counts.SAKIT}   |   Alpha: ${counts.ALPHA}`,
            14,
            40
        );

        const bodyRows = rawRows.map((r, i) => [
            String(i + 1),
            r.tanggal,
            r.nama,
            r.kode,
            r.sub,
            r.masuk,
            r.pulang,
            r.status,
        ]);

        doc.autoTable({
            startY: 43,
            head: [['NO', 'TANGGAL', 'NAMA', kodeLbl, subLbl, 'MASUK', 'PULANG', 'STATUS']],
            body: bodyRows,
            theme: 'grid',
            styles: { fontSize: 8, cellPadding: 2.2, textColor: [30, 41, 59], valign: 'middle' },
            headStyles: { fillColor: [37, 99, 235], textColor: [255, 255, 255], fontStyle: 'bold', halign: 'center' },
            alternateRowStyles: { fillColor: [248, 250, 252] },
            columnStyles: {
                0: { halign: 'center', cellWidth: 10 },
                1: { halign: 'center', cellWidth: 22 },
                3: { cellWidth: 24 },
                5: { halign: 'center', cellWidth: 16 },
                6: { halign: 'center', cellWidth: 16 },
                7: { halign: 'center', fontStyle: 'bold', cellWidth: 18 },
            },
            didParseCell: function (data) {
                if (data.section === 'body' && data.column.index === 7) {
                    const st = data.cell.raw;
                    if (st === 'HADIR') data.cell.styles.textColor = [5, 150, 105];
                    else if (st === 'TELAT') data.cell.styles.textColor = [217, 119, 6];
                    else if (st === 'ALPHA') data.cell.styles.textColor = [225, 29, 72];
                    else data.cell.styles.textColor = [37, 99, 235];
                }
            },
            didDrawPage: function (data) {
                const pageCount = doc.internal.getNumberOfPages();
                doc.setFontSize(7.5);
                doc.setTextColor(100, 116, 139);
                doc.text(
                    `Dicetak pada ${new Date().toLocaleString('id-ID')} WIB`,
                    14,
                    doc.internal.pageSize.getHeight() - 8
                );
                doc.text(
                    `Halaman ${data.pageNumber} dari ${pageCount}`,
                    pageW - 14,
                    doc.internal.pageSize.getHeight() - 8,
                    { align: 'right' }
                );
            }
        });
    }

    const stamp = new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
    doc.save(`laporan_presensi_${<?= json_encode($tipe) ?>}_${stamp}.pdf`);
    showToast('File PDF laporan berhasil diunduh.', 'success');
}
</script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.3/jspdf.plugin.autotable.min.js"></script>

<?php include __DIR__ . '/includes/footer.php'; ?>

