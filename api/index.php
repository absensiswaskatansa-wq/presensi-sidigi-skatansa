<?php
/**
 * Vercel Serverless Front-Controller (Single Function Entrypoint)
 * Mengarahkan semua request halaman & endpoint API ke file PHP modular di root / endpoints.
 */

declare(strict_types=1);

$rootDir = realpath(__DIR__ . '/..');

// Ambil route asli dari query parameter ?__route=... (disuntikkan vercel.json) atau REQUEST_URI
if (isset($_GET['__route'])) {
    $rawPath = '/' . ltrim((string)$_GET['__route'], '/');
    unset($_GET['__route'], $_REQUEST['__route']);

    // Bersihkan __route dari QUERY_STRING agar tidak mengganggu script target
    $qs = $_GET;
    $cleanQuery = http_build_query($qs);
    $_SERVER['QUERY_STRING'] = $cleanQuery;
} else {
    $rawPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    $cleanQuery = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?? '');
}

$relPath = ltrim($rawPath, '/');

// Handle root atau rewrite default vercel-php ke /api/index.php
if ($relPath === '' || $relPath === '/' || $relPath === 'api/index.php' || $relPath === 'api/') {
    $relPath = 'index.php';
}

// Hindari error favicon di browser
if ($relPath === 'favicon.ico') {
    http_response_code(204);
    exit;
}

// Blokir akses langsung ke folder sensitif
$blockedPrefixes = ['config/', 'includes/', 'endpoints/', '.git', '.env'];
foreach ($blockedPrefixes as $prefix) {
    if (str_starts_with($relPath, $prefix)) {
        http_response_code(403);
        echo '403 Forbidden';
        exit;
    }
}

// Map request /api/*.php ke folder endpoints/*.php
$scriptName = '/' . $relPath;
if (str_starts_with($relPath, 'api/')) {
    $apiFile = substr($relPath, 4);
    if ($apiFile === '' || $apiFile === 'index.php') {
        http_response_code(404);
        echo '404 Not Found';
        exit;
    }
    $targetRel = 'endpoints/' . $apiFile;
} else {
    $targetRel = $relPath;
}

$targetAbs = realpath($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $targetRel));

if (
    $rootDir === false
    || $targetAbs === false
    || !str_starts_with($targetAbs, $rootDir . DIRECTORY_SEPARATOR)
    || !is_file($targetAbs)
    || strtolower(pathinfo($targetAbs, PATHINFO_EXTENSION)) !== 'php'
) {
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

$_SERVER['SCRIPT_NAME'] = $scriptName;
$_SERVER['PHP_SELF']    = $scriptName;
$_SERVER['REQUEST_URI'] = $scriptName . ($cleanQuery !== '' ? '?' . $cleanQuery : '');

chdir(dirname($targetAbs));
require $targetAbs;
