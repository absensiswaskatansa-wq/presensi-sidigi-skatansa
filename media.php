<?php
/**
 * Penampil Media Asset dari Database (untuk deployment Serverless/Vercel)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/functions.php';

$key = trim((string)($_GET['key'] ?? ''));
if ($key === '') {
    http_response_code(404);
    exit;
}

$pdo = getDB();

$fetchRow = static function (PDO $pdo, string $key): ?array {
    if (isPgSql()) {
        $st = $pdo->prepare("SELECT mime_type, encode(data, 'base64') AS data_b64 FROM media_assets WHERE asset_key = ? LIMIT 1");
    } else {
        $st = $pdo->prepare("SELECT mime_type, data FROM media_assets WHERE asset_key = ? LIMIT 1");
    }
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ?: null;
};

try {
    $row = $fetchRow($pdo, $key);
} catch (PDOException $e) {
    ensureMediaAssetsTable($pdo);
    $row = $fetchRow($pdo, $key);
}

if (!$row) {
    http_response_code(404);
    exit;
}

if (isPgSql()) {
    $binary = base64_decode((string)$row['data_b64'], true);
    if ($binary === false) {
        http_response_code(404);
        exit;
    }
} else {
    $binary = $row['data'];
}

header('Content-Type: ' . $row['mime_type']);
header('Cache-Control: public, max-age=86400, s-maxage=86400');
echo $binary;
exit;
