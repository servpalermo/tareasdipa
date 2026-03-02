<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$me = auth_require_login();
if (($me['role'] ?? '') !== 'admin') { http_response_code(403); exit('Forbidden'); }

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); exit('Bad request'); }

$st = db()->prepare("SELECT id,name,email,role,is_active,telegram_chat_id FROM users WHERE id=?");
$st->execute([$id]);
$user = $st->fetch();
if (!$user) { http_response_code(404); exit('Usuario no encontrado'); }

$sectors = db()->query("SELECT id,name FROM sectors ORDER BY name")->fetchAll();

$st = db()->prepare("SELECT sector_id FROM user_sectors WHERE user_id=?");
$st->execute([$id]);
$userSectorIds = array_map(fn($r)=> (int)$r['sector_id'], $st->fetchAll());
$userSectorIds = array_flip($userSectorIds);

$msg=null; $err=null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $role = $_POST['role'] ?? 'user';
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $sectorIds = $_POST['sectors'] ?? [];
    if (!is_array($sectorIds)) $sectorIds = [];

    db()->beginTransaction();

    db()->prepare("UPDATE users SET role=?, is_active=?, updated_at=? WHERE id=?")
      ->execute([$role, $isActive, nowUtc(), $id]);

    db()->prepare("DELETE FROM user_sectors WHERE user_id=?")->execute([$id]);
    $ins = db()->prepare("INSERT INTO user_sectors(user_id,sector_id) VALUES(?,?)");
    foreach ($sectorIds as $sid) {
      $sid = (int)$sid;
      if ($sid > 0) $ins->execute([$id, $sid]);
    }

    db()->commit();
    redirect("user_edit.php?id=$id&ok=1");
  } catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    $err = $e->getMessage();
  }
}

if (isset($_GET['ok'])) $msg = "Guardado.";

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Editar usuario #<?=h((string)$user['id'])?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="users.php">Volver</a>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<div class="card shadow-sm">
  <div class="card-body">
    <div><b>Nombre:</b> <?=h($user['name'])?></div>
    <div><b>Email:</b> <?=h($user['email'])?></div>
    <div><b>Telegram:</b> <span class="text-mono"><?=h((string)($user['telegram_chat_id'] ?? ''))?></span></div>
    <hr>

    <form method="post" class="vstack gap-3">
      <div class="row g-2">
        <div class="col-12 col-md-4">
          <label class="form-label">Rol</label>
          <select class="form-select" name="role">
            <?php foreach(['user','manager','admin'] as $r): ?>
              <option value="<?=$r?>" <?=($user['role']===$r?'selected':'')?>><?=$r?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4 d-flex align-items-end">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_active" id="act" <?=((int)$user['is_active']===1?'checked':'')?>>
            <label class="form-check-label" for="act">Activo</label>
          </div>
        </div>
      </div>

      <div>
        <label class="form-label">Sectores del usuario</label>
        <div class="row g-2">
          <?php foreach($sectors as $s): $sid=(int)$s['id']; ?>
            <div class="col-12 col-md-4">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="sectors[]" value="<?=$sid?>" id="s<?=$sid?>" <?=isset($userSectorIds[$sid])?'checked':''?>>
                <label class="form-check-label" for="s<?=$sid?>"><?=h($s['name'])?></label>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <button class="btn btn-primary">Guardar</button>
    </form>
  </div>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
