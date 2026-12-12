<?php
declare(strict_types=1);
require __DIR__ . '/../bbs_core.php';

final class MemoryStore implements BbsStore {
    public array $rows = [];
    public function find(int $id): ?array { return $this->rows[$id] ?? null; }
    public function insert(string $name, string $comment, string $hash): void {
        $this->rows[1] = ['id' => 1, 'called' => $name, 'comment' => $comment, 'pass_hash' => $hash];
    }
    public function update(int $id, string $name, string $comment, string $hash): bool {
        if (($this->rows[$id]['pass_hash'] ?? '') !== $hash) return false;
        $this->rows[$id]['called'] = $name; $this->rows[$id]['comment'] = $comment; return true;
    }
    public function delete(int $id, string $hash): bool {
        if (($this->rows[$id]['pass_hash'] ?? '') !== $hash) return false;
        unset($this->rows[$id]); return true;
    }
    public function listing(): array { return array_values($this->rows); }
}
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Test failed'); }
function rejects(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Expected rejection');
}
$s = new MemoryStore();
$csrf = 'test-token';
$base = ['csrf' => $csrf, 'password' => 'safe password', 'called' => '名前', 'comment' => '<script>'];
bbs_handle_post($s, $base + ['action' => 'create'], $csrf);
check(password_verify('safe password', $s->rows[1]['pass_hash']));
check($s->rows[1]['pass_hash'] !== $base['password']);
check(bbs_escape($s->rows[1]['comment']) === '&lt;script&gt;');
check(bbs_escape('"') === '&quot;');
$edit = bbs_handle_post($s, $base + ['action' => 'edit', 'id' => '1'], $csrf);
check($edit['called'] === '名前' && !isset($edit['pass_hash']));
rejects(fn() => bbs_handle_post($s, array_replace($base, ['password' => 'wrong', 'action' => 'edit', 'id' => '1']), $csrf));
rejects(fn() => bbs_handle_post($s, array_replace($base, ['password' => 'wrong', 'action' => 'delete', 'id' => '1']), $csrf));
rejects(fn() => bbs_handle_post($s, array_replace($base, ['csrf' => 'wrong', 'action' => 'delete', 'id' => '1']), $csrf));
rejects(fn() => bbs_handle_post($s, array_replace($base, ['called' => str_repeat('a', 33), 'action' => 'create']), $csrf));
rejects(fn() => bbs_handle_post($s, array_replace($base, ['password' => [], 'action' => 'create']), $csrf));
bbs_handle_post($s, array_replace($base, ['comment' => 'updated', 'action' => 'update', 'id' => '1']), $csrf);
check($s->rows[1]['comment'] === 'updated');
bbs_handle_post($s, $base + ['action' => 'delete', 'id' => '1'], $csrf);
check($s->rows === []);
echo "BBS core tests passed\n";
