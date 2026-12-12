<?php
declare(strict_types=1);
require_once __DIR__ . '/bbs_store.php';

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax',
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'use_strict_mode' => true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$error = '';
$edit = null;
$rows = [];
try {
    $store = new PdoBbsStore(bbs_pdo());
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            $edit = bbs_handle_post($store, $_POST, $csrf);
            if ($edit === null) {
                header('Location: BBS.php', true, 303);
                exit;
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(400);
            $error = $e->getMessage();
        }
    }
    $rows = $store->listing();
} catch (Throwable $e) {
    http_response_code(500);
    $error = '処理に失敗しました。管理者にお問い合わせください。';
    error_log('BBS request failed: ' . get_class($e));
}
?>
<!DOCTYPE html>
<html lang="ja">
<head><meta charset="UTF-8"><title>BBS</title></head>
<body>
<h1>BBS</h1>
<?php if ($error !== ''): ?><p role="alert"><?= bbs_escape($error) ?></p><?php endif; ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= bbs_escape($csrf) ?>">
    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= bbs_escape((string)$edit['id']) ?>"><?php endif; ?>
    <label>名前 <input name="called" maxlength="32" required value="<?= bbs_escape((string)($edit['called'] ?? '')) ?>"></label><br>
    <label>コメント <textarea name="comment" maxlength="2000" required><?= bbs_escape((string)($edit['comment'] ?? '')) ?></textarea></label><br>
    <label>パスワード <input type="password" name="password" required autocomplete="<?= $edit ? 'current-password' : 'new-password' ?>"></label>
    <button type="submit"><?= $edit ? '更新' : '投稿' ?></button>
</form>
<?php foreach (['edit' => '編集', 'delete' => '削除'] as $action => $label): ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= bbs_escape($csrf) ?>">
    <input type="hidden" name="action" value="<?= bbs_escape($action) ?>">
    <label>投稿番号 <input name="id" type="number" min="1" required></label>
    <label>パスワード <input name="password" type="password" required autocomplete="current-password"></label>
    <button type="submit"><?= bbs_escape($label) ?></button>
</form>
<?php endforeach; ?>
<h2>最近の投稿（最大100件）</h2>
<?php foreach ($rows as $row): ?>
<article><h3><?= bbs_escape((string)$row['id']) ?> — <?= bbs_escape((string)$row['called']) ?></h3>
<p><?= nl2br(bbs_escape((string)$row['comment'])) ?></p>
<time><?= bbs_escape((string)$row['date']) ?></time></article><hr>
<?php endforeach; ?>
</body>
</html>
