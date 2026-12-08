<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['bendahara', 'admin']);
$pdo = getDB();
ensureEkantinGuruSupport($pdo);
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['_ekantin_schema_v2'] = 1;
}
$settings = getSettings();
$today = date('Y-m-d');

$tglMulai = $_GET['tgl_mulai'] ?? date('Y-m-01');
$tglAkhir = $_GET['tgl_akhir'] ?? $today;
if ($tglAkhir < $tglMulai) {
    $tglAkhir = $tglMulai;
}
$jenisFilter = in_array($_GET['jenis'] ?? '', ['TOPUP', 'BELANJA'], true) ? $_GET['jenis'] : '';
$tipeFilter  = in_array($_GET['tipe_filter'] ?? '', ['siswa', 'guru'], true) ? $_GET['tipe_filter'] : '';
$q = trim($_GET['q'] ?? '');
$export = ($_GET['export'] ?? '') === 'excel';

// Ringkasan Keuangan E-Kantin (Siswa + Guru)
$saldoSiswaSum = (float)$pdo->query("SELECT COALESCE(SUM(saldo_ekantin), 0) FROM siswa WHERE is_active = 1")->fetchColumn();
$saldoGuruSum  = (float)$pdo->query("SELECT COALESCE(SUM(saldo_ekantin), 0) FROM guru WHERE is_active = 1")->fetchColumn();
$totalSaldoBeredar = $saldoSiswaSum + $saldoGuruSum;
$totalSiswaAktif   = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE is_active = 1")->fetchColumn();
$totalGuruAktif    = (int)$pdo->query("SELECT COUNT(*) FROM guru WHERE is_active = 1")->fetchColumn();
$trxHariIniStmt = $pdo->prepare("SELECT COUNT(*) FROM ekantin_transaksi WHERE created_at >= ? AND created_at < ?");
$trxHariIniStmt->execute([$today . ' 00:00:00', date('Y-m-d', strtotime('+1 day')) . ' 00:00:00']);
$trxHariIni = (int)$trxHariIniStmt->fetchColumn();

$tglAkhirNext = date('Y-m-d', strtotime($tglAkhir . ' +1 day')) . ' 00:00:00';
$stAgg = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN jenis = 'TOPUP' THEN nominal ELSE 0 END), 0) AS total_topup,
        COALESCE(SUM(CASE WHEN jenis = 'BELANJA' THEN nominal ELSE 0 END), 0) AS total_belanja
     FROM ekantin_transaksi
     WHERE created_at >= ? AND created_at < ?"
);
$stAgg->execute([$tglMulai . ' 00:00:00', $tglAkhirNext]);
$agg = $stAgg->fetch() ?: ['total_topup' => 0, 'total_belanja' => 0];

// Query Transaksi Mutasi Terfilter (Siswa & Guru)
$where = ["t.created_at >= ? AND t.created_at < ?"];
$params = [$tglMulai . ' 00:00:00', $tglAkhirNext];
if ($jenisFilter !== '') {
    $where[] = "t.jenis = ?";
    $params[] = $jenisFilter;
}
if ($tipeFilter !== '') {
    $where[] = "COALESCE(t.tipe, 'siswa') = ?";
    $params[] = $tipeFilter;
}
if ($q !== '') {
    $where[] = "(COALESCE(s.nama_siswa, g.nama_guru) LIKE ? OR COALESCE(s.nisn, g.nip) LIKE ? OR COALESCE(k.nama_kelas, g.jabatan) LIKE ?)";
    $like = "%$q%";
    array_push($params, $like, $like, $like);
}

$sqlTrx = "SELECT t.*,
                  COALESCE(t.tipe, 'siswa') AS ref_tipe,
                  COALESCE(s.nama_siswa, g.nama_guru, 'Pengguna') AS nama_pemilik,
                  COALESCE(s.nisn, g.nip, '-') AS kode_pemilik,
                  COALESCE(k.nama_kelas, g.jabatan, '-') AS sub_pemilik
           FROM ekantin_transaksi t
           LEFT JOIN siswa s ON COALESCE(t.tipe, 'siswa') = 'siswa' AND s.id = COALESCE(t.ref_id, t.siswa_id)
           LEFT JOIN kelas k ON k.id = s.kelas_id
           LEFT JOIN guru g ON t.tipe = 'guru' AND g.id = t.ref_id
           WHERE " . implode(' AND ', $where) . "
           ORDER BY t.id DESC LIMIT 200";
