<?php
declare(strict_types=1);
// CLI only. Stop the old application and back up the database first.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/bbs_store.php';
try {
    if (!defined('PASSWORD_ARGON2ID')) throw new RuntimeException('Argon2id required');
    $pdo = bbs_pdo();
    $pdo->exec("CREATE TABLE IF NOT EXISTS tbBBS (
        id INT AUTO_INCREMENT PRIMARY KEY, called VARCHAR(32), comment TEXT,
        date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        pass_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $columns = $pdo->query('SHOW COLUMNS FROM tbBBS')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('pass', $columns, true)) {
        if (!in_array('--confirm-maintenance', $argv, true)) {
            throw new RuntimeException('Stop old application, back up and use --confirm-maintenance');
        }
        if (!in_array('pass_hash', $columns, true)) {
            $pdo->exec('ALTER TABLE tbBBS ADD COLUMN pass_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL');
        }
        $pdo->beginTransaction();
        // DDL commits implicitly; the legacy column stays until all rows are verified.
        $rows = $pdo->query('SELECT id, pass, pass_hash FROM tbBBS FOR UPDATE')->fetchAll();
        $update = $pdo->prepare('UPDATE tbBBS SET pass_hash = :hash, date = date WHERE id = :id');
        foreach ($rows as $row) {
            if (!is_string($row['pass']) || $row['pass'] === '' || strlen($row['pass']) > 512 || str_contains($row['pass'], "\0")) {
                throw new RuntimeException('Legacy credentials require manual reset');
            }
            if ($row['pass_hash'] === null) {
                $update->execute(['id' => $row['id'], 'hash' => bbs_hash($row['pass'])]);
            } elseif (!password_verify($row['pass'], $row['pass_hash'])) {
                throw new RuntimeException('Existing migration data is inconsistent');
            }
        }
        $pdo->commit();
        $pdo->exec('ALTER TABLE tbBBS MODIFY pass_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, DROP COLUMN pass');
    }
    if (!in_array('pass_hash', $pdo->query('SHOW COLUMNS FROM tbBBS')->fetchAll(PDO::FETCH_COLUMN), true)) {
        throw new RuntimeException('Unexpected schema');
    }
    echo "Schema ready.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Migration stopped. Keep maintenance mode; verify schema and backup.\n");
    exit(1);
}
