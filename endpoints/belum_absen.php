<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['admin', 'piket']);

$pdo = getDB();
$today = date('Y-m-d');
$perPage = 5;
$page = max(1, (int)($_GET['page'] ?? 1));

$stCount = $pdo->prepare(
    "SELECT COUNT(*) FROM siswa s
     WHERE s.is_active = 1
       AND NOT EXISTS (
           SELECT 1 FROM presensi p WHERE p.tipe='siswa' AND p.ref_id=s.id AND p.tanggal=?
       )"
);
$stCount->execute([$today]);
$total = (int)$stCount->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stList = $pdo->prepare(
    "SELECT s.id, s.nama_siswa, s.nisn, s.foto, k.nama_kelas
     FROM siswa s
     LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE s.is_active = 1
       AND NOT EXISTS (
           SELECT 1 FROM presensi p WHERE p.tipe='siswa' AND p.ref_id=s.id AND p.tanggal=?
       )
     ORDER BY k.nama_kelas ASC, s.nama_siswa ASC
     LIMIT $perPage OFFSET $offset"
);
$stList->execute([$today]);
$rows = $stList->fetchAll();

$items = array_map(static function ($r) {
    $r['initials'] = getInitials($r['nama_siswa']);
    $r['foto'] = resolveAssetUrl($r['foto'] ?? null);
    return $r;
}, $rows);

echo json_encode([
    'success'     => true,
    'page'        => $page,
    'total_pages' => $totalPages,
    'total'       => $total,
    'items'       => $items,
]);

