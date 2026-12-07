<?php
/**
 * Konfigurasi Koneksi Database (PDO MySQL & PostgreSQL/Supabase)
 * Mendukung Localhost (XAMPP), Cloud MySQL (TiDB/Aiven), maupun PostgreSQL (Supabase/Neon)
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (!function_exists('envVal')) {
    function envVal(string $key, string $default = ''): string
    {
        foreach ([$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)] as $val) {
            if ($val !== false && $val !== null && $val !== '') {
                return (string)$val;
            }
        }
        return $default;
    }
}

if (!function_exists('isServerlessEnv')) {
    function isServerlessEnv(): bool
    {
        return envVal('VERCEL') !== '' || envVal('VERCEL_ENV') !== '' || envVal('USE_DB_MEDIA') === '1';
    }
}

// Parse DATABASE_URL / SUPABASE_DB_URL jika tersedia
$dbUrlRaw = envVal('DATABASE_URL', envVal('SUPABASE_DB_URL', ''));
$parsedUrl = $dbUrlRaw !== '' ? parse_url($dbUrlRaw) : false;

$rawScheme = is_array($parsedUrl) ? strtolower((string)($parsedUrl['scheme'] ?? '')) : '';
$hostInit  = is_array($parsedUrl) && !empty($parsedUrl['host']) ? (string)$parsedUrl['host'] : envVal('DB_HOST', '127.0.0.1');
$portInit  = is_array($parsedUrl) && !empty($parsedUrl['port']) ? (string)$parsedUrl['port'] : envVal('DB_PORT', '');
$nameInit  = is_array($parsedUrl) && !empty($parsedUrl['path']) ? ltrim((string)$parsedUrl['path'], '/') : envVal('DB_NAME', '');
$userInit  = is_array($parsedUrl) && isset($parsedUrl['user']) ? rawurldecode((string)$parsedUrl['user']) : envVal('DB_USER', 'root');
$passInit  = is_array($parsedUrl) && isset($parsedUrl['pass']) ? rawurldecode((string)$parsedUrl['pass']) : envVal('DB_PASS', '');

$driverEnv = strtolower(envVal('DB_DRIVER', ''));
if (
    in_array($driverEnv, ['pgsql', 'postgres', 'postgresql'], true)
    || in_array($rawScheme, ['pgsql', 'postgres', 'postgresql'], true)
    || in_array($portInit, ['5432', '6543'], true)
    || str_contains(strtolower($hostInit), 'supabase.')
    || str_contains(strtolower($hostInit), 'neon.tech')
) {
    $detectedDriver = 'pgsql';
    if ($portInit === '') $portInit = '5432';
    if ($nameInit === '') $nameInit = 'postgres';
} else {
    $detectedDriver = 'mysql';
    if ($portInit === '') $portInit = '3306';
    if ($nameInit === '') $nameInit = 'presensi_digital_sekolah';
}

define('DB_DRIVER', $detectedDriver);
define('DB_HOST', $hostInit);
define('DB_PORT', $portInit);
define('DB_NAME', $nameInit);
define('DB_USER', $userInit);
define('DB_PASS', $passInit);
define('DB_CHARSET', 'utf8mb4');

if (!function_exists('getDbDriver')) {
    function getDbDriver(): string
    {
        return DB_DRIVER;
    }
}

if (!function_exists('isPgSql')) {
    function isPgSql(): bool
    {
        return DB_DRIVER === 'pgsql';
    }
}

/**
 * Mengembalikan instance PDO singleton.
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $useSsl = strtolower(envVal('DB_SSL', '')) === '1'
        || strtolower(envVal('DB_SSL', '')) === 'true'
        || str_contains(strtolower(DB_HOST), 'supabase.');
    $sslCa = envVal('DB_SSL_CA', '');

    if (isPgSql()) {
        $sslMode = $useSsl || $sslCa !== '' ? 'require' : 'prefer';
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            $sslMode
        );
        if ($sslCa !== '' && file_exists($sslCa)) {
            $dsn .= ';sslrootcert=' . $sslCa;
        }
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Wajib true untuk Transaction/Session Pooler Supabase (port 6543/5432)
            PDO::ATTR_EMULATE_PREPARES   => true,
        ];
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        // Dukungan SSL/TLS untuk Cloud MySQL (TiDB Cloud, Aiven, PlanetScale, Railway)
        if ($useSsl || $sslCa !== '') {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            if ($sslCa !== '' && file_exists($sslCa)) {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            } elseif (defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $caCandidates = [
                    '/etc/pki/tls/certs/ca-bundle.crt',                  // Amazon Linux / AWS Lambda (Vercel)
                    '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem', // Amazon Linux 2023 / RHEL
                    '/etc/ssl/certs/ca-certificates.crt',                // Debian / Ubuntu
                    '/etc/ssl/cert.pem',                                 // Alpine / macOS
                    'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',        // Windows XAMPP
                ];
                foreach ($caCandidates as $candidate) {
                    if (file_exists($candidate)) {
                        $options[PDO::MYSQL_ATTR_SSL_CA] = $candidate;
                        break;
                    }
                }
            }
        }
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        if (isPgSql()) {
            $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        } else {
            $pdo->exec("SET time_zone = '+07:00'");
        }
    } catch (PDOException $e) {
        http_response_code(500);
        $sqlHint = isPgSql() ? 'database_supabase.sql' : 'database.sql';
        die(
            '<div style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:24px;border-radius:16px;background:#fff;border:1px solid #fecaca;color:#991b1b;">'
            . '<h2 style="margin-top:0;">Koneksi Database Gagal</h2>'
            . '<p>Pastikan server database (' . htmlspecialchars(strtoupper(DB_DRIVER)) . ') aktif, variabel environment (<code>DATABASE_URL</code> atau <code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code>) sudah benar, dan skrip <code>' . $sqlHint . '</code> sudah diimpor ke database <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
            . '<p style="font-size:13px;color:#6b7280;">Detail: ' . htmlspecialchars($e->getMessage()) . '</p>'
            . '</div>'
        );
    }

    return $pdo;
}