$stTrx = $pdo->prepare($sqlTrx);
$stTrx->execute($params);
$transaksiList = $stTrx->fetchAll();

// Export Excel untuk Bendahara
if ($export) {
    $filename = 'laporan_keuangan_ekantin_' . date('Ymd_His') . '.xls';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo '<meta charset="UTF-8">';
    echo '<h3>LAPORAN KEUANGAN E-KANTIN - ' . e($settings['nama_sekolah']) . ' (' . e($tglMulai) . ' s/d ' . e($tglAkhir) . ')</h3>';
    echo '<table border="1" cellpadding="6" cellspacing="0">';
    echo '<thead><tr style="background:#2563EB;color:#fff;font-weight:bold;">
            <th>NO</th><th>WAKTU</th><th>TIPE</th><th>NISN / NIP</th><th>NAMA</th><th>KELAS / JABATAN</th>
            <th>JENIS</th><th>NOMINAL</th><th>SALDO SEBELUM</th><th>SALDO SESUDAH</th><th>KETERANGAN</th><th>PETUGAS</th>
          </tr></thead><tbody>';
    foreach ($transaksiList as $i => $t) {
        echo '<tr>
                <td>' . ($i + 1) . '</td>
                <td>' . e($t['created_at']) . '</td>
                <td>' . strtoupper(e($t['ref_tipe'])) . '</td>
                <td>="' . e($t['kode_pemilik']) . '"</td>
                <td>' . e($t['nama_pemilik']) . '</td>
                <td>' . e($t['sub_pemilik']) . '</td>
                <td>' . e($t['jenis']) . '</td>
                <td>' . (float)$t['nominal'] . '</td>
                <td>' . (float)$t['saldo_sebelum'] . '</td>
                <td>' . (float)$t['saldo_sesudah'] . '</td>
                <td>' . e($t['keterangan']) . '</td>
                <td>' . e($t['petugas']) . '</td>
              </tr>';
    }
    echo '</tbody></table>';
    exit;
}

// Daftar Murid & Guru untuk Top-Up dan Monitoring Saldo
$siswaWhere = ["s.is_active = 1"];
$siswaParams = [];
if ($q !== '') {
    $siswaWhere[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ? OR k.nama_kelas LIKE ?)";
    $like = "%$q%";
    $siswaParams = [$like, $like, $like];
}
$stSaldoSiswa = $pdo->prepare(
    "SELECT s.id, s.nisn, s.uid_rfid, s.nama_siswa, s.saldo_ekantin, k.nama_kelas
     FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE " . implode(' AND ', $siswaWhere) . "
     ORDER BY s.nama_siswa ASC"
);
$stSaldoSiswa->execute($siswaParams);
$saldoSiswaList = $stSaldoSiswa->fetchAll();

$guruWhere = ["g.is_active = 1"];
$guruParams = [];
if ($q !== '') {
    $guruWhere[] = "(g.nama_guru LIKE ? OR g.nip LIKE ? OR g.jabatan LIKE ?)";
    $like = "%$q%";
    $guruParams = [$like, $like, $like];
}
$stSaldoGuru = $pdo->prepare(
    "SELECT g.id, g.nip, g.uid_rfid, g.nama_guru, g.jabatan, g.saldo_ekantin
     FROM guru g
     WHERE " . implode(' AND ', $guruWhere) . "
     ORDER BY g.nama_guru ASC"
);
$stSaldoGuru->execute($guruParams);
$saldoGuruList = $stSaldoGuru->fetchAll();

$allSiswaSelect = $pdo->query("SELECT s.id, s.nisn, s.nama_siswa, s.saldo_ekantin, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.is_active=1 ORDER BY s.nama_siswa ASC")->fetchAll();
$allGuruSelect  = $pdo->query("SELECT id, nip, nama_guru, jabatan, saldo_ekantin FROM guru WHERE is_active=1 ORDER BY nama_guru ASC")->fetchAll();

