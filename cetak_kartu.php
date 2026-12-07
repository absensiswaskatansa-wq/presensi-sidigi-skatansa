<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$tipe    = ($_GET['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
$id      = (int)($_GET['id'] ?? 0);
$kelasId = (int)($_GET['kelas_id'] ?? 0);

$cards = [];
if ($tipe === 'siswa') {
    $where = ["s.is_active = 1"];
    $params = [];
    if ($id > 0) {
        $where[] = "s.id = ?";
        $params[] = $id;
    } elseif ($kelasId > 0) {
        $where[] = "s.kelas_id = ?";
        $params[] = $kelasId;
    }
    $st = $pdo->prepare(
        "SELECT s.id, s.nisn AS kode, s.uid_rfid, s.nama_siswa AS nama, k.nama_kelas AS sub, s.foto
         FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
         WHERE " . implode(' AND ', $where) . " ORDER BY k.nama_kelas, s.nama_siswa LIMIT 36"
    );
    $st->execute($params);
    $cards = $st->fetchAll();
} else {
    $where = ["is_active = 1"];
    $params = [];
    if ($id > 0) {
        $where[] = "id = ?";
        $params[] = $id;
    }
    $st = $pdo->prepare(
        "SELECT id, nip AS kode, uid_rfid, nama_guru AS nama, jabatan AS sub, foto
         FROM guru WHERE " . implode(' AND ', $where) . " ORDER BY id ASC"
    );
    $st->execute($params);
    $cards = $st->fetchAll();
}

$pageTitle = 'Cetak Kartu ID';
include __DIR__ . '/includes/header.php';
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<div class="no-print bg-white border-b border-slate-200 px-6 py-4 flex items-center justify-between sticky top-0 z-30">
    <div class="flex items-center gap-3">
        <a href="<?= $tipe === 'guru' ? 'guru.php' : 'siswa.php' ?>" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">
            <i class="fa-solid fa-arrow-left mr-1"></i>Kembali
        </a>
        <h1 class="font-extrabold text-slate-800 text-base">Cetak Kartu ID <?= $tipe === 'guru' ? 'Guru' : 'Pelajar' ?> (<?= count($cards) ?> Kartu)</h1>
    </div>
    <button type="button" onclick="window.print()" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-md">
        <i class="fa-solid fa-print mr-1.5"></i>Print / Simpan PDF
    </button>
</div>

<div class="max-w-6xl mx-auto p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($cards as $idx => $c):
        $qrPayload = strtoupper($tipe) . ':' . $c['kode'];
    ?>
        <div class="bg-white rounded-2xl overflow-hidden border border-slate-200 shadow-lg flex flex-col justify-between break-inside-avoid" style="min-height: 225px;">
            <?php $logoUrl = getSchoolLogoUrl($settings); ?>
            <div class="bg-gradient-to-r from-[#2563EB] to-indigo-700 px-4 py-3 text-white flex items-center justify-between">
                <div>
                    <div class="text-xs font-extrabold tracking-wider uppercase"><?= e($settings['nama_sekolah']) ?></div>
                    <div class="text-[10px] text-blue-100">KARTU <?= $tipe === 'guru' ? 'IDENTITAS GURU' : 'PELAJAR & E-KANTIN' ?></div>
                </div>
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-8 h-8 rounded-full bg-white object-contain p-0.5">
                <?php else: ?>
                    <i class="fa-solid fa-graduation-cap text-amber-300 text-lg"></i>
                <?php endif; ?>
            </div>

            <div class="p-4 flex items-center gap-4 flex-1">
                <div class="flex flex-col items-center gap-2 shrink-0">
                    <?= renderAvatar($c['nama'], $c['foto'], 'w-16 h-16 text-base', 'bg-blue-100 text-blue-700') ?>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-blue-50 text-blue-700 border border-blue-200">
                        <?= e($c['sub'] ?: '-') ?>
                    </span>
                </div>

                <div class="min-w-0 flex-1 space-y-1">
                    <div class="text-sm font-extrabold text-slate-800 leading-snug"><?= e($c['nama']) ?></div>
                    <div class="text-[11px] font-mono text-slate-500"><?= $tipe === 'guru' ? 'NIP' : 'NISN' ?>: <strong class="text-slate-700"><?= e($c['kode']) ?></strong></div>
                    <div class="text-[10px] font-mono text-slate-400">RFID: <?= e($c['uid_rfid'] ?: '-') ?></div>
                </div>

                <div id="qr-card-<?= $idx ?>" class="p-1.5 bg-white border border-slate-200 rounded-xl shrink-0"></div>
            </div>

            <div class="bg-amber-400 h-1.5 w-full"></div>
        </div>
        <script>
        new QRCode(document.getElementById('qr-card-<?= $idx ?>'), {
            text: <?= json_encode($qrPayload) ?>,
            width: 64,
            height: 64
        });
        </script>
    <?php endforeach; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

