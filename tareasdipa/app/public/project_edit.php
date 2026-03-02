<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$project = null;
if ($id) {
  $st = db()->prepare("SELECT * FROM projects WHERE id=?");
  $st->execute([$id]);
  $project = $st->fetch();
  if (!$project) { http_response_code(404); exit('Proyecto no encontrado'); }
}

$sectors = db()->query("SELECT id,name FROM sectors ORDER BY name")->fetchAll();
$statuses = db()->query("SELECT id,label,code FROM task_statuses WHERE is_active=1 ORDER BY sort,id")->fetchAll();
$users = db()->query("SELECT id,name,email FROM users WHERE is_active=1 ORDER BY name")->fetchAll();

$msg=null; $err=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $name = trim((string)($_POST['name'] ?? ''));
  $desc = trim((string)($_POST['description'] ?? ''));
  $sectorId = ($_POST['sector_id'] ?? '') !== '' ? (int)$_POST['sector_id'] : null;
  $ownerId = ($_POST['owner_user_id'] ?? '') !== '' ? (int)$_POST['owner_user_id'] : (int)$u['id'];
  $statusId = (int)($_POST['status_id'] ?? 0);

  if ($name === '') $err = "El nombre es obligatorio.";
  elseif ($statusId <= 0) $err = "Estado inválido.";
  else {
    try {
      if ($id) {
        db()->prepare("UPDATE projects SET name=?, description=?, sector_id=?, owner_user_id=?, status_id=?, updated_at=? WHERE id=?")
          ->execute([$name,$desc,$sectorId,$ownerId,$statusId,nowUtc(),$id]);
      } else {
        db()->prepare("INSERT INTO projects(name,description,status_id,owner_user_id,sector_id,created_at) VALUES(?,?,?,?,?,?)")
          ->execute([$name,$desc,$statusId,$ownerId,$sectorId,nowUtc()]);
        $id = (int)db()->lastInsertId();
      }
      redirect("project_edit.php?id=$id&ok=1");
    } catch(Throwable $e){ $err="Error: ".$e->getMessage(); }
  }
}

if (isset($_GET['ok'])) $msg="Guardado.";

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0"><?= $id ? "Editar proyecto #".h((string)$id) : "Nuevo proyecto" ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="projects.php">Volver</a>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<form method="post" class="card shadow-sm">
  <div class="card-body vstack gap-3">
    <div>
      <label class="form-label">Nombre</label>
      <input class="form-control" name="name" required value="<?=h($project['name'] ?? '')?>">
    </div>

    <div>
      <label class="form-label">Descripción</label>
      <textarea class="form-control" name="description" rows="4"><?=h($project['description'] ?? '')?></textarea>
    </div>

    <div class="row g-2">
      <div class="col-12 col-md-4">
        <label class="form-label">Estado</label>
        <select class="form-select" name="status_id" required>
          <?php $cur=(int)($project['status_id'] ?? 0); ?>
          <?php foreach($statuses as $s): ?>
            <option value="<?=$s['id']?>" <?=$cur===(int)$s['id']?'selected':''?>><?=h($s['label'])?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-4">
        <label class="form-label">Sector (opcional)</label>
        <select class="form-select" name="sector_id">
          <option value="">—</option>
          <?php foreach($sectors as $s): ?>
            <option value="<?=$s['id']?>" <?=((int)($project['sector_id'] ?? 0)===(int)$s['id']?'selected':'')?>><?=h($s['name'])?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-4">
        <label class="form-label">Owner</label>
        <select class="form-select" name="owner_user_id">
          <?php $curO=(int)($project['owner_user_id'] ?? (int)$u['id']); ?>
          <?php foreach($users as $uu): ?>
            <option value="<?=$uu['id']?>" <?=$curO===(int)$uu['id']?'selected':''?>><?=h($uu['name'])?> (<?=h($uu['email'])?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <button class="btn btn-primary">Guardar</button>
  </div>
</form>

<?php include __DIR__ . '/../partials/footer.php'; ?>
