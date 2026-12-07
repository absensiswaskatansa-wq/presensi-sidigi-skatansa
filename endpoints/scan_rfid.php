<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');

$pdo = getDB();
$settings = getSettings();

$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);
if (!is_array($json)) {
    $json = [];
}

$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? ($json['api_key'] ?? ($_POST['api_key'] ?? ''));
if (!isLoggedIn() && ($apiKey === '' || !hash_equals((string)$settings['qr_secret'], (string)$apiKey))) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Akses ditolak. Silakan login terlebih dahulu.']);
    exit;
}

$uid = trim((string)($json['uid_rfid'] ?? ($_POST['uid_rfid'] ?? '')));
if ($uid === '') {
    echo json_encode(['success' => false, 'message' => 'UID RFID kosong. Silakan tap kartu pada reader.']);
    exit;
}

// 1. Cek di tabel siswa
$stSiswa = $pdo->prepare("SELECT id FROM siswa WHERE uid_rfid = ? AND is_active = 1 LIMIT 1");
$stSiswa->execute([$uid]);
$sw = $stSiswa->fetch();

if ($sw) {
    $result = processAttendanceTap('siswa', (int)$sw['id'], 'RFID');
    echo json_encode($result);
    exit;
}

// 2. Cek di tabel guru
$stGuru = $pdo->prepare("SELECT id FROM guru WHERE uid_rfid = ? AND is_active = 1 LIMIT 1");
$stGuru->execute([$uid]);
$gr = $stGuru->fetch();

if ($gr) {
    $result = processAttendanceTap('guru', (int)$gr['id'], 'RFID');
    echo json_encode($result);
    exit;
}

echo json_encode([
    'success' => false,
    'uid'     => $uid,
    'message' => "Kartu RFID ($uid) belum terdaftar di data Siswa maupun Guru.",
]);

