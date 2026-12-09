<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['admin', 'piket']);

$pdo = getDB();
$today = date('Y-m-d');
$status = strtoupper(trim((string)($_GET['status'] ?? 'HADIR')));

if (!in_array($status, ['HADIR', 'TELAT', 'BELUM_ABSEN'], true)) {
    echo json_encode(['success' => false, 'message' => 'Status tidak valid']);
    exit;
}

if ($status === 'BELUM_ABSEN') {
    $stmt = $pdo->prepare(
        "SELECT s.id, s.nisn, s.nama_siswa, s.no_wa_ortu, s.foto, k.nama_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id = s.kelas_id
         WHERE s.is_active = 1
           AND NOT EXISTS (
               SELECT 1 FROM presensi p
               WHERE p.tipe = 'siswa' AND p.ref_id = s.id AND p.tanggal = ?
           )
         ORDER BY k.nama_kelas ASC, s.nama_siswa ASC"
    );
    $stmt->execute([$today]);
    $rows = $stmt->fetchAll();

    $items = array_map(static function ($r) {
        $fotoValid = resolveAssetUrl($r['foto'] ?? null);
        return [
            'id'           => (int)$r['id'],
            'nisn'         => $r['nisn'],
            'nama_siswa'   => $r['nama_siswa'],
            'nama_kelas'   => $r['nama_kelas'] ?? '-',
            'initials'     => getInitials($r['nama_siswa']),
            'foto'         => $fotoValid,
            'jam_masuk'    => '-',
            'jam_pulang'   => '-',
            'metode'       => '-',
            'keterangan'   => $r['no_wa_ortu'] ? 'WA Ortu: ' . $r['no_wa_ortu'] : 'Belum melakukan tap presensi',
            'status'       => 'BELUM ABSEN',
        ];
    }, $rows);

    echo json_encode([
        'success' => true,
        'status'  => 'BELUM_ABSEN',
        'title'   => 'Daftar Siswa Belum Absen Hari Ini',
        'count'   => count($items),
        'items'   => $items,
    ]);
    exit;
}

// HADIR atau TELAT
$stmt = $pdo->prepare(
    "SELECT s.id, s.nisn, s.nama_siswa, s.foto, k.nama_kelas,
            p.jam_masuk, p.jam_pulang, p.metode_masuk, p.status, p.keterangan
     FROM presensi p
     JOIN siswa s ON s.id = p.ref_id
     LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE p.tipe = 'siswa' AND p.tanggal = ? AND p.status = ? AND s.is_active = 1
     ORDER BY p.jam_masuk ASC, s.nama_siswa ASC"
);
$stmt->execute([$today, $status]);
$rows = $stmt->fetchAll();

$items = array_map(static function ($r) {
    $fotoValid = resolveAssetUrl($r['foto'] ?? null);
    return [
        'id'         => (int)$r['id'],
        'nisn'       => $r['nisn'],
        'nama_siswa' => $r['nama_siswa'],
        'nama_kelas' => $r['nama_kelas'] ?? '-',
        'initials'   => getInitials($r['nama_siswa']),
        'foto'       => $fotoValid,
        'jam_masuk'  => $r['jam_masuk'] ? substr($r['jam_masuk'], 0, 5) : '-',
        'jam_pulang' => $r['jam_pulang'] ? substr($r['jam_pulang'], 0, 5) : '-',
        'metode'     => $r['metode_masuk'] ?: '-',
        'keterangan' => $r['keterangan'] ?: '-',
        'status'     => $r['status'],
    ];
}, $rows);

echo json_encode([
    'success' => true,
    'status'  => $status,
    'title'   => $status === 'HADIR' ? 'Daftar Siswa Sudah Hadir (Tepat Waktu)' : 'Daftar Siswa Terlambat Hari Ini',
    'count'   => count($items),
    'items'   => $items,
]);

