<?php
/**
 * Manajemen Autentikasi Multi-Role, Sesi PHP, dan Proteksi Hak Akses
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (!function_exists('ensurePhpSessionsTable')) {
    function ensurePhpSessionsTable(PDO $pdo): void
    {
        if (isPgSql()) {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS php_sessions (
                    id VARCHAR(128) PRIMARY KEY,
                    data TEXT NOT NULL,
                    updated_at INTEGER NOT NULL
                )"
            );
        } else {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `php_sessions` (
                    `id` VARCHAR(128) NOT NULL PRIMARY KEY,
                    `data` MEDIUMBLOB NOT NULL,
                    `updated_at` INT UNSIGNED NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
    }
}

if (session_status() === PHP_SESSION_NONE) {
    if (isServerlessEnv() || envVal('USE_DB_SESSIONS') === '1') {
        $sessionPdo = getDB();

        $handler = new class($sessionPdo) implements SessionHandlerInterface {
            private array $readCache = [];
            private array $readUpdatedAt = [];
            public function __construct(private PDO $pdo) {}
            public function open(string $path, string $name): bool { return true; }
            public function close(): bool { return true; }
            public function read(string $id): string|false {
                $cookieName = session_name();
                if (empty($_COOKIE[$cookieName]) || $_COOKIE[$cookieName] !== $id) {
                    $this->readCache[$id] = '';
                    $this->readUpdatedAt[$id] = 0;
                    return '';
                }
                try {
                    $st = $this->pdo->prepare("SELECT data, updated_at FROM php_sessions WHERE id = ? LIMIT 1");
                    $st->execute([$id]);
                    $row = $st->fetch();
                } catch (PDOException $e) {
                    ensurePhpSessionsTable($this->pdo);
                    $this->readCache[$id] = '';
                    $this->readUpdatedAt[$id] = 0;
                    return '';
                }
                if (!$row) {
                    $this->readCache[$id] = '';
                    $this->readUpdatedAt[$id] = 0;
                    return '';
                }
                $raw = $row['data'];
                $str = is_resource($raw) ? (string)stream_get_contents($raw) : (string)$raw;
                $this->readCache[$id] = $str;
                $this->readUpdatedAt[$id] = (int)($row['updated_at'] ?? 0);
                return $str;
            }
            public function write(string $id, string $data): bool {
                // Jangan sentuh DB jika sesi masih kosong atau tidak berubah dalam 5 menit terakhir
                if ($data === '' && ($this->readCache[$id] ?? '') === '') {
                    return true;
                }
                if (
                    array_key_exists($id, $this->readCache)
                    && $this->readCache[$id] === $data
                    && (time() - ($this->readUpdatedAt[$id] ?? 0)) < 300
                ) {
                    return true;
                }
                $sql = isPgSql()
                    ? "INSERT INTO php_sessions (id, data, updated_at) VALUES (?, ?, ?)
                       ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, updated_at = EXCLUDED.updated_at"
                    : "INSERT INTO php_sessions (id, data, updated_at) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)";
                try {
                    $st = $this->pdo->prepare($sql);
                    return $st->execute([$id, $data, time()]);
                } catch (PDOException $e) {
                    ensurePhpSessionsTable($this->pdo);
                    $st = $this->pdo->prepare($sql);
                    return $st->execute([$id, $data, time()]);
                }
            }
            public function destroy(string $id): bool {
                unset($this->readCache[$id], $this->readUpdatedAt[$id]);
                try {
                    $this->pdo->prepare("DELETE FROM php_sessions WHERE id = ?")->execute([$id]);
                } catch (PDOException $e) {
                    // abaikan jika tabel belum ada
                }
                return true;
            }
            public function gc(int $max_lifetime): int|false {
                try {
                    $st = $this->pdo->prepare("DELETE FROM php_sessions WHERE updated_at < ?");
                    $st->execute([time() - $max_lifetime]);
                    return $st->rowCount();
                } catch (PDOException $e) {
                    return 0;
                }
            }
        };
        session_set_save_handler($handler, true);
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Mengonversi password seed ('SEED:...') menjadi bcrypt hash asli
 * menggunakan password_hash() pada eksekusi pertama.
 */
