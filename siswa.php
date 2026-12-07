<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$kelasList = $pdo->query("SELECT * FROM kelas ORDER BY nama_kelas ASC")->fetchAll();
$filterKelas = (int)($_GET['kelas_id'] ?? 0);
$searchQ = trim($_GET['q'] ?? '');

$where = ["s.is_active = 1"];
$params = [];
if ($filterKelas > 0) {
    $where[] = "s.kelas_id = ?";
    $params[] = $filterKelas;
}
if ($searchQ !== '') {
    $where[] = "(s.nama_siswa LIKE ? OR s.nisn LIKE ? OR s.uid_rfid LIKE ? OR k.nama_kelas LIKE ?)";
    $like = "%$searchQ%";
    array_push($params, $like, $like, $like, $like);
}

$sql = "SELECT s.*, k.nama_kelas
        FROM siswa s
        LEFT JOIN kelas k ON k.id = s.kelas_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY k.nama_kelas ASC, s.nama_siswa ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$siswaList = $stmt->fetchAll();

$totalSiswaAktif = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE is_active = 1")->fetchColumn();
$kuotaMax = (int)$settings['kuota_siswa'];

$pageTitle = 'Manajemen Data Siswa';
$activeMenu = 'siswa';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header Kartu Putih -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-extrabold text-[#2563EB] tracking-tight">Manajemen Data Siswa</h1>
                <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-emerald-100 text-emerald-700 border border-emerald-200">
                    Kuota: <?= $totalSiswaAktif ?>/<?= $kuotaMax ?>
                </span>
            </div>
            <p class="text-xs font-semibold text-slate-400 mt-1.5">
                <span class="live-date-normal"><?= e(formatTanggalIndo()) ?></span>
                <span class="mx-1.5">|</span>
                <span class="live-clock font-mono text-slate-600 font-bold"><?= date('H.i.s') ?></span>
            </p>
        </div>

        <button type="button" onclick="openAddSiswaModal()"
            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-bold shadow-lg shadow-blue-600/25 transition">
            <i class="fa-solid fa-plus"></i>
            <span>Tambah Siswa</span>
        </button>
    </section>

    <!-- 4 Kartu Aksi Cepat Sejajar -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- 1. Data Masal — Import Siswa (Hijau Tua) -->
        <button type="button" onclick="openModal('modalImportSiswa')"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-700 to-green-900 hover:brightness-110 shadow-lg shadow-emerald-900/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-200">Data Masal</div>
                <div class="text-base font-extrabold mt-0.5">Import Siswa</div>
                <div class="text-[11px] text-emerald-100/80 mt-1">Upload CSV / Excel</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-file-excel text-2xl"></i>
            </div>
        </button>

        <!-- 2. Pengaturan — Atur Sesi (Kuning/Oranye) -->
        <button type="button" onclick="openModal('modalAturSesi')"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-amber-500 to-orange-600 hover:brightness-110 shadow-lg shadow-amber-600/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-100">Pengaturan</div>
                <div class="text-base font-extrabold mt-0.5">Atur Sesi</div>
                <div class="text-[11px] text-amber-50/90 mt-1">Jam masuk &amp; pulang</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-clock text-2xl"></i>
            </div>
        </button>

        <!-- 3. Kartu ID — Cetak Kartu (Biru Muda/Cyan) -->
        <a href="cetak_kartu.php?tipe=siswa<?= $filterKelas ? '&kelas_id=' . $filterKelas : '' ?>" target="_blank"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-cyan-500 to-sky-600 hover:brightness-110 shadow-lg shadow-cyan-500/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-cyan-100">Kartu ID</div>
                <div class="text-base font-extrabold mt-0.5">Cetak Kartu</div>
                <div class="text-[11px] text-cyan-50/90 mt-1">Kartu pelajar + QR</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-print text-2xl"></i>
            </div>
        </a>

        <!-- 4. Download — Data Siswa (Hijau Gelap) -->
        <a href="api/siswa_action.php?action=export"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-teal-700 to-emerald-950 hover:brightness-110 shadow-lg shadow-teal-900/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-teal-200">Download</div>
                <div class="text-base font-extrabold mt-0.5">Data Siswa</div>
                <div class="text-[11px] text-teal-100/80 mt-1">Ekspor file CSV/Excel</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-file-arrow-down text-2xl"></i>
            </div>
        </a>
    </section>

    <!-- Panel Tabel "Daftar Siswa" -->
    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <!-- Header Tabel -->
        <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-2.5">
                <h2 class="text-lg font-extrabold text-slate-800">Daftar Siswa</h2>
                <span class="px-3 py-0.5 rounded-full text-xs font-extrabold bg-blue-100 text-blue-700">
                    <?= count($siswaList) ?>
                </span>
            </div>

            <form method="GET" class="flex flex-wrap items-center gap-2.5">
                <select name="kelas_id" onchange="this.form.submit()"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-bold text-slate-700 focus:outline-none focus:border-blue-500">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= (int)$k['id'] ?>" <?= (int)$k['id'] === $filterKelas ? 'selected' : '' ?>>
                            <?= e($k['nama_kelas']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" name="q" value="<?= e($searchQ) ?>" placeholder="Cari..."
                        class="pl-9 pr-4 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-medium focus:outline-none focus:border-blue-500 w-52 sm:w-64">
                </div>
                <button type="submit" class="px-3.5 py-2 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 transition">
                    Cari
                </button>
            </form>
        </div>

        <!-- Tabel -->
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50/90 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5">FOTO</th>
                        <th class="px-5 py-3.5">NAMA &amp; IDENTITAS</th>
                        <th class="px-5 py-3.5">KELAS</th>
                        <th class="px-5 py-3.5">SALDO</th>
                        <th class="px-5 py-3.5 text-center">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($siswaList)): ?>
                        <tr><td colspan="5" class="px-6 py-10 text-center text-slate-400">Tidak ada data siswa yang sesuai filter.</td></tr>
                    <?php else: foreach ($siswaList as $s): ?>
                        <tr class="hover:bg-blue-50/30 transition">
                            <td class="px-5 py-3.5">
                                <?= renderAvatar($s['nama_siswa'], $s['foto'], 'w-11 h-11 text-xs', 'bg-blue-100 text-blue-700') ?>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800 text-sm"><?= e($s['nama_siswa']) ?></div>
                                <div class="text-xs text-slate-400 font-medium mt-0.5 flex flex-wrap items-center gap-2">
                                    <span>NISN: <strong class="text-slate-600"><?= e($s['nisn']) ?></strong></span>
                                    <?php if ($s['uid_rfid']): ?>
                                        <span>&bull; RFID: <span class="font-mono text-slate-500"><?= e($s['uid_rfid']) ?></span></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border border-blue-400 text-blue-600 bg-blue-50/60">
                                    <?= e($s['nama_kelas'] ?? '-') ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="font-extrabold text-emerald-600 text-sm">
                                    <?= formatRupiah($s['saldo_ekantin']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <!-- 1. Detail / Mata -->
                                    <button type="button" onclick="viewSiswaDetail(<?= (int)$s['id'] ?>)" title="Detail Siswa"
                                        class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 hover:bg-sky-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-eye text-xs"></i>
                                    </button>
                                    <!-- 2. Riwayat / Dompet Top-up (Khusus Admin) -->
                                    <?php if (($user['role'] ?? '') === 'admin'): ?>
                                        <button type="button" onclick="openTopupModal(<?= (int)$s['id'] ?>, <?= htmlspecialchars(json_encode($s['nama_siswa']), ENT_QUOTES) ?>, <?= (float)$s['saldo_ekantin'] ?>)" title="Dompet & Top-Up E-Kantin"
                                            class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white transition flex items-center justify-center">
                                            <i class="fa-solid fa-wallet text-xs"></i>
                                        </button>
                                    <?php endif; ?>
                                    <!-- 3. Registrasi Biometrik / Wajah -->
                                    <a href="scan_wajah.php?register=1&tipe=siswa&id=<?= (int)$s['id'] ?>" title="Registrasi Biometrik Wajah"
                                        class="w-8 h-8 rounded-lg <?= (int)$s['status_biometrik'] === 1 ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600' ?> hover:bg-indigo-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-face-smile text-xs"></i>
                                    </a>
                                    <!-- 4. Cetak Kartu ID -->
                                    <a href="cetak_kartu.php?tipe=siswa&id=<?= (int)$s['id'] ?>" target="_blank" title="Cetak Kartu ID"
                                        class="w-8 h-8 rounded-lg bg-cyan-50 text-cyan-600 hover:bg-cyan-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-id-card text-xs"></i>
                                    </a>
                                    <!-- 5. Edit Data -->
                                    <button type="button" onclick='openEditSiswaModal(<?= json_encode([
                                        "id" => (int)$s["id"],
                                        "nisn" => $s["nisn"],
                                        "uid_rfid" => $s["uid_rfid"] ?? "",
                                        "nama_siswa" => $s["nama_siswa"],
                                        "kelas_id" => (int)$s["kelas_id"],
                                        "jenis_kelamin" => $s["jenis_kelamin"],
                                        "nama_ortu" => $s["nama_ortu"] ?? "",
                                        "no_wa_ortu" => $s["no_wa_ortu"] ?? "",
                                        "foto" => $s["foto"] ?? ""
                                    ]) ?>)' title="Edit Data"
                                        class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                    </button>
                                    <!-- 6. Hapus Data -->
                                    <button type="button" onclick="deleteSiswa(<?= (int)$s['id'] ?>, <?= htmlspecialchars(json_encode($s['nama_siswa']), ENT_QUOTES) ?>)" title="Hapus Siswa"
                                        class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-trash text-xs"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- MODAL: Tambah / Edit Siswa -->
