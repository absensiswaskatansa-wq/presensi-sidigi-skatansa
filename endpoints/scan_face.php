<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = requireRole('admin');
$pdo = getDB();

$action = $_REQUEST['action'] ?? '';

if ($action === 'descriptors') {
    $items = [];
    $stS = $pdo->query(
        "SELECT s.id, s.nama_siswa AS nama, k.nama_kelas AS sub_info, s.foto, s.face_descriptor
         FROM siswa s
         LEFT JOIN kelas k ON k.id = s.kelas_id
         WHERE s.is_active = 1 AND s.status_biometrik = 1 AND s.face_descriptor IS NOT NULL"
    );
    while ($row = $stS->fetch()) {
        $vec = json_decode((string)$row['face_descriptor'], true);
        if (!is_array($vec) || count($vec) < 16) continue;
        $items[] = [
            'tipe'       => 'siswa',
            'id'         => (int)$row['id'],
            'label'      => 'siswa:' . $row['id'],
            'nama'       => $row['nama'],
            'sub_info'   => $row['sub_info'] ?: 'Siswa',
            'foto'       => resolveAssetUrl($row['foto'] ?? null),
            'dim'        => count($vec),
            'descriptor' => array_map('floatval', $vec),
        ];
    }

    $stG = $pdo->query(
        "SELECT id, nama_guru AS nama, jabatan AS sub_info, foto, face_descriptor
         FROM guru
         WHERE is_active = 1 AND status_biometrik = 1 AND face_descriptor IS NOT NULL"
    );
    while ($row = $stG->fetch()) {
        $vec = json_decode((string)$row['face_descriptor'], true);
        if (!is_array($vec) || count($vec) < 16) continue;
        $items[] = [
            'tipe'       => 'guru',
            'id'         => (int)$row['id'],
            'label'      => 'guru:' . $row['id'],
            'nama'       => $row['nama'],
            'sub_info'   => $row['sub_info'] ?: 'Guru',
            'foto'       => resolveAssetUrl($row['foto'] ?? null),
            'dim'        => count($vec),
            'descriptor' => array_map('floatval', $vec),
        ];
    }

    echo json_encode(['success' => true, 'items' => $items]);
    exit;
}

$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);
if (!is_array($json)) $json = [];

$action = $json['action'] ?? ($action ?: ($_POST['action'] ?? ''));

function euclideanDist(array $a, array $b): float
{
    $len = count($a);
    if ($len === 0 || $len !== count($b)) return 999.0;
    $sum = 0.0;
    for ($i = 0; $i < $len; $i++) {
        $diff = (float)$a[$i] - (float)$b[$i];
        $sum += $diff * $diff;
    }
    return sqrt($sum);
}

if ($action === 'register') {
    $tipe      = ($json['tipe'] ?? '') === 'guru' ? 'guru' : 'siswa';
    $id        = (int)($json['id'] ?? 0);
    $desc      = $json['descriptor'] ?? null;
    $photoData = $json['photo_data'] ?? null;

    if ($id <= 0 || !is_array($desc) || count($desc) < 16) {
        echo json_encode(['success' => false, 'message' => 'Data descriptor wajah tidak valid.']);
        exit;
    }

    $table = $tipe === 'guru' ? 'guru' : 'siswa';
    $fotoPath = null;

    if (is_string($photoData) && str_starts_with($photoData, 'data:image/')) {
        $parts = explode(',', $photoData, 2);
        if (count($parts) === 2) {
            $bin = base64_decode($parts[1]);
            if ($bin !== false) {
                $fname = $tipe . '_' . $id . '_' . time() . '.jpg';
                $fotoPath = saveUploadedBinary($fname, 'image/jpeg', $bin, 'biometrik');
            }
        }
    }

    $vecJson = json_encode(array_map(static fn($v) => round((float)$v, 6), $desc));

    if ($fotoPath) {
        $upd = $pdo->prepare("UPDATE $table SET status_biometrik = 1, face_descriptor = ?, foto = ? WHERE id = ?");
        $upd->execute([$vecJson, $fotoPath, $id]);
    } else {
        $upd = $pdo->prepare("UPDATE $table SET status_biometrik = 1, face_descriptor = ? WHERE id = ?");
        $upd->execute([$vecJson, $id]);
    }

    echo json_encode([
        'success' => true,
        'dim'     => count($desc),
        'message' => 'Biometrik wajah AI (' . count($desc) . '-D) berhasil didaftarkan!'
    ]);
    exit;
}