function ensureSeedPasswordsHashed(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $tables = ['users', 'guru', 'siswa'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT id, password_hash FROM $table WHERE password_hash LIKE 'SEED:%'");
        $rows = $stmt->fetchAll();
        if (!empty($rows)) {
            $upd = $pdo->prepare("UPDATE $table SET password_hash = ? WHERE id = ?");
            foreach ($rows as $row) {
                $plain = substr($row['password_hash'], 5);
                $hash  = password_hash($plain, PASSWORD_DEFAULT);
                $upd->execute([$hash, $row['id']]);
            }
        }
    }
}

function ensureUsersExtendedRoles(PDO $pdo): void
{
    static $migrated = false;
    if ($migrated) {
        return;
    }
    $migrated = true;

    if (isPgSql()) {
        try {
            $cons = $pdo->query(
                "SELECT conname, pg_get_constraintdef(oid) AS def
                 FROM pg_constraint
                 WHERE conrelid = 'users'::regclass AND contype = 'c'"
            )->fetchAll();
            foreach ($cons as $c) {
                if (str_contains((string)$c['def'], 'role') && !str_contains((string)$c['def'], 'piket')) {
                    $conName = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$c['conname']);
                    if ($conName !== '') {
                        $pdo->exec("ALTER TABLE users DROP CONSTRAINT IF EXISTS $conName");
                    }
                    $pdo->exec("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin','operator','petugas_kantin','bendahara','piket'))");
                    break;
                }
            }
        } catch (Throwable $e) {
            // abaikan jika hak akses constraint terbatas
        }
    } else {
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'role'")->fetch();
        if ($col && (!str_contains((string)$col['Type'], 'petugas_kantin') || !str_contains((string)$col['Type'], 'piket'))) {
            $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `role` ENUM('admin','operator','petugas_kantin','bendahara','piket') NOT NULL DEFAULT 'admin'");
        }
    }

    $seedAccounts = [
        ['kantin', 'kantin123', 'Dewi Sartika', 'Petugas Kantin', 'petugas_kantin'],
        ['bendahara', 'bendahara123', 'Hj. Ratna Sari', 'S.E., Bendahara Sekolah', 'bendahara'],
        ['piket', 'piket123', 'Budi Santoso', 'S.Pd., Petugas Piket', 'piket'],
    ];
    $chk = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $ins = $pdo->prepare("INSERT INTO users (username, password_hash, nama_lengkap, gelar, role, is_active) VALUES (?, ?, ?, ?, ?, 1)");
    foreach ($seedAccounts as [$u, $p, $n, $g, $r]) {
        $chk->execute([$u]);
        if (!$chk->fetch()) {
            $ins->execute([$u, password_hash($p, PASSWORD_DEFAULT), $n, $g, $r]);
        }
    }
}

function verifyPasswordWithSeedUpgrade(PDO $pdo, string $table, int $id, string $storedHash, string $password): bool
{
    if (str_starts_with($storedHash, 'SEED:')) {
        $plain = substr($storedHash, 5);
        if (!hash_equals($plain, $password)) {
            return false;
        }
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE $table SET password_hash = ? WHERE id = ?")->execute([$newHash, $id]);
        return true;
    }
    return password_verify($password, $storedHash);
}

/**
 * Autentikasi berdasarkan role tab ('admin', 'guru', 'siswa').
 */
