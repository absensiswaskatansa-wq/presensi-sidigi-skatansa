<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/functions.php';

requireRole('admin');
$pdo = getDB();

$filename = 'backup_presensi_' . date('Ymd_His') . '.sql';
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

echo "-- Backup Database Sistem Presensi Digital Sekolah (" . strtoupper(getDbDriver()) . ")\n";
echo "-- Tanggal: " . date('Y-m-d H:i:s') . "\n\n";

if (isPgSql()) {
    $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        if ($table === 'media_assets' || $table === 'php_sessions') {
            continue;
        }
        $rows = $pdo->query("SELECT * FROM \"$table\"")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $cols = implode(', ', array_keys($rows[0]));
            echo "DELETE FROM \"$table\";\n";
            foreach ($rows as $row) {
                $vals = array_map(static function ($v) use ($pdo) {
                    return $v === null ? 'NULL' : $pdo->quote((string)$v);
                }, array_values($row));
                echo "INSERT INTO \"$table\" ($cols) VALUES (" . implode(', ', $vals) . ");\n";
            }
            echo "\n";
        }
    }
    exit;
}

echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $createRow = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM);
    echo "DROP TABLE IF EXISTS `$table`;\n";
    echo $createRow[1] . ";\n\n";

    $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($rows)) {
        $cols = '`' . implode('`, `', array_keys($rows[0])) . '`';
        foreach ($rows as $row) {
            $vals = array_map(static function ($v) use ($pdo) {
                return $v === null ? 'NULL' : $pdo->quote((string)$v);
            }, array_values($row));
            echo "INSERT INTO `$table` ($cols) VALUES (" . implode(', ', $vals) . ");\n";
        }
        echo "\n";
    }
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
exit;
