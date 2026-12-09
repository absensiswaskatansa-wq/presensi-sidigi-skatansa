<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$pdo = getDB();
$settings = getSettings();
$today = date('Y-m-d');
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'manual_presensi') {
        $tipe   = ($_POST['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
        $refId  = (int)($_POST['ref_id'] ?? 0);
        $tgl    = $_POST['tanggal'] ?? $today;
        $status = in_array($_POST['status'] ?? '', ['HADIR', 'TELAT', 'IZIN', 'SAKIT', 'ALPHA'], true) ? $_POST['status'] : 'HADIR';
        $jamMasuk  = !empty($_POST['jam_masuk']) ? $_POST['jam_masuk'] . ':00' : null;
        $jamPulang = !empty($_POST['jam_pulang']) ? $_POST['jam_pulang'] . ':00' : null;
        $ket    = trim($_POST['keterangan'] ?? 'Input manual oleh Admin');

        if ($refId > 0) {
            $chk = $pdo->prepare("SELECT id FROM presensi WHERE tipe=? AND ref_id=? AND tanggal=?");
            $chk->execute([$tipe, $refId, $tgl]);
            $ex = $chk->fetch();
            if ($ex) {
                $pdo->prepare("UPDATE presensi SET jam_masuk=?, jam_pulang=?, status=?, keterangan=?, metode_masuk='MANUAL' WHERE id=?")
                    ->execute([$jamMasuk, $jamPulang, $status, $ket, $ex['id']]);
            } else {
                $pdo->prepare("INSERT INTO presensi (tipe, ref_id, tanggal, jam_masuk, jam_pulang, metode_masuk, status, keterangan) VALUES (?, ?, ?, ?, ?, 'MANUAL', ?, ?)")
                    ->execute([$tipe, $refId, $tgl, $jamMasuk, $jamPulang, $status, $ket]);
            }
            $flash = "Presensi manual berhasil disimpan ($status).";
        }
    } elseif ($act === 'approve_izin') {
        $izinId = (int)($_POST['izin_id'] ?? 0);
        $decision = ($_POST['decision'] ?? '') === 'DISETUJUI' ? 'DISETUJUI' : 'DITOLAK';
        $res = processIzinApproval($izinId, $decision, $user['nama_lengkap']);
        $flash = $res['message'];
    }
}

$siswaList = $pdo->query("SELECT s.id, s.nama_siswa, s.nisn, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.is_active=1 ORDER BY k.nama_kelas, s.nama_siswa")->fetchAll();
$guruList = $pdo->query("SELECT id, nama_guru, nip, jabatan FROM guru WHERE is_active=1 ORDER BY nama_guru")->fetchAll();

$izinPending = $pdo->query(
    "SELECT i.*, s.nama_siswa, s.nisn, k.nama_kelas
     FROM izin_online i
     LEFT JOIN siswa s ON i.tipe='siswa' AND s.id=i.ref_id
     LEFT JOIN kelas k ON k.id=s.kelas_id
     ORDER BY CASE i.status_approval WHEN 'PENDING' THEN 1 WHEN 'DISETUJUI' THEN 2 WHEN 'DITOLAK' THEN 3 ELSE 4 END, i.id DESC LIMIT 20"
)->fetchAll();

$pageTitle = 'Input Manual & Persetujuan Izin';
$activeMenu = ($user['role'] ?? '') === 'piket' ? 'input_manual' : 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
        <h1 class="text-2xl font-extrabold text-[#2563EB]">Input Presensi Manual &amp; Persetujuan Izin</h1>
        <p class="text-xs text-slate-500 mt-1">Catat kehadiran manual atau setujui pengajuan izin/sakit online dari siswa.</p>
    </section>

    <?php if ($flash): ?>
        <div class="px-4 py-3 rounded-2xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-semibold">
            <i class="fa-solid fa-circle-check mr-1.5"></i><?= e($flash) ?>
        </div>
    <?php endif; ?>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Form Input Manual -->
        <div class="lg:col-span-5 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Form Input Presensi Manual</h2>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="manual_presensi">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tipe Pengguna</label>
                    <select name="tipe" id="manualTipe" onchange="switchManualList()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                        <option value="siswa">Siswa</option>
                        <option value="guru">Guru</option>
                    </select>
                </div>

                <div id="wrapSelectSiswa">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Siswa</label>
                    <select id="selectSiswaRef" name="ref_id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <?php foreach ($siswaList as $s): ?>
                            <option value="<?= (int)$s['id'] ?>">[<?= e($s['nama_kelas']) ?>] <?= e($s['nama_siswa']) ?> (<?= e($s['nisn']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="wrapSelectGuru" class="hidden">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Guru</label>
                    <select id="selectGuruRef" disabled class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <?php foreach ($guruList as $g): ?>
                            <option value="<?= (int)$g['id'] ?>"><?= e($g['nama_guru']) ?> (<?= e($g['nip']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal</label>
                        <input type="date" name="tanggal" value="<?= e($today) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Status</label>
                        <select name="status" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                            <option value="HADIR">HADIR</option>
                            <option value="TELAT">TELAT</option>
                            <option value="IZIN">IZIN</option>
                            <option value="SAKIT">SAKIT</option>
                            <option value="ALPHA">ALPHA</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jam Masuk (Opsional)</label>
                        <input type="time" name="jam_masuk" value="06:55" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pulang (Opsional)</label>
                        <input type="time" name="jam_pulang" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" placeholder="Catatan presensi..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>

                <button type="submit" class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow-md">
                    Simpan Presensi Manual
                </button>
            </form>
        </div>

        <!-- Daftar Pengajuan Izin Online -->
        <div id="approval-izin" class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Daftar Pengajuan Izin / Sakit Online (Approval Admin)</h2>
            <div class="space-y-3 max-h-[520px] overflow-y-auto custom-scrollbar">
                <?php if (empty($izinPending)): ?>
                    <p class="text-xs text-slate-400 text-center py-8">Belum ada pengajuan izin online.</p>
                <?php else: foreach ($izinPending as $iz):
                    $stB = $iz['status_approval'] === 'DISETUJUI' ? 'bg-emerald-100 text-emerald-700' : ($iz['status_approval'] === 'DITOLAK' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                ?>
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-slate-800 text-sm"><?= e($iz['nama_siswa'] ?? 'User') ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700"><?= e($iz['nama_kelas'] ?? '-') ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $stB ?>"><?= e($iz['status_approval']) ?></span>
                            </div>
                            <div class="text-xs font-semibold text-slate-600">
                                <?= e($iz['jenis']) ?> &bull; <?= e($iz['tanggal_mulai']) ?> s/d <?= e($iz['tanggal_selesai']) ?>
                            </div>
                            <p class="text-xs text-slate-500"><?= e($iz['alasan']) ?></p>
                            <?= renderIzinLampiranButton($iz['lampiran'] ?? null, ($iz['nama_siswa'] ?? 'Siswa') . ' - ' . $iz['jenis']) ?>
                        </div>

                        <?php if ($iz['status_approval'] === 'PENDING'): ?>
                            <div class="flex items-center gap-2 shrink-0">
                                <form method="POST">
                                    <input type="hidden" name="action" value="approve_izin">
                                    <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                    <input type="hidden" name="decision" value="DISETUJUI">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">Setujui</button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="action" value="approve_izin">
                                    <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                    <input type="hidden" name="decision" value="DITOLAK">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-700">Tolak</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </section>
</main>

<script>
function switchManualList() {
    const t = document.getElementById('manualTipe').value;
    const ws = document.getElementById('wrapSelectSiswa');
    const wg = document.getElementById('wrapSelectGuru');
    const ss = document.getElementById('selectSiswaRef');
    const sg = document.getElementById('selectGuruRef');

    if (t === 'guru') {
        ws.classList.add('hidden');
        wg.classList.remove('hidden');
        ss.disabled = true; ss.removeAttribute('name');
        sg.disabled = false; sg.setAttribute('name', 'ref_id');
    } else {
        wg.classList.add('hidden');
        ws.classList.remove('hidden');
        sg.disabled = true; sg.removeAttribute('name');
        ss.disabled = false; ss.setAttribute('name', 'ref_id');
    }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

