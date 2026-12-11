<?php
/**
 * Fungsi Utilitas Global, Presensi Engine, dan WhatsApp Gateway Client
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatRupiah(float|int|string $angka): string
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function getDefaultNotificationSettings(): array
{
    return [
        'tpl_wa_masuk_siswa'  => '[{sekolah}] Pemberitahuan Presensi: Ananda *{nama}* ({kelas}) telah melakukan *PRESENSI MASUK* pada pukul *{jam}* via {metode}. Status: *{status}*.',
        'tpl_wa_telat_siswa'  => '[{sekolah}] Pemberitahuan Keterlambatan: Ananda *{nama}* ({kelas}) tercatat *TERLAMBAT* masuk pukul *{jam}* via {metode}.',
        'tpl_wa_pulang_siswa' => '[{sekolah}] Pemberitahuan Presensi: Ananda *{nama}* ({kelas}) telah melakukan *PRESENSI PULANG* pada pukul *{jam}* via {metode}.',
        'tpl_wa_masuk_guru'   => '[{sekolah}] Yth. *{nama}* ({jabatan}), presensi *MASUK* Anda telah tercatat pada pukul *{jam}* via {metode}. Status: *{status}*.',
        'tpl_wa_pulang_guru'  => '[{sekolah}] Yth. *{nama}* ({jabatan}), presensi *PULANG* Anda telah tercatat pada pukul *{jam}* via {metode}. Terima kasih.',
        'suara_mode'          => 'tts',
        'teks_suara_hadir'       => 'Terima kasih {nama}, presensi masuk tepat waktu tercatat',
        'teks_suara_telat'       => 'Perhatian {nama}, Anda tercatat terlambat',
        'teks_suara_pulang'      => 'Terima kasih {nama}, presensi pulang tercatat',
        'teks_suara_sudah_absen' => 'Maaf {nama}, Anda sudah melakukan presensi sebelumnya',
        'audio_hadir'            => null,
        'audio_telat'            => null,
        'audio_pulang'           => null,
        'audio_sudah_absen'      => null,
    ];
}

function ensurePengaturanExtendedColumns(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (isPgSql()) {
        $cols = $pdo->query(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'pengaturan'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $wantedPg = [
            'wa_evolution_name'      => "VARCHAR(120) DEFAULT ''",
            'wa_evolution_instance'  => "VARCHAR(120) DEFAULT ''",
            'wa_evolution_url'       => "VARCHAR(255) DEFAULT ''",
            'wa_evolution_key'       => "VARCHAR(255) DEFAULT ''",
            'tpl_wa_masuk_siswa'     => "TEXT DEFAULT NULL",
            'tpl_wa_telat_siswa'     => "TEXT DEFAULT NULL",
            'tpl_wa_pulang_siswa'    => "TEXT DEFAULT NULL",
            'tpl_wa_masuk_guru'      => "TEXT DEFAULT NULL",
            'tpl_wa_pulang_guru'     => "TEXT DEFAULT NULL",
            'suara_mode'             => "VARCHAR(20) NOT NULL DEFAULT 'tts'",
            'teks_suara_hadir'       => "VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi masuk tepat waktu tercatat'",
            'teks_suara_telat'       => "VARCHAR(255) NOT NULL DEFAULT 'Perhatian {nama}, Anda tercatat terlambat'",
            'teks_suara_pulang'      => "VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi pulang tercatat'",
            'teks_suara_sudah_absen' => "VARCHAR(255) NOT NULL DEFAULT 'Maaf {nama}, Anda sudah melakukan presensi sebelumnya'",
            'audio_hadir'            => "VARCHAR(255) DEFAULT NULL",
            'audio_telat'            => "VARCHAR(255) DEFAULT NULL",
            'audio_pulang'           => "VARCHAR(255) DEFAULT NULL",
            'audio_sudah_absen'      => "VARCHAR(255) DEFAULT NULL",
        ];
        foreach ($wantedPg as $col => $def) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec("ALTER TABLE pengaturan ADD COLUMN $col $def");
            }
        }
        $checks = $pdo->query(
            "SELECT conname, pg_get_constraintdef(oid) AS def
             FROM pg_constraint
             WHERE conrelid = 'pengaturan'::regclass AND contype = 'c'"
        )->fetchAll();
        foreach ($checks as $chk) {
            if (str_contains((string)$chk['def'], 'wa_provider') && !str_contains((string)$chk['def'], 'evolution')) {
                $conName = str_replace('"', '""', (string)$chk['conname']);
                $pdo->exec("ALTER TABLE pengaturan DROP CONSTRAINT IF EXISTS \"$conName\"");
                $pdo->exec("ALTER TABLE pengaturan ADD CONSTRAINT pengaturan_wa_provider_check CHECK (wa_provider IN ('fonnte','wablas','evolution','custom'))");
            }
        }
        return;
    }

    $cols = $pdo->query("SHOW COLUMNS FROM pengaturan")->fetchAll(PDO::FETCH_COLUMN);
    $wanted = [
        'wa_evolution_name'      => "VARCHAR(120) DEFAULT '' AFTER `wa_api_token`",
        'wa_evolution_instance'  => "VARCHAR(120) DEFAULT '' AFTER `wa_evolution_name`",
        'wa_evolution_url'       => "VARCHAR(255) DEFAULT '' AFTER `wa_evolution_instance`",
        'wa_evolution_key'       => "VARCHAR(255) DEFAULT '' AFTER `wa_evolution_url`",
        'tpl_wa_masuk_siswa'     => "TEXT DEFAULT NULL AFTER `qr_secret`",
        'tpl_wa_telat_siswa'     => "TEXT DEFAULT NULL AFTER `tpl_wa_masuk_siswa`",
        'tpl_wa_pulang_siswa'    => "TEXT DEFAULT NULL AFTER `tpl_wa_telat_siswa`",
        'tpl_wa_masuk_guru'      => "TEXT DEFAULT NULL AFTER `tpl_wa_pulang_siswa`",
        'tpl_wa_pulang_guru'     => "TEXT DEFAULT NULL AFTER `tpl_wa_masuk_guru`",
        'suara_mode'             => "ENUM('tts','upload','beep') NOT NULL DEFAULT 'tts' AFTER `tpl_wa_pulang_guru`",
        'teks_suara_hadir'       => "VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi masuk tepat waktu tercatat' AFTER `suara_mode`",
        'teks_suara_telat'       => "VARCHAR(255) NOT NULL DEFAULT 'Perhatian {nama}, Anda tercatat terlambat' AFTER `teks_suara_hadir`",
        'teks_suara_pulang'      => "VARCHAR(255) NOT NULL DEFAULT 'Terima kasih {nama}, presensi pulang tercatat' AFTER `teks_suara_telat`",
        'teks_suara_sudah_absen' => "VARCHAR(255) NOT NULL DEFAULT 'Maaf {nama}, Anda sudah melakukan presensi sebelumnya' AFTER `teks_suara_pulang`",
        'audio_hadir'            => "VARCHAR(255) DEFAULT NULL AFTER `teks_suara_sudah_absen`",
        'audio_telat'            => "VARCHAR(255) DEFAULT NULL AFTER `audio_hadir`",
        'audio_pulang'           => "VARCHAR(255) DEFAULT NULL AFTER `audio_telat`",
        'audio_sudah_absen'      => "VARCHAR(255) DEFAULT NULL AFTER `audio_pulang`",
    ];

    foreach ($wanted as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec("ALTER TABLE `pengaturan` ADD COLUMN `$col` $def");
        }
    }

    $provCol = $pdo->query("SHOW COLUMNS FROM `pengaturan` LIKE 'wa_provider'")->fetch();
    if ($provCol && !str_contains((string)($provCol['Type'] ?? ''), "'evolution'")) {
        $pdo->exec("ALTER TABLE `pengaturan` MODIFY COLUMN `wa_provider` ENUM('fonnte','wablas','evolution','custom') NOT NULL DEFAULT 'fonnte'");
    }
}

function renderTemplateText(string $template, array $vars): string
{
    $replace = [];
    foreach ($vars as $k => $v) {
        $replace['{' . $k . '}'] = (string)$v;
    }
    return strtr($template, $replace);
}

function buildSoundPayload(array $settings, string $event, array $vars): array
{
    $mode = $settings['suara_mode'] ?? 'tts';
    $eventKey = strtolower($event); // 'hadir', 'telat', 'pulang'

    $textKey = 'teks_suara_' . $eventKey;
    $audioKey = 'audio_' . $eventKey;

    $rawSpeech = trim((string)($settings[$textKey] ?? ''));
    if ($rawSpeech === '') {
        $defaults = getDefaultNotificationSettings();
        $rawSpeech = $defaults[$textKey] ?? 'Presensi {nama} tercatat';
    }
    $speech = renderTemplateText($rawSpeech, $vars);

    $audioRel = trim((string)($settings[$audioKey] ?? ''));
    $audioUrl = resolveAssetUrl($audioRel);

    return [
        'mode'      => $mode,
        'event'     => strtoupper($event),
        'speech'    => $speech,
        'audio_url' => $audioUrl,
    ];
}

function ensureEkantinGuruSupport(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['_ekantin_schema_v2'])) {
        return;
    }

    if (isPgSql()) {
        $guruCols = $pdo->query(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'guru'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('saldo_ekantin', $guruCols, true)) {
            $pdo->exec("ALTER TABLE guru ADD COLUMN saldo_ekantin NUMERIC(12,2) NOT NULL DEFAULT 0.00");
        }

        $trxCols = $pdo->query(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'ekantin_transaksi'"
        )->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('tipe', $trxCols, true)) {
            $pdo->exec("ALTER TABLE ekantin_transaksi ADD COLUMN tipe VARCHAR(10) NOT NULL DEFAULT 'siswa'");
        }
        if (!in_array('ref_id', $trxCols, true)) {
            $pdo->exec("ALTER TABLE ekantin_transaksi ADD COLUMN ref_id INTEGER DEFAULT NULL");
            $pdo->exec("UPDATE ekantin_transaksi SET ref_id = siswa_id WHERE ref_id IS NULL AND siswa_id IS NOT NULL");
        }
        return;
    }

    $guruCols = $pdo->query("SHOW COLUMNS FROM guru")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('saldo_ekantin', $guruCols, true)) {
        $pdo->exec("ALTER TABLE `guru` ADD COLUMN `saldo_ekantin` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `jabatan`");
    }

    $trxCols = $pdo->query("SHOW COLUMNS FROM ekantin_transaksi")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('tipe', $trxCols, true)) {
        $pdo->exec("ALTER TABLE `ekantin_transaksi` ADD COLUMN `tipe` ENUM('siswa','guru') NOT NULL DEFAULT 'siswa' AFTER `id`");
    }
    if (!in_array('ref_id', $trxCols, true)) {
        $pdo->exec("ALTER TABLE `ekantin_transaksi` ADD COLUMN `ref_id` INT UNSIGNED DEFAULT NULL AFTER `tipe`");
        $pdo->exec("UPDATE `ekantin_transaksi` SET `ref_id` = `siswa_id` WHERE `ref_id` IS NULL AND `siswa_id` IS NOT NULL");
    }

    $colSiswa = $pdo->query("SHOW COLUMNS FROM ekantin_transaksi LIKE 'siswa_id'")->fetch();
    if ($colSiswa && strtoupper((string)$colSiswa['Null']) === 'NO') {
        $pdo->exec("ALTER TABLE `ekantin_transaksi` MODIFY COLUMN `siswa_id` INT UNSIGNED DEFAULT NULL");
    }
}

function getSettings(bool $refresh = false): array
{
    static $settings = null;
    if ($settings !== null && !$refresh) {
        return $settings;
    }

    $pdo = getDB();
    $stmt = $pdo->query("SELECT * FROM pengaturan ORDER BY id ASC LIMIT 1");
    $row = $stmt->fetch();
    if (is_array($row) && (!array_key_exists('wa_evolution_name', $row) || !array_key_exists('wa_evolution_key', $row) || !array_key_exists('audio_sudah_absen', $row))) {
        ensurePengaturanExtendedColumns($pdo);
        $row = $pdo->query("SELECT * FROM pengaturan ORDER BY id ASC LIMIT 1")->fetch();
    }
    $defaults = getDefaultNotificationSettings();

    if (!$row) {
        $row = array_merge([
            'id'                    => 1,
            'nama_sekolah'          => 'SMK TUNAS BANGSA',
            'npsn'                  => '20260712',
            'alamat_sekolah'        => 'Jl. Pendidikan Raya No. 88',
            'telepon_sekolah'       => '(021) 8899-2026',
            'logo_sekolah'          => null,
            'kuota_siswa'           => 32,
            'jam_masuk'             => '07:00:00',
            'batas_telat'           => '07:15:00',
            'jam_pulang'            => '15:00:00',
            'wa_provider'           => 'fonnte',
            'wa_gateway_url'        => 'https://api.fonnte.com/send',
            'wa_api_token'          => '',
            'wa_evolution_name'     => '',
            'wa_evolution_instance' => '',
            'wa_evolution_url'      => '',
            'wa_evolution_key'      => '',
            'wa_enabled'            => 1,
            'wa_simulasi'           => 1,
            'qr_secret'             => 'SMKTUNASBANGSA-QR-2026',
        ], $defaults);
    } else {
        foreach ($defaults as $k => $v) {
            if (!isset($row[$k]) || $row[$k] === null || $row[$k] === '') {
                $row[$k] = $v;
            }
        }
    }

    $settings = $row;
    return $settings;
}

function ensureMediaAssetsTable(PDO $pdo): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if (isPgSql()) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS media_assets (
                id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
                asset_key VARCHAR(160) NOT NULL UNIQUE,
                mime_type VARCHAR(80) NOT NULL,
                data BYTEA NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `media_assets` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `asset_key` VARCHAR(160) NOT NULL,
            `mime_type` VARCHAR(80) NOT NULL,
            `data` LONGBLOB NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_asset_key` (`asset_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function resolveAssetUrl(?string $path): ?string
{
    $rel = ltrim(trim((string)$path), '/');
    if ($rel === '') {
        return null;
    }
    if (str_starts_with($rel, 'media.php?')) {
        return $rel;
    }
    if (file_exists(__DIR__ . '/../' . $rel)) {
        return $rel;
    }
    return null;
}

function deleteUploadedAsset(?string $path): void
{
    $rel = ltrim(trim((string)$path), '/');
    if ($rel === '') {
        return;
    }
    if (str_starts_with($rel, 'media.php?key=')) {
        $key = rawurldecode(substr($rel, strlen('media.php?key=')));
        if ($key !== '') {
            $pdo = getDB();
            ensureMediaAssetsTable($pdo);
            $pdo->prepare("DELETE FROM media_assets WHERE asset_key = ?")->execute([$key]);
        }
        return;
    }
    $abs = __DIR__ . '/../' . $rel;
    if (file_exists($abs)) {
        @unlink($abs);
    }
}

function saveUploadedBinary(string $fileName, string $mime, string $binary, string $subDir = 'foto'): ?string
{
    $subDir = trim($subDir, '/');
    if (isServerlessEnv()) {
        $pdo = getDB();
        ensureMediaAssetsTable($pdo);
        $key = $subDir . '_' . $fileName;
        if (isPgSql()) {
            $st = $pdo->prepare(
                "INSERT INTO media_assets (asset_key, mime_type, data) VALUES (?, ?, decode(?, 'base64'))
                 ON CONFLICT (asset_key) DO UPDATE SET mime_type = EXCLUDED.mime_type, data = EXCLUDED.data"
            );
            $st->execute([$key, $mime, base64_encode($binary)]);
        } else {
            $st = $pdo->prepare(
                "INSERT INTO media_assets (asset_key, mime_type, data) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE mime_type = VALUES(mime_type), data = VALUES(data)"
            );
            $st->execute([$key, $mime, $binary]);
        }
        return 'media.php?key=' . rawurlencode($key);
    }

    $uploadDir = __DIR__ . '/../uploads/' . $subDir;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    if (file_put_contents($uploadDir . '/' . $fileName, $binary) !== false) {
        return 'uploads/' . $subDir . '/' . $fileName;
    }
    return null;
}

function getSchoolLogoUrl(?array $settings = null): ?string
{
    $settings = $settings ?? getSettings();
    return resolveAssetUrl($settings['logo_sekolah'] ?? null);
}

/**
 * Helper terpusat untuk upload & hapus gambar (foto profil maupun lampiran izin).
 */
