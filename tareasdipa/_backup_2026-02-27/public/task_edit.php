<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/telegram.php';
require_once __DIR__ . '/../lib/mailer.php';

$u = auth_require_login();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$task = null;
if ($id) {
  $st = db()->prepare("SELECT * FROM tasks WHERE id=?");
  $st->execute([$id]);
  $task = $st->fetch();
  if (!$task) { http_response_code(404); exit("Tarea no encontrada"); }
}

$projects = db()->query("SELECT id,name FROM projects ORDER BY name")->fetchAll();
$users    = db()->query("SELECT id,name,email,telegram_chat_id FROM users WHERE is_active=1 ORDER BY name")->fetchAll();
$sectors  = db()->query("SELECT id,name FROM sectors ORDER BY name")->fetchAll();

$msg=null; $err=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $title = trim($_POST['title'] ?? '');
  $desc  = trim($_POST['description'] ?? '');
  $status= $_POST['status'] ?? 'todo';
  $prio  = $_POST['priority'] ?? 'normal';
  $due   = $_POST['due_date'] ?: null;
  $project_id = ($_POST['project_id'] ?? '') !== '' ? (int)$_POST['project_id'] : null;
  $assigned_user_id = ($_POST['assigned_user_id'] ?? '') !== '' ? (int)$_POST['assigned_user_id'] : null;
  $assigned_sector_id = ($_POST['assigned_sector_id'] ?? '') !== '' ? (int)$_POST['assigned_sector_id'] : null;

  if ($title === '') {
    $err="El título es obligatorio.";
  } else {
    try {
      if ($id) {
        $st = db()->prepare("UPDATE tasks
          SET title=?, description=?, status=?, priority=?, due_date=?, project_id=?, assigned_user_id=?, assigned_sector_id=?, updated_at=?
          WHERE id=?");
        $st->execute([$title,$desc,$status,$prio,$due,$project_id,$assigned_user_id,$assigned_sector_id,nowUtc(),$id]);
      } else {
        $st = db()->prepare("INSERT INTO tasks(title,description,status,priority,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?,?)");
        $st->execute([$title,$desc,'todo',$prio,$due,$project_id,(int)$u['id'],$assigned_user_id,$assigned_sector_id,nowUtc()]);
        $id = (int)db()->lastInsertId();
      }

      // Notificar si hay asignado usuario
      if ($assigned_user_id) {
        $st = db()->prepare("SELECT id,name,email,telegram_chat_id FROM users WHERE id=?");
        $st->execute([$assigned_user_id]);
        $au = $st->fetch();
        if ($au) {
          $base = (require __DIR__.'/../config.php')['app']['base_url'];
          $text = "📌 <b>Tarea asignada/actualizada</b>\n"
                . "ID: <code>$id</code>\n"
                . "Título: " . h($title) . "\n"
                . "Estado: <b>" . h($status) . "</b>\n"
                . ($due ? "Vence: <b>" . h($due) . "</b>\n" : "")
                . "Web: " . h($base) . "/task_edit.php?id=$id";
          if (!empty($au['telegram_chat_id'])) tg_send_message((int)$au['telegram_chat_id'], $text, (int)$au['id'], 'task_assigned');
          if (!empty($au['email'])) send_email($au['email'], "Tarea #$id asignada/actualizada", nl2br($text), (int)$au['id'], 'task_assigned');
        }
      }

      redirect("task_edit.php?id=".$id."&ok=1");
    } catch(Throwable $e) {
      $err="Error: ".$e->getMessage();
    }
  }
}
if (isset($_GET['ok'])) $msg = $msg ?? "Guardado.";

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0"><?= $id ? "Editar tarea #".h((string)$id) : "Nueva tarea" ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="tasks.php">Volver</a>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=$msg?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<form method="post" class="card shadow-sm">
  <div class="card-body vstack gap-3">
    <div>
      <label class="form-label">Título</label>
      <input class="form-control" name="title" required value="<?=h($task['title'] ?? '')?>">
    </div>
    <div>
      <label class="form-label">Descripción</label>
      <textarea class="form-control" name="description" rows="4"><?=h($task['description'] ?? '')?></textarea>
    </div>

    <div class="row g-2">
      <div class="col-12 col-md-3">
        <label class="form-label">Estado</label>
        <select class="form-select" name="status">
          <?php foreach(['todo','doing','blocked','done','archived'] as $s): ?>
            <option value="<?=$s?>" <?=($task['status'] ?? 'todo')===$s?'selected':''?>><?=$s?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">Prioridad</label>
        <select class="form-select" name="priority">
          <?php foreach(['low','normal','high','urgent'] as $p): ?>
            <option value="<?=$p?>" <?=($task['priority'] ?? 'normal')===$p?'selected':''?>><?=$p?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">Vence</label>
        <input class="form-control" type="date" name="due_date" value="<?=h($task['due_date'] ?? '')?>">
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">Proyecto (opcional)</label>
        <select class="form-select" name="project_id">
          <option value="">— sin proyecto —</option>
          <?php foreach($projects as $p): ?>
            <option value="<?=$p['id']?>" <?=((int)($task['project_id'] ?? 0)===(int)$p['id'])?'selected':''?>><?=h($p['name'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="row g-2">
      <div class="col-12 col-md-6">
        <label class="form-label">Asignar a usuario (opcional)</label>
        <select class="form-select" name="assigned_user_id">
          <option value="">—</option>
          <?php foreach($users as $uu): ?>
            <option value="<?=$uu['id']?>" <?=((int)($task['assigned_user_id'] ?? 0)===(int)$uu['id'])?'selected':''?>><?=h($uu['name'])?> (<?=h($uu['email'])?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Asignar a sector (opcional)</label>
        <select class="form-select" name="assigned_sector_id">
          <option value="">—</option>
          <?php foreach($sectors as $s): ?>
            <option value="<?=$s['id']?>" <?=((int)($task['assigned_sector_id'] ?? 0)===(int)$s['id'])?'selected':''?>><?=h($s['name'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="d-flex gap-2">
      <button class="btn btn-primary">Guardar</button>
    </div>
  </div>
</form>
<?php include __DIR__ . '/../partials/footer.php'; ?>