$pageTitle = 'Dashboard Bendahara Sekolah';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Navbar Bendahara Sekolah -->
<nav class="bg-white border-b border-slate-200/80 sticky top-0 z-40 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <?php $logoUrl = getSchoolLogoUrl($settings); ?>
        <div class="flex items-center gap-3">
            <?php if ($logoUrl): ?>
                <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center overflow-hidden shadow-sm">
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain p-0.5">
                </div>
            <?php else: ?>
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-teal-600 to-emerald-700 text-white flex items-center justify-center shadow-md">
                    <i class="fa-solid fa-coins text-lg"></i>
                </div>
            <?php endif; ?>
            <div>
                <div class="text-base font-extrabold text-slate-800 uppercase"><?= e($settings['nama_sekolah']) ?></div>
                <div class="text-[11px] font-semibold text-teal-600">Portal Bendahara Sekolah &amp; Keuangan E-Kantin</div>
            </div>
        </div>

        <div class="flex items-center gap-3">
            <?php if ($user['role'] === 'admin'): ?>
                <a href="dashboard_admin.php" class="px-3 py-2 rounded-xl text-xs font-bold bg-blue-50 text-blue-600 hover:bg-blue-100 transition">
                    <i class="fa-solid fa-arrow-left mr-1"></i>Dashboard Admin
                </a>
            <?php endif; ?>
            <div class="hidden sm:block text-right">
                <div class="text-xs font-bold text-slate-700"><?= e($user['nama_lengkap']) ?></div>
                <div class="text-[11px] text-slate-400">Bendahara Sekolah</div>
            </div>
            <a href="logout.php" onclick="return confirm('Keluar dari portal Bendahara?')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 transition">
                <i class="fa-solid fa-right-from-bracket mr-1"></i>Keluar
            </a>
        </div>
    </div>
