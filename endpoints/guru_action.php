<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

$user = requireRole('admin');
$pdo = getDB();

header('Content-Type: application/json; charset=utf-8');
$action = $_REQUEST['action'] ?? '';

if ($action === 'create') {
    $nip     = trim($_POST['nip'] ?? '');
    $uid     = trim($_POST['uid_rfid'] ?? '') ?: null;
    $nama    = trim($_POST['nama_guru'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? 'GURU');
    $wa      = normalizePhoneWA($_POST['no_wa'] ?? '');
    $pass    = trim($_POST['password'] ?? 'guru123');
    if ($pass === '') $pass = 'guru123';

    if ($nip === '' || $nama === '') {
        echo json_encode(['success' => false, 'message' => 'NIP dan Nama Guru wajib diisi.']);
        exit;
    }

    try {
        $photoRes = handleProfilePhotoUpload('foto', 'guru', null, false);
        if (!$photoRes['ok']) {
            echo json_encode(['success' => false, 'message' => $photoRes['message']]);
            exit;
        }

        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $ins = $pdo->prepare(
            "INSERT INTO guru (nip, uid_rfid, nama_guru, jabatan, no_wa, password_hash, foto) VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$nip, $uid, $nama, $jabatan, $wa ?: null, $hash, $photoRes['path']]);
        echo json_encode(['success' => true, 'message' => "Data guru $nama berhasil ditambahkan."]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal menambah guru (NIP atau UID RFID sudah terdaftar).']);
    }
    exit;
}

if ($action === 'update') {
    $id      = (int)($_POST['id'] ?? 0);
    $nip     = trim($_POST['nip'] ?? '');
    $uid     = trim($_POST['uid_rfid'] ?? '') ?: null;
    $nama    = trim($_POST['nama_guru'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? 'GURU');
    $wa      = normalizePhoneWA($_POST['no_wa'] ?? '');
    $pass    = trim($_POST['password'] ?? '');

    if ($id <= 0 || $nip === '' || $nama === '') {
        echo json_encode(['success' => false, 'message' => 'Data guru tidak valid.']);
        exit;
    }

    try {
        $stOld = $pdo->prepare("SELECT foto FROM guru WHERE id = ? LIMIT 1");
        $stOld->execute([$id]);
        $oldFoto = $stOld->fetchColumn() ?: null;

        $photoRes = handleProfilePhotoUpload('foto', 'guru_' . $id, $oldFoto, !empty($_POST['reset_foto']));
        if (!$photoRes['ok']) {
            echo json_encode(['success' => false, 'message' => $photoRes['message']]);
            exit;
        }

        if ($pass !== '') {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare(
                "UPDATE guru SET nip=?, uid_rfid=?, nama_guru=?, jabatan=?, no_wa=?, password_hash=?, foto=? WHERE id=?"
            );
            $upd->execute([$nip, $uid, $nama, $jabatan, $wa ?: null, $hash, $photoRes['path'], $id]);
        } else {
            $upd = $pdo->prepare(
                "UPDATE guru SET nip=?, uid_rfid=?, nama_guru=?, jabatan=?, no_wa=?, foto=? WHERE id=?"
            );
            $upd->execute([$nip, $uid, $nama, $jabatan, $wa ?: null, $photoRes['path'], $id]);
        }
        echo json_encode(['success' => true, 'message' => "Data $nama berhasil diperbarui."]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui guru (duplikat NIP atau UID RFID).']);
    }
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM presensi WHERE tipe='guru' AND ref_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM guru WHERE id=?")->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Data guru berhasil dihapus.']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali']);

