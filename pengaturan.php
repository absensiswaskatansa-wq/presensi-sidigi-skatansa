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
    if ($act === 'save_settings') {
        $namaSekolah = trim($_POST['nama_sekolah'] ?? 'SMK TUNAS BANGSA');
        $npsn        = trim($_POST['npsn'] ?? '');
        $alamat      = trim($_POST['alamat_sekolah'] ?? '');
        $telepon     = trim($_POST['telepon_sekolah'] ?? '');
        $kuota       = max(1, (int)($_POST['kuota_siswa'] ?? 32));
        $jamMasuk    = ($_POST['jam_masuk'] ?? '07:00') . ':00';
        $batasTelat  = ($_POST['batas_telat'] ?? '07:15') . ':00';
        $jamPulang   = ($_POST['jam_pulang'] ?? '15:00') . ':00';
        $waProvider    = in_array($_POST['wa_provider'] ?? '', ['fonnte', 'wablas', 'evolution', 'custom'], true) ? $_POST['wa_provider'] : 'fonnte';
        $waUrl         = trim($_POST['wa_gateway_url'] ?? '') ?: ($settings['wa_gateway_url'] ?? 'https://api.fonnte.com/send');
        $waToken       = trim($_POST['wa_api_token'] ?? '');
        $waEvoName     = trim($_POST['wa_evolution_name'] ?? '');
        $waEvoInstance = trim($_POST['wa_evolution_instance'] ?? '');
        $waEvoUrl      = rtrim(trim($_POST['wa_evolution_url'] ?? ''), '/');
        $waEvoKey      = trim($_POST['wa_evolution_key'] ?? '');
        $waEnabled     = isset($_POST['wa_enabled']) ? 1 : 0;
        $waSimulasi    = isset($_POST['wa_simulasi']) ? 1 : 0;
        $qrSecret    = trim($_POST['qr_secret'] ?? 'SMKTUNASBANGSA-QR-2026');

        // Normalisasi format waktu jika sudah HH:MM:SS
        if (strlen($_POST['jam_masuk'] ?? '') === 8) $jamMasuk = $_POST['jam_masuk'];
        if (strlen($_POST['batas_telat'] ?? '') === 8) $batasTelat = $_POST['batas_telat'];
        if (strlen($_POST['jam_pulang'] ?? '') === 8) $jamPulang = $_POST['jam_pulang'];

        $logoPath = $settings['logo_sekolah'] ?? null;

        // Reset logo jika dicentang
        if (!empty($_POST['reset_logo'])) {
            deleteUploadedAsset($logoPath);
            $logoPath = null;
        }

        // Upload logo baru jika ada file diunggah
        if (!empty($_FILES['logo_file']['tmp_name']) && (int)($_FILES['logo_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $origName = $_FILES['logo_file']['name'] ?? '';
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $allowedExt = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
            $maxBytes = 2 * 1024 * 1024; // 2 MB

            if (!in_array($ext, $allowedExt, true)) {
                $flash = 'Format logo tidak didukung. Gunakan PNG, JPG, WEBP, atau SVG.';
                $flashType = 'error';
            } elseif ((int)$_FILES['logo_file']['size'] > $maxBytes) {
                $flash = 'Ukuran file logo maksimal 2 MB.';
                $flashType = 'error';
            } else {
                $mimeMap = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
                $bin = @file_get_contents($_FILES['logo_file']['tmp_name']);
                $newFile = 'logo_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                $savedLogo = $bin !== false ? saveUploadedBinary($newFile, $mimeMap[$ext] ?? 'image/png', $bin, 'logo') : null;
                if ($savedLogo !== null) {
                    deleteUploadedAsset($logoPath);
                    $logoPath = $savedLogo;
                } else {
                    $flash = 'Gagal menyimpan file logo ke server.';
                    $flashType = 'error';
                }
            }
        }

        // Proses upload & reset custom audio presensi (Hadir, Telat, Pulang, Sudah Absen)
        $audioFields = [
            'audio_hadir'       => 'audio_hadir_file',
            'audio_telat'       => 'audio_telat_file',
            'audio_pulang'      => 'audio_pulang_file',
            'audio_sudah_absen' => 'audio_sudah_absen_file',
        ];
        $audioPaths = [
            'audio_hadir'       => $settings['audio_hadir'] ?? null,
            'audio_telat'       => $settings['audio_telat'] ?? null,
            'audio_pulang'      => $settings['audio_pulang'] ?? null,
            'audio_sudah_absen' => $settings['audio_sudah_absen'] ?? null,
        ];
        $allowedAudioExt = ['mp3', 'wav', 'ogg', 'm4a'];
        $audioMimeMap = ['mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4'];

        foreach ($audioFields as $col => $fileInput) {
            if (!empty($_POST['reset_' . $col])) {
                deleteUploadedAsset($audioPaths[$col]);
                $audioPaths[$col] = null;
            }
            if (!empty($_FILES[$fileInput]['tmp_name']) && (int)($_FILES[$fileInput]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $aName = $_FILES[$fileInput]['name'] ?? '';
                $aExt = strtolower(pathinfo($aName, PATHINFO_EXTENSION));
                if (!in_array($aExt, $allowedAudioExt, true)) {
                    $flash = 'Format audio tidak didukung. Gunakan MP3, WAV, OGG, atau M4A.';
                    $flashType = 'error';
                    break;
                }
                if ((int)$_FILES[$fileInput]['size'] > 3 * 1024 * 1024) {
                    $flash = 'Ukuran file audio maksimal 3 MB.';
                    $flashType = 'error';
                    break;
                }
                $aBin = @file_get_contents($_FILES[$fileInput]['tmp_name']);
                $newAudio = $col . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $aExt;
                $savedAudio = $aBin !== false ? saveUploadedBinary($newAudio, $audioMimeMap[$aExt] ?? 'audio/mpeg', $aBin, 'audio') : null;
                if ($savedAudio !== null) {
                    deleteUploadedAsset($audioPaths[$col]);
                    $audioPaths[$col] = $savedAudio;
                }
            }
        }

        $defaults = getDefaultNotificationSettings();
        $tplMasukSiswa  = trim($_POST['tpl_wa_masuk_siswa'] ?? '') ?: $defaults['tpl_wa_masuk_siswa'];
        $tplTelatSiswa  = trim($_POST['tpl_wa_telat_siswa'] ?? '') ?: $defaults['tpl_wa_telat_siswa'];
        $tplPulangSiswa = trim($_POST['tpl_wa_pulang_siswa'] ?? '') ?: $defaults['tpl_wa_pulang_siswa'];
        $tplMasukGuru   = trim($_POST['tpl_wa_masuk_guru'] ?? '') ?: $defaults['tpl_wa_masuk_guru'];
        $tplPulangGuru  = trim($_POST['tpl_wa_pulang_guru'] ?? '') ?: $defaults['tpl_wa_pulang_guru'];

        $suaraMode            = in_array($_POST['suara_mode'] ?? '', ['tts', 'upload', 'beep'], true) ? $_POST['suara_mode'] : 'tts';
        $teksSuaraHadir       = trim($_POST['teks_suara_hadir'] ?? '') ?: $defaults['teks_suara_hadir'];
        $teksSuaraTelat       = trim($_POST['teks_suara_telat'] ?? '') ?: $defaults['teks_suara_telat'];
        $teksSuaraPulang      = trim($_POST['teks_suara_pulang'] ?? '') ?: $defaults['teks_suara_pulang'];
        $teksSuaraSudahAbsen  = trim($_POST['teks_suara_sudah_absen'] ?? '') ?: $defaults['teks_suara_sudah_absen'];

        if ($flashType !== 'error') {
            $upd = $pdo->prepare(
                "UPDATE pengaturan SET
                    nama_sekolah=?, npsn=?, alamat_sekolah=?, telepon_sekolah=?, logo_sekolah=?,
                    kuota_siswa=?, jam_masuk=?, batas_telat=?, jam_pulang=?,
                    wa_provider=?, wa_gateway_url=?, wa_api_token=?,
                    wa_evolution_name=?, wa_evolution_instance=?, wa_evolution_url=?, wa_evolution_key=?,
                    wa_enabled=?, wa_simulasi=?, qr_secret=?,
                    tpl_wa_masuk_siswa=?, tpl_wa_telat_siswa=?, tpl_wa_pulang_siswa=?, tpl_wa_masuk_guru=?, tpl_wa_pulang_guru=?,
                    suara_mode=?, teks_suara_hadir=?, teks_suara_telat=?, teks_suara_pulang=?, teks_suara_sudah_absen=?,
                    audio_hadir=?, audio_telat=?, audio_pulang=?, audio_sudah_absen=?
                 WHERE id=?"
            );
            $upd->execute([
                $namaSekolah, $npsn, $alamat, $telepon, $logoPath,
                $kuota, $jamMasuk, $batasTelat, $jamPulang,
                $waProvider, $waUrl, $waToken,
                $waEvoName, $waEvoInstance, $waEvoUrl, $waEvoKey,
                $waEnabled, $waSimulasi, $qrSecret,
                $tplMasukSiswa, $tplTelatSiswa, $tplPulangSiswa, $tplMasukGuru, $tplPulangGuru,
                $suaraMode, $teksSuaraHadir, $teksSuaraTelat, $teksSuaraPulang, $teksSuaraSudahAbsen,
                $audioPaths['audio_hadir'], $audioPaths['audio_telat'], $audioPaths['audio_pulang'], $audioPaths['audio_sudah_absen'],
                $settings['id']
            ]);

            header('Location: pengaturan.php?saved=1');
            exit;
        }
    } elseif ($act === 'test_wa') {
        $phone = trim($_POST['test_phone'] ?? '');
        $pesan = trim($_POST['test_message'] ?? 'Tes koneksi WhatsApp Gateway Sistem Presensi Digital.');
        $res = queueAndSendWhatsApp($phone, 'Uji Coba Gateway', $pesan, 'UMUM');
        $flash = 'Hasil Test Kirim WA: Status ' . ($res['status'] ?? 'UNKNOWN') . ' (' . ($res['log'] ?? $res['reason'] ?? '') . ')';
        $flashType = ($res['status'] ?? '') === 'SENT' ? 'success' : 'error';
    }
}

if (isset($_GET['saved'])) {
    $flash = 'Semua pengaturan sistem & WhatsApp Gateway berhasil disimpan!';
}

$pageTitle = 'Pengaturan Sistem';
$activeMenu = 'pengaturan';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">Pengaturan Sistem &amp; WhatsApp Gateway</h1>
            <p class="text-xs text-slate-500 mt-1">Atur profil sekolah, kuota siswa, jam presensi, dan konfigurasi API WhatsApp (Fonnte / Wablas / Evolution API).</p>
        </div>
        <a href="api/backup_db.php" class="px-5 py-2.5 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-md">
            <i class="fa-solid fa-database mr-1.5"></i>Backup Database (.SQL)
        </a>
    </section>

    <?php if ($flash): ?>
        <div class="px-4 py-3 rounded-2xl text-sm font-semibold <?= $flashType === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' ?>">
            <?= e($flash) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <input type="hidden" name="action" value="save_settings">

        <!-- Kiri: Identitas Sekolah & Jam Presensi -->
        <div class="lg:col-span-6 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
            <h2 class="text-base font-extrabold text-slate-800 border-b border-slate-100 pb-3">
                <i class="fa-solid fa-school text-blue-600 mr-2"></i>Profil Sekolah &amp; Jam Presensi
            </h2>

            <!-- Ubah Logo Aplikasi / Sekolah -->
            <?php $currentLogoUrl = getSchoolLogoUrl($settings); ?>
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center gap-4">
                <div id="logoPreviewBox" class="w-16 h-16 rounded-2xl bg-white border border-slate-200 shadow-sm flex items-center justify-center overflow-hidden shrink-0">
                    <?php if ($currentLogoUrl): ?>
                        <img id="logoPreviewImg" src="<?= e($currentLogoUrl) ?>?v=<?= time() ?>" alt="Logo Sekolah" class="w-full h-full object-contain p-1">
                    <?php else: ?>
                        <i id="logoPreviewIcon" class="fa-solid fa-graduation-cap text-2xl text-blue-600"></i>
                        <img id="logoPreviewImg" src="" alt="Preview Logo" class="hidden w-full h-full object-contain p-1">
                    <?php endif; ?>
                </div>
                <div class="flex-1 min-w-0 space-y-2">
                    <div>
                        <label class="block text-xs font-extrabold text-slate-700">Logo Aplikasi &amp; Sekolah</label>
                        <p class="text-[11px] text-slate-400">Tampil di Navbar, Halaman Login, Kartu ID, dan Terminal Scan RFID (PNG/JPG/WEBP/SVG, maks. 2MB).</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <input type="file" name="logo_file" id="logoFileInput" accept="image/png,image/jpeg,image/webp,image/svg+xml"
                            onchange="previewLogoFile(this)"
                            class="block w-full sm:w-auto text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white hover:file:bg-blue-700 cursor-pointer">
                        <?php if ($currentLogoUrl): ?>
                            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-600 cursor-pointer">
                                <input type="checkbox" name="reset_logo" value="1" class="rounded text-rose-600">
                                <span>Hapus / Reset Default</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Sekolah</label>
                    <input type="text" name="nama_sekolah" value="<?= e($settings['nama_sekolah']) ?>" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">NPSN</label>
                    <input type="text" name="npsn" value="<?= e($settings['npsn']) ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Alamat Sekolah</label>
                <textarea name="alamat_sekolah" rows="2" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm"><?= e($settings['alamat_sekolah']) ?></textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Telepon Sekolah</label>
                    <input type="text" name="telepon_sekolah" value="<?= e($settings['telepon_sekolah']) ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Kuota Siswa Maksimal</label>
                    <input type="number" name="kuota_siswa" value="<?= (int)$settings['kuota_siswa'] ?>" min="1" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3 pt-2">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Jam Masuk</label>
                    <input type="time" name="jam_masuk" value="<?= e(substr($settings['jam_masuk'], 0, 5)) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Batas Telat</label>
                    <input type="time" name="batas_telat" value="<?= e(substr($settings['batas_telat'], 0, 5)) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pulang</label>
                    <input type="time" name="jam_pulang" value="<?= e(substr($settings['jam_pulang'], 0, 5)) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">QR Secret Key</label>
                <input type="text" name="qr_secret" value="<?= e($settings['qr_secret']) ?>" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-mono">
            </div>
        </div>

        <!-- Kanan: Konfigurasi WhatsApp Gateway -->
        <div class="lg:col-span-6 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4 flex flex-col justify-between">
            <div class="space-y-4">
                <h2 class="text-base font-extrabold text-slate-800 border-b border-slate-100 pb-3">
                    <i class="fa-brands fa-whatsapp text-emerald-500 mr-2"></i>Integrasi API WhatsApp Gateway
                </h2>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Provider Gateway</label>
                    <select name="wa_provider" id="waProvider" onchange="updateWaUrlHint()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                        <option value="fonnte" <?= $settings['wa_provider'] === 'fonnte' ? 'selected' : '' ?>>Fonnte (https://api.fonnte.com/send)</option>
                        <option value="wablas" <?= $settings['wa_provider'] === 'wablas' ? 'selected' : '' ?>>Wablas (https://domain.wablas.com/api/send-message)</option>
                        <option value="evolution" <?= $settings['wa_provider'] === 'evolution' ? 'selected' : '' ?>>Evolution API (Self-Hosted WhatsApp Manager)</option>
                        <option value="custom" <?= $settings['wa_provider'] === 'custom' ? 'selected' : '' ?>>Custom JSON Webhook</option>
                    </select>
                </div>

                <!-- Standard Gateway Fields (Fonnte / Wablas / Custom) -->
                <div id="waStandardFields" class="space-y-4 <?= $settings['wa_provider'] === 'evolution' ? 'hidden' : '' ?>">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Endpoint URL Gateway</label>
                        <input type="url" name="wa_gateway_url" id="waUrlInput" value="<?= e($settings['wa_gateway_url']) ?>" <?= $settings['wa_provider'] === 'evolution' ? '' : 'required' ?> class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">API Token / Key</label>
                        <input type="text" name="wa_api_token" value="<?= e($settings['wa_api_token']) ?>" placeholder="Masukkan token Fonnte / Wablas..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono">
                    </div>
                </div>

                <!-- Evolution API Fields -->
                <div id="waEvolutionFields" class="space-y-4 <?= $settings['wa_provider'] === 'evolution' ? '' : 'hidden' ?>">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Nama Instance</label>
                        <input type="text" name="wa_evolution_name" id="waEvoNameInput" value="<?= e($settings['wa_evolution_name'] ?? '') ?>" placeholder="SDN Kauman 1 Malang" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-semibold">
                        <p class="text-[11px] text-slate-400 mt-1">Nama Instance di Evolution API Manager (digunakan pada endpoint <span class="font-mono">/message/sendText/{nama_instance}</span>)</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Instance ID</label>
                        <input type="text" name="wa_evolution_instance" id="waEvoInstanceInput" value="<?= e($settings['wa_evolution_instance'] ?? '') ?>" placeholder="1C7EAF412724-493C-A11D-C67D4BF0940" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono">
                        <p class="text-[11px] text-slate-400 mt-1">ID Instance dari Evolution API Manager</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Evolution API URL</label>
                        <input type="url" name="wa_evolution_url" id="waEvoUrlInput" value="<?= e($settings['wa_evolution_url'] ?? '') ?>" placeholder="http://192.168.99.10:8080" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono">
                        <p class="text-[11px] text-slate-400 mt-1">Gunakan HTTPS jika sudah ada SSL</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Evolution API Key</label>
                        <input type="text" name="wa_evolution_key" id="waEvoKeyInput" value="<?= e($settings['wa_evolution_key'] ?? '') ?>" placeholder="1C7EAF412724-493C-A11D-C67D4BF0940" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono">
                        <p class="text-[11px] text-slate-400 mt-1">API Key Global dari Evolution Manager</p>
                    </div>
                </div>

                <div class="space-y-2.5 pt-2">
                    <label class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80 cursor-pointer">
                        <input type="checkbox" name="wa_enabled" value="1" <?= (int)$settings['wa_enabled'] === 1 ? 'checked' : '' ?> class="w-4 h-4 text-blue-600 rounded">
                        <span class="text-xs font-bold text-slate-700">Aktifkan Pengiriman Notifikasi WhatsApp Otomatis</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/80 cursor-pointer">
                        <input type="checkbox" name="wa_simulasi" value="1" <?= (int)$settings['wa_simulasi'] === 1 ? 'checked' : '' ?> class="w-4 h-4 text-emerald-600 rounded">
                        <span class="text-xs font-bold text-emerald-800">Mode Simulasi Otomatis jika API Token / Key kosong (untuk uji coba lokal)</span>
                    </label>
                </div>
            </div>

            <button type="submit" class="w-full py-3.5 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white font-extrabold text-sm shadow-lg shadow-blue-600/20 transition">
                <i class="fa-solid fa-floppy-disk mr-1.5"></i>Simpan Semua Pengaturan
            </button>
        </div>

        <!-- Card: Template Notifikasi WhatsApp Otomatis -->
        <div class="lg:col-span-6 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <h2 class="text-base font-extrabold text-slate-800">
                    <i class="fa-solid fa-message text-blue-600 mr-2"></i>Template Notifikasi WhatsApp
                </h2>
                <button type="button" onclick="resetDefaultTemplates()" class="text-[11px] font-bold text-blue-600 hover:underline">
                    <i class="fa-solid fa-rotate-left mr-1"></i>Reset Default
                </button>
            </div>

            <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-200/70 text-[11px] text-slate-600 space-y-1.5">
                <div class="font-bold text-blue-800">Variabel Placeholder Tersedia (klik untuk salin):</div>
                <div class="flex flex-wrap gap-1.5">
                    <?php foreach (['{sekolah}', '{nama}', '{kelas}', '{jabatan}', '{jam}', '{tanggal}', '{metode}', '{status}'] as $tag): ?>
                        <button type="button" onclick="copyTag('<?= $tag ?>')"
                            class="px-2 py-0.5 rounded-md bg-white border border-blue-200 font-mono text-[11px] font-bold text-blue-700 hover:bg-blue-600 hover:text-white transition">
                            <?= $tag ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="flex items-center justify-between text-xs font-bold text-emerald-700 mb-1">
                        <span><i class="fa-solid fa-circle-check mr-1"></i>Siswa — Hadir Tepat Waktu (Masuk)</span>
                    </label>
                    <textarea name="tpl_wa_masuk_siswa" id="tpl_wa_masuk_siswa" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:outline-none focus:border-blue-500"><?= e($settings['tpl_wa_masuk_siswa']) ?></textarea>
                </div>

                <div>
                    <label class="flex items-center justify-between text-xs font-bold text-amber-700 mb-1">
                        <span><i class="fa-solid fa-clock mr-1"></i>Siswa — Terlambat (Telat)</span>
                    </label>
                    <textarea name="tpl_wa_telat_siswa" id="tpl_wa_telat_siswa" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:outline-none focus:border-amber-500"><?= e($settings['tpl_wa_telat_siswa']) ?></textarea>
                </div>

                <div>
                    <label class="flex items-center justify-between text-xs font-bold text-indigo-700 mb-1">
                        <span><i class="fa-solid fa-door-open mr-1"></i>Siswa — Presensi Pulang</span>
                    </label>
                    <textarea name="tpl_wa_pulang_siswa" id="tpl_wa_pulang_siswa" rows="2" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs focus:outline-none focus:border-blue-500"><?= e($settings['tpl_wa_pulang_siswa']) ?></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Guru — Masuk (Hadir/Telat)</label>
                        <textarea name="tpl_wa_masuk_guru" id="tpl_wa_masuk_guru" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs"><?= e($settings['tpl_wa_masuk_guru']) ?></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Guru — Pulang</label>
                        <textarea name="tpl_wa_pulang_guru" id="tpl_wa_pulang_guru" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs"><?= e($settings['tpl_wa_pulang_guru']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card: Custom Suara Presensi (Tepat Waktu & Terlambat) -->
        <div class="lg:col-span-6 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4 flex flex-col justify-between">
            <div class="space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h2 class="text-base font-extrabold text-slate-800">
                        <i class="fa-solid fa-volume-high text-amber-500 mr-2"></i>Custom Suara Presensi (Hadir &amp; Terlambat)
                    </h2>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Mode Output Suara Terminal Scan</label>
                    <select name="suara_mode" id="suaraModeSelect" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold text-slate-700">
                        <option value="tts" <?= ($settings['suara_mode'] ?? 'tts') === 'tts' ? 'selected' : '' ?>>Suara Bicara Indonesia (Text-to-Speech Custom)</option>
                        <option value="upload" <?= ($settings['suara_mode'] ?? '') === 'upload' ? 'selected' : '' ?>>File Audio Custom (MP3 / WAV / OGG)</option>
                        <option value="beep" <?= ($settings['suara_mode'] ?? '') === 'beep' ? 'selected' : '' ?>>Nada Beep Standar</option>
                    </select>
                </div>

                <!-- 1. Hadir Tepat Waktu -->
                <div class="p-4 rounded-2xl bg-emerald-50/60 border border-emerald-200/80 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-emerald-800"><i class="fa-solid fa-circle-check mr-1.5"></i>Suara Hadir Tepat Waktu</span>
                        <button type="button" onclick="testCustomSound('hadir')" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold">
                            <i class="fa-solid fa-play mr-1"></i>Tes Suara
                        </button>
                    </div>
                    <input type="text" name="teks_suara_hadir" id="teksSuaraHadir" value="<?= e($settings['teks_suara_hadir']) ?>"
                        placeholder="Terima kasih {nama}, presensi masuk tepat waktu tercatat"
                        class="w-full px-3 py-2 rounded-xl border border-emerald-200 bg-white text-xs font-semibold">
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <input type="file" name="audio_hadir_file" accept=".mp3,.wav,.ogg,.m4a" class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-emerald-100 file:text-emerald-700">
                        <?php $urlHadir = resolveAssetUrl($settings['audio_hadir'] ?? null); if ($urlHadir): ?>
                            <div class="flex items-center gap-2">
                                <audio id="playerHadir" controls src="<?= e($urlHadir) ?>" class="h-7 w-40"></audio>
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer"><input type="checkbox" name="reset_audio_hadir" value="1"> Hapus</label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 2. Terlambat -->
                <div class="p-4 rounded-2xl bg-amber-50/70 border border-amber-200/80 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-amber-800"><i class="fa-solid fa-triangle-exclamation mr-1.5"></i>Suara Terlambat (Telat)</span>
                        <button type="button" onclick="testCustomSound('telat')" class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-600 text-white text-[11px] font-bold">
                            <i class="fa-solid fa-play mr-1"></i>Tes Suara
                        </button>
                    </div>
                    <input type="text" name="teks_suara_telat" id="teksSuaraTelat" value="<?= e($settings['teks_suara_telat']) ?>"
                        placeholder="Perhatian {nama}, Anda tercatat terlambat"
                        class="w-full px-3 py-2 rounded-xl border border-amber-200 bg-white text-xs font-semibold">
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <input type="file" name="audio_telat_file" accept=".mp3,.wav,.ogg,.m4a" class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-amber-100 file:text-amber-700">
                        <?php $urlTelat = resolveAssetUrl($settings['audio_telat'] ?? null); if ($urlTelat): ?>
                            <div class="flex items-center gap-2">
                                <audio id="playerTelat" controls src="<?= e($urlTelat) ?>" class="h-7 w-40"></audio>
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer"><input type="checkbox" name="reset_audio_telat" value="1"> Hapus</label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 3. Pulang -->
                <div class="p-4 rounded-2xl bg-indigo-50/60 border border-indigo-200/80 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-indigo-800"><i class="fa-solid fa-door-open mr-1.5"></i>Suara Presensi Pulang</span>
                        <button type="button" onclick="testCustomSound('pulang')" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold">
                            <i class="fa-solid fa-play mr-1"></i>Tes Suara
                        </button>
                    </div>
                    <input type="text" name="teks_suara_pulang" id="teksSuaraPulang" value="<?= e($settings['teks_suara_pulang']) ?>"
                        placeholder="Terima kasih {nama}, presensi pulang tercatat"
                        class="w-full px-3 py-2 rounded-xl border border-indigo-200 bg-white text-xs font-semibold">
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <input type="file" name="audio_pulang_file" accept=".mp3,.wav,.ogg,.m4a" class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-indigo-100 file:text-indigo-700">
                        <?php $urlPulang = resolveAssetUrl($settings['audio_pulang'] ?? null); if ($urlPulang): ?>
                            <div class="flex items-center gap-2">
                                <audio id="playerPulang" controls src="<?= e($urlPulang) ?>" class="h-7 w-40"></audio>
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer"><input type="checkbox" name="reset_audio_pulang" value="1"> Hapus</label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 4. Gagal (Sudah Melakukan Presensi Sebelumnya) -->
                <div class="p-4 rounded-2xl bg-rose-50/70 border border-rose-200/80 space-y-2.5">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-extrabold text-rose-800"><i class="fa-solid fa-ban mr-1.5"></i>Suara Gagal (Sudah Presensi Sebelumnya)</span>
                        <button type="button" onclick="testCustomSound('sudah_absen')" class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold">
                            <i class="fa-solid fa-play mr-1"></i>Tes Suara
                        </button>
                    </div>
                    <input type="text" name="teks_suara_sudah_absen" id="teksSuaraSudahAbsen" value="<?= e($settings['teks_suara_sudah_absen']) ?>"
                        placeholder="Maaf {nama}, Anda sudah melakukan presensi sebelumnya"
                        class="w-full px-3 py-2 rounded-xl border border-rose-200 bg-white text-xs font-semibold">
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <input type="file" name="audio_sudah_absen_file" accept=".mp3,.wav,.ogg,.m4a" class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-rose-100 file:text-rose-700">
                        <?php $urlSudahAbsen = resolveAssetUrl($settings['audio_sudah_absen'] ?? null); if ($urlSudahAbsen): ?>
                            <div class="flex items-center gap-2">
                                <audio id="playerSudahAbsen" controls src="<?= e($urlSudahAbsen) ?>" class="h-7 w-40"></audio>
                                <label class="text-[11px] font-bold text-rose-600 cursor-pointer"><input type="checkbox" name="reset_audio_sudah_absen" value="1"> Hapus</label>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <button type="submit" class="w-full py-3.5 rounded-xl bg-[#2563EB] hover:bg-blue-700 text-white font-extrabold text-sm shadow-lg shadow-blue-600/20 transition">
                <i class="fa-solid fa-floppy-disk mr-1.5"></i>Simpan Template &amp; Custom Suara
            </button>
        </div>
    </form>

    <!-- Panel Uji Coba Kirim WA -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
        <h2 class="text-base font-extrabold text-slate-800 mb-3"><i class="fa-solid fa-paper-plane text-emerald-500 mr-2"></i>Uji Coba Kirim Pesan WhatsApp</h2>
        <form method="POST" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="action" value="test_wa">
            <div class="sm:col-span-3">
                <label class="block text-xs font-bold text-slate-600 mb-1">Nomor WA Tujuan</label>
                <input type="text" name="test_phone" required placeholder="081234567890" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="sm:col-span-7">
                <label class="block text-xs font-bold text-slate-600 mb-1">Isi Pesan Uji Coba</label>
                <input type="text" name="test_message" value="[<?= e($settings['nama_sekolah']) ?>] Halo! Ini adalah pesan uji coba integrasi WhatsApp Gateway." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                    Kirim Test WA
                </button>
            </div>
        </form>
    </section>
</main>

<script>
function updateWaUrlHint() {
    const p = document.getElementById('waProvider').value;
    const u = document.getElementById('waUrlInput');
    const stdBox = document.getElementById('waStandardFields');
    const evoBox = document.getElementById('waEvolutionFields');
    const isEvo = (p === 'evolution');

    if (stdBox) stdBox.classList.toggle('hidden', isEvo);
    if (evoBox) evoBox.classList.toggle('hidden', !isEvo);
    if (u) {
        u.required = !isEvo;
        if (p === 'fonnte' && u.value.includes('wablas')) u.value = 'https://api.fonnte.com/send';
        if (p === 'wablas' && u.value.includes('fonnte')) u.value = 'https://solo.wablas.com/api/send-message';
    }
}
document.addEventListener('DOMContentLoaded', updateWaUrlHint);

function previewLogoFile(input) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const img = document.getElementById('logoPreviewImg');
        const icon = document.getElementById('logoPreviewIcon');
        if (img) {
            img.src = e.target.result;
            img.classList.remove('hidden');
        }
        if (icon) icon.classList.add('hidden');
    };
    reader.readAsDataURL(input.files[0]);
}

function copyTag(tag) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(tag);
    }
    showToast(`Placeholder ${tag} disalin! Tempelkan pada template notifikasi.`, 'info');
}

