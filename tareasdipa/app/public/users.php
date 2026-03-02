<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$me = auth_require_login();
if (($me['role'] ?? '') !== 'admin') { http_response_code(403); exit("Forbidden"); }

$msg=null; $err=null;

if($_SERVER['REQUEST_METHOD']==='POST'){
  try {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
      $name=trim($_POST['name'] ?? '');
      $email=trim($_POST['email'] ?? '');
      $pass=(string)($_POST['password'] ?? '');
      $role=$_POST['role'] ?? 'user';
      if($name===''||$email===''||strlen($pass)<6) throw new Exception("Completa todo (password mínimo 6).");

      db()->prepare("INSERT INTO users(name,email,password_hash,role,is_active,created_at) VALUES(?,?,?,?,1,?)")
        ->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role,nowUtc()]);
      $msg="Usuario creado.";
    }

    if ($action === 'toggle_active') {
      $id = (int)($_POST['id'] ?? 0);
      $st = db()->prepare("UPDATE users SET is_active = IF(is_active=1,0,1), updated_at=? WHERE id=?");
      $st->execute([nowUtc(), $id]);
      $msg="Estado actualizado.";
    }

    if ($action === 'unlink_tg') {
      $id = (int)($_POST['id'] ?? 0);
      db()->prepare("UPDATE users SET telegram_chat_id=NULL, telegram_username=NULL, updated_at=? WHERE id=?")
        ->execute([nowUtc(), $id]);
      $msg="Telegram desvinculado.";
    }

    if ($action === 'reset_pass') {
      $id = (int)($_POST['id'] ?? 0);
      $new = (string)($_POST['new_password'] ?? '');
      if (strlen($new) < 6) throw new Exception("Password mínimo 6.");
      db()->prepare("UPDATE users SET password_hash=?, updated_at=? WHERE id=?")
        ->execute([password_hash($new, PASSWORD_DEFAULT), nowUtc(), $id]);
      $msg="Password actualizado.";
    }

  } catch(Throwable $e){ $err="Error: ".$e->getMessage(); }
}

$rows = db()->query("SELECT id,name,email,role,is_active,telegram_chat_id,telegram_username,created_at FROM users ORDER BY created_at DESC")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Usuarios (Admin)</h1>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<form method="post" class="card shadow-sm mb-3">
  <input type="hidden" name="action" value="create">
  <div class="card-body row g-2">
    <div class="col-12 col-md-3"><input class="form-control" name="name" placeholder="Nombre" required></div>
    <div class="col-12 col-md-3"><input class="form-control" name="email" type="email" placeholder="Email" required></div>
    <div class="col-12 col-md-3"><input class="form-control" name="password" type="password" placeholder="Password (min 6)" required></div>
    <div class="col-12 col-md-2">
      <select class="form-select" name="role">
        <option value="user">user</option>
        <option value="manager">manager</option>
        <option value="admin">admin</option>
      </select>
    </div>
    <div class="col-12 col-md-1 d-grid"><button class="btn btn-primary">Crear</button></div>
  </div>
</form>

<div class="table-responsive">
<table class="table table-sm align-middle">
  <thead><tr>
    <th>ID</th><th>Nombre</th><th>Email</th><th>Rol</th><th>Activo</th><th>Telegram</th><th>Creado</th><th></th>
  </tr></thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr>
        <td class="text-mono"><?=h((string)$r['id'])?></td>
        <td><?=h($r['name'])?></td>
        <td><?=h($r['email'])?></td>
        <td><?=h($r['role'])?></td>
        <td><?= (int)$r['is_active']===1 ? 'Sí' : 'No' ?></td>
        <td class="text-mono small">
          <?=h((string)($r['telegram_chat_id'] ?? ''))?>
          <?= $r['telegram_username'] ? (' @'.h($r['telegram_username'])) : '' ?>
        </td>
        <td class="text-mono small"><?=h((string)$r['created_at'])?></td>
        <td class="text-end d-flex gap-1 justify-content-end flex-wrap">
          <a class="btn btn-outline-secondary btn-sm" href="user_edit.php?id=<?=$r['id']?>">Sectores</a>

          <form method="post" onsubmit="return confirm('¿Cambiar activo/inactivo?')" class="d-inline">
            <input type="hidden" name="action" value="toggle_active">
            <input type="hidden" name="id" value="<?=$r['id']?>">
            <button class="btn btn-outline-warning btn-sm">Activo</button>
          </form>

          <form method="post" onsubmit="return confirm('¿Desvincular Telegram?')" class="d-inline">
            <input type="hidden" name="action" value="unlink_tg">
            <input type="hidden" name="id" value="<?=$r['id']?>">
            <button class="btn btn-outline-dark btn-sm">Telegram</button>
          </form>

          <button class="btn btn-outline-primary btn-sm" type="button"
                  onclick="document.getElementById('rp<?=$r['id']?>').classList.toggle('d-none')">
            Reset pass
          </button>
        </td>
      </tr>

      <tr id="rp<?=$r['id']?>" class="d-none">
        <td colspan="8">
          <form method="post" class="row g-2 align-items-center">
            <input type="hidden" name="action" value="reset_pass">
            <input type="hidden" name="id" value="<?=$r['id']?>">
            <div class="col-12 col-md-4">
              <input class="form-control" name="new_password" type="password" placeholder="Nuevo password (min 6)" required>
            </div>
            <div class="col-12 col-md-2">
              <button class="btn btn-primary btn-sm">Guardar</button>
            </div>
          </form>
        </td>
      </tr>

    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