function handleProfilePhotoUpload(string $fieldName, string $prefix, ?string $currentPath, bool $reset = false, string $subDir = 'foto', int $maxBytes = 10485760): array
{
    $photoPath = $currentPath ?: null;
    $subDir = trim($subDir, '/');

    if ($reset) {
        deleteUploadedAsset($photoPath);
        $photoPath = null;
    }

    if (!empty($_FILES[$fieldName]['tmp_name']) && (int)($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $origName = $_FILES[$fieldName]['name'] ?? '';
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];

        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'path' => $photoPath, 'message' => 'Format gambar tidak didukung. Gunakan JPG, PNG, atau WEBP.'];
        }
        if ((int)$_FILES[$fieldName]['size'] > $maxBytes) {
            $maxMb = round($maxBytes / 1048576, 1);
            return ['ok' => false, 'path' => $photoPath, 'message' => "Ukuran gambar maksimal {$maxMb} MB."];
        }
        $imgInfo = @getimagesize($_FILES[$fieldName]['tmp_name']);
        if ($imgInfo === false) {
            return ['ok' => false, 'path' => $photoPath, 'message' => 'File yang diunggah bukan gambar yang valid.'];
        }

        $mime = $imgInfo['mime'] ?? ('image/' . ($ext === 'jpg' ? 'jpeg' : $ext));
        $bin = @file_get_contents($_FILES[$fieldName]['tmp_name']);
        $fileName = $prefix . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $savedPath = $bin !== false ? saveUploadedBinary($fileName, $mime, $bin, $subDir) : null;
        if ($savedPath !== null) {
            deleteUploadedAsset($photoPath);
            $photoPath = $savedPath;
        } else {
            return ['ok' => false, 'path' => $photoPath, 'message' => 'Gagal menyimpan file gambar ke server.'];
        }
    }

    return ['ok' => true, 'path' => $photoPath];
}