</nav>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Banner -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-extrabold text-slate-800">Dashboard Bendahara Sekolah</h1>
                <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-teal-50 text-teal-700 border border-teal-200">
                    Top-Up Saldo &amp; Keuangan E-Kantin
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
                Kelola isi ulang (Top-Up) saldo E-Kantin untuk Murid &amp; Guru serta pantau mutasi keuangan kantin secara real-time.
            </p>
        </div>
        <div class="text-left md:text-right">
            <div class="live-clock font-mono text-2xl font-extrabold text-[#2563EB]"><?= date('H.i.s') ?></div>
            <div class="live-date-upper text-[11px] font-bold text-slate-400 tracking-wider"><?= e(formatTanggalIndo(null, true)) ?></div>
        </div>
    </section>

    <!-- 4 Kartu Statistik Keuangan -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-500/20">
            <i class="fa-solid fa-wallet absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-blue-100">TOTAL SALDO BEREDAR</div>
            <div class="text-2xl sm:text-3xl font-extrabold mt-2"><?= formatRupiah($totalSaldoBeredar) ?></div>
            <div class="text-[11px] text-blue-100 mt-1">Murid: <?= formatRupiah($saldoSiswaSum) ?> &bull; Guru: <?= formatRupiah($saldoGuruSum) ?></div>
        </div>

        <div class="relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-500 to-green-600 shadow-lg shadow-emerald-500/20">
            <i class="fa-solid fa-arrow-trend-up absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-emerald-100">TOTAL TOP-UP MASUK</div>
            <div class="text-2xl sm:text-3xl font-extrabold mt-2"><?= formatRupiah($agg['total_topup']) ?></div>
            <div class="text-[11px] text-emerald-100 mt-1">Periode filter terpilih</div>
        </div>

        <div class="relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-amber-500 to-orange-600 shadow-lg shadow-amber-500/20">
            <i class="fa-solid fa-cart-shopping absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-amber-50">TOTAL BELANJA KANTIN</div>
            <div class="text-2xl sm:text-3xl font-extrabold mt-2"><?= formatRupiah($agg['total_belanja']) ?></div>
            <div class="text-[11px] text-amber-50 mt-1">Periode filter terpilih</div>
        </div>

        <div class="relative overflow-hidden rounded-2xl p-5 text-white bg-gradient-to-br from-purple-500 to-indigo-700 shadow-lg shadow-purple-500/20">
            <i class="fa-solid fa-receipt absolute -right-3 -bottom-3 text-7xl text-white/15"></i>
            <div class="text-xs font-bold uppercase tracking-wider text-purple-100">TRANSAKSI HARI INI</div>
            <div class="text-2xl sm:text-3xl font-extrabold mt-2"><?= $trxHariIni ?>x</div>
            <div class="text-[11px] text-purple-100 mt-1"><?= $totalSiswaAktif ?> Murid &bull; <?= $totalGuruAktif ?> Guru</div>
        </div>
    </section>

    <!-- Panel Top-Up Saldo Murid & Guru (Khusus Bendahara / Admin) -->
    <section id="panelTopupBendahara" class="bg-white rounded-2xl card-shadow p-6 border border-emerald-200/80 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                    <i class="fa-solid fa-wallet text-lg"></i>
                </div>
                <div>
                    <h2 class="text-base font-extrabold text-slate-800">Top-Up Saldo E-Kantin Murid &amp; Guru</h2>
                    <p class="text-xs text-slate-400">Tap kartu RFID, masukkan NISN/NIP, atau pilih dari daftar untuk menambah saldo.</p>
                </div>
            </div>

            <!-- Toggle Target Murid / Guru -->
            <div class="inline-flex bg-slate-100 p-1 rounded-xl">
                <button type="button" id="btnTargetSiswa" onclick="switchTopupTarget('siswa')"
                    class="px-4 py-1.5 rounded-lg text-xs font-extrabold bg-white text-blue-600 shadow-sm transition">
                    <i class="fa-solid fa-user-graduate mr-1"></i>Murid (Siswa)
                </button>
                <button type="button" id="btnTargetGuru" onclick="switchTopupTarget('guru')"
                    class="px-4 py-1.5 rounded-lg text-xs font-extrabold text-slate-500 hover:text-slate-700 transition">
                    <i class="fa-solid fa-chalkboard-user mr-1"></i>Guru
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Kiri: Pencarian / Pilih Murid atau Guru -->
            <div class="lg:col-span-5 space-y-3.5">
                <div class="flex gap-2">
                    <input type="text" id="bendaharaLookupInput" placeholder="Tap RFID atau ketik NISN / NIP..."
                        class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-emerald-500">
                    <button type="button" onclick="lookupBendaharaTarget()" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">
                        Cek
                    </button>
                </div>

                <div id="wrapDropdownSiswa">
                    <label class="block text-xs font-bold text-slate-500 mb-1">Pilih Cepat Murid:</label>
                    <select id="selectTopupSiswa" onchange="if(this.value){ lookupBendaharaTarget(this.value, 'siswa'); }"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold">
                        <option value="">-- Pilih Murid --</option>
                        <?php foreach ($allSiswaSelect as $as): ?>
                            <option value="<?= e($as['nisn']) ?>">[<?= e($as['nama_kelas']) ?>] <?= e($as['nama_siswa']) ?> (<?= formatRupiah($as['saldo_ekantin']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="wrapDropdownGuru" class="hidden">
                    <label class="block text-xs font-bold text-slate-500 mb-1">Pilih Cepat Guru:</label>
                    <select id="selectTopupGuru" onchange="if(this.value){ lookupBendaharaTarget(this.value, 'guru'); }"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold">
                        <option value="">-- Pilih Guru --</option>
                        <?php foreach ($allGuruSelect as $ag): ?>
                            <option value="<?= e($ag['nip']) ?>">[<?= e($ag['jabatan']) ?>] <?= e($ag['nama_guru']) ?> (<?= formatRupiah($ag['saldo_ekantin']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="bendaharaPreviewCard" class="hidden p-4 rounded-2xl bg-gradient-to-br from-slate-800 to-slate-900 text-white space-y-1.5">
                    <div class="flex items-center justify-between text-xs">
                        <span id="bpTipeBadge" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-500/30 text-blue-200 uppercase"></span>
                        <span id="bpKode" class="font-mono text-slate-300"></span>
                    </div>
                    <div id="bpNama" class="text-lg font-extrabold"></div>
                    <div id="bpSub" class="text-xs text-slate-300"></div>
                    <div class="pt-2 border-t border-white/10 flex items-center justify-between">
                        <span class="text-xs text-slate-300">Saldo Saat Ini</span>
                        <span id="bpSaldo" class="text-xl font-extrabold text-emerald-400"></span>
                    </div>
                </div>
            </div>

            <!-- Kanan: Form Nominal Top-Up -->
            <form id="formTopupBendahara" class="lg:col-span-7 space-y-4">
                <input type="hidden" name="action" value="transaksi">
                <input type="hidden" name="jenis" value="TOPUP">
                <input type="hidden" name="tipe" id="topupTargetTipe" value="siswa">
                <input type="hidden" name="ref_id" id="topupTargetRefId" required>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Nominal Top-Up (Rp)</label>
                    <input type="number" name="nominal" id="bendaharaNominal" min="1000" step="500" required placeholder="Contoh: 50000"
                        class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-xl font-extrabold text-slate-800 focus:outline-none focus:border-emerald-500">
                    <div class="flex flex-wrap gap-2 mt-2.5">
                        <?php foreach ([10000, 20000, 50000, 100000, 200000] as $nom): ?>
                            <button type="button" onclick="document.getElementById('bendaharaNominal').value=<?= $nom ?>"
                                class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-emerald-100 hover:text-emerald-700 text-xs font-bold text-slate-700 transition">
                                +Rp <?= number_format($nom, 0, ',', '.') ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Keterangan</label>
                    <input type="text" name="keterangan" value="Top-up saldo oleh Bendahara Sekolah"
                        class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>

                <button type="submit" class="w-full py-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-sm shadow-lg shadow-emerald-600/20 transition">
                    <i class="fa-solid fa-circle-plus mr-1.5"></i>Proses Top-Up Saldo Sekarang
                </button>
            </form>
        </div>
    </section>

    <!-- Filter Laporan Keuangan -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
        <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Dari Tanggal</label>
                <input type="date" name="tgl_mulai" value="<?= e($tglMulai) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
            </div>
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" value="<?= e($tglAkhir) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
            </div>
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Jenis</label>
                <select name="jenis" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
                    <option value="">Semua Jenis</option>
                    <option value="TOPUP" <?= $jenisFilter === 'TOPUP' ? 'selected' : '' ?>>TOP-UP MASUK</option>
                    <option value="BELANJA" <?= $jenisFilter === 'BELANJA' ? 'selected' : '' ?>>BELANJA KANTIN</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Pemilik</label>
                <select name="tipe_filter" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
                    <option value="">Murid &amp; Guru</option>
                    <option value="siswa" <?= $tipeFilter === 'siswa' ? 'selected' : '' ?>>Murid Saja</option>
                    <option value="guru" <?= $tipeFilter === 'guru' ? 'selected' : '' ?>>Guru Saja</option>
                </select>
            </div>
            <div class="lg:col-span-2">
                <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Pencarian</label>
                <input type="text" name="q" value="<?= e($q) ?>" placeholder="Nama / NISN / NIP..." class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium">
            </div>
            <div class="lg:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 py-2.5 px-3 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white text-xs font-bold shadow-md">
                    <i class="fa-solid fa-filter"></i> Filter
                </button>
                <a href="dashboard_bendahara.php?<?= e(http_build_query(['tgl_mulai'=>$tglMulai,'tgl_akhir'=>$tglAkhir,'jenis'=>$jenisFilter,'tipe_filter'=>$tipeFilter,'q'=>$q,'export'=>'excel'])) ?>"
                    class="py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-md inline-flex items-center gap-1">
                    <i class="fa-solid fa-file-excel"></i><span>XLS</span>
                </a>
            </div>
        </form>
    </section>

    <!-- Grid 2 Kolom: Mutasi Keuangan & Rekap Saldo Murid/Guru -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-base font-extrabold text-slate-800">Mutasi Transaksi Keuangan E-Kantin</h2>
                <span class="text-xs font-bold text-slate-400"><?= count($transaksiList) ?> transaksi</span>
            </div>
            <div class="overflow-x-auto max-h-[500px] overflow-y-auto custom-scrollbar">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold sticky top-0">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Pemilik Saldo</th>
                            <th class="px-4 py-3">Jenis</th>
                            <th class="px-4 py-3">Nominal</th>
                            <th class="px-4 py-3">Petugas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($transaksiList)): ?>
                            <tr><td colspan="5" class="px-4 py-8 text-center text-slate-400 text-xs">Tidak ada transaksi pada periode ini.</td></tr>
                        <?php else: foreach ($transaksiList as $t): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3 text-xs text-slate-500 whitespace-nowrap"><?= e(date('d/m/Y H:i', strtotime($t['created_at']))) ?></td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase <?= $t['ref_tipe'] === 'guru' ? 'bg-indigo-100 text-indigo-700' : 'bg-sky-100 text-sky-700' ?>">
                                            <?= $t['ref_tipe'] === 'guru' ? 'GURU' : 'MURID' ?>
                                        </span>
                                        <span class="font-bold text-slate-800 text-xs"><?= e($t['nama_pemilik']) ?></span>
                                    </div>
                                    <div class="text-[11px] text-slate-400 mt-0.5"><?= e($t['sub_pemilik']) ?> &bull; <?= e($t['keterangan']) ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $t['jenis'] === 'TOPUP' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                                        <?= e($t['jenis']) ?>
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-extrabold text-xs whitespace-nowrap <?= $t['jenis'] === 'TOPUP' ? 'text-emerald-600' : 'text-rose-600' ?>">
                                    <?= $t['jenis'] === 'TOPUP' ? '+' : '-' ?><?= formatRupiah($t['nominal']) ?>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-500"><?= e($t['petugas']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Panel Saldo Murid & Guru dengan Tombol + Top-Up Cepat -->
        <div class="lg:col-span-5 bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between gap-2">
                <div class="inline-flex bg-slate-100 p-1 rounded-xl">
                    <button type="button" id="tabSaldoMuridBtn" onclick="switchSaldoTable('murid')"
                        class="px-3 py-1.5 rounded-lg text-xs font-extrabold bg-white text-blue-600 shadow-sm">
                        Saldo Murid (<?= count($saldoSiswaList) ?>)
                    </button>
                    <button type="button" id="tabSaldoGuruBtn" onclick="switchSaldoTable('guru')"
                        class="px-3 py-1.5 rounded-lg text-xs font-extrabold text-slate-500">
                        Saldo Guru (<?= count($saldoGuruList) ?>)
                    </button>
                </div>
            </div>

            <!-- Tabel Saldo Murid -->
            <div id="tableSaldoMurid" class="overflow-x-auto max-h-[500px] overflow-y-auto custom-scrollbar">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold sticky top-0">
                        <tr>
                            <th class="px-4 py-3">Murid</th>
                            <th class="px-4 py-3 text-right">Saldo</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($saldoSiswaList as $sw): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5">
                                    <div class="font-bold text-slate-800 text-xs"><?= e($sw['nama_siswa']) ?></div>
                                    <div class="text-[11px] text-slate-400"><?= e($sw['nama_kelas']) ?> &bull; <?= e($sw['nisn']) ?></div>
                                </td>
                                <td class="px-4 py-2.5 text-right font-extrabold text-xs text-emerald-600 whitespace-nowrap">
                                    <?= formatRupiah($sw['saldo_ekantin']) ?>
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    <button type="button" onclick="quickSelectTopup('siswa', '<?= e($sw['nisn']) ?>')"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white text-[11px] font-bold transition">
                                        + Top-Up
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Tabel Saldo Guru -->
            <div id="tableSaldoGuru" class="hidden overflow-x-auto max-h-[500px] overflow-y-auto custom-scrollbar">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold sticky top-0">
                        <tr>
                            <th class="px-4 py-3">Guru</th>
                            <th class="px-4 py-3 text-right">Saldo</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($saldoGuruList as $gr): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-2.5">
                                    <div class="font-bold text-slate-800 text-xs"><?= e($gr['nama_guru']) ?></div>
                                    <div class="text-[11px] text-slate-400"><?= e($gr['jabatan']) ?> &bull; <?= e($gr['nip']) ?></div>
                                </td>
                                <td class="px-4 py-2.5 text-right font-extrabold text-xs text-emerald-600 whitespace-nowrap">
                                    <?= formatRupiah($gr['saldo_ekantin']) ?>
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    <button type="button" onclick="quickSelectTopup('guru', '<?= e($gr['nip']) ?>')"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white text-[11px] font-bold transition">
                                        + Top-Up
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

</main>

<script>
let currentTopupTarget = 'siswa';

function switchTopupTarget(target) {
    currentTopupTarget = target;
    const bs = document.getElementById('btnTargetSiswa');
    const bg = document.getElementById('btnTargetGuru');
    const ws = document.getElementById('wrapDropdownSiswa');
    const wg = document.getElementById('wrapDropdownGuru');

    if (target === 'guru') {
        bg.className = 'px-4 py-1.5 rounded-lg text-xs font-extrabold bg-white text-indigo-600 shadow-sm transition';
        bs.className = 'px-4 py-1.5 rounded-lg text-xs font-extrabold text-slate-500 hover:text-slate-700 transition';
        ws.classList.add('hidden');
        wg.classList.remove('hidden');
    } else {
        bs.className = 'px-4 py-1.5 rounded-lg text-xs font-extrabold bg-white text-blue-600 shadow-sm transition';
        bg.className = 'px-4 py-1.5 rounded-lg text-xs font-extrabold text-slate-500 hover:text-slate-700 transition';
        wg.classList.add('hidden');
        ws.classList.remove('hidden');
    }
}

function switchSaldoTable(which) {
    const tm = document.getElementById('tableSaldoMurid');
    const tg = document.getElementById('tableSaldoGuru');
    const bm = document.getElementById('tabSaldoMuridBtn');
    const bg = document.getElementById('tabSaldoGuruBtn');

    if (which === 'guru') {
        tm.classList.add('hidden');
        tg.classList.remove('hidden');
        bg.className = 'px-3 py-1.5 rounded-lg text-xs font-extrabold bg-white text-indigo-600 shadow-sm';
        bm.className = 'px-3 py-1.5 rounded-lg text-xs font-extrabold text-slate-500';
    } else {
        tg.classList.add('hidden');
        tm.classList.remove('hidden');
        bm.className = 'px-3 py-1.5 rounded-lg text-xs font-extrabold bg-white text-blue-600 shadow-sm';
        bg.className = 'px-3 py-1.5 rounded-lg text-xs font-extrabold text-slate-500';
    }
}

function quickSelectTopup(tipe, kode) {
    switchTopupTarget(tipe);
    document.getElementById('bendaharaLookupInput').value = kode;
    lookupBendaharaTarget(kode, tipe);
    document.getElementById('panelTopupBendahara').scrollIntoView({ behavior: 'smooth', block: 'start' });
    setTimeout(() => document.getElementById('bendaharaNominal').focus(), 400);
}

const bLookupInp = document.getElementById('bendaharaLookupInput');
if (bLookupInp) {
    bLookupInp.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupBendaharaTarget();
        }
    });
}

