<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$flash = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'create') {
        $nama = trim($_POST['nama_kelas'] ?? '');
        $jur  = trim($_POST['jurusan'] ?? '');
        $tkt  = trim($_POST['tingkat'] ?? '10');
        $wali = (int)($_POST['wali_kelas_id'] ?? 0) ?: null;
        if ($nama !== '') {
            try {
                $pdo->prepare("INSERT INTO kelas (nama_kelas, jurusan, tingkat, wali_kelas_id) VALUES (?, ?, ?, ?)")
                    ->execute([$nama, $jur, $tkt, $wali]);
                $flash = "Kelas $nama berhasil ditambahkan.";
            } catch (PDOException $e) {
                $flash = "Nama kelas sudah ada.";
                $flashType = 'error';
            }
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM kelas WHERE id = ?")->execute([$id]);
            $flash = "Kelas berhasil dihapus.";
        } catch (PDOException $e) {
            $flash = "Kelas tidak bisa dihapus karena masih memiliki siswa terdaftar.";
            $flashType = 'error';
        }
    }
}

$kelasList = $pdo->query(
    "SELECT k.*, g.nama_guru AS wali_nama,
            (SELECT COUNT(*) FROM siswa s WHERE s.kelas_id = k.id AND s.is_active = 1) AS jumlah_siswa
     FROM kelas k
     LEFT JOIN guru g ON g.id = k.wali_kelas_id
     ORDER BY k.nama_kelas ASC"
)->fetchAll();

$guruList = $pdo->query("SELECT id, nama_guru FROM guru WHERE is_active = 1 ORDER BY nama_guru ASC")->fetchAll();

$pageTitle = 'Manajemen Kelas';
$activeMenu = 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">Manajemen Data Kelas</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola daftar kelas, jurusan, dan wali kelas SMK.</p>
        </div>
        <button type="button" onclick="openModal('modalTambahKelas')" class="px-5 py-2.5 rounded-full bg-[#2563EB] hover:bg-blue-700 text-white text-sm font-bold shadow-md">
            <i class="fa-solid fa-plus mr-1.5"></i>Tambah Kelas
        </button>
    </section>

    <?php if ($flash): ?>
        <div class="px-4 py-3 rounded-2xl text-sm font-semibold <?= $flashType === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' ?>">
            <?= e($flash) ?>
        </div>
    <?php endif; ?>

    <section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($kelasList as $k): ?>
            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col justify-between gap-4">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="px-3.5 py-1 rounded-full text-sm font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                            <?= e($k['nama_kelas']) ?>
                        </span>
                        <span class="text-xs font-bold text-slate-400">Tingkat <?= e($k['tingkat']) ?></span>
                    </div>
                    <h3 class="text-base font-bold text-slate-800 mt-3"><?= e($k['jurusan'] ?: 'Kompetensi Keahlian') ?></h3>
                    <p class="text-xs text-slate-500 mt-1">
                        <i class="fa-solid fa-chalkboard-user text-blue-500 mr-1"></i>Wali Kelas: <strong><?= e($k['wali_nama'] ?: 'Belum ditentukan') ?></strong>
                    </p>
                </div>
                <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-xs font-extrabold text-emerald-600">
                        <i class="fa-solid fa-users mr-1"></i><?= (int)$k['jumlah_siswa'] ?> Siswa
                    </span>
                    <form method="POST" onsubmit="return confirm('Hapus kelas <?= e($k['nama_kelas']) ?>?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white text-xs font-bold transition">
                            <i class="fa-solid fa-trash"></i> Hapus
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</main>

<!-- Modal Tambah Kelas -->
<div id="modalTambahKelas" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-blue-600 text-white flex items-center justify-between">
            <h3 class="font-extrabold">Tambah Kelas Baru</h3>
            <button type="button" onclick="closeModal('modalTambahKelas')"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="action" value="create">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Kelas *</label>
                <input type="text" name="nama_kelas" required placeholder="Contoh: 11-RPL" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Jurusan / Program Keahlian</label>
                <input type="text" name="jurusan" placeholder="Contoh: Rekayasa Perangkat Lunak" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tingkat</label>
                    <select name="tingkat" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <option value="10">10</option>
                        <option value="11">11</option>
                        <option value="12">12</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Wali Kelas</label>
                    <select name="wali_kelas_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <option value="">-- Pilih --</option>
                        <?php foreach ($guruList as $g): ?>
                            <option value="<?= (int)$g['id'] ?>"><?= e($g['nama_guru']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('modalTambahKelas')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white">Simpan</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