<div id="modalSiswaForm" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-[#2563EB] to-indigo-600 text-white flex items-center justify-between">
            <h3 id="modalSiswaTitle" class="font-extrabold text-base">Tambah Siswa Baru</h3>
            <button type="button" onclick="closeModal('modalSiswaForm')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formSiswa" enctype="multipart/form-data" class="p-6 space-y-4 max-h-[85vh] overflow-y-auto custom-scrollbar">
            <input type="hidden" name="action" id="siswaAction" value="create">
            <input type="hidden" name="id" id="siswaId" value="">

            <!-- Upload Foto Siswa -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center gap-3.5">
                <div class="w-14 h-14 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center overflow-hidden border border-white shadow-sm shrink-0">
                    <i id="siswaFotoIcon" class="fa-solid fa-user text-xl"></i>
                    <img id="siswaFotoPreview" src="" alt="Preview Foto" class="hidden w-full h-full object-cover">
                </div>
                <div class="flex-1 min-w-0 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Foto Profil Siswa <span class="text-slate-400 font-normal">(JPG/PNG/WEBP, maks. 10MB)</span></label>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="file" name="foto" id="siswaFotoInput" accept="image/jpeg,image/png,image/webp" onchange="previewSiswaFoto(this)"
                            class="text-[11px] text-slate-600 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                        <label id="wrapResetFotoSiswa" class="hidden inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 cursor-pointer">
                            <input type="checkbox" name="reset_foto" id="siswaResetFoto" value="1"> Hapus Foto
                        </label>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NISN *</label>
                    <input type="text" name="nisn" id="siswaNisn" required placeholder="00812345xx"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">UID Kartu RFID</label>
                    <input type="text" name="uid_rfid" id="siswaRfid" placeholder="Tap / ketik UID RFID"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap Siswa *</label>
                <input type="text" name="nama_siswa" id="siswaNama" required placeholder="Nama lengkap siswa"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kelas *</label>
                    <select name="kelas_id" id="siswaKelas" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <?php foreach ($kelasList as $k): ?>
                            <option value="<?= (int)$k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Jenis Kelamin</label>
                    <select name="jenis_kelamin" id="siswaJk" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <option value="L">Laki-laki (L)</option>
                        <option value="P">Perempuan (P)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Orang Tua / Wali</label>
                    <input type="text" name="nama_ortu" id="siswaOrtu" placeholder="Contoh: Bpk. Santoso"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. WhatsApp Orang Tua</label>
                    <input type="text" name="no_wa_ortu" id="siswaWa" placeholder="0812xxxx / 62812xxxx"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4" id="saldoDanPassWrap">
                <div id="wrapSaldoAwal">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Saldo Awal E-Kantin</label>
                    <input type="number" name="saldo_ekantin" id="siswaSaldo" value="0" min="0"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Password Portal <span class="text-slate-400 font-normal" id="passHint">(default: siswa123)</span></label>
                    <input type="password" name="password" id="siswaPass" placeholder="Kosongkan jika tetap"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('modalSiswaForm')" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-md">Simpan Data</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Detail Siswa -->
<div id="modalDetailSiswa" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 bg-slate-800 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base">Detail Profil &amp; Aktivitas Siswa</h3>
            <button type="button" onclick="closeModal('modalDetailSiswa')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div id="detailSiswaBody" class="p-6 text-sm space-y-4 max-h-[80vh] overflow-y-auto"></div>
    </div>
</div>

<!-- MODAL: Top-Up Dompet E-Kantin -->
<div id="modalTopup" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-emerald-600 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base"><i class="fa-solid fa-wallet mr-2"></i>Top-Up Saldo E-Kantin</h3>
            <button type="button" onclick="closeModal('modalTopup')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formTopup" class="p-6 space-y-4">
            <input type="hidden" name="action" value="topup">
            <input type="hidden" name="id" id="topupSiswaId">
            <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs">
                <div class="font-bold text-slate-700" id="topupSiswaNama"></div>
                <div class="text-emerald-700 font-extrabold text-base mt-0.5" id="topupSaldoSaatIni"></div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nominal Top-Up (Rp)</label>
                <input type="number" name="nominal" id="topupNominal" min="1000" step="500" required placeholder="20000"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                <div class="flex gap-2 mt-2">
                    <?php foreach ([10000, 20000, 50000, 100000] as $nom): ?>
                        <button type="button" onclick="document.getElementById('topupNominal').value=<?= $nom ?>"
                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-100 text-xs font-bold text-slate-700">
                            +<?= number_format($nom/1000, 0) ?>rb
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Keterangan</label>
                <input type="text" name="keterangan" value="Top-up tunai di Admin" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalTopup')" class="px-4 py-2.5 rounded-xl text-xs font-bold bg-slate-100 text-slate-600">Batal</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700">Proses Top-Up</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Import Siswa CSV -->
<div id="modalImportSiswa" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-emerald-800 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base"><i class="fa-solid fa-file-excel mr-2"></i>Import Data Siswa Masal (CSV)</h3>
            <button type="button" onclick="closeModal('modalImportSiswa')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formImportCsv" class="p-6 space-y-4">
            <input type="hidden" name="action" value="import_csv">
            <p class="text-xs text-slate-500">Unggah file CSV sesuai format template agar data siswa, RFID, kelas, dan WA orang tua masuk sekaligus.</p>
            <a href="api/siswa_action.php?action=template_import" class="inline-flex items-center gap-2 text-xs font-bold text-blue-600 hover:underline">
                <i class="fa-solid fa-download"></i> Download Template CSV Import Siswa
            </a>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-xs border border-slate-200 rounded-xl p-2.5 bg-slate-50">
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalImportSiswa')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800">Upload &amp; Import</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Atur Sesi Jam Presensi -->
<div id="modalAturSesi" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-amber-500 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base"><i class="fa-solid fa-clock mr-2"></i>Atur Sesi Jam Presensi</h3>
            <button type="button" onclick="closeModal('modalAturSesi')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formAturSesi" class="p-6 space-y-4">
            <input type="hidden" name="action" value="save_session_time">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Jam Masuk</label>
                <input type="time" name="jam_masuk" value="<?= e(substr($settings['jam_masuk'], 0, 5)) ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Batas Akhir Tepat Waktu (Telat Setelah Jam Ini)</label>
                <input type="time" name="batas_telat" value="<?= e(substr($settings['batas_telat'], 0, 5)) ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pulang</label>
                <input type="time" name="jam_pulang" value="<?= e(substr($settings['jam_pulang'], 0, 5)) ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalAturSesi')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-amber-500 text-white hover:bg-amber-600">Simpan Sesi</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddSiswaModal() {
    document.getElementById('modalSiswaTitle').textContent = 'Tambah Siswa Baru';
    document.getElementById('siswaAction').value = 'create';
    document.getElementById('siswaId').value = '';
    document.getElementById('formSiswa').reset();
    document.getElementById('wrapSaldoAwal').classList.remove('hidden');
    document.getElementById('passHint').textContent = '(default: siswa123)';
    setSiswaFotoPreview('');
    document.getElementById('wrapResetFotoSiswa').classList.add('hidden');
    document.getElementById('siswaResetFoto').checked = false;
    openModal('modalSiswaForm');
}

function openEditSiswaModal(data) {
    document.getElementById('modalSiswaTitle').textContent = 'Edit Data Siswa';
    document.getElementById('siswaAction').value = 'update';
    document.getElementById('siswaId').value = data.id;
    document.getElementById('siswaNisn').value = data.nisn;
    document.getElementById('siswaRfid').value = data.uid_rfid || '';
    document.getElementById('siswaNama').value = data.nama_siswa;
    document.getElementById('siswaKelas').value = data.kelas_id;
    document.getElementById('siswaJk').value = data.jenis_kelamin;
    document.getElementById('siswaOrtu').value = data.nama_ortu || '';
    document.getElementById('siswaWa').value = data.no_wa_ortu || '';
    document.getElementById('siswaPass').value = '';
    document.getElementById('siswaFotoInput').value = '';
    document.getElementById('siswaResetFoto').checked = false;
    setSiswaFotoPreview(data.foto || '');
    document.getElementById('wrapResetFotoSiswa').classList.toggle('hidden', !data.foto);
    document.getElementById('wrapSaldoAwal').classList.add('hidden');
    document.getElementById('passHint').textContent = '(kosongkan jika tidak ubah)';
    openModal('modalSiswaForm');
}

function setSiswaFotoPreview(src) {
    const img = document.getElementById('siswaFotoPreview');
    const icon = document.getElementById('siswaFotoIcon');
    if (src) {
        img.src = src;
        img.classList.remove('hidden');
        icon.classList.add('hidden');
    } else {
        img.src = '';
        img.classList.add('hidden');
        icon.classList.remove('hidden');
    }
}

function previewSiswaFoto(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => setSiswaFotoPreview(e.target.result);
    reader.readAsDataURL(input.files[0]);
}

document.getElementById('formSiswa').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/siswa_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 700);
    } else {
        showToast(data.message, 'error');
    }
});