function renderIzinLampiranButton(?string $lampiran, string $caption = 'Lampiran Izin / Surat Dokter'): string
{
    $url = resolveAssetUrl($lampiran);
    if ($url === null) {
        return '';
    }
    return '<button type="button" onclick="openImageLightbox(' . htmlspecialchars(json_encode($url), ENT_QUOTES) . ', ' . htmlspecialchars(json_encode($caption), ENT_QUOTES) . ')" '
        . 'class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 text-[11px] font-bold transition">'
        . '<i class="fa-regular fa-image"></i><span>Lihat Foto / Surat Dokter</span></button>';
}

function hariIndo(int $w): string
{
    $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    return $hari[$w] ?? 'Senin';
}

function bulanIndo(int $m): string
{
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    return $bulan[$m] ?? 'Januari';
}

function formatTanggalIndo(?string $dateStr = null, bool $uppercase = false): string
{
    $ts = $dateStr ? strtotime($dateStr) : time();
    $h = hariIndo((int)date('w', $ts));
    $d = date('d', $ts);
    $b = bulanIndo((int)date('n', $ts));
    $y = date('Y', $ts);
    $text = "$h, $d $b $y";
    return $uppercase ? mb_strtoupper($text, 'UTF-8') : $text;
}

function getInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $initials .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8');
        }
    }
    return $initials ?: 'U';
}

