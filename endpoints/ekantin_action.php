<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

$user = requireRole(['admin', 'bendahara', 'petugas_kantin']);
$pdo = getDB();
ensureEkantinGuruSupport($pdo);
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['_ekantin_schema_v2'] = 1;
}
$settings = getSettings();

header('Content-Type: application/json; charset=utf-8');
$action = $_REQUEST['action'] ?? '';

if ($action === 'lookup') {
    $kode = trim($_GET['kode'] ?? '');
    $tipeHint = $_GET['tipe'] ?? 'auto';
    if ($kode === '') {
        echo json_encode(['success' => false, 'message' => 'Masukkan RFID UID, NISN (Siswa), atau NIP (Guru).']);
        exit;
    }

    if ($tipeHint === 'auto' || $tipeHint === 'siswa') {
        $st = $pdo->prepare(
            "SELECT 'siswa' AS tipe, s.id, s.nisn AS kode, s.uid_rfid, s.nama_siswa AS nama,
                    s.saldo_ekantin, s.no_wa_ortu AS no_wa, s.nama_ortu, k.nama_kelas AS sub_info
             FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
             WHERE s.is_active = 1 AND (s.uid_rfid = ? OR s.nisn = ?) LIMIT 1"
        );
        $st->execute([$kode, $kode]);
        if ($row = $st->fetch()) {
            echo json_encode(['success' => true, 'person' => $row, 'siswa' => $row]);
            exit;
        }
    }

    if ($tipeHint === 'auto' || $tipeHint === 'guru') {
        $stG = $pdo->prepare(
            "SELECT 'guru' AS tipe, g.id, g.nip AS kode, g.uid_rfid, g.nama_guru AS nama,
                    g.saldo_ekantin, g.no_wa, g.jabatan AS sub_info
             FROM guru g
             WHERE g.is_active = 1 AND (g.uid_rfid = ? OR g.nip = ?) LIMIT 1"
        );
        $stG->execute([$kode, $kode]);
        if ($rowG = $stG->fetch()) {
            echo json_encode(['success' => true, 'person' => $rowG, 'siswa' => $rowG]);
            exit;
        }
    }

    echo json_encode(['success' => false, 'message' => "Kartu/NISN/NIP '$kode' tidak terdaftar."]);
    exit;
}

if ($action === 'transaksi') {
    $tipe    = ($_POST['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
    $refId   = (int)($_POST['ref_id'] ?? ($_POST['siswa_id'] ?? 0));
    $jenis   = ($_POST['jenis'] ?? 'BELANJA') === 'TOPUP' ? 'TOPUP' : 'BELANJA';
    $nominal = (float)($_POST['nominal'] ?? 0);
    $ket     = trim($_POST['keterangan'] ?? ($jenis === 'TOPUP' ? 'Top-up Saldo E-Kantin' : 'Pembelian Kantin'));

    $role = $user['role'] ?? '';
    if ($jenis === 'TOPUP' && !in_array($role, ['admin', 'bendahara'], true)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak. Top-Up saldo hanya dapat dilakukan oleh Admin atau Bendahara Sekolah.']);
        exit;
    }

    if ($jenis === 'BELANJA' && $role === 'bendahara') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Bendahara hanya berwenang melakukan Top-Up & monitoring keuangan.']);
        exit;
    }

    if ($refId <= 0 || $nominal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Murid/Guru dan nominal valid wajib diisi.']);
        exit;
    }

    $pdo->beginTransaction();
    try {
        if ($tipe === 'siswa') {
            $st = $pdo->prepare("SELECT id, nama_siswa AS nama, saldo_ekantin, no_wa_ortu AS wa, nama_ortu FROM siswa WHERE id = ? AND is_active = 1 FOR UPDATE");
        } else {
            $st = $pdo->prepare("SELECT id, nama_guru AS nama, saldo_ekantin, no_wa AS wa, nama_guru AS nama_ortu FROM guru WHERE id = ? AND is_active = 1 FOR UPDATE");
        }
        $st->execute([$refId]);
        $person = $st->fetch();
        if (!$person) {
            throw new Exception(($tipe === 'guru' ? 'Guru' : 'Siswa') . ' tidak ditemukan.');
        }

        $sebelum = (float)$person['saldo_ekantin'];
        if ($jenis === 'BELANJA' && $sebelum < $nominal) {
            throw new Exception('Saldo tidak mencukupi! Saldo saat ini: ' . formatRupiah($sebelum));
        }

        $sesudah = $jenis === 'TOPUP' ? ($sebelum + $nominal) : ($sebelum - $nominal);
        $table = $tipe === 'guru' ? 'guru' : 'siswa';
        $pdo->prepare("UPDATE $table SET saldo_ekantin = ? WHERE id = ?")->execute([$sesudah, $refId]);

        $siswaIdCol = $tipe === 'siswa' ? $refId : null;
        $pdo->prepare(
            "INSERT INTO ekantin_transaksi (tipe, ref_id, siswa_id, jenis, nominal, saldo_sebelum, saldo_sesudah, keterangan, petugas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([$tipe, $refId, $siswaIdCol, $jenis, $nominal, $sebelum, $sesudah, $ket, $user['nama_lengkap']]);

        $pdo->commit();

        if (!empty($person['wa'])) {
            $label = $jenis === 'TOPUP' ? 'TOP-UP SALDO' : 'TRANSAKSI KANTIN';
            $tanda = $jenis === 'TOPUP' ? '+' : '-';
            if ($tipe === 'siswa') {
                $msg = "[{$settings['nama_sekolah']}] $label: Ananda *{$person['nama']}* ($tanda" . formatRupiah($nominal) . " - $ket). Sisa saldo E-Kantin: *" . formatRupiah($sesudah) . "*.";
                $rec = $person['nama_ortu'] ?: $person['nama'];
            } else {
                $msg = "[{$settings['nama_sekolah']}] $label: Yth. *{$person['nama']}* ($tanda" . formatRupiah($nominal) . " - $ket). Saldo E-Kantin Anda: *" . formatRupiah($sesudah) . "*.";
                $rec = $person['nama'];
            }
            queueAndSendWhatsApp($person['wa'], $rec, $msg, 'KANTIN');
        }

        echo json_encode([
            'success'    => true,
            'saldo_baru' => $sesudah,
            'message'    => ($jenis === 'TOPUP' ? 'Top-Up ' : 'Pembayaran ') . formatRupiah($nominal) . " untuk {$person['nama']} berhasil! Saldo: " . formatRupiah($sesudah),
        ]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak valid']);
