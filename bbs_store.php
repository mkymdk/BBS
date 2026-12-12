<?php
declare(strict_types=1);
require_once __DIR__ . '/bbs_core.php';

function bbs_pdo(): PDO {
    $dsn = getenv('BBS_DSN');
    $user = getenv('BBS_DB_USER');
    $password = getenv('BBS_DB_PASSWORD');
    if (!$dsn || $user === false || $password === false || !str_starts_with($dsn, 'mysql:')) {
        throw new RuntimeException('Database configuration is missing');
    }
    return new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_FOUND_ROWS => true,
    ]);
}

final class PdoBbsStore implements BbsStore {
    public function __construct(private PDO $pdo) {}
    public function find(int $id): ?array {
        $stmt = $this->pdo->prepare('SELECT id, called, comment, pass_hash FROM tbBBS WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }
    public function insert(string $name, string $comment, string $hash): void {
        $stmt = $this->pdo->prepare('INSERT INTO tbBBS (called, comment, pass_hash) VALUES (:name, :comment, :hash)');
        $stmt->execute(['name' => $name, 'comment' => $comment, 'hash' => $hash]);
    }
    public function update(int $id, string $name, string $comment, string $hash): bool {
        $stmt = $this->pdo->prepare('UPDATE tbBBS SET called = :name, comment = :comment WHERE id = :id AND pass_hash = :hash');
        $stmt->execute(['id' => $id, 'name' => $name, 'comment' => $comment, 'hash' => $hash]);
        return $stmt->rowCount() === 1;
    }
    public function delete(int $id, string $hash): bool {
        $stmt = $this->pdo->prepare('DELETE FROM tbBBS WHERE id = :id AND pass_hash = :hash');
        $stmt->execute(['id' => $id, 'hash' => $hash]);
        return $stmt->rowCount() === 1;
    }
    public function listing(): array {
        return $this->pdo->query('SELECT id, called, comment, date FROM tbBBS ORDER BY id DESC LIMIT 100')->fetchAll();
    }
}