function authenticateUser(string $roleTab, string $identifier, string $password): array
{
    $pdo = getDB();

    $identifier = trim($identifier);
    if ($identifier === '' || $password === '') {
        return ['success' => false, 'message' => 'Identitas dan password wajib diisi.'];
    }

    if ($roleTab === 'admin') {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$identifier]);
        $user = $stmt->fetch();

        if (!$user && in_array($identifier, ['kantin', 'bendahara', 'piket'], true)) {
            ensureUsersExtendedRoles($pdo);
            $stmt->execute([$identifier]);
            $user = $stmt->fetch();
        }

        if (!$user || !verifyPasswordWithSeedUpgrade($pdo, 'users', (int)$user['id'], (string)$user['password_hash'], $password)) {
            return ['success' => false, 'message' => 'Username atau password Admin/Staf salah.'];
        }

        $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?")->execute([$user['id']]);

        $role = $user['role'];
        $roleGroup = match ($role) {
            'petugas_kantin' => 'petugas_kantin',
            'bendahara'      => 'bendahara',
            'piket'          => 'piket',
            default          => 'admin',
        };
        $redirect = match ($roleGroup) {
            'petugas_kantin' => 'ekantin.php?tab=pos',
            'bendahara'      => 'dashboard_bendahara.php',
            'piket'          => 'dashboard_admin.php',
            default          => 'dashboard_admin.php',
        };

        session_regenerate_id(true);
        $_SESSION['auth'] = [
            'id'           => (int)$user['id'],
            'role'         => $role,
            'role_group'   => $roleGroup,
            'identifier'   => $user['username'],
            'nama_lengkap' => $user['nama_lengkap'],
            'gelar'        => $user['gelar'] ?? '',
            'foto'         => $user['foto'] ?? null,
        ];

        return ['success' => true, 'redirect' => $redirect];
    }

    if ($roleTab === 'guru') {
        $stmt = $pdo->prepare("SELECT * FROM guru WHERE nip = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$identifier]);
        $guru = $stmt->fetch();

        if (!$guru || !verifyPasswordWithSeedUpgrade($pdo, 'guru', (int)$guru['id'], (string)$guru['password_hash'], $password)) {
            return ['success' => false, 'message' => 'NIP atau password Guru salah.'];
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = [
            'id'           => (int)$guru['id'],
            'role'         => 'guru',
            'role_group'   => 'guru',
            'identifier'   => $guru['nip'],
            'nama_lengkap' => $guru['nama_guru'],
            'gelar'        => $guru['jabatan'],
            'foto'         => $guru['foto'] ?? null,
        ];

        return ['success' => true, 'redirect' => 'dashboard_guru.php'];
    }

    if ($roleTab === 'siswa') {
        $stmt = $pdo->prepare(
            "SELECT s.*, k.nama_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id = s.kelas_id
             WHERE s.nisn = ? AND s.is_active = 1
             LIMIT 1"
        );
        $stmt->execute([$identifier]);
        $siswa = $stmt->fetch();

        if (!$siswa || !verifyPasswordWithSeedUpgrade($pdo, 'siswa', (int)$siswa['id'], (string)$siswa['password_hash'], $password)) {
            return ['success' => false, 'message' => 'NISN atau password Siswa/Orang Tua salah.'];
        }

        session_regenerate_id(true);
        $_SESSION['auth'] = [
            'id'           => (int)$siswa['id'],
            'role'         => 'siswa',
            'role_group'   => 'siswa',
            'identifier'   => $siswa['nisn'],
            'nama_lengkap' => $siswa['nama_siswa'],
            'gelar'        => $siswa['nama_kelas'] ?? 'Siswa',
            'foto'         => $siswa['foto'] ?? null,
        ];

        return ['success' => true, 'redirect' => 'dashboard_siswa.php'];
    }

    return ['success' => false, 'message' => 'Peran login tidak valid.'];
}

function isLoggedIn(): bool
{
    return !empty($_SESSION['auth']) && !empty($_SESSION['auth']['id']);
}

function currentUser(): ?array
{
    return $_SESSION['auth'] ?? null;
}

function redirectByRole(): void
{
    $user = currentUser();
    if (!$user) {
        return;
    }
    $map = [
        'admin'          => 'dashboard_admin.php',
        'petugas_kantin' => 'ekantin.php?tab=pos',
        'bendahara'      => 'dashboard_bendahara.php',
        'piket'          => 'dashboard_admin.php',
        'guru'           => 'dashboard_guru.php',
        'siswa'          => 'dashboard_siswa.php',
    ];
    $target = $map[$user['role_group']] ?? 'index.php';
    header("Location: $target");
    exit;
}

/**
 * Memastikan user login dan memiliki salah satu role_group / role yang diizinkan.
 * @param string|array $allowedRoles e.g. 'admin', ['admin', 'guru']
 */
function requireRole(string|array $allowedRoles): array
{
    $isApi = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/endpoints/')
        || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/');

    if (!isLoggedIn()) {
        if ($isApi) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Sesi login berakhir. Silakan login ulang.']);
            exit;
        }
        header('Location: index.php?auth=required');
        exit;
    }

    $user = currentUser();
    $allowed = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role_group'], $allowed, true) && !in_array($user['role'], $allowed, true)) {
        http_response_code(403);
        if ($isApi) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Akses ditolak untuk peran Anda.']);
            exit;
        }
        redirectByRole();
    }

    return $user;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $token): bool
{
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

