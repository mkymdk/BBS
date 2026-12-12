<?php
declare(strict_types=1);

interface BbsStore {
    public function find(int $id): ?array;
    public function insert(string $name, string $comment, string $hash): void;
    public function update(int $id, string $name, string $comment, string $hash): bool;
    public function delete(int $id, string $hash): bool;
    public function listing(): array;
}

function bbs_escape(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function bbs_text(array $data, string $key, int $max): string {
    $value = $data[$key] ?? null;
    if (!is_string($value) || strlen($value) > 4 * $max ||
        !preg_match('/^.{1,' . $max . '}$/usD', trim($value))) {
        throw new InvalidArgumentException('入力内容を確認してください。');
    }
    return trim($value);
}
function bbs_password(array $data): string {
    $value = $data['password'] ?? null;
    if (!is_string($value) || $value === '' || strlen($value) > 512 || str_contains($value, "\0")) {
        throw new InvalidArgumentException('パスワードを確認してください。');
    }
    return $value;
}
function bbs_hash(string $password): string {
    if (!defined('PASSWORD_ARGON2ID')) throw new RuntimeException('Argon2id support required');
    return password_hash($password, PASSWORD_ARGON2ID);
}
function bbs_id(array $data): int {
    $value = $data['id'] ?? null;
    if (!is_string($value) || !ctype_digit($value) ||
        filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) === false) {
        throw new InvalidArgumentException('投稿番号を確認してください。');
    }
    return (int)$value;
}

/** Return an authorized edit preview; mutation actions return null. */
function bbs_handle_post(BbsStore $store, array $post, string $csrf): ?array {
    if ($csrf === '' || !is_string($post['csrf'] ?? null) || !hash_equals($csrf, $post['csrf'])) {
        throw new InvalidArgumentException('リクエストを確認してください。');
    }
    $action = $post['action'] ?? null;
    if (!in_array($action, ['create', 'edit', 'update', 'delete'], true)) {
        throw new InvalidArgumentException('操作を確認してください。');
    }
    $password = bbs_password($post);
    if ($action === 'create') {
        $store->insert(bbs_text($post, 'called', 32), bbs_text($post, 'comment', 2000), bbs_hash($password));
        return null;
    }
    $id = bbs_id($post);
    $row = $store->find($id);
    if (!$row || !is_string($row['pass_hash'] ?? null) || !password_verify($password, $row['pass_hash'])) {
        throw new InvalidArgumentException('投稿番号またはパスワードが正しくありません。');
    }
    if ($action === 'edit') return ['id' => $id, 'called' => $row['called'], 'comment' => $row['comment']];
    $changed = $action === 'delete'
        ? $store->delete($id, $row['pass_hash'])
        : $store->update($id, bbs_text($post, 'called', 32), bbs_text($post, 'comment', 2000), $row['pass_hash']);
    if (!$changed) throw new InvalidArgumentException('投稿が変更されました。もう一度操作してください。');
    return null;
}