function resetDefaultTemplates() {
    const def = <?= json_encode(getDefaultNotificationSettings()) ?>;
    document.getElementById('tpl_wa_masuk_siswa').value = def.tpl_wa_masuk_siswa;
    document.getElementById('tpl_wa_telat_siswa').value = def.tpl_wa_telat_siswa;
    document.getElementById('tpl_wa_pulang_siswa').value = def.tpl_wa_pulang_siswa;
    document.getElementById('tpl_wa_masuk_guru').value = def.tpl_wa_masuk_guru;
    document.getElementById('tpl_wa_pulang_guru').value = def.tpl_wa_pulang_guru;
    showToast('Template WA dikembalikan ke default (klik Simpan untuk menerapkan).', 'info');
}

function testCustomSound(jenis) {
    const mode = document.getElementById('suaraModeSelect').value;
    const mapId = { hadir: 'playerHadir', telat: 'playerTelat', pulang: 'playerPulang', sudah_absen: 'playerSudahAbsen' };
    const mapText = { hadir: 'teksSuaraHadir', telat: 'teksSuaraTelat', pulang: 'teksSuaraPulang', sudah_absen: 'teksSuaraSudahAbsen' };
    const isWarn = (jenis === 'telat' || jenis === 'sudah_absen');

    if (mode === 'upload') {
        const player = document.getElementById(mapId[jenis]);
        if (player) {
            player.currentTime = 0;
            player.play();
            return;
        }
        showToast('Belum ada file audio tersimpan untuk kategori ini; fallback ke TTS.', 'warning');
    }

    if (mode === 'beep') {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = isWarn ? 'sawtooth' : 'sine';
        osc.frequency.setValueAtTime(jenis === 'sudah_absen' ? 260 : (jenis === 'telat' ? 420 : 920), ctx.currentTime);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + (isWarn ? 0.35 : 0.16));
        return;
    }

    if ('speechSynthesis' in window) {
        const raw = document.getElementById(mapText[jenis]).value || 'Presensi tercatat';
        const txt = raw.replaceAll('{nama}', 'Aditya Pratama').replaceAll('{jam}', '07:05');
        window.speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(txt);
        u.lang = 'id-ID';
        u.rate = 1.02;
        window.speechSynthesis.speak(u);
    }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

