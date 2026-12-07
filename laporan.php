<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$tipe    = ($_GET['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
$mode    = in_array($_GET['mode'] ?? '', ['HARIAN', 'BULANAN', 'RENTANG'], true) ? $_GET['mode'] : 'HARIAN';
$q       = trim($_GET['q'] ?? '');
$kelasId = (int)($_GET['kelas_id'] ?? 0);
$tanggal = $_GET['tanggal'] ?? date('Y-m-d');
$bulan   = $_GET['bulan'] ?? date('Y-m');
$tglAkhir = $_GET['tanggal_akhir'] ?? $tanggal;
$export  = ($_GET['export'] ?? '') === 'excel';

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

    if ($tipe === 'siswa') {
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
    $filename = 'laporan_presensi_' . $tipe . '_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo '<meta charset="UTF-8">';
    echo '<h3>LAPORAN PRESENSI ' . strtoupper($tipe) . ' - ' . e($settings['nama_sekolah']) . ' (' . e($badgeTanggal) . ')</h3>';
    echo '<table border="1" cellpadding="6" cellspacing="0">';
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
    echo '</tbody></table>';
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
        <div class="p-6 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex items-center gap-3">
                <span class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-extrabold bg-sky-100 text-sky-700 border border-sky-200">
                    <i class="fa-regular fa-calendar"></i>
                    <?= e($badgeTanggal) ?>
                </span>
                <span class="text-xs font-bold text-slate-400">Total <?= count($rows) ?> baris</span>
            </div>

            <?php
            $exportUrl = 'laporan.php?' . http_build_query([
                'tipe'          => $tipe,
                'mode'          => $mode,
                'q'             => $q,
                'kelas_id'      => $kelasId,
                'tanggal'       => $tanggal,
                'bulan'         => $bulan,
                'tanggal_akhir' => $tglAkhir,
                'export'        => 'excel',
            ]);
            ?>
            <a href="<?= e($exportUrl) ?>"
                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-md shadow-emerald-600/20 transition">
                <i class="fa-solid fa-file-excel text-sm"></i>
                <span>Export Excel</span>
            </a>
        </div>

        <!-- Tabel -->
        <div class="overflow-x-auto">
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
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