async function deleteSiswa(id, nama) {
    if (!confirm(`Yakin ingin menghapus data siswa "${nama}"?`)) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    const res = await fetch('api/siswa_action.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 600);
    } else {
        showToast(data.message, 'error');
    }
}

async function viewSiswaDetail(id) {
    const res = await fetch(`api/siswa_action.php?action=detail&id=${id}`);
    const data = await res.json();
    if (!data.success) return showToast(data.message, 'error');
    const s = data.siswa;
    const trxHtml = data.transaksi.length
        ? data.transaksi.map(t => `<div class="flex justify-between text-xs py-1 border-b border-slate-100"><span>${escapeHtml(t.keterangan || t.jenis)}</span><strong class="${t.jenis==='TOPUP'?'text-emerald-600':'text-rose-600'}">${t.jenis==='TOPUP'?'+':'-'}Rp ${Number(t.nominal).toLocaleString('id-ID')}</strong></div>`).join('')
        : '<p class="text-xs text-slate-400">Belum ada transaksi kantin.</p>';
    document.getElementById('detailSiswaBody').innerHTML = `
        <div class="grid grid-cols-2 gap-3 bg-slate-50 p-4 rounded-2xl border border-slate-100 text-xs">
            <div><span class="text-slate-400">Nama Lengkap</span><div class="font-bold text-slate-800">${escapeHtml(s.nama_siswa)}</div></div>
            <div><span class="text-slate-400">NISN / Kelas</span><div class="font-bold text-slate-800">${escapeHtml(s.nisn)} &bull; ${escapeHtml(s.nama_kelas)}</div></div>
            <div><span class="text-slate-400">UID RFID</span><div class="font-mono font-bold text-slate-700">${escapeHtml(s.uid_rfid || '-')}</div></div>
            <div><span class="text-slate-400">Saldo E-Kantin</span><div class="font-extrabold text-emerald-600">Rp ${Number(s.saldo_ekantin).toLocaleString('id-ID')}</div></div>
            <div><span class="text-slate-400">Orang Tua</span><div class="font-bold text-slate-700">${escapeHtml(s.nama_ortu || '-')}</div></div>
            <div><span class="text-slate-400">WA Orang Tua</span><div class="font-bold text-emerald-700">${escapeHtml(s.no_wa_ortu || '-')}</div></div>
        </div>
        <div>
            <h4 class="font-bold text-xs uppercase text-slate-500 mb-2">Mutasi E-Kantin Terakhir</h4>
            ${trxHtml}
        </div>
    `;
    openModal('modalDetailSiswa');
}

function openTopupModal(id, nama, saldo) {
    document.getElementById('topupSiswaId').value = id;
    document.getElementById('topupSiswaNama').textContent = nama;
    document.getElementById('topupSaldoSaatIni').textContent = 'Saldo saat ini: Rp ' + Number(saldo).toLocaleString('id-ID');
    document.getElementById('topupNominal').value = '';
    openModal('modalTopup');
}

document.getElementById('formTopup').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/siswa_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 700);
    } else {
        showToast(data.message, 'error');
    }
});

document.getElementById('formImportCsv').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/siswa_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 900);
    } else {
        showToast(data.message, 'error');
    }
});

document.getElementById('formAturSesi').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/siswa_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        closeModal('modalAturSesi');
    } else {
        showToast(data.message, 'error');
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

