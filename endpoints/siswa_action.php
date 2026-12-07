<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
$settings = getSettings();

$action = $_REQUEST['action'] ?? '';

// Export CSV / Excel Data Siswa
if ($action === 'export') {
    $rows = $pdo->query(
        "SELECT s.nisn, s.uid_rfid, s.nama_siswa, k.nama_kelas, s.jenis_kelamin, s.saldo_ekantin, s.nama_ortu, s.no_wa_ortu, s.status_biometrik
         FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
         WHERE s.is_active = 1
         ORDER BY k.nama_kelas ASC, s.nama_siswa ASC"
    )->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="data_siswa_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
    fputcsv($out, ['NISN', 'UID_RFID', 'Nama Lengkap', 'Kelas', 'L/P', 'Saldo E-Kantin', 'Nama Orang Tua', 'No WA Ortu', 'Biometrik']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['nisn'],
            $r['uid_rfid'] ?? '',
            $r['nama_siswa'],
            $r['nama_kelas'] ?? '',
            $r['jenis_kelamin'],
            $r['saldo_ekantin'],
            $r['nama_ortu'] ?? '',
            $r['no_wa_ortu'] ?? '',
            ((int)$r['status_biometrik'] === 1) ? 'Terdaftar' : 'Belum'
        ]);
    }
    fclose($out);
    exit;
}

// Download Template CSV Import Siswa
if ($action === 'template_import') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_siswa.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['nisn', 'uid_rfid', 'nama_siswa', 'nama_kelas', 'jenis_kelamin', 'saldo_ekantin', 'nama_ortu', 'no_wa_ortu']);
    fputcsv($out, ['0081234599', '1001002099', 'Bima Sakti', '10-TKJ', 'L', '25000', 'Bpk. Hendra', '6281234567890']);
    fclose($out);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if ($action === 'detail') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $pdo->prepare(
        "SELECT s.*, k.nama_kelas
         FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
         WHERE s.id = ? LIMIT 1"
    );
    $st->execute([$id]);
    $siswa = $st->fetch();
    if (!$siswa) {
        echo json_encode(['success' => false, 'message' => 'Siswa tidak ditemukan']);
        exit;
    }
    unset($siswa['password_hash'], $siswa['face_descriptor']);

    $stTrx = $pdo->prepare("SELECT * FROM ekantin_transaksi WHERE siswa_id = ? ORDER BY id DESC LIMIT 10");
    $stTrx->execute([$id]);
    $trx = $stTrx->fetchAll();

    $stPres = $pdo->prepare("SELECT * FROM presensi WHERE tipe='siswa' AND ref_id = ? ORDER BY tanggal DESC LIMIT 5");
    $stPres->execute([$id]);
    $pres = $stPres->fetchAll();

    echo json_encode(['success' => true, 'siswa' => $siswa, 'transaksi' => $trx, 'presensi' => $pres]);
    exit;
}

