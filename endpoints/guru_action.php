<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$action = $_REQUEST['action'] ?? '';

// Export CSV / Excel Data Guru
if ($action === 'export') {
    $rows = $pdo->query(
        "SELECT nip, uid_rfid, nama_guru, jabatan, no_wa, saldo_ekantin, status_biometrik
         FROM guru
         WHERE is_active = 1
         ORDER BY id ASC"
    )->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="data_guru_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
    fputcsv($out, ['NIP', 'UID_RFID', 'Nama Lengkap', 'Jabatan', 'No WhatsApp', 'Saldo E-Kantin', 'Biometrik']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['nip'],
            $r['uid_rfid'] ?? '',
            $r['nama_guru'],
            $r['jabatan'],
            $r['no_wa'] ?? '',
            $r['saldo_ekantin'] ?? 0,
            ((int)$r['status_biometrik'] === 1) ? 'Terdaftar' : 'Belum'
        ]);
    }
    fclose($out);
    exit;
}

// Download Template CSV Import Guru
if ($action === 'template_import') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_guru.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['nip', 'uid_rfid', 'nama_guru', 'jabatan', 'no_wa', 'saldo_ekantin']);
    fputcsv($out, ['TB-2026-0099', '3281061199', 'Drs. Ahmad Hidayat, M.Pd.', 'GURU', '6281234560099', '0']);
    fclose($out);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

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

if ($action === 'import_csv') {
    if (empty($_FILES['csv_file']['tmp_name'])) {
        echo json_encode(['success' => false, 'message' => 'File CSV tidak ditemukan.']);
        exit;
    }

    $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
    if (!$handle) {
        echo json_encode(['success' => false, 'message' => 'Gagal membaca file CSV.']);
        exit;
    }

    // Deteksi pemisah kolom (, atau ; dari Excel regional Indonesia)
    $firstLine = fgets($handle);
    if ($firstLine === false) {
        fclose($handle);
        echo json_encode(['success' => false, 'message' => 'File CSV kosong.']);
        exit;
    }
    $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

    $imported = 0;
    $skipped  = 0;
    $defaultHash = password_hash('guru123', PASSWORD_DEFAULT);

    $ins = $pdo->prepare(
        "INSERT INTO guru (nip, uid_rfid, nama_guru, jabatan, no_wa, saldo_ekantin, password_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
        if (count($row) < 3) continue;
        $nip     = trim((string)($row[0] ?? ''));
        $uid     = trim((string)($row[1] ?? '')) ?: null;
        $nama    = trim((string)($row[2] ?? ''));
        $jabatan = trim((string)($row[3] ?? '')) ?: 'GURU';
        $wa      = normalizePhoneWA((string)($row[4] ?? ''));
        $saldo   = (float)($row[5] ?? 0);

        if ($nip === '' || $nama === '') continue;

        try {
            $ins->execute([$nip, $uid, $nama, $jabatan, $wa ?: null, $saldo, $defaultHash]);
            $imported++;
        } catch (PDOException $e) {
            $skipped++;
        }
    }
    fclose($handle);

    echo json_encode([
        'success' => true,
        'message' => "Import selesai: $imported guru ditambahkan, $skipped dilewati (duplikat)."
    ]);
    exit;
}

if ($action === 'save_session_time') {
    $jamMasuk   = $_POST['jam_masuk'] ?? '07:00';
    $batasTelat = $_POST['batas_telat'] ?? '07:15';
    $jamPulang  = $_POST['jam_pulang'] ?? '15:00';

    $pdo->prepare("UPDATE pengaturan SET jam_masuk = ?, batas_telat = ?, jam_pulang = ? WHERE id = ?")
        ->execute([$jamMasuk . ':00', $batasTelat . ':00', $jamPulang . ':00', $settings['id']]);
    echo json_encode(['success' => true, 'message' => 'Pengaturan jam sesi presensi berhasil disimpan.']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali']);

