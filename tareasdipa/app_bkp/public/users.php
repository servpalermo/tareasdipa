<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
if (($u['role'] ?? '') !== 'admin') { http_response_code(403); exit("Forbidden"); }

$msg=null; $err=null;

if($_SERVER['REQUEST_METHOD']==='POST'){
  $name=trim($_POST['name'] ?? '');
  $email=trim($_POST['email'] ?? '');
  $pass=(string)($_POST['password'] ?? '');
  $role=$_POST['role'] ?? 'user';
  if($name===''||$email===''||strlen($pass)<6){ $err="Completa todo (password mínimo 6)."; }
  else{
    try{
      db()->prepare("INSERT INTO users(name,email,password_hash,role,is_active,created_at) VALUES(?,?,?,?,1,?)")
        ->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role,nowUtc()]);
      $msg="Usuario creado.";
    } catch(Throwable $e){ $err="Error: ".$e->getMessage(); }
  }
}

$rows = db()->query("SELECT id,name,email,role,is_active,telegram_chat_id FROM users ORDER BY created_at DESC")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Usuarios</h1>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<form method="post" class="card shadow-sm mb-3">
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
  <thead><tr><th>ID</th><th>Nombre</th><th>Email</th><th>Rol</th><th>Activo</th><th>Telegram</th><th></th></tr></thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr>
        <td class="text-mono"><?=h((string)$r['id'])?></td>
        <td><?=h($r['name'])?></td>
        <td><?=h($r['email'])?></td>
        <td><?=h($r['role'])?></td>
        <td><?= (int)$r['is_active']===1 ? 'Sí' : 'No' ?></td>
        <td class="text-mono"><?=h((string)($r['telegram_chat_id'] ?? ''))?></td>
        <td class="text-end">
          <a class="btn btn-outline-secondary btn-sm" href="user_edit.php?id=<?=$r['id']?>">Editar</a>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
