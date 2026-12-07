<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = requireRole('admin');
$pdo = getDB();

$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);
if (!is_array($json)) $json = [];

$action = $json['action'] ?? ($_POST['action'] ?? '');

if ($action === 'register') {
    $tipe  = ($json['tipe'] ?? '') === 'guru' ? 'guru' : 'siswa';
    $id    = (int)($json['id'] ?? 0);
    $desc  = $json['descriptor'] ?? null;
    $photoData = $json['photo_data'] ?? null;

    if ($id <= 0 || !is_array($desc) || count($desc) < 16) {
        echo json_encode(['success' => false, 'message' => 'Data descriptor wajah tidak valid.']);
        exit;
    }

    $table = $tipe === 'guru' ? 'guru' : 'siswa';
    $fotoPath = null;

    // Simpan foto profil opsional jika dikirim dataURL base64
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

    if ($fotoPath) {
        $upd = $pdo->prepare("UPDATE $table SET status_biometrik = 1, face_descriptor = ?, foto = ? WHERE id = ?");
        $upd->execute([json_encode($desc), $fotoPath, $id]);
    } else {
        $upd = $pdo->prepare("UPDATE $table SET status_biometrik = 1, face_descriptor = ? WHERE id = ?");
        $upd->execute([json_encode($desc), $id]);
    }

    echo json_encode(['success' => true, 'message' => 'Biometrik wajah berhasil didaftarkan!']);
    exit;
}

if ($action === 'recognize') {
    $desc = $json['descriptor'] ?? null;
    $manualRefId = (int)($json['ref_id'] ?? 0);
    $manualTipe  = ($json['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';

    // Mode cepat / simulasi jika user memilih verifikasi wajah langsung untuk testing
    if ($manualRefId > 0 && empty($desc)) {
        echo json_encode(processAttendanceTap($manualTipe, $manualRefId, 'FACE'));
        exit;
    }

    if (!is_array($desc) || count($desc) < 16) {
        echo json_encode(['success' => false, 'message' => 'Wajah tidak terdeteksi dengan jelas.']);
        exit;
    }

    $bestMatch = null;
    $bestDist = 999.0;
    $threshold = 0.58; // Ambang kemiripan Euclidean distance

    foreach (['siswa', 'guru'] as $t) {
        $st = $pdo->query("SELECT id, face_descriptor FROM $t WHERE is_active = 1 AND status_biometrik = 1 AND face_descriptor IS NOT NULL");
        while ($row = $st->fetch()) {
            $stored = json_decode((string)$row['face_descriptor'], true);
            if (!is_array($stored) || count($stored) !== count($desc)) continue;
            $sum = 0.0;
            for ($i = 0, $len = count($desc); $i < $len; $i++) {
                $diff = (float)$desc[$i] - (float)$stored[$i];
                $sum += $diff * $diff;
            }
            $dist = sqrt($sum);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $bestMatch = ['tipe' => $t, 'id' => (int)$row['id'], 'distance' => $dist];
            }
        }
    }

    if ($bestMatch && $bestDist <= $threshold) {
        $res = processAttendanceTap($bestMatch['tipe'], $bestMatch['id'], 'FACE');
        $res['confidence'] = round(max(0, (1 - $bestDist) * 100), 1);
        echo json_encode($res);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => 'Wajah tidak dikenali atau belum terdaftar di database biometrik.',
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenali']);