function renderAvatar(string $name, ?string $foto = null, string $sizeClass = 'w-10 h-10', string $bgClass = 'bg-blue-100 text-blue-700'): string
{
    $url = resolveAssetUrl($foto);
    if ($url !== null) {
        return '<img src="' . e($url) . '" alt="' . e($name) . '" class="' . e($sizeClass) . ' rounded-full object-cover border border-slate-200 shadow-sm">';
    }
    $init = e(getInitials($name));
    return '<div class="' . e($sizeClass) . ' rounded-full ' . e($bgClass) . ' flex items-center justify-center font-bold text-xs tracking-wide border border-white shadow-sm select-none">' . $init . '</div>';
}

function normalizePhoneWA(?string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', (string)$phone);
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }
    return $digits;
}

/**
 * Mengirim pesan WhatsApp menggunakan cURL ke API Gateway (Fonnte / Wablas / Custom)
 * dan mencatat hasilnya ke tabel whatsapp_queue.
 */
function queueAndSendWhatsApp(
    string $noTujuan,
    string $namaPenerima,
    string $pesan,
    string $tipePesan = 'UMUM'
): array {
    $pdo = getDB();
    $settings = getSettings();
    $phone = normalizePhoneWA($noTujuan);

    if ($phone === '') {
        return ['queued' => false, 'status' => 'SKIPPED', 'reason' => 'Nomor WhatsApp kosong'];
    }

    if (isPgSql()) {
        $stmt = $pdo->prepare(
            "INSERT INTO whatsapp_queue (no_tujuan, nama_penerima, pesan, tipe_pesan, status, attempts)
             VALUES (?, ?, ?, ?, 'PENDING', 0) RETURNING id"
        );
        $stmt->execute([$phone, $namaPenerima, $pesan, $tipePesan]);
        $queueId = (int)$stmt->fetchColumn();
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO whatsapp_queue (no_tujuan, nama_penerima, pesan, tipe_pesan, status, attempts)
             VALUES (?, ?, ?, ?, 'PENDING', 0)"
        );
        $stmt->execute([$phone, $namaPenerima, $pesan, $tipePesan]);
        $queueId = (int)$pdo->lastInsertId();
    }

    return dispatchWhatsAppQueueItem($queueId, $settings);
}

/**
 * Eksekusi HTTP request via cURL untuk integrasi WhatsApp Gateway.
 */
function executeWhatsAppCurlRequest(string $url, array $headers, mixed $postFields = null, string $method = 'POST'): array
{
    $ch = curl_init();
    $upperMethod = strtoupper($method);
    $opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
        $opts[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
    }
    if ($upperMethod === 'POST') {
        $opts[CURLOPT_POST] = true;
        if (defined('CURLOPT_POSTREDIR') && defined('CURL_REDIR_POST_ALL')) {
            $opts[CURLOPT_POSTREDIR] = CURL_REDIR_POST_ALL;
        }
        if ($postFields !== null) {
            $opts[CURLOPT_POSTFIELDS] = $postFields;
        }
    } elseif ($upperMethod === 'GET') {
        $opts[CURLOPT_HTTPGET] = true;
    } else {
        $opts[CURLOPT_CUSTOMREQUEST] = $upperMethod;
        if ($postFields !== null) {
            $opts[CURLOPT_POSTFIELDS] = $postFields;
        }
    }
    curl_setopt_array($ch, $opts);

    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    return [
        'response'  => $response,
        'http_code' => $httpCode,
        'curl_err'  => $curlErr,
    ];
}