async function lookupBendaharaTarget(overrideKode = null, overrideTipe = 'auto') {
    const kode = (overrideKode ?? document.getElementById('bendaharaLookupInput').value).trim();
    if (!kode) return;

    const res = await fetch(`api/ekantin_action.php?action=lookup&kode=${encodeURIComponent(kode)}&tipe=${encodeURIComponent(overrideTipe)}`);
    const data = await res.json();
    if (!data.success) {
        return showToast(data.message, 'error');
    }

    const p = data.person;
    switchTopupTarget(p.tipe);
    document.getElementById('topupTargetTipe').value = p.tipe;
    document.getElementById('topupTargetRefId').value = p.id;
    document.getElementById('bpTipeBadge').textContent = p.tipe === 'guru' ? 'GURU' : 'MURID';
    document.getElementById('bpKode').textContent = (p.tipe === 'guru' ? 'NIP: ' : 'NISN: ') + p.kode;
    document.getElementById('bpNama').textContent = p.nama;
    document.getElementById('bpSub').textContent = p.sub_info || '-';
    document.getElementById('bpSaldo').textContent = 'Rp ' + Number(p.saldo_ekantin).toLocaleString('id-ID');
    document.getElementById('bendaharaPreviewCard').classList.remove('hidden');
}

document.getElementById('formTopupBendahara').addEventListener('submit', async e => {
    e.preventDefault();
    if (!document.getElementById('topupTargetRefId').value) {
        return showToast('Pilih Murid atau Guru terlebih dahulu.', 'warning');
    }
    const res = await fetch('api/ekantin_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 800);
    } else {
        showToast(data.message, 'error');
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