if ($action === 'create') {
    $totalActive = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE is_active = 1")->fetchColumn();
    $kuota = (int)$settings['kuota_siswa'];
    if ($totalActive >= $kuota) {
        echo json_encode(['success' => false, 'message' => "Kuota siswa penuh ($totalActive/$kuota). Tingkatkan kuota di Pengaturan jika ingin menambah."]);
        exit;
    }

    $nisn = trim($_POST['nisn'] ?? '');
    $uid  = trim($_POST['uid_rfid'] ?? '') ?: null;
    $nama = trim($_POST['nama_siswa'] ?? '');
    $kelasId = (int)($_POST['kelas_id'] ?? 0);
    $jk   = ($_POST['jenis_kelamin'] ?? 'L') === 'P' ? 'P' : 'L';
    $saldo = (float)($_POST['saldo_ekantin'] ?? 0);
    $namaOrtu = trim($_POST['nama_ortu'] ?? '');
    $waOrtu = normalizePhoneWA($_POST['no_wa_ortu'] ?? '');
    $pass = trim($_POST['password'] ?? 'siswa123');
    if ($pass === '') $pass = 'siswa123';

    if ($nisn === '' || $nama === '' || $kelasId <= 0) {
        echo json_encode(['success' => false, 'message' => 'NISN, Nama Siswa, dan Kelas wajib diisi.']);
        exit;
    }

    try {
        $photoRes = handleProfilePhotoUpload('foto', 'siswa', null, false);
        if (!$photoRes['ok']) {
            echo json_encode(['success' => false, 'message' => $photoRes['message']]);
            exit;
        }

        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $ins = $pdo->prepare(
            "INSERT INTO siswa (nisn, uid_rfid, nama_siswa, kelas_id, jenis_kelamin, saldo_ekantin, no_wa_ortu, nama_ortu, password_hash, foto)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$nisn, $uid, $nama, $kelasId, $jk, $saldo, $waOrtu ?: null, $namaOrtu ?: null, $hash, $photoRes['path']]);
        echo json_encode(['success' => true, 'message' => "Siswa $nama berhasil ditambahkan."]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal menambah siswa (NISN atau UID RFID mungkin sudah terdaftar).']);
    }
    exit;
}

if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $nisn = trim($_POST['nisn'] ?? '');
    $uid  = trim($_POST['uid_rfid'] ?? '') ?: null;
    $nama = trim($_POST['nama_siswa'] ?? '');
    $kelasId = (int)($_POST['kelas_id'] ?? 0);
    $jk   = ($_POST['jenis_kelamin'] ?? 'L') === 'P' ? 'P' : 'L';
    $namaOrtu = trim($_POST['nama_ortu'] ?? '');
    $waOrtu = normalizePhoneWA($_POST['no_wa_ortu'] ?? '');
    $pass = trim($_POST['password'] ?? '');

    if ($id <= 0 || $nisn === '' || $nama === '' || $kelasId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap.']);
        exit;
    }

    try {
        $stOld = $pdo->prepare("SELECT foto FROM siswa WHERE id = ? LIMIT 1");
        $stOld->execute([$id]);
        $oldFoto = $stOld->fetchColumn() ?: null;

        $photoRes = handleProfilePhotoUpload('foto', 'siswa_' . $id, $oldFoto, !empty($_POST['reset_foto']));
        if (!$photoRes['ok']) {
            echo json_encode(['success' => false, 'message' => $photoRes['message']]);
            exit;
        }

        if ($pass !== '') {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare(
                "UPDATE siswa SET nisn=?, uid_rfid=?, nama_siswa=?, kelas_id=?, jenis_kelamin=?, no_wa_ortu=?, nama_ortu=?, password_hash=?, foto=? WHERE id=?"
            );
            $upd->execute([$nisn, $uid, $nama, $kelasId, $jk, $waOrtu ?: null, $namaOrtu ?: null, $hash, $photoRes['path'], $id]);
        } else {
            $upd = $pdo->prepare(
                "UPDATE siswa SET nisn=?, uid_rfid=?, nama_siswa=?, kelas_id=?, jenis_kelamin=?, no_wa_ortu=?, nama_ortu=?, foto=? WHERE id=?"
            );
            $upd->execute([$nisn, $uid, $nama, $kelasId, $jk, $waOrtu ?: null, $namaOrtu ?: null, $photoRes['path'], $id]);
        }
        echo json_encode(['success' => true, 'message' => "Data $nama berhasil diperbarui."]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Gagal memperbarui data (duplikat NISN atau UID RFID).']);
    }
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM presensi WHERE tipe='siswa' AND ref_id=?")->execute([$id]);
    $pdo->prepare("DELETE FROM siswa WHERE id=?")->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'Data siswa berhasil dihapus.']);
    exit;
}

