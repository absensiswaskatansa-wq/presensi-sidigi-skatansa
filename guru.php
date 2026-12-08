<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$searchQ = trim($_GET['q'] ?? '');
$params = [];
$where = "WHERE is_active = 1";
if ($searchQ !== '') {
    $where .= " AND (nama_guru LIKE ? OR nip LIKE ? OR jabatan LIKE ? OR uid_rfid LIKE ?)";
    $like = "%$searchQ%";
    $params = [$like, $like, $like, $like];
}

$stmt = $pdo->prepare("SELECT * FROM guru $where ORDER BY id ASC");
$stmt->execute($params);
$guruList = $stmt->fetchAll();

$jabatanOptions = ['GURU', 'Guru Produktif', 'GURU MAPEL', 'Waka kesiswaan', 'Waka kurikulum', 'Waka Humas', 'Kepala sekolah'];

$pageTitle = 'Manajemen Data Guru';
$activeMenu = 'guru';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header Kartu Putih -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB] tracking-tight">Manajemen Data Guru</h1>
            <p class="text-xs font-semibold text-slate-400 mt-1.5">
                <span class="live-date-normal"><?= e(formatTanggalIndo()) ?></span>
                <span class="mx-1.5">|</span>
                <span class="live-clock font-mono text-slate-600 font-bold"><?= date('H.i.s') ?></span>
            </p>
        </div>

        <button type="button" onclick="openAddGuruModal()"
            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-full bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-bold shadow-lg shadow-blue-600/25 transition">
            <i class="fa-solid fa-plus"></i>
            <span>Tambah Guru</span>
        </button>
    </section>

    <!-- 4 Kartu Aksi Cepat Sejajar -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- 1. Data Masal — Import Guru (Hijau Tua) -->
        <button type="button" onclick="openModal('modalImportGuru')"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-700 to-green-900 hover:brightness-110 shadow-lg shadow-emerald-900/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-200">Data Masal</div>
                <div class="text-base font-extrabold mt-0.5">Import Guru</div>
                <div class="text-[11px] text-emerald-100/80 mt-1">Upload CSV / Excel</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-file-excel text-2xl"></i>
            </div>
        </button>

        <!-- 2. Pengaturan — Atur Sesi (Kuning/Oranye) -->
        <button type="button" onclick="openModal('modalAturSesiGuru')"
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
        <a href="cetak_kartu.php?tipe=guru" target="_blank"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-cyan-500 to-sky-600 hover:brightness-110 shadow-lg shadow-cyan-500/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-cyan-100">Kartu ID</div>
                <div class="text-base font-extrabold mt-0.5">Cetak Kartu</div>
                <div class="text-[11px] text-cyan-50/90 mt-1">Kartu guru + QR</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-print text-2xl"></i>
            </div>
        </a>

        <!-- 4. Download — Data Guru (Hijau Gelap) -->
        <a href="api/guru_action.php?action=export"
            class="text-left rounded-2xl p-5 text-white bg-gradient-to-br from-teal-700 to-emerald-950 hover:brightness-110 shadow-lg shadow-teal-900/15 transition flex items-center justify-between gap-3">
            <div>
                <div class="text-[11px] font-bold uppercase tracking-wider text-teal-200">Download</div>
                <div class="text-base font-extrabold mt-0.5">Data Guru</div>
                <div class="text-[11px] text-teal-100/80 mt-1">Ekspor file CSV/Excel</div>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-file-arrow-down text-2xl"></i>
            </div>
        </a>
    </section>

    <!-- Panel Pencarian & Tabel Data Guru -->
    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <!-- Baris Filter -->
        <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-2.5 shrink-0">
                <h2 class="text-lg font-extrabold text-slate-800">Daftar Guru</h2>
                <span class="px-3 py-0.5 rounded-full text-xs font-extrabold bg-blue-100 text-blue-700">
                    <?= count($guruList) ?>
                </span>
            </div>
            <form method="GET" class="flex-1 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <div class="relative flex-1">
                    <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" name="q" value="<?= e($searchQ) ?>"
                        placeholder="Cari Guru berdasarkan Nama, NIP atau Jabatan..."
                        class="w-full pl-11 pr-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-medium focus:outline-none focus:border-blue-500 focus:bg-white transition">
                </div>
                <button type="submit"
                    class="px-6 py-2.5 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-bold shadow-md shadow-blue-600/20 transition shrink-0">
                    <i class="fa-solid fa-filter mr-1.5"></i>Terapkan Filter
                </button>
            </form>
        </div>

        <!-- Tabel Data Guru -->
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50/90 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold border-b border-slate-100">
                    <tr>
                        <th class="px-5 py-3.5">FOTO</th>
                        <th class="px-5 py-3.5">NIP</th>
                        <th class="px-5 py-3.5">RFID UID</th>
                        <th class="px-5 py-3.5">NAMA LENGKAP</th>
                        <th class="px-5 py-3.5">JABATAN</th>
                        <th class="px-5 py-3.5">NO. WHATSAPP</th>
                        <th class="px-5 py-3.5">BIOMETRIK</th>
                        <th class="px-5 py-3.5 text-center">AKSI</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($guruList)): ?>
                        <tr><td colspan="8" class="px-6 py-10 text-center text-slate-400">Tidak ada data guru yang ditemukan.</td></tr>
                    <?php else: foreach ($guruList as $g): ?>
                        <tr class="hover:bg-blue-50/30 transition">
                            <td class="px-5 py-3.5">
                                <?= renderAvatar($g['nama_guru'], $g['foto'], 'w-11 h-11 text-xs', 'bg-indigo-100 text-indigo-700') ?>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-mono font-bold border border-slate-300 text-slate-600 bg-slate-50">
                                    <?= e($g['nip']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-mono font-semibold border border-slate-300 text-slate-500 bg-white">
                                    <?= e($g['uid_rfid'] ?: '-') ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800"><?= e($g['nama_guru']) ?></div>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-blue-50 text-blue-700">
                                    <?= e($g['jabatan']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600">
                                    <i class="fa-brands fa-whatsapp text-emerald-500"></i>
                                    <?= e($g['no_wa'] ?: '-') ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <?php if ((int)$g['status_biometrik'] === 1): ?>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">
                                        &check; Terdaftar
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-600">
                                        Belum Terdaftar
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-center gap-1.5">
                                    <!-- 1. Registrasi Wajah / Biometrik -->
                                    <a href="scan_wajah.php?register=1&tipe=guru&id=<?= (int)$g['id'] ?>" title="Registrasi Wajah / Biometrik"
                                        class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 hover:bg-indigo-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-face-smile text-xs"></i>
                                    </a>
                                    <!-- 2. Cetak Kartu ID -->
                                    <a href="cetak_kartu.php?tipe=guru&id=<?= (int)$g['id'] ?>" target="_blank" title="Cetak Kartu ID"
                                        class="w-8 h-8 rounded-lg bg-cyan-50 text-cyan-600 hover:bg-cyan-600 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-id-card text-xs"></i>
                                    </a>
                                    <!-- 3. Edit Data -->
                                    <button type="button" onclick='openEditGuruModal(<?= json_encode([
                                        "id" => (int)$g["id"],
                                        "nip" => $g["nip"],
                                        "uid_rfid" => $g["uid_rfid"] ?? "",
                                        "nama_guru" => $g["nama_guru"],
                                        "jabatan" => $g["jabatan"],
                                        "no_wa" => $g["no_wa"] ?? "",
                                        "foto" => resolveAssetUrl($g["foto"] ?? "") ?? ""
                                    ]) ?>)' title="Edit Data"
                                        class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white transition flex items-center justify-center">
                                        <i class="fa-solid fa-pen-to-square text-xs"></i>
                                    </button>
                                    <!-- 4. Hapus Data -->
                                    <button type="button" onclick="deleteGuru(<?= (int)$g['id'] ?>, <?= htmlspecialchars(json_encode($g['nama_guru']), ENT_QUOTES) ?>)" title="Hapus Guru"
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

