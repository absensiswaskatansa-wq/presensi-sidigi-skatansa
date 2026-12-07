<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak. Silakan login terlebih dahulu.']);
    exit;
}

$pdo = getDB();
$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);
if (!is_array($json)) $json = [];

$qrCode = trim((string)($json['qr_code'] ?? ($_POST['qr_code'] ?? '')));
if ($qrCode === '') {
    echo json_encode(['success' => false, 'message' => 'Kode QR tidak boleh kosong.']);
    exit;
}

// Format 1: SISWA:<NISN>
if (str_starts_with(strtoupper($qrCode), 'SISWA:')) {
    $nisn = trim(substr($qrCode, 6));
    $st = $pdo->prepare("SELECT id FROM siswa WHERE nisn = ? AND is_active = 1 LIMIT 1");
    $st->execute([$nisn]);
    if ($row = $st->fetch()) {
        echo json_encode(processAttendanceTap('siswa', (int)$row['id'], 'QR'));
        exit;
    }
}

// Format 2: GURU:<NIP>
if (str_starts_with(strtoupper($qrCode), 'GURU:')) {
    $nip = trim(substr($qrCode, 5));
    $st = $pdo->prepare("SELECT id FROM guru WHERE nip = ? AND is_active = 1 LIMIT 1");
    $st->execute([$nip]);
    if ($row = $st->fetch()) {
        echo json_encode(processAttendanceTap('guru', (int)$row['id'], 'QR'));
        exit;
    }
}

// Format 3: Token QR Dinamis + identifier (or token validation for current user/selected identity)
$stTok = $pdo->prepare("SELECT * FROM qr_tokens WHERE token = ? AND is_active = 1 AND CURRENT_TIMESTAMP BETWEEN berlaku_mulai AND berlaku_sampai LIMIT 1");
$stTok->execute([$qrCode]);
if ($tok = $stTok->fetch()) {
    $user = currentUser();
    $targetTipe = $json['tipe'] ?? ($_POST['tipe'] ?? $user['role_group']);
    $targetId   = (int)($json['ref_id'] ?? ($_POST['ref_id'] ?? $user['id']));
    if (in_array($targetTipe, ['siswa', 'guru'], true) && $targetId > 0) {
        echo json_encode(processAttendanceTap($targetTipe, $targetId, 'QR'));
        exit;
    }
    echo json_encode(['success' => false, 'message' => 'Token QR valid! Pilih identitas Siswa/Guru untuk presensi dengan token ini.']);
    exit;
}

// Format 4: Direct NISN / NIP fallback
$stS = $pdo->prepare("SELECT id FROM siswa WHERE nisn = ? AND is_active = 1 LIMIT 1");
$stS->execute([$qrCode]);
if ($row = $stS->fetch()) {
    echo json_encode(processAttendanceTap('siswa', (int)$row['id'], 'QR'));
    exit;
}

$stG = $pdo->prepare("SELECT id FROM guru WHERE nip = ? AND is_active = 1 LIMIT 1");
$stG->execute([$qrCode]);
if ($row = $stG->fetch()) {
    echo json_encode(processAttendanceTap('guru', (int)$row['id'], 'QR'));
    exit;
}

echo json_encode(['success' => false, 'message' => "Kode QR '$qrCode' tidak valid atau token sudah kedaluwarsa."]);

