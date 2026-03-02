<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
$msg=null; $err=null;

if($_SERVER['REQUEST_METHOD']==='POST'){
  $name=trim($_POST['name'] ?? '');
  if($name===''){ $err="Nombre obligatorio"; }
  else {
    try{
      db()->prepare("INSERT INTO sectors(name) VALUES(?)")->execute([$name]);
      $msg="Sector creado.";
    } catch(Throwable $e){ $err="Error: ".$e->getMessage(); }
  }
}

$rows = db()->query("SELECT * FROM sectors ORDER BY name")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Sectores</h1>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<form method="post" class="card shadow-sm mb-3">
  <div class="card-body d-flex gap-2 flex-wrap">
    <input class="form-control" name="name" placeholder="Nuevo sector" required style="max-width:360px">
    <button class="btn btn-primary">Crear</button>
  </div>
</form>

<div class="table-responsive">
<table class="table table-sm align-middle">
  <thead><tr><th>ID</th><th>Nombre</th></tr></thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr><td class="text-mono"><?=h((string)$r['id'])?></td><td><?=h($r['name'])?></td></tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