/**
 * Membangun base URL Evolution API tanpa path /message/sendText.
 */
function normalizeEvolutionBaseUrl(string $baseUrl): string
{
    $cleanUrl = rtrim(trim($baseUrl), '/');
    $pos = strpos($cleanUrl, '/message/sendText');
    if ($pos !== false) {
        return rtrim(substr($cleanUrl, 0, $pos), '/');
    }
    return $cleanUrl;
}

/**
 * Membangun URL endpoint sendText Evolution API dari Base URL & Nama/ID Instance.
 */
function buildEvolutionSendTextUrl(string $baseUrl, string $instance): string
{
    $cleanUrl = rtrim(trim($baseUrl), '/');
    $cleanInstance = rawurlencode(trim($instance));
    if (str_contains($cleanUrl, '/message/sendText')) {
        return str_ends_with($cleanUrl, '/message/sendText')
            ? $cleanUrl . '/' . $cleanInstance
            : $cleanUrl;
    }
    return $cleanUrl . '/message/sendText/' . $cleanInstance;
}

/**
 * Mencari Nama Instance asli di Evolution API berdasarkan Instance ID (UUID) atau nama case-insensitive.
 */
function resolveEvolutionInstanceName(string $baseUrl, string $apiKey, string $instanceId, string $instanceName = ''): ?string
{
    $rootUrl = normalizeEvolutionBaseUrl($baseUrl);
    if ($rootUrl === '' || $apiKey === '') {
        return null;
    }

    $res = executeWhatsAppCurlRequest(
        $rootUrl . '/instance/fetchInstances',
        ["apikey: $apiKey"],
        null,
        'GET'
    );
    if ($res['curl_err'] !== '' || $res['http_code'] < 200 || $res['http_code'] >= 300) {
        return null;
    }

    $rows = json_decode((string)$res['response'], true);
    if (!is_array($rows)) {
        return null;
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $instObj = is_array($row['instance'] ?? null) ? $row['instance'] : $row;
        $id      = trim((string)($instObj['id'] ?? $instObj['instanceId'] ?? ''));
        $name    = trim((string)($instObj['name'] ?? $instObj['instanceName'] ?? ''));
        if ($name === '') {
            continue;
        }
        if ($instanceId !== '' && strcasecmp($id, $instanceId) === 0) {
            return $name;
        }
        if ($instanceName !== '' && strcasecmp($name, $instanceName) === 0) {
            return $name;
        }
    }

    return null;
}

/**
 * Mengeksekusi pengiriman 1 item di whatsapp_queue via cURL.
 */
