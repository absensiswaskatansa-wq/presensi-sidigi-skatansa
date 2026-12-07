<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('siswa');
$pdo = getDB();
$settings = getSettings();
$siswaId = (int)$user['id'];
$today = date('Y-m-d');

// Ambil profil siswa lengkap
$stmtS = $pdo->prepare(
    "SELECT s.*, k.nama_kelas, k.jurusan
     FROM siswa s
     LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE s.id = ? LIMIT 1"
);
$stmtS->execute([$siswaId]);
$siswa = $stmtS->fetch();

$flashSuccess = '';
$flashError = '';

// Handle Pengajuan Izin/Sakit Online
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajukan_izin') {
    $tglMulai   = $_POST['tanggal_mulai'] ?? $today;
    $tglSelesai = $_POST['tanggal_selesai'] ?? $tglMulai;
    $jenis      = in_array($_POST['jenis'] ?? '', ['IZIN', 'SAKIT'], true) ? $_POST['jenis'] : 'IZIN';
    $alasan     = trim($_POST['alasan'] ?? '');

    if ($alasan === '' || $tglMulai === '') {
        $flashError = 'Harap lengkapi alasan dan tanggal pengajuan.';
    } elseif (empty($_FILES['lampiran']['tmp_name']) || (int)($_FILES['lampiran']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $flashError = 'Wajib melampirkan foto keadaan murid atau surat dokter untuk mengirim pengajuan.';
    } else {
        $uploadRes = handleProfilePhotoUpload('lampiran', 'izin_' . $siswaId, null, false, 'lampiran', 10 * 1024 * 1024);
        if (!$uploadRes['ok'] || empty($uploadRes['path'])) {
            $flashError = $uploadRes['message'] ?? 'Gagal mengunggah gambar lampiran.';
        } else {
            if ($tglSelesai < $tglMulai) {
                $tglSelesai = $tglMulai;
            }
            $ins = $pdo->prepare(
                "INSERT INTO izin_online (tipe, ref_id, tanggal_mulai, tanggal_selesai, jenis, alasan, lampiran, status_approval)
                 VALUES ('siswa', ?, ?, ?, ?, ?, ?, 'PENDING')"
            );
            $ins->execute([$siswaId, $tglMulai, $tglSelesai, $jenis, $alasan, $uploadRes['path']]);

            if (!empty($siswa['no_wa_ortu'])) {
                $msg = "[{$settings['nama_sekolah']}] Pengajuan *$jenis* untuk ananda *{$siswa['nama_siswa']}* ({$siswa['nama_kelas']}) tanggal $tglMulai s/d $tglSelesai (dengan lampiran foto) telah diterima dan berstatus *MENUNGGU PERSETUJUAN*.";
                queueAndSendWhatsApp($siswa['no_wa_ortu'], $siswa['nama_ortu'] ?: $siswa['nama_siswa'], $msg, 'IZIN');
            }

            $flashSuccess = 'Pengajuan izin/sakit beserta foto lampiran berhasil dikirim dan menunggu persetujuan wali kelas/admin.';
        }
    }
}

// Presensi Hari Ini
$stToday = $pdo->prepare("SELECT * FROM presensi WHERE tipe='siswa' AND ref_id=? AND tanggal=? LIMIT 1");
$stToday->execute([$siswaId, $today]);
$presensiToday = $stToday->fetch();

// Persentase Kehadiran (30 hari terakhir / bulan berjalan)
$bulanAwal = date('Y-m-01');
$bulanAkhir = date('Y-m-t');
$stStat = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_hari,
        SUM(CASE WHEN status IN ('HADIR','TELAT') THEN 1 ELSE 0 END) AS total_hadir,
        SUM(CASE WHEN status = 'TELAT' THEN 1 ELSE 0 END) AS total_telat
     FROM presensi
     WHERE tipe='siswa' AND ref_id=? AND tanggal BETWEEN ? AND ?"
);
$stStat->execute([$siswaId, $bulanAwal, $bulanAkhir]);
$statBulan = $stStat->fetch();
$totalRec = (int)($statBulan['total_hari'] ?? 0);
$totalHadir = (int)($statBulan['total_hadir'] ?? 0);
$persenHadir = $totalRec > 0 ? round(($totalHadir / $totalRec) * 100, 1) : 100;

// Riwayat Presensi Terbaru
$stHist = $pdo->prepare("SELECT * FROM presensi WHERE tipe='siswa' AND ref_id=? ORDER BY tanggal DESC LIMIT 12");
$stHist->execute([$siswaId]);
$riwayatPresensi = $stHist->fetchAll();

