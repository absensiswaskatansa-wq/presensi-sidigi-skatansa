<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');
requireRole(['admin', 'piket']);

$pdo = getDB();
$today = date('Y-m-d');

$sql = "SELECT
            p.id,
            p.tipe,
            p.jam_masuk,
            p.jam_pulang,
            p.status,
            p.updated_at,
            CASE WHEN p.tipe = 'siswa' THEN s.nama_siswa ELSE g.nama_guru END AS nama,
            CASE WHEN p.tipe = 'siswa' THEN k.nama_kelas ELSE g.jabatan END AS sub_info,
            CASE WHEN p.tipe = 'siswa' THEN s.foto ELSE g.foto END AS foto
        FROM presensi p
        LEFT JOIN siswa s ON p.tipe = 'siswa' AND s.id = p.ref_id
        LEFT JOIN kelas k ON k.id = s.kelas_id
        LEFT JOIN guru g ON p.tipe = 'guru' AND g.id = p.ref_id
        WHERE p.tanggal = ? AND (p.jam_masuk IS NOT NULL OR p.jam_pulang IS NOT NULL)
        ORDER BY COALESCE(p.jam_pulang, p.jam_masuk) DESC, p.updated_at DESC, p.id DESC
        LIMIT 5";

$stmt = $pdo->prepare($sql);
$stmt->execute([$today]);
$rows = $stmt->fetchAll();

$items = array_map(static function ($r) {
    $isPulang = !empty($r['jam_pulang']);
    $jam = $isPulang ? substr($r['jam_pulang'], 0, 5) : substr($r['jam_masuk'], 0, 5);
    $label = $isPulang ? 'PULANG' : 'MASUK';
    $fotoValid = resolveAssetUrl($r['foto'] ?? null);

    return [
        'id'       => (int)$r['id'],
        'nama'     => $r['nama'] ?? 'Tanpa Nama',
        'sub_info' => $r['sub_info'] ?? '-',
        'foto'     => $fotoValid,
        'jam'      => $jam,
        'label'    => $label,
        'status'   => $r['status'],
        'is_pulang'=> $isPulang,
    ];
}, $rows);

echo json_encode(['success' => true, 'items' => $items]);

