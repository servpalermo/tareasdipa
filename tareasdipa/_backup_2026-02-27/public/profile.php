<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
$msg = null;

if (isset($_POST['new_link_code'])) {
  require_post();
  db()->prepare("DELETE FROM telegram_link_codes WHERE user_id=?")->execute([(int)$u['id']]);
  $code = random_code(10);
  $expires = gmdate('Y-m-d H:i:s', time() + 3600);
  db()->prepare("INSERT INTO telegram_link_codes(user_id,code,expires_at) VALUES(?,?,?)")
    ->execute([(int)$u['id'], $code, $expires]);
  $msg = "Tu código es: $code (válido 1 hora). En Telegram envía: /vincular $code";
}

$stmt = db()->prepare("SELECT telegram_chat_id,telegram_username FROM users WHERE id=?");
$stmt->execute([(int)$u['id']]);
$me = $stmt->fetch();

include __DIR__ . '/../partials/header.php';
?>
<h1 class="h4">Perfil</h1>
<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <div><b>Nombre:</b> <?=h($u['name'])?></div>
    <div><b>Email:</b> <?=h($u['email'])?></div>
    <div class="mt-2"><b>Telegram:</b>
      <?= $me['telegram_chat_id'] ? ("Vinculado (chat_id: <span class='text-mono'>".h((string)$me['telegram_chat_id'])."</span>)") : "No vinculado" ?>
    </div>

    <form method="post" class="mt-3">
      <button class="btn btn-primary" name="new_link_code" value="1">Generar código de vinculación</button>
    </form>

    <div class="text-muted mt-3">
      En Telegram: <span class="text-mono">/vincular CODIGO</span>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
