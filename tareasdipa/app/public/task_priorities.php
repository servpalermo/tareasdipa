<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
if (($u['role'] ?? '') !== 'admin') { http_response_code(403); exit('Forbidden'); }

$msg=null; $err=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
  try {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
      $code = trim((string)($_POST['code'] ?? ''));
      $label = trim((string)($_POST['label'] ?? ''));
      $sort = (int)($_POST['sort'] ?? 100);
      if ($code==='' || $label==='') throw new Exception("code y label son obligatorios");
      db()->prepare("INSERT INTO task_priorities(code,label,sort,is_active) VALUES(?,?,?,1)")
        ->execute([$code,$label,$sort]);
      $msg="Prioridad creada.";
    } elseif ($action === 'update') {
      $id=(int)($_POST['id'] ?? 0);
      $label = trim((string)($_POST['label'] ?? ''));
      $sort = (int)($_POST['sort'] ?? 100);
      $is_active = isset($_POST['is_active']) ? 1 : 0;
      db()->prepare("UPDATE task_priorities SET label=?, sort=?, is_active=? WHERE id=?")->execute([$label,$sort,$is_active,$id]);
      $msg="Prioridad actualizada.";
    }
  } catch(Throwable $e){ $err=$e->getMessage(); }
}

$rows = db()->query("SELECT * FROM task_priorities ORDER BY sort ASC, id ASC")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">ABM Prioridades</h1>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <h2 class="h6">Crear prioridad</h2>
    <form method="post" class="row g-2">
      <input type="hidden" name="action" value="create">
      <div class="col-12 col-md-3"><input class="form-control" name="code" placeholder="code (ej: medium)" required></div>
      <div class="col-12 col-md-5"><input class="form-control" name="label" placeholder="Etiqueta (ej: Media)" required></div>
      <div class="col-12 col-md-2"><input class="form-control" name="sort" type="number" value="100"></div>
      <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary">Crear</button></div>
    </form>
  </div>
</div>

<div class="table-responsive">
<table class="table table-sm align-middle">
  <thead><tr><th>ID</th><th>Code</th><th>Label</th><th>Sort</th><th>Activo</th><th></th></tr></thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr>
        <td class="text-mono"><?=h((string)$r['id'])?></td>
        <td class="text-mono"><?=h($r['code'])?></td>
        <td><?=h($r['label'])?></td>
        <td><?=h((string)$r['sort'])?></td>
        <td><?=((int)$r['is_active']===1?'Sí':'No')?></td>
        <td class="text-end">
          <form method="post" class="d-flex gap-2 justify-content-end">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?=$r['id']?>">
            <input class="form-control form-control-sm" name="label" value="<?=h($r['label'])?>" style="max-width:260px">
            <input class="form-control form-control-sm" name="sort" type="number" value="<?=h((string)$r['sort'])?>" style="max-width:110px">
            <div class="form-check align-self-center">
              <input class="form-check-input" type="checkbox" name="is_active" <?=((int)$r['is_active']===1?'checked':'')?>>
            </div>
            <button class="btn btn-outline-secondary btn-sm">Guardar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