if ($action === 'topup') {
    if (($user['role'] ?? '') !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak. Top-Up saldo hanya dapat dilakukan oleh Admin.']);
        exit;
    }
    $id = (int)($_POST['id'] ?? 0);
    $nominal = (float)($_POST['nominal'] ?? 0);
    $ket = trim($_POST['keterangan'] ?? 'Top-up saldo E-Kantin');
    if ($id <= 0 || $nominal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Nominal top-up harus lebih dari 0.']);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT nama_siswa, saldo_ekantin, no_wa_ortu, nama_ortu FROM siswa WHERE id = ? FOR UPDATE");
        $st->execute([$id]);
        $sw = $st->fetch();
        if (!$sw) {
            throw new Exception('Siswa tidak ditemukan');
        }
        $sebelum = (float)$sw['saldo_ekantin'];
        $sesudah = $sebelum + $nominal;

        $pdo->prepare("UPDATE siswa SET saldo_ekantin = ? WHERE id = ?")->execute([$sesudah, $id]);
        $pdo->prepare(
            "INSERT INTO ekantin_transaksi (siswa_id, jenis, nominal, saldo_sebelum, saldo_sesudah, keterangan, petugas)
             VALUES (?, 'TOPUP', ?, ?, ?, ?, ?)"
        )->execute([$id, $nominal, $sebelum, $sesudah, $ket, $user['nama_lengkap']]);

        $pdo->commit();

        if (!empty($sw['no_wa_ortu'])) {
            $msg = "[{$settings['nama_sekolah']}] Top-Up E-Kantin: Saldo ananda *{$sw['nama_siswa']}* bertambah " . formatRupiah($nominal) . ". Saldo saat ini: *" . formatRupiah($sesudah) . "*.";
            queueAndSendWhatsApp($sw['no_wa_ortu'], $sw['nama_ortu'] ?: $sw['nama_siswa'], $msg, 'KANTIN');
        }

        echo json_encode(['success' => true, 'saldo' => $sesudah, 'message' => 'Top-up ' . formatRupiah($nominal) . ' berhasil!']);
    } catch (Throwable $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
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

    $kelasMap = [];
    foreach ($pdo->query("SELECT id, nama_kelas FROM kelas")->fetchAll() as $k) {
        $kelasMap[strtoupper(trim($k['nama_kelas']))] = (int)$k['id'];
    }
    $defaultKelasId = !empty($kelasMap) ? reset($kelasMap) : 1;

    $header = fgetcsv($handle);
    $imported = 0;
    $skipped = 0;
    $defaultHash = password_hash('siswa123', PASSWORD_DEFAULT);

    $ins = $pdo->prepare(
        "INSERT INTO siswa (nisn, uid_rfid, nama_siswa, kelas_id, jenis_kelamin, saldo_ekantin, nama_ortu, no_wa_ortu, password_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) < 4) continue;
        $nisn = trim($row[0] ?? '');
        $uid  = trim($row[1] ?? '') ?: null;
        $nama = trim($row[2] ?? '');
        $kName = strtoupper(trim($row[3] ?? ''));
        $jk   = strtoupper(trim($row[4] ?? 'L')) === 'P' ? 'P' : 'L';
        $saldo = (float)($row[5] ?? 0);
        $ortu = trim($row[6] ?? '');
        $wa   = normalizePhoneWA($row[7] ?? '');

        if ($nisn === '' || $nama === '') continue;
        $kelasId = $kelasMap[$kName] ?? $defaultKelasId;

        try {
            $ins->execute([$nisn, $uid, $nama, $kelasId, $jk, $saldo, $ortu ?: null, $wa ?: null, $defaultHash]);
            $imported++;
        } catch (PDOException $e) {
            $skipped++;
        }
    }
    fclose($handle);

    echo json_encode([
        'success' => true,
        'message' => "Import selesai: $imported siswa ditambahkan, $skipped dilewati (duplikat)."
    ]);
    exit;
}

if ($action === 'save_session_time') {
    $jamMasuk  = $_POST['jam_masuk'] ?? '07:00';
    $batasTelat = $_POST['batas_telat'] ?? '07:15';
    $jamPulang = $_POST['jam_pulang'] ?? '15:00';

    $pdo->prepare("UPDATE pengaturan SET jam_masuk = ?, batas_telat = ?, jam_pulang = ? WHERE id = ?")
        ->execute([$jamMasuk . ':00', $batasTelat . ':00', $jamPulang . ':00', $settings['id']]);
    echo json_encode(['success' => true, 'message' => 'Pengaturan jam sesi presensi berhasil disimpan.']);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali']);