<!-- MODAL: Tambah / Edit Guru -->
<div id="modalGuruForm" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-[#2563EB] to-indigo-600 text-white flex items-center justify-between">
            <h3 id="modalGuruTitle" class="font-extrabold text-base">Tambah Data Guru</h3>
            <button type="button" onclick="closeModal('modalGuruForm')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formGuru" enctype="multipart/form-data" class="p-6 space-y-4 max-h-[85vh] overflow-y-auto custom-scrollbar">
            <input type="hidden" name="action" id="guruAction" value="create">
            <input type="hidden" name="id" id="guruId" value="">

            <!-- Upload Foto Guru -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 flex items-center gap-3.5">
                <div class="w-14 h-14 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center overflow-hidden border border-white shadow-sm shrink-0">
                    <i id="guruFotoIcon" class="fa-solid fa-user-tie text-xl"></i>
                    <img id="guruFotoPreview" src="" alt="Preview Foto" class="hidden w-full h-full object-cover">
                </div>
                <div class="flex-1 min-w-0 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Foto Profil Guru <span class="text-slate-400 font-normal">(JPG/PNG/WEBP, maks. 10MB)</span></label>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="file" name="foto" id="guruFotoInput" accept="image/jpeg,image/png,image/webp" onchange="previewGuruFoto(this)"
                            class="text-[11px] text-slate-600 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                        <label id="wrapResetFotoGuru" class="hidden inline-flex items-center gap-1 text-[11px] font-bold text-rose-600 cursor-pointer">
                            <input type="checkbox" name="reset_foto" id="guruResetFoto" value="1"> Hapus Foto
                        </label>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NIP *</label>
                    <input type="text" name="nip" id="guruNip" required placeholder="TB-2026-0008"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">RFID UID</label>
                    <input type="text" name="uid_rfid" id="guruRfid" placeholder="Contoh: 3281061188"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap &amp; Gelar *</label>
                <input type="text" name="nama_guru" id="guruNama" required placeholder="Contoh: Budi Santoso, S.Pd."
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Jabatan *</label>
                    <input type="text" name="jabatan" id="guruJabatan" list="jabatanList" required value="GURU"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    <datalist id="jabatanList">
                        <?php foreach ($jabatanOptions as $jb): ?>
                            <option value="<?= e($jb) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">No. WhatsApp</label>
                    <input type="text" name="no_wa" id="guruWa" placeholder="0812xxxx / 62812xxxx"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Password Portal <span class="text-slate-400 font-normal" id="guruPassHint">(default: guru123)</span></label>
                <input type="password" name="password" id="guruPass" placeholder="Kosongkan jika tetap"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('modalGuruForm')" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-md">Simpan Guru</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Import Guru CSV -->
<div id="modalImportGuru" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-emerald-800 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base"><i class="fa-solid fa-file-excel mr-2"></i>Import Data Guru Masal (CSV)</h3>
            <button type="button" onclick="closeModal('modalImportGuru')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formImportGuruCsv" class="p-6 space-y-4">
            <input type="hidden" name="action" value="import_csv">
            <p class="text-xs text-slate-500">Unggah file CSV sesuai format template agar data guru, RFID, jabatan, dan nomor WhatsApp masuk sekaligus (password default: <code>guru123</code>).</p>
            <a href="api/guru_action.php?action=template_import" class="inline-flex items-center gap-2 text-xs font-bold text-blue-600 hover:underline">
                <i class="fa-solid fa-download"></i> Download Template CSV Import Guru
            </a>
            <input type="file" name="csv_file" accept=".csv" required class="w-full text-xs border border-slate-200 rounded-xl p-2.5 bg-slate-50">
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal('modalImportGuru')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-emerald-700 text-white hover:bg-emerald-800">Upload &amp; Import</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: Atur Sesi Jam Presensi -->
<div id="modalAturSesiGuru" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-amber-500 text-white flex items-center justify-between">
            <h3 class="font-extrabold text-base"><i class="fa-solid fa-clock mr-2"></i>Atur Sesi Jam Presensi</h3>
            <button type="button" onclick="closeModal('modalAturSesiGuru')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <form id="formAturSesiGuru" class="p-6 space-y-4">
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
                <button type="button" onclick="closeModal('modalAturSesiGuru')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-amber-500 text-white hover:bg-amber-600">Simpan Sesi</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddGuruModal() {
    document.getElementById('modalGuruTitle').textContent = 'Tambah Data Guru';
    document.getElementById('guruAction').value = 'create';
    document.getElementById('guruId').value = '';
    document.getElementById('formGuru').reset();
    document.getElementById('guruJabatan').value = 'GURU';
    document.getElementById('guruPassHint').textContent = '(default: guru123)';
    setGuruFotoPreview('');
    document.getElementById('wrapResetFotoGuru').classList.add('hidden');
    document.getElementById('guruResetFoto').checked = false;
    openModal('modalGuruForm');
}

function openEditGuruModal(d) {
    document.getElementById('modalGuruTitle').textContent = 'Edit Data Guru';
    document.getElementById('guruAction').value = 'update';
    document.getElementById('guruId').value = d.id;
    document.getElementById('guruNip').value = d.nip;
    document.getElementById('guruRfid').value = d.uid_rfid || '';
    document.getElementById('guruNama').value = d.nama_guru;
    document.getElementById('guruJabatan').value = d.jabatan;
    document.getElementById('guruWa').value = d.no_wa || '';
    document.getElementById('guruPass').value = '';
    document.getElementById('guruFotoInput').value = '';
    document.getElementById('guruResetFoto').checked = false;
    setGuruFotoPreview(d.foto || '');
    document.getElementById('wrapResetFotoGuru').classList.toggle('hidden', !d.foto);
    document.getElementById('guruPassHint').textContent = '(kosongkan jika tidak ubah)';
    openModal('modalGuruForm');
}

function setGuruFotoPreview(src) {
    const img = document.getElementById('guruFotoPreview');
    const icon = document.getElementById('guruFotoIcon');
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

function previewGuruFoto(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = e => setGuruFotoPreview(e.target.result);
    reader.readAsDataURL(input.files[0]);
}

document.getElementById('formGuru').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/guru_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 700);
    } else {
        showToast(data.message, 'error');
    }
});

async function deleteGuru(id, nama) {
    if (!confirm(`Yakin ingin menghapus data guru "${nama}"?`)) return;
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    const res = await fetch('api/guru_action.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 600);
    } else {
        showToast(data.message, 'error');
    }
}

document.getElementById('formImportGuruCsv').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/guru_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => location.reload(), 900);
    } else {
        showToast(data.message, 'error');
    }
});

document.getElementById('formAturSesiGuru').addEventListener('submit', async e => {
    e.preventDefault();
    const res = await fetch('api/guru_action.php', { method: 'POST', body: new FormData(e.target) });
    const data = await res.json();
    if (data.success) {
        showToast(data.message, 'success');
        closeModal('modalAturSesiGuru');
    } else {
        showToast(data.message, 'error');
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

