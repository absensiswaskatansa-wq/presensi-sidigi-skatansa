<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

header('Content-Type: application/json; charset=utf-8');
$waUser = requireRole(['admin', 'piket']);

$pdo = getDB();
$action = $_REQUEST['action'] ?? 'status';

if ($action === 'clear') {
    if (($waUser['role'] ?? '') === 'piket') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Akses ditolak.']);
        exit;
    }
    $pdo->exec("DELETE FROM whatsapp_queue WHERE status IN ('SENT', 'FAILED')");
    echo json_encode(['success' => true, 'message' => 'Log selesai dibersihkan']);
    exit;
}

if ($action === 'process') {
    $settings = getSettings();
    $pending = $pdo->query("SELECT id FROM whatsapp_queue WHERE status = 'PENDING' ORDER BY id ASC LIMIT 20")->fetchAll();
    $count = 0;
    foreach ($pending as $p) {
        dispatchWhatsAppQueueItem((int)$p['id'], $settings);
        $count++;
    }
    echo json_encode(['success' => true, 'processed' => $count]);
    exit;
}

$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM whatsapp_queue WHERE status = 'PENDING'")->fetchColumn();
$logsRaw = $pdo->query("SELECT id, no_tujuan, nama_penerima, pesan, tipe_pesan, status, response_log, created_at FROM whatsapp_queue ORDER BY id DESC LIMIT 6")->fetchAll();

$logs = array_map(static function ($row) {
    $row['waktu'] = date('H:i:s', strtotime($row['created_at']));
    return $row;
}, $logsRaw);

echo json_encode([
    'success'       => true,
    'pending_count' => $pendingCount,
    'logs'          => $logs,
]);

