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

$statuses = db()->query("SELECT id,code,label FROM task_statuses WHERE is_active=1 ORDER BY sort ASC, id ASC")->fetchAll();
$priorities = db()->query("SELECT id,code,label FROM task_priorities WHERE is_active=1 ORDER BY sort ASC, id ASC")->fetchAll();

$msg=null; $err=null;

function notify_user_assignment(int $taskId, string $title, string $statusLabel, ?string $due, int $assignedUserId): void {
  $st = db()->prepare("SELECT id,name,email,telegram_chat_id FROM users WHERE id=?");
  $st->execute([$assignedUserId]);
  $au = $st->fetch();
  if (!$au) return;

  $base = (require __DIR__.'/../config.php')['app']['base_url'];
  $text = "📌 <b>Tarea asignada/actualizada</b>\n"
        . "ID: <code>$taskId</code>\n"
        . "Título: " . h($title) . "\n"
        . "Estado: <b>" . h($statusLabel) . "</b>\n"
        . ($due ? "Vence: <b>" . h($due) . "</b>\n" : "")
        . "Web: " . h($base) . "/task_edit.php?id=$taskId";

  // ✅ FIX: 3er parámetro replyMarkup (null), 4to userId
  if (!empty($au['telegram_chat_id'])) tg_send_message((int)$au['telegram_chat_id'], $text, null, (int)$au['id'], 'task_assigned');
  if (!empty($au['email'])) send_email($au['email'], "Tarea #$taskId asignada/actualizada", nl2br($text), (int)$au['id'], 'task_assigned');
}

function notify_sector_assignment(int $taskId, string $title, string $statusLabel, ?string $due, int $sectorId): void {
  $st = db()->prepare("
    SELECT u.id,u.email,u.telegram_chat_id,u.name
    FROM users u
    JOIN user_sectors us ON us.user_id=u.id
    WHERE us.sector_id=? AND u.is_active=1
  ");
  $st->execute([$sectorId]);
  $targets = $st->fetchAll();
  if (!$targets) return;

  $base = (require __DIR__.'/../config.php')['app']['base_url'];
  $text = "🏢 <b>Tarea asignada a tu sector</b>\n"
        . "ID: <code>$taskId</code>\n"
        . "Título: " . h($title) . "\n"
        . "Estado: <b>" . h($statusLabel) . "</b>\n"
        . ($due ? "Vence: <b>" . h($due) . "</b>\n" : "")
        . "Web: " . h($base) . "/task_edit.php?id=$taskId";

  foreach ($targets as $t) {
    // ✅ FIX: replyMarkup = null
    if (!empty($t['telegram_chat_id'])) tg_send_message((int)$t['telegram_chat_id'], $text, null, (int)$t['id'], 'task_sector_assigned');
    if (!empty($t['email'])) send_email($t['email'], "Tarea #$taskId asignada a tu sector", nl2br($text), (int)$t['id'], 'task_sector_assigned');
  }
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $title = trim($_POST['title'] ?? '');
  $desc  = trim($_POST['description'] ?? '');
  $due   = $_POST['due_date'] ?: null;
  $project_id = ($_POST['project_id'] ?? '') !== '' ? (int)$_POST['project_id'] : null;
  $assigned_user_id = ($_POST['assigned_user_id'] ?? '') !== '' ? (int)$_POST['assigned_user_id'] : null;
  $assigned_sector_id = ($_POST['assigned_sector_id'] ?? '') !== '' ? (int)$_POST['assigned_sector_id'] : null;

  $status_id = (int)($_POST['status_id'] ?? 0);
  $priority_id = (int)($_POST['priority_id'] ?? 0);

  if ($title === '') $err="El título es obligatorio.";
  elseif ($status_id <= 0) $err="Estado inválido.";
  elseif ($priority_id <= 0) $err="Prioridad inválida.";
  else {
    try {
      if ($id) {
        $st = db()->prepare("UPDATE tasks
          SET title=?, description=?, due_date=?, project_id=?, assigned_user_id=?, assigned_sector_id=?, status_id=?, priority_id=?, updated_at=?
          WHERE id=?");
        $st->execute([$title,$desc,$due,$project_id,$assigned_user_id,$assigned_sector_id,$status_id,$priority_id,nowUtc(),$id]);
      } else {
        $st = db()->prepare("INSERT INTO tasks(title,description,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,status_id,priority_id,created_at)
                             VALUES(?,?,?,?,?,?,?,?,?,?)");
        $st->execute([$title,$desc,$due,$project_id,(int)$u['id'],$assigned_user_id,$assigned_sector_id,$status_id,$priority_id,nowUtc()]);
        $id = (int)db()->lastInsertId();
      }

      $st = db()->prepare("SELECT label FROM task_statuses WHERE id=?");
      $st->execute([$status_id]);
      $statusLabel = (string)($st->fetch()['label'] ?? 'Estado');

      if ($assigned_user_id) notify_user_assignment($id, $title, $statusLabel, $due, $assigned_user_id);
      if ($assigned_sector_id) notify_sector_assignment($id, $title, $statusLabel, $due, $assigned_sector_id);

      redirect("task_edit.php?id=".$id."&ok=1");
    } catch(Throwable $e) {
      $err="Error: ".$e->getMessage();
    }
  }
}

if (isset($_GET['ok'])) $msg = "Guardado.";

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0"><?= $id ? "Editar tarea #".h((string)$id) : "Nueva tarea" ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="tasks.php">Volver</a>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=$msg?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>
<script>
(() => {
  const form = document.querySelector('form');
  if (!form) return;
  form.addEventListener('submit', () => {
    const btn = form.querySelector('button[type="submit"], button');
    if (btn) {
      btn.disabled = true;
      btn.innerText = 'Guardando...';
    }
  });
})();
</script>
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
        <select class="form-select" name="status_id" required>
          <?php $cur = (int)($task['status_id'] ?? 0); ?>
          <?php foreach($statuses as $s): ?>
            <option value="<?=$s['id']?>" <?=$cur===(int)$s['id']?'selected':''?>><?=h($s['label'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label">Prioridad</label>
        <select class="form-select" name="priority_id" required>
          <?php $curp = (int)($task['priority_id'] ?? 0); ?>
          <?php foreach($priorities as $p): ?>
            <option value="<?=$p['id']?>" <?=$curp===(int)$p['id']?'selected':''?>><?=h($p['label'])?></option>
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
            <option value="<?=$uu['id']?>" <?=((int)($task['assigned_user_id'] ?? 0)===(int)$uu['id']?'selected':'')?>><?=h($uu['name'])?> (<?=h($uu['email'])?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Asignar a sector (opcional)</label>
        <select class="form-select" name="assigned_sector_id">
          <option value="">—</option>
          <?php foreach($sectors as $s): ?>
            <option value="<?=$s['id']?>" <?=((int)($task['assigned_sector_id'] ?? 0)===(int)$s['id']?'selected':'')?>><?=h($s['name'])?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="d-flex gap-2">
      <button class="btn btn-primary">Guardar</button>
      <a class="btn btn-outline-secondary" href="kanban.php">Ir a Kanban</a>
    </div>
  </div>
</form>
<?php include __DIR__ . '/../partials/footer.php'; ?>