// Riwayat Notifikasi WA Orang Tua
$waPhone = normalizePhoneWA($siswa['no_wa_ortu'] ?? '');
$riwayatWa = [];
if ($waPhone !== '') {
    $stWa = $pdo->prepare("SELECT * FROM whatsapp_queue WHERE no_tujuan = ? ORDER BY id DESC LIMIT 10");
    $stWa->execute([$waPhone]);
    $riwayatWa = $stWa->fetchAll();
}

// Riwayat Pengajuan Izin Online
$stIzin = $pdo->prepare("SELECT * FROM izin_online WHERE tipe='siswa' AND ref_id=? ORDER BY id DESC LIMIT 8");
$stIzin->execute([$siswaId]);
$riwayatIzin = $stIzin->fetchAll();

// Riwayat E-Kantin
$stKantin = $pdo->prepare("SELECT * FROM ekantin_transaksi WHERE siswa_id=? ORDER BY id DESC LIMIT 6");
$stKantin->execute([$siswaId]);
$riwayatKantin = $stKantin->fetchAll();

$pageTitle = 'Portal Siswa & Orang Tua';
include __DIR__ . '/includes/header.php';
?>

<!-- Top Navbar Siswa -->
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
                    <i class="fa-solid fa-user-graduate text-lg"></i>
                </div>
            <?php endif; ?>
            <div>
                <div class="text-base font-extrabold text-slate-800 uppercase"><?= e($settings['nama_sekolah']) ?></div>
                <div class="text-[11px] font-semibold text-blue-600">Portal Monitoring Siswa &amp; Orang Tua</div>
            </div>
        </div>
        <div class="flex items-center gap-4">
            <div class="hidden sm:block text-right">
                <div class="live-clock font-mono font-extrabold text-blue-600 text-base"><?= date('H.i.s') ?></div>
                <div class="text-[11px] text-slate-400"><?= e(formatTanggalIndo()) ?></div>
            </div>
            <a href="logout.php" onclick="return confirm('Keluar dari portal siswa?')"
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

    <!-- Header Profil Siswa -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="flex items-center gap-4">
            <?= renderAvatar($siswa['nama_siswa'], $siswa['foto'], 'w-16 h-16 text-lg', 'bg-blue-100 text-blue-700') ?>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-extrabold text-slate-800"><?= e($siswa['nama_siswa']) ?></h1>
                    <span class="px-3 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200"><?= e($siswa['nama_kelas']) ?></span>
                </div>
                <p class="text-xs text-slate-500 font-medium mt-1">
                    NISN: <strong class="text-slate-700"><?= e($siswa['nisn']) ?></strong>
                    &bull; RFID: <strong class="text-slate-700"><?= e($siswa['uid_rfid'] ?: '-') ?></strong>
                    &bull; WA Ortu: <strong class="text-emerald-600"><?= e($siswa['no_wa_ortu'] ?: '-') ?></strong>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <span class="px-4 py-2 rounded-2xl bg-slate-50 border border-slate-200 text-xs font-bold text-slate-600">
                <i class="fa-solid fa-circle text-[8px] text-emerald-500 mr-1.5 animate-pulse"></i>Monitoring Real-Time Aktif
            </span>
        </div>
    </section>

    <!-- 4 Kartu Ringkasan Siswa -->
    <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-blue-500 to-blue-700 shadow-lg shadow-blue-500/20">
            <div class="text-xs font-bold uppercase tracking-wider text-blue-100">JAM TAP MASUK</div>
            <div class="text-3xl font-extrabold font-mono mt-2">
                <?= $presensiToday && $presensiToday['jam_masuk'] ? e(substr($presensiToday['jam_masuk'], 0, 5)) : '--:--' ?>
            </div>
            <div class="text-xs text-blue-100 mt-1">
                Status: <strong><?= e($presensiToday['status'] ?? 'BELUM TAP') ?></strong>
            </div>
        </div>

        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-indigo-500 to-purple-700 shadow-lg shadow-indigo-500/20">
            <div class="text-xs font-bold uppercase tracking-wider text-indigo-100">JAM TAP PULANG</div>
            <div class="text-3xl font-extrabold font-mono mt-2">
                <?= $presensiToday && $presensiToday['jam_pulang'] ? e(substr($presensiToday['jam_pulang'], 0, 5)) : '--:--' ?>
            </div>
            <div class="text-xs text-indigo-100 mt-1">
                Jadwal pulang: <?= e(substr($settings['jam_pulang'], 0, 5)) ?> WIB
            </div>
        </div>

        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-emerald-500 to-green-600 shadow-lg shadow-emerald-500/20">
            <div class="text-xs font-bold uppercase tracking-wider text-emerald-100">SALDO E-KANTIN</div>
            <div class="text-3xl font-extrabold mt-2"><?= formatRupiah($siswa['saldo_ekantin']) ?></div>
            <div class="text-xs text-emerald-100 mt-1">Aktif untuk transaksi kantin sekolah</div>
        </div>

        <div class="rounded-2xl p-5 text-white bg-gradient-to-br from-amber-500 to-orange-600 shadow-lg shadow-amber-500/20">
            <div class="text-xs font-bold uppercase tracking-wider text-amber-50">PERSENTASE HADIR</div>
            <div class="text-3xl font-extrabold mt-2"><?= $persenHadir ?>%</div>
            <div class="text-xs text-amber-50 mt-1">Bulan ini (<?= $totalHadir ?> dari <?= $totalRec ?> hari tercatat)</div>
        </div>
    </section>

    <!-- Konten Utama: Riwayat Kehadiran, Notifikasi WA, & Pengajuan Izin -->
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Kiri: Riwayat Kehadiran + Mutasi E-Kantin -->
        <div class="lg:col-span-7 space-y-6">
            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
                <h2 class="text-base font-extrabold text-slate-800 mb-4">Riwayat Kehadiran Terbaru</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-bold">
                            <tr>
                                <th class="px-4 py-2.5">Tanggal</th>
                                <th class="px-4 py-2.5">Masuk</th>
                                <th class="px-4 py-2.5">Pulang</th>
                                <th class="px-4 py-2.5">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php if (empty($riwayatPresensi)): ?>
                                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400">Belum ada catatan presensi.</td></tr>
                            <?php else: foreach ($riwayatPresensi as $rp):
                                $bg = match($rp['status']) {
                                    'HADIR' => 'bg-emerald-100 text-emerald-700',
                                    'TELAT' => 'bg-amber-100 text-amber-700',
                                    'ALPHA' => 'bg-rose-100 text-rose-700',
                                    default => 'bg-blue-100 text-blue-700'
                                };
                            ?>
                                <tr>
                                    <td class="px-4 py-2.5 font-semibold text-slate-700"><?= e(date('d M Y', strtotime($rp['tanggal']))) ?></td>
                                    <td class="px-4 py-2.5 font-mono font-bold text-blue-600"><?= $rp['jam_masuk'] ? e(substr($rp['jam_masuk'], 0, 5)) : '-' ?></td>
                                    <td class="px-4 py-2.5 font-mono font-bold text-blue-600"><?= $rp['jam_pulang'] ? e(substr($rp['jam_pulang'], 0, 5)) : '-' ?></td>
                                    <td class="px-4 py-2.5"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $bg ?>"><?= e($rp['status']) ?></span></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Riwayat Notifikasi WhatsApp -->
            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
                <div class="flex items-center gap-2 mb-4">
                    <i class="fa-brands fa-whatsapp text-emerald-500 text-xl"></i>
                    <h2 class="text-base font-extrabold text-slate-800">Riwayat Notifikasi WhatsApp Orang Tua</h2>
                </div>
                <div class="space-y-2.5 max-h-72 overflow-y-auto custom-scrollbar">
                    <?php if (empty($riwayatWa)): ?>
                        <p class="text-xs text-slate-400 py-4 text-center">Belum ada riwayat notifikasi WhatsApp.</p>
                    <?php else: foreach ($riwayatWa as $wa): ?>
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                            <div class="flex items-center justify-between mb-1">
                                <span class="font-bold text-emerald-700"><?= e($wa['tipe_pesan']) ?></span>
                                <span class="text-slate-400"><?= e(date('d/m/Y H:i', strtotime($wa['created_at']))) ?></span>
                            </div>
                            <p class="text-slate-600"><?= e($wa['pesan']) ?></p>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- Kanan: Form Pengajuan Izin/Sakit Online & Riwayat Kantin -->
        <div class="lg:col-span-5 space-y-6">
            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
                <h2 class="text-base font-extrabold text-slate-800 mb-1">Form Pengajuan Izin / Sakit Online</h2>
                <p class="text-xs text-slate-400 mb-4">Ajukan izin atau sakit siswa secara online kepada wali kelas.</p>

                <form method="POST" enctype="multipart/form-data" id="formIzinOnline" class="space-y-3.5">
                    <input type="hidden" name="action" value="ajukan_izin">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal Mulai</label>
                            <input type="date" name="tanggal_mulai" value="<?= e($today) ?>" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal Selesai</label>
                            <input type="date" name="tanggal_selesai" value="<?= e($today) ?>" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jenis Ketidakhadiran</label>
                        <select name="jenis" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold">
                            <option value="IZIN">IZIN</option>
                            <option value="SAKIT">SAKIT</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Alasan Lengkap</label>
                        <textarea name="alasan" rows="3" required placeholder="Jelaskan alasan izin atau sakit..."
                            class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:border-blue-500"></textarea>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">
                            Foto Keadaan Murid / Surat Dokter <span class="text-rose-600">* (Wajib)</span>
                        </label>
                        <div class="p-3 rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/70 space-y-2">
                            <input type="file" name="lampiran" id="izinLampiranInput" accept="image/jpeg,image/png,image/webp" required
                                onchange="previewIzinLampiran(this)"
                                class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                            <p class="text-[11px] text-slate-400">Format: JPG, PNG, atau WEBP (maks. 10 MB). Pengajuan tidak dapat dikirim tanpa foto.</p>
                            <div id="izinLampiranPreviewWrap" class="hidden pt-1">
                                <img id="izinLampiranPreviewImg" src="" alt="Preview Lampiran" class="max-h-40 rounded-xl border border-slate-200 shadow-sm object-contain">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow-md shadow-blue-600/20 transition">
                        <i class="fa-solid fa-paper-plane mr-1.5"></i>Kirim Pengajuan Online
                    </button>
                </form>

                <!-- Status Pengajuan -->
                <div class="mt-5 pt-4 border-t border-slate-100 space-y-2">
                    <h3 class="text-xs font-extrabold uppercase text-slate-500">Status Pengajuan Saya</h3>
                    <?php if (empty($riwayatIzin)): ?>
                        <p class="text-xs text-slate-400">Belum ada pengajuan izin online.</p>
                    <?php else: foreach ($riwayatIzin as $iz):
                        $stC = $iz['status_approval'] === 'DISETUJUI' ? 'bg-emerald-100 text-emerald-700' : ($iz['status_approval'] === 'DITOLAK' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                    ?>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-slate-700"><?= e($iz['jenis']) ?> (<?= e($iz['tanggal_mulai']) ?>)</div>
                                <div class="text-slate-500 truncate max-w-[200px]"><?= e($iz['alasan']) ?></div>
                                <?= renderIzinLampiranButton($iz['lampiran'] ?? null, $iz['jenis'] . ' (' . $iz['tanggal_mulai'] . ')') ?>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold shrink-0 <?= $stC ?>"><?= e($iz['status_approval']) ?></span>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>

            <!-- Riwayat E-Kantin -->
            <div class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
                <h2 class="text-base font-extrabold text-slate-800 mb-3">Mutasi Saldo E-Kantin</h2>
                <div class="space-y-2">
                    <?php if (empty($riwayatKantin)): ?>
                        <p class="text-xs text-slate-400">Belum ada transaksi E-Kantin.</p>
                    <?php else: foreach ($riwayatKantin as $kt): ?>
                        <div class="flex items-center justify-between p-3 rounded-xl bg-slate-50 border border-slate-100 text-xs">
                            <div>
                                <div class="font-bold text-slate-700"><?= e($kt['keterangan'] ?: $kt['jenis']) ?></div>
                                <div class="text-slate-400"><?= e(date('d M Y H:i', strtotime($kt['created_at']))) ?></div>
                            </div>
                            <div class="font-extrabold <?= $kt['jenis'] === 'TOPUP' ? 'text-emerald-600' : 'text-rose-600' ?>">
                                <?= $kt['jenis'] === 'TOPUP' ? '+' : '-' ?><?= formatRupiah($kt['nominal']) ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>
    </section>
</main>

<script>
function previewIzinLampiran(input) {
    const wrap = document.getElementById('izinLampiranPreviewWrap');
    const img  = document.getElementById('izinLampiranPreviewImg');
    if (!input.files || !input.files[0]) {
        wrap.classList.add('hidden');
        img.src = '';
        return;
    }
    if (input.files[0].size > 10 * 1024 * 1024) {
        showToast('Ukuran foto maksimal 10 MB.', 'error');
        input.value = '';
        wrap.classList.add('hidden');
        img.src = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = e => {
        img.src = e.target.result;
        wrap.classList.remove('hidden');
    };
    reader.readAsDataURL(input.files[0]);
}

document.getElementById('formIzinOnline').addEventListener('submit', function(e) {
    const inp = document.getElementById('izinLampiranInput');
    if (!inp.files || inp.files.length === 0) {
        e.preventDefault();
        showToast('Wajib menyertakan foto keadaan murid atau surat dokter!', 'error');
        inp.focus();
    }
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