if ($action === 'recognize') {
    $desc        = $json['descriptor'] ?? null;
    $manualRefId = (int)($json['ref_id'] ?? 0);
    $manualTipe  = ($json['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
    $matchedTipe = ($json['matched_tipe'] ?? '') === 'guru' ? 'guru' : (($json['matched_tipe'] ?? '') === 'siswa' ? 'siswa' : '');
    $matchedId   = (int)($json['matched_id'] ?? 0);

    // Mode cepat / simulasi jika user memilih verifikasi wajah langsung untuk testing
    if ($manualRefId > 0 && empty($desc)) {
        echo json_encode(processAttendanceTap($manualTipe, $manualRefId, 'FACE'));
        exit;
    }

    if (!is_array($desc) || count($desc) < 16) {
        echo json_encode(['success' => false, 'message' => 'Wajah tidak terdeteksi dengan jelas.']);
        exit;
    }

    $dim = count($desc);
    // Ambang AI 128-D faceRecognitionNet standar: <= 0.50; 64-D fallback: <= 0.58
    $threshold = $dim >= 128 ? 0.50 : 0.58;
    $bestMatch = null;
    $bestDist  = 999.0;

    // Fast-path O(1): jika client AI sudah menemukan kandidat kuat, verifikasi 1 baris terlebih dahulu
    if ($matchedTipe !== '' && $matchedId > 0) {
        $tbl = $matchedTipe === 'guru' ? 'guru' : 'siswa';
        $stFast = $pdo->prepare("SELECT id, face_descriptor FROM $tbl WHERE id = ? AND is_active = 1 AND status_biometrik = 1 AND face_descriptor IS NOT NULL LIMIT 1");
        $stFast->execute([$matchedId]);
        if ($row = $stFast->fetch()) {
            $stored = json_decode((string)$row['face_descriptor'], true);
            if (is_array($stored) && count($stored) === $dim) {
                $d = euclideanDist($desc, $stored);
                if ($d <= $threshold) {
                    $bestDist = $d;
                    $bestMatch = ['tipe' => $matchedTipe, 'id' => (int)$row['id'], 'distance' => $d];
                }
            }
        }
    }

    // Fallback scan semua descriptor yang dimensinya cocok
    if (!$bestMatch) {
        foreach (['siswa', 'guru'] as $t) {
            $st = $pdo->query("SELECT id, face_descriptor FROM $t WHERE is_active = 1 AND status_biometrik = 1 AND face_descriptor IS NOT NULL");
            while ($row = $st->fetch()) {
                $stored = json_decode((string)$row['face_descriptor'], true);
                if (!is_array($stored) || count($stored) !== $dim) continue;
                $dist = euclideanDist($desc, $stored);
                if ($dist < $bestDist) {
                    $bestDist = $dist;
                    $bestMatch = ['tipe' => $t, 'id' => (int)$row['id'], 'distance' => $dist];
                }
            }
        }
    }

    if ($bestMatch && $bestDist <= $threshold) {
        $res = processAttendanceTap($bestMatch['tipe'], $bestMatch['id'], 'FACE');
        $res['confidence'] = round(max(0, min(99.9, (1 - ($bestDist / 1.1)) * 100)), 1);
        echo json_encode($res);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Wajah tidak dikenali atau belum terdaftar dengan model AI 128-D. Silakan daftar ulang biometrik wajah jika perlu.',
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali']);
