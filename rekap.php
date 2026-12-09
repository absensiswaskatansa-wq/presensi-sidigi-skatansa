<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$pdo = getDB();
$settings = getSettings();

$bulan = $_GET['bulan'] ?? date('Y-m');
$tipe  = ($_GET['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
$kelasId = (int)($_GET['kelas_id'] ?? 0);

$ym = explode('-', $bulan);
$yr = (int)($ym[0] ?? date('Y'));
$mo = (int)($ym[1] ?? date('m'));
$blnMulai = sprintf('%04d-%02d-01', $yr, $mo);
$blnAkhir = date('Y-m-t', strtotime($blnMulai));

$kelasList = $pdo->query("SELECT * FROM kelas ORDER BY nama_kelas ASC")->fetchAll();

if ($tipe === 'siswa') {
    $where = "WHERE s.is_active = 1";
    $params = [$blnMulai, $blnAkhir];
    if ($kelasId > 0) {
        $where .= " AND s.kelas_id = ?";
        $params[] = $kelasId;
    }
    $sql = "SELECT s.id, s.nisn AS kode, s.nama_siswa AS nama, k.nama_kelas AS sub,
                   SUM(CASE WHEN p.status='HADIR' THEN 1 ELSE 0 END) AS hadir,
                   SUM(CASE WHEN p.status='TELAT' THEN 1 ELSE 0 END) AS telat,
                   SUM(CASE WHEN p.status='IZIN' THEN 1 ELSE 0 END) AS izin,
                   SUM(CASE WHEN p.status='SAKIT' THEN 1 ELSE 0 END) AS sakit,
                   SUM(CASE WHEN p.status='ALPHA' THEN 1 ELSE 0 END) AS alpha
            FROM siswa s
            LEFT JOIN kelas k ON k.id = s.kelas_id
            LEFT JOIN presensi p ON p.tipe='siswa' AND p.ref_id=s.id AND p.tanggal BETWEEN ? AND ?
            $where
            GROUP BY s.id, s.nisn, s.nama_siswa, k.nama_kelas
            ORDER BY k.nama_kelas ASC, s.nama_siswa ASC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rekap = $st->fetchAll();
} else {
    $sql = "SELECT g.id, g.nip AS kode, g.nama_guru AS nama, g.jabatan AS sub,
                   SUM(CASE WHEN p.status='HADIR' THEN 1 ELSE 0 END) AS hadir,
                   SUM(CASE WHEN p.status='TELAT' THEN 1 ELSE 0 END) AS telat,
                   SUM(CASE WHEN p.status='IZIN' THEN 1 ELSE 0 END) AS izin,
                   SUM(CASE WHEN p.status='SAKIT' THEN 1 ELSE 0 END) AS sakit,
                   SUM(CASE WHEN p.status='ALPHA' THEN 1 ELSE 0 END) AS alpha
            FROM guru g
            LEFT JOIN presensi p ON p.tipe='guru' AND p.ref_id=g.id AND p.tanggal BETWEEN ? AND ?
            WHERE g.is_active = 1
            GROUP BY g.id, g.nip, g.nama_guru, g.jabatan
            ORDER BY g.id ASC";
    $st = $pdo->prepare($sql);
    $st->execute([$blnMulai, $blnAkhir]);
    $rekap = $st->fetchAll();
}

$pageTitle = 'Rekapitulasi Kehadiran';
$activeMenu = ($user['role'] ?? '') === 'piket' ? 'rekap' : 'laporan';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">Rekapitulasi Kehadiran Bulanan</h1>
            <p class="text-xs text-slate-500 mt-1">Akumulasi Hadir, Telat, Izin, Sakit, dan Alpha dalam satu bulan.</p>
        </div>

        <form method="GET" class="flex flex-wrap items-center gap-2.5">
            <select name="tipe" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
                <option value="siswa" <?= $tipe === 'siswa' ? 'selected' : '' ?>>Siswa</option>
                <option value="guru" <?= $tipe === 'guru' ? 'selected' : '' ?>>Guru</option>
            </select>
            <?php if ($tipe === 'siswa'): ?>
                <select name="kelas_id" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= (int)$k['id'] ?>" <?= (int)$k['id'] === $kelasId ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <input type="month" name="bulan" value="<?= e($bulan) ?>" class="px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold">
            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700">Tampilkan</button>
        </form>
    </section>

    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5">No</th>
                        <th class="px-5 py-3.5">Nama &amp; Identitas</th>
                        <th class="px-5 py-3.5 text-center text-emerald-600">Hadir</th>
                        <th class="px-5 py-3.5 text-center text-amber-600">Telat</th>
                        <th class="px-5 py-3.5 text-center text-blue-600">Izin</th>
                        <th class="px-5 py-3.5 text-center text-indigo-600">Sakit</th>
                        <th class="px-5 py-3.5 text-center text-rose-600">Alpha</th>
                        <th class="px-5 py-3.5 text-center">Total Masuk</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($rekap as $i => $r):
                        $totMasuk = (int)$r['hadir'] + (int)$r['telat'];
                    ?>
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-3 font-bold text-slate-500"><?= $i + 1 ?></td>
                            <td class="px-5 py-3">
                                <div class="font-bold text-slate-800"><?= e($r['nama']) ?></div>
                                <div class="text-xs text-slate-400"><?= e($r['kode']) ?> &bull; <?= e($r['sub']) ?></div>
                            </td>
                            <td class="px-5 py-3 text-center font-extrabold text-emerald-600"><?= (int)$r['hadir'] ?></td>
                            <td class="px-5 py-3 text-center font-extrabold text-amber-600"><?= (int)$r['telat'] ?></td>
                            <td class="px-5 py-3 text-center font-extrabold text-blue-600"><?= (int)$r['izin'] ?></td>
                            <td class="px-5 py-3 text-center font-extrabold text-indigo-600"><?= (int)$r['sakit'] ?></td>
                            <td class="px-5 py-3 text-center font-extrabold text-rose-600"><?= (int)$r['alpha'] ?></td>
                            <td class="px-5 py-3 text-center font-extrabold text-slate-800"><?= $totMasuk ?> hari</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