function dispatchWhatsAppQueueItem(int $queueId, ?array $settings = null): array
{
    $pdo = getDB();
    $settings = $settings ?? getSettings();

    $stmt = $pdo->prepare("SELECT * FROM whatsapp_queue WHERE id = ? LIMIT 1");
    $stmt->execute([$queueId]);
    $item = $stmt->fetch();
    if (!$item) {
        return ['status' => 'NOT_FOUND'];
    }

    if ((int)$settings['wa_enabled'] !== 1) {
        return ['id' => $queueId, 'status' => 'PENDING', 'log' => 'Gateway dinonaktifkan di Pengaturan'];
    }

    $token       = trim((string)($settings['wa_api_token'] ?? ''));
    $url         = trim((string)($settings['wa_gateway_url'] ?? 'https://api.fonnte.com/send'));
    $prov        = $settings['wa_provider'] ?? 'fonnte';
    $evoName     = trim((string)($settings['wa_evolution_name'] ?? ''));
    $evoInstance = trim((string)($settings['wa_evolution_instance'] ?? ''));
    $evoUrl      = rtrim(trim((string)($settings['wa_evolution_url'] ?? '')), '/');
    $evoKey      = trim((string)($settings['wa_evolution_key'] ?? ''));
    $sim         = (int)($settings['wa_simulasi'] ?? 1);

    $evoTarget = $evoName !== '' ? $evoName : $evoInstance;
    $missingCreds = $prov === 'evolution'
        ? ($evoTarget === '' || $evoUrl === '' || $evoKey === '')
        : ($token === '');

    // Jika kredensial kosong & mode simulasi aktif, tandai terkirim secara simulasi agar uji coba berjalan mulus
    if ($missingCreds && $sim === 1) {
        $log = $prov === 'evolution'
            ? 'Simulasi Terkirim (Konfigurasi Evolution API belum lengkap - Mode Demo)'
            : 'Simulasi Terkirim (Token Gateway belum diisi - Mode Demo)';
        $pdo->prepare(
            "UPDATE whatsapp_queue SET status = 'SENT', attempts = attempts + 1, response_log = ?, sent_at = CURRENT_TIMESTAMP WHERE id = ?"
        )->execute([$log, $queueId]);

        return ['id' => $queueId, 'status' => 'SENT', 'log' => $log];
    }

    if ($missingCreds) {
        $log = $prov === 'evolution'
            ? 'Menunggu Nama/ID Instance, URL, dan API Key Evolution'
            : 'Menunggu API Token WhatsApp Gateway';
        $pdo->prepare(
            "UPDATE whatsapp_queue SET status = 'PENDING', response_log = ? WHERE id = ?"
        )->execute([$log, $queueId]);

        return ['id' => $queueId, 'status' => 'PENDING', 'log' => $log];
    }

    if (!function_exists('curl_init')) {
        $log = 'Ekstensi PHP cURL tidak aktif';
        $pdo->prepare(
            "UPDATE whatsapp_queue SET status = 'FAILED', attempts = attempts + 1, response_log = ? WHERE id = ?"
        )->execute([$log, $queueId]);
        return ['id' => $queueId, 'status' => 'FAILED', 'log' => $log];
    }

    $headers = [];
    $postFields = [];
    $targetUrl = $url;

    if ($prov === 'evolution') {
        $targetUrl = buildEvolutionSendTextUrl($evoUrl, $evoTarget);
        $headers = [
            "apikey: $evoKey",
            "Content-Type: application/json",
        ];
        $postFields = json_encode([
            'number' => $item['no_tujuan'],
            'text'   => $item['pesan'],
        ], JSON_UNESCAPED_UNICODE);
    } elseif ($prov === 'wablas') {
        $headers = ["Authorization: $token"];
        $postFields = [
            'phone'   => $item['no_tujuan'],
            'message' => $item['pesan'],
        ];
    } elseif ($prov === 'custom') {
        $headers = [
            "Authorization: Bearer $token",
            "Content-Type: application/json",
        ];
        $postFields = json_encode([
            'target'  => $item['no_tujuan'],
            'phone'   => $item['no_tujuan'],
            'message' => $item['pesan'],
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // Default: Fonnte
        $headers = ["Authorization: $token"];
        $postFields = [
            'target'      => $item['no_tujuan'],
            'message'     => $item['pesan'],
            'countryCode' => '62',
        ];
    }

    $curlRes = executeWhatsAppCurlRequest($targetUrl, $headers, $postFields, 'POST');

    // Jika Evolution API mengembalikan 404 (instance name tidak cocok / masih memakai UUID Instance ID), coba resolve nama instance asli
    if (
        $prov === 'evolution'
        && $curlRes['curl_err'] === ''
        && $curlRes['http_code'] === 404
    ) {
        $resolvedName = resolveEvolutionInstanceName($evoUrl, $evoKey, $evoInstance, $evoName);
        if ($resolvedName !== null && $resolvedName !== $evoTarget) {
            $targetUrl = buildEvolutionSendTextUrl($evoUrl, $resolvedName);
            $curlRes = executeWhatsAppCurlRequest($targetUrl, $headers, $postFields, 'POST');
        }
    }

    // Fallback otomatis jika server Evolution API masih menggunakan skema v1 (textMessage)
    if (
        $prov === 'evolution'
        && $curlRes['curl_err'] === ''
        && $curlRes['http_code'] === 400
        && str_contains((string)$curlRes['response'], 'textMessage')
    ) {
        $v1Fields = json_encode([
            'number'      => $item['no_tujuan'],
            'textMessage' => ['text' => $item['pesan']],
        ], JSON_UNESCAPED_UNICODE);
        $curlRes = executeWhatsAppCurlRequest($targetUrl, $headers, $v1Fields, 'POST');
    }

    $response = $curlRes['response'];
    $httpCode = $curlRes['http_code'];
    $curlErr  = $curlRes['curl_err'];

    $ok = ($curlErr === '' && $httpCode >= 200 && $httpCode < 300);
    if ($ok && $prov === 'fonnte') {
        $decoded = json_decode((string)$response, true);
        if (is_array($decoded) && isset($decoded['status']) && $decoded['status'] === false) {
            $ok = false;
        }
    }

    $status = $ok ? 'SENT' : 'FAILED';
    $logMsg = $curlErr !== ''
        ? "cURL Error: $curlErr"
        : "HTTP $httpCode: " . mb_substr((string)$response, 0, 220);

    $pdo->prepare(
        "UPDATE whatsapp_queue
         SET status = ?, attempts = attempts + 1, response_log = ?, sent_at = CASE WHEN ? = 'SENT' THEN CURRENT_TIMESTAMP ELSE sent_at END
         WHERE id = ?"
    )->execute([$status, $logMsg, $status, $queueId]);

    return ['id' => $queueId, 'status' => $status, 'log' => $logMsg];
}

/**
 * Mengambil profil penerima notifikasi presensi (siswa / guru) berdasarkan tipe dan ID.
 */
function getAttendancePersonContext(PDO $pdo, string $tipe, int $refId): ?array
{
    if ($tipe === 'siswa') {
        $stmt = $pdo->prepare(
            "SELECT s.*, k.nama_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id = s.kelas_id
             WHERE s.id = ? AND s.is_active = 1 LIMIT 1"
        );
        $stmt->execute([$refId]);
        $person = $stmt->fetch();
        if (!$person) {
            return null;
        }
        $nama = $person['nama_siswa'];
        return [
            'person'       => $person,
            'nama'         => $nama,
            'sub_info'     => $person['nama_kelas'] ?? '-',
            'identitas'    => $person['nisn'],
            'wa_phone'     => $person['no_wa_ortu'] ?? '',
            'wa_recipient' => ($person['nama_ortu'] ? $person['nama_ortu'] . ' (Ortu ' . $nama . ')' : 'Orang Tua ' . $nama),
        ];
    }

    $stmt = $pdo->prepare("SELECT * FROM guru WHERE id = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$refId]);
    $person = $stmt->fetch();
    if (!$person) {
        return null;
    }
    return [
        'person'       => $person,
        'nama'         => $person['nama_guru'],
        'sub_info'     => $person['jabatan'],
        'identitas'    => $person['nip'],
        'wa_phone'     => $person['no_wa'] ?? '',
        'wa_recipient' => $person['nama_guru'],
    ];
}

/**
 * Merender template pesan dan mengirim notifikasi WhatsApp presensi (Masuk/Telat/Pulang).
 */
function sendAttendanceWhatsAppNotification(
    array $settings,
    string $tipe,
    string $nama,
    string $subInfo,
    string $waPhone,
    string $waRecipient,
    string $status,
    string $tanggal,
    string $jam,
    string $metode,
    bool $isPulang = false
): array {
    $vars = [
        'sekolah' => $settings['nama_sekolah'],
        'nama'    => $nama,
        'kelas'   => $subInfo,
        'jabatan' => $subInfo,
        'jam'     => $jam,
        'tanggal' => formatTanggalIndo($tanggal),
        'metode'  => $metode,
        'status'  => $isPulang ? 'PULANG' : $status,
    ];

    if ($isPulang) {
        $tpl = $tipe === 'siswa' ? $settings['tpl_wa_pulang_siswa'] : $settings['tpl_wa_pulang_guru'];
        $tipePesan = 'PULANG';
    } else {
        $isTelat = ($status === 'TELAT');
        if ($tipe === 'siswa') {
            $tpl = $isTelat ? $settings['tpl_wa_telat_siswa'] : $settings['tpl_wa_masuk_siswa'];
        } else {
            $tpl = $settings['tpl_wa_masuk_guru'];
        }
        $tipePesan = $isTelat ? 'TELAT' : 'MASUK';
    }

    $pesan = renderTemplateText((string)$tpl, $vars);
    return [
        'vars' => $vars,
        'wa'   => queueAndSendWhatsApp($waPhone, $waRecipient, $pesan, $tipePesan),
    ];
}

/**
 * Mesin Pemrosesan Presensi Terpusat (untuk RFID, QR Code, dan Face Recognition)
 */
function processAttendanceTap(string $tipe, int $refId, string $metode = 'RFID'): array
{
    $pdo = getDB();
    $settings = getSettings();
    $today = date('Y-m-d');
    $nowTime = date('H:i:s');

    $ctx = getAttendancePersonContext($pdo, $tipe, $refId);
    if (!$ctx) {
        return [
            'success' => false,
            'message' => $tipe === 'siswa'
                ? 'Data siswa tidak ditemukan atau nonaktif.'
                : 'Data guru tidak ditemukan atau nonaktif.',
        ];
    }

    $person      = $ctx['person'];
    $nama        = $ctx['nama'];
    $subInfo     = $ctx['sub_info'];
    $identitas   = $ctx['identitas'];
    $waPhone     = $ctx['wa_phone'];
    $waRecipient = $ctx['wa_recipient'];

    $fotoUrl = resolveAssetUrl($person['foto'] ?? null);
    $initials = getInitials($nama);

    // Cek presensi hari ini
    $stmt = $pdo->prepare("SELECT * FROM presensi WHERE tipe = ? AND ref_id = ? AND tanggal = ? LIMIT 1");
    $stmt->execute([$tipe, $refId, $today]);
    $existing = $stmt->fetch();

    $sekolah = $settings['nama_sekolah'];
    $batasTelat = $settings['batas_telat'] ?? '07:15:00';
    $jamPulang  = $settings['jam_pulang'] ?? '15:00:00';
    $tanggalIndo = formatTanggalIndo($today);

    $baseVars = [
        'sekolah' => $sekolah,
        'nama'    => $nama,
        'kelas'   => $subInfo,
        'jabatan' => $subInfo,
        'jam'     => $nowTime,
        'tanggal' => $tanggalIndo,
        'metode'  => $metode,
        'status'  => $existing['status'] ?? 'HADIR',
    ];

    if (!$existing) {
        // TAP PERTAMA -> PRESENSI MASUK
        $isTelat = ($nowTime > $batasTelat);
        $status = $isTelat ? 'TELAT' : 'HADIR';
        $ket = $isTelat ? 'Terlambat melewati batas ' . substr($batasTelat, 0, 5) : 'Tepat waktu';

        $ins = $pdo->prepare(
            "INSERT INTO presensi (tipe, ref_id, tanggal, jam_masuk, metode_masuk, status, keterangan)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$tipe, $refId, $today, $nowTime, $metode, $status, $ket]);

        $notif = sendAttendanceWhatsAppNotification(
            $settings,
            $tipe,
            $nama,
            $subInfo,
            $waPhone,
            $waRecipient,
            $status,
            $today,
            $nowTime,
            $metode,
            false
        );
        $vars = $notif['vars'];
        $waResult = $notif['wa'];

        return [
            'success'      => true,
            'mode'         => 'MASUK',
            'tipe'         => $tipe,
            'nama'         => $nama,
            'identitas'    => $identitas,
            'sub_info'     => $subInfo,
            'foto'         => $fotoUrl,
            'initials'     => $initials,
            'jam'          => substr($nowTime, 0, 5),
            'jam_lengkap'  => $nowTime,
            'status'       => $status,
            'metode'       => $metode,
            'wa'           => $waResult,
            'sound'        => buildSoundPayload($settings, $status, $vars),
            'message'      => "Presensi Masuk berhasil ($status) pukul " . substr($nowTime, 0, 5),
        ];
    }

    // Jika sudah ada izin/sakit hari ini tanpa jam_masuk
    if (in_array($existing['status'], ['IZIN', 'SAKIT'], true) && empty($existing['jam_masuk'])) {
        return [
            'success'   => false,
            'code'      => 'SUDAH_PRESENSI',
            'nama'      => $nama,
            'sub_info'  => $subInfo,
            'foto'      => $fotoUrl,
            'initials'  => $initials,
            'status'    => $existing['status'],
            'sound'     => buildSoundPayload($settings, 'SUDAH_ABSEN', $baseVars),
            'message'   => "Anda sudah melakukan presensi sebelumnya (Status: {$existing['status']}).",
        ];
    }

    // Jika belum presensi pulang: cek apakah sudah memasuki jam pulang sesuai pengaturan
    if (empty($existing['jam_pulang'])) {
        if ($nowTime < $jamPulang) {
            return [
                'success'  => false,
                'code'     => 'SUDAH_PRESENSI',
                'nama'     => $nama,
                'sub_info' => $subInfo,
                'foto'     => $fotoUrl,
                'initials' => $initials,
                'status'   => $existing['status'],
                'sound'    => buildSoundPayload($settings, 'SUDAH_ABSEN', $baseVars),
                'message'  => "Anda sudah melakukan presensi sebelumnya (Masuk pukul " . substr($existing['jam_masuk'], 0, 5) . "). Absensi pulang baru dapat dilakukan mulai pukul " . substr($jamPulang, 0, 5) . " WIB.",
            ];
        }

        $masukTs = strtotime($today . ' ' . $existing['jam_masuk']);
        if (time() - $masukTs < 60) {
            return [
                'success'  => false,
                'code'     => 'SUDAH_PRESENSI',
                'nama'     => $nama,
                'sub_info' => $subInfo,
                'foto'     => $fotoUrl,
                'initials' => $initials,
                'status'   => $existing['status'],
                'sound'    => buildSoundPayload($settings, 'SUDAH_ABSEN', $baseVars),
                'message'  => "Anda sudah melakukan presensi sebelumnya pada " . substr($existing['jam_masuk'], 0, 5) . ". Tunggu 1 menit untuk absensi pulang.",
            ];
        }

        // TAP KEDUA -> PRESENSI PULANG (sudah sesuai jam pulang)
        $upd = $pdo->prepare(
            "UPDATE presensi SET jam_pulang = ?, metode_pulang = ? WHERE id = ?"
        );
        $upd->execute([$nowTime, $metode, $existing['id']]);

        $notif = sendAttendanceWhatsAppNotification(
            $settings,
            $tipe,
            $nama,
            $subInfo,
            $waPhone,
            $waRecipient,
            'PULANG',
            $today,
            $nowTime,
            $metode,
            true
        );
        $vars = $notif['vars'];
        $waResult = $notif['wa'];

        return [
            'success'      => true,
            'mode'         => 'PULANG',
            'tipe'         => $tipe,
            'nama'         => $nama,
            'identitas'    => $identitas,
            'sub_info'     => $subInfo,
            'foto'         => $fotoUrl,
            'initials'     => $initials,
            'jam'          => substr($nowTime, 0, 5),
            'jam_lengkap'  => $nowTime,
            'status'       => 'PULANG',
            'metode'       => $metode,
            'wa'           => $waResult,
            'sound'        => buildSoundPayload($settings, 'PULANG', $vars),
            'message'      => "Presensi Pulang berhasil pukul " . substr($nowTime, 0, 5),
        ];
    }

    return [
        'success'  => false,
        'code'     => 'SUDAH_PRESENSI',
        'nama'     => $nama,
        'sub_info' => $subInfo,
        'foto'     => $fotoUrl,
        'initials' => $initials,
        'status'   => 'SELESAI',
        'sound'    => buildSoundPayload($settings, 'SUDAH_ABSEN', $baseVars),
        'message'  => "Anda sudah melakukan presensi sebelumnya (Masuk " . substr($existing['jam_masuk'], 0, 5) . " & Pulang " . substr($existing['jam_pulang'], 0, 5) . ").",
    ];
}

/**
 * Memproses persetujuan / penolakan pengajuan izin online oleh Admin atau Guru/Wali Kelas.
 */
function processIzinApproval(int $izinId, string $decision, string $approverName): array
{
    $pdo = getDB();
    $settings = getSettings();
    $decision = $decision === 'DISETUJUI' ? 'DISETUJUI' : 'DITOLAK';

    $st = $pdo->prepare("SELECT * FROM izin_online WHERE id = ? LIMIT 1");
    $st->execute([$izinId]);
    $iz = $st->fetch();
    if (!$iz) {
        return ['success' => false, 'message' => 'Data pengajuan izin tidak ditemukan.'];
    }

    $pdo->prepare("UPDATE izin_online SET status_approval=?, disetujui_oleh=? WHERE id=?")
        ->execute([$decision, $approverName, $izinId]);

    if ($decision === 'DISETUJUI') {
        $cur = strtotime($iz['tanggal_mulai']);
        $end = strtotime($iz['tanggal_selesai']);
        while ($cur <= $end) {
            $d = date('Y-m-d', $cur);
            $chk = $pdo->prepare("SELECT id FROM presensi WHERE tipe=? AND ref_id=? AND tanggal=?");
            $chk->execute([$iz['tipe'], $iz['ref_id'], $d]);
            $ex = $chk->fetch();
            if ($ex) {
                $pdo->prepare("UPDATE presensi SET status=?, keterangan=?, metode_masuk='MANUAL' WHERE id=?")
                    ->execute([$iz['jenis'], $iz['alasan'] . " (Disetujui oleh $approverName)", $ex['id']]);
            } else {
                $pdo->prepare("INSERT INTO presensi (tipe, ref_id, tanggal, metode_masuk, status, keterangan) VALUES (?, ?, ?, 'MANUAL', ?, ?)")
                    ->execute([$iz['tipe'], $iz['ref_id'], $d, $iz['jenis'], $iz['alasan'] . " (Disetujui oleh $approverName)"]);
            }
            $cur = strtotime('+1 day', $cur);
        }
    }

    // Kirim notifikasi WhatsApp ke orang tua siswa
    if ($iz['tipe'] === 'siswa') {
        $stS = $pdo->prepare("SELECT s.nama_siswa, s.no_wa_ortu, s.nama_ortu, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.id=? LIMIT 1");
        $stS->execute([$iz['ref_id']]);
        $sw = $stS->fetch();
        if ($sw && !empty($sw['no_wa_ortu'])) {
            $msg = "[{$settings['nama_sekolah']}] Pengajuan *{$iz['jenis']}* untuk ananda *{$sw['nama_siswa']}* ({$sw['nama_kelas']}) tanggal {$iz['tanggal_mulai']} s/d {$iz['tanggal_selesai']} telah *$decision* oleh $approverName.";
            queueAndSendWhatsApp($sw['no_wa_ortu'], $sw['nama_ortu'] ?: $sw['nama_siswa'], $msg, 'IZIN');
        }
    }

    return ['success' => true, 'message' => "Pengajuan {$iz['jenis']} #$izinId berhasil di-$decision."];
}

