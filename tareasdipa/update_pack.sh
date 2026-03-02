#!/usr/bin/env bash
set -euo pipefail

ROOT="/var/www/dipa/tareasdipa"
APP="$ROOT/app"
PUB="$APP/public"
PART="$APP/partials"

# ---------- nav.php (agrega Kanban + ABM estados/prioridades) ----------
sudo tee "$PART/nav.php" >/dev/null <<'PHP'
<?php declare(strict_types=1); require_once __DIR__ . '/../lib/auth.php'; require_once __DIR__ . '/../lib/utils.php'; $u = auth_user(); ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container container-narrow">
    <a class="navbar-brand" href="index.php">TareasIT</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <?php if ($u): ?>
          <li class="nav-item"><a class="nav-link" href="tasks.php">Tareas</a></li>
          <li class="nav-item"><a class="nav-link" href="kanban.php">Kanban</a></li>
          <li class="nav-item"><a class="nav-link" href="projects.php">Proyectos</a></li>
          <li class="nav-item"><a class="nav-link" href="sectors.php">Sectores</a></li>
          <?php if (($u['role'] ?? '') === 'admin'): ?>
            <li class="nav-item"><a class="nav-link" href="users.php">Usuarios</a></li>
            <li class="nav-item"><a class="nav-link" href="task_statuses.php">Estados</a></li>
            <li class="nav-item"><a class="nav-link" href="task_priorities.php">Prioridades</a></li>
          <?php endif; ?>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <?php if ($u): ?>
          <li class="nav-item"><a class="nav-link" href="profile.php"><?=h($u['name'])?></a></li>
          <li class="nav-item"><a class="nav-link" href="logout.php">Salir</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="login.php">Entrar</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
PHP

# ---------- index.php (stats con status_id join) ----------
sudo tee "$PUB/index.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();

$stOpen = db()->prepare("SELECT COUNT(*) c
                         FROM tasks t
                         JOIN task_statuses s ON s.id=t.status_id
                         WHERE s.code IN('todo','doing','blocked')");
$stOpen->execute();
$open = (int)$stOpen->fetch()['c'];

$stDone = db()->prepare("SELECT COUNT(*) c
                         FROM tasks t
                         JOIN task_statuses s ON s.id=t.status_id
                         WHERE s.code='done'");
$stDone->execute();
$done = (int)$stDone->fetch()['c'];

$projects = (int)db()->query("SELECT COUNT(*) c FROM projects")->fetch()['c'];

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
  <h1 class="h4 m-0">Panel</h1>
  <div class="d-flex gap-2">
    <a class="btn btn-primary btn-sm" href="task_edit.php">+ Nueva tarea</a>
    <a class="btn btn-outline-primary btn-sm" href="project_edit.php">+ Nuevo proyecto</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-12 col-md-4"><div class="card shadow-sm"><div class="card-body">
    <div class="text-muted">Tareas abiertas</div><div class="display-6"><?=$open?></div>
  </div></div></div>
  <div class="col-12 col-md-4"><div class="card shadow-sm"><div class="card-body">
    <div class="text-muted">Tareas hechas</div><div class="display-6"><?=$done?></div>
  </div></div></div>
  <div class="col-12 col-md-4"><div class="card shadow-sm"><div class="card-body">
    <div class="text-muted">Proyectos</div><div class="display-6"><?=$projects?></div>
  </div></div></div>
</div>

<hr class="my-4">

<?php
$stmt = db()->prepare("
  SELECT t.id,t.title,t.due_date, s.code status_code, s.label status_label, p.name project_name
  FROM tasks t
  JOIN task_statuses s ON s.id=t.status_id
  LEFT JOIN projects p ON p.id=t.project_id
  WHERE s.code IN('todo','doing','blocked')
  ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
  LIMIT 15
");
$stmt->execute();
$rows = $stmt->fetchAll();
?>
<h2 class="h6 mb-2">Próximas / abiertas</h2>
<div class="table-responsive">
<table class="table table-sm align-middle">
  <thead><tr>
    <th>ID</th><th>Título</th><th>Proyecto</th><th>Estado</th><th>Vence</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach($rows as $r): ?>
    <tr>
      <td class="text-mono"><?=h((string)$r['id'])?></td>
      <td><?=h($r['title'])?></td>
      <td class="text-muted"><?=h($r['project_name'] ?? '—')?></td>
      <td><span class="badge bg-secondary"><?=h($r['status_label'])?></span></td>
      <td><?=h($r['due_date'] ?? '—')?></td>
      <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="task_edit.php?id=<?=$r['id']?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
PHP

# ---------- tasks.php (join a status/prio) ----------
sudo tee "$PUB/tasks.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();

$filter = $_GET['status'] ?? 'open';
$where = "1=1";
if ($filter === 'open') $where = "s.code IN('todo','doing','blocked')";
if ($filter === 'done') $where = "s.code='done'";

$stmt = db()->prepare("
  SELECT t.id,t.title,t.due_date,
         s.code status_code, s.label status_label,
         pr.code priority_code, pr.label priority_label,
         p.name project_name,
         au.name assigned_user
  FROM tasks t
  JOIN task_statuses s ON s.id=t.status_id
  JOIN task_priorities pr ON pr.id=t.priority_id
  LEFT JOIN projects p ON p.id=t.project_id
  LEFT JOIN users au ON au.id=t.assigned_user_id
  WHERE $where
  ORDER BY t.created_at DESC
  LIMIT 500
");
$stmt->execute();
$rows = $stmt->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
  <h1 class="h4 m-0">Tareas</h1>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary btn-sm" href="task_edit.php">+ Nueva</a>
    <a class="btn btn-outline-secondary btn-sm" href="tasks.php?status=open">Abiertas</a>
    <a class="btn btn-outline-secondary btn-sm" href="tasks.php?status=done">Hechas</a>
    <a class="btn btn-outline-secondary btn-sm" href="tasks.php?status=all">Todas</a>
  </div>
</div>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr>
    <th>ID</th><th>Título</th><th>Proyecto</th><th>Asignado</th><th>Estado</th><th>Prioridad</th><th>Vence</th><th></th>
  </tr></thead>
  <tbody>
    <?php foreach($rows as $r): ?>
      <tr>
        <td class="text-mono"><?=h((string)$r['id'])?></td>
        <td><?=h($r['title'])?></td>
        <td class="text-muted"><?=h($r['project_name'] ?? '—')?></td>
        <td><?=h($r['assigned_user'] ?? '—')?></td>
        <td><span class="badge bg-secondary"><?=h($r['status_label'])?></span></td>
        <td><?=h($r['priority_label'])?></td>
        <td><?=h($r['due_date'] ?? '—')?></td>
        <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="task_edit.php?id=<?=$r['id']?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
PHP

# ---------- task_edit.php (status_id + priority_id) ----------
sudo tee "$PUB/task_edit.php" >/dev/null <<'PHP'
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

  if (!empty($au['telegram_chat_id'])) tg_send_message((int)$au['telegram_chat_id'], $text, (int)$au['id'], 'task_assigned');
  if (!empty($au['email'])) send_email($au['email'], "Tarea #$taskId asignada/actualizada", nl2br($text), (int)$au['id'], 'task_assigned');
}

function notify_sector_assignment(int $taskId, string $title, string $statusLabel, ?string $due, int $sectorId): void {
  // Notifica a todos los usuarios pertenecientes al sector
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
    if (!empty($t['telegram_chat_id'])) tg_send_message((int)$t['telegram_chat_id'], $text, (int)$t['id'], 'task_sector_assigned');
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

      // Labels para notificación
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
      <a class="btn btn-outline-secondary" href="kanban.php">Ir a Kanban</a>
    </div>
  </div>
</form>
<?php include __DIR__ . '/../partials/footer.php'; ?>
PHP

# ---------- ABM Estados ----------
sudo tee "$PUB/task_statuses.php" >/dev/null <<'PHP'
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
      db()->prepare("INSERT INTO task_statuses(code,label,sort,is_active) VALUES(?,?,?,1)")
        ->execute([$code,$label,$sort]);
      $msg="Estado creado.";
    } elseif ($action === 'update') {
      $id=(int)($_POST['id'] ?? 0);
      $label = trim((string)($_POST['label'] ?? ''));
      $sort = (int)($_POST['sort'] ?? 100);
      $is_active = isset($_POST['is_active']) ? 1 : 0;
      db()->prepare("UPDATE task_statuses SET label=?, sort=?, is_active=? WHERE id=?")->execute([$label,$sort,$is_active,$id]);
      $msg="Estado actualizado.";
    }
  } catch(Throwable $e){ $err=$e->getMessage(); }
}

$rows = db()->query("SELECT * FROM task_statuses ORDER BY sort ASC, id ASC")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">ABM Estados</h1>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<div class="card shadow-sm mb-3">
  <div class="card-body">
    <h2 class="h6">Crear estado</h2>
    <form method="post" class="row g-2">
      <input type="hidden" name="action" value="create">
      <div class="col-12 col-md-3"><input class="form-control" name="code" placeholder="code (ej: review)" required></div>
      <div class="col-12 col-md-5"><input class="form-control" name="label" placeholder="Etiqueta (ej: En revisión)" required></div>
      <div class="col-12 col-md-2"><input class="form-control" name="sort" type="number" value="100"></div>
      <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary">Crear</button></div>
    </form>
    <div class="text-muted mt-2">Tip: no borres los codes base (todo/doing/blocked/done/archived) para que Kanban y Telegram funcionen bien.</div>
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
PHP

# ---------- ABM Prioridades ----------
sudo tee "$PUB/task_priorities.php" >/dev/null <<'PHP'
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
PHP

# ---------- Kanban ----------
sudo tee "$PUB/kanban.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();

$statuses = db()->query("SELECT id,code,label FROM task_statuses WHERE is_active=1 ORDER BY sort ASC, id ASC")->fetchAll();
$priorities = db()->query("SELECT id,code,label,sort FROM task_priorities WHERE is_active=1 ORDER BY sort ASC, id ASC")->fetchAll();

$tasksByStatus = [];
foreach ($statuses as $s) $tasksByStatus[(int)$s['id']] = [];

$st = db()->prepare("
  SELECT t.id,t.title,t.due_date,t.status_id, pr.label priority_label, pr.code priority_code, p.name project_name
  FROM tasks t
  JOIN task_priorities pr ON pr.id=t.priority_id
  LEFT JOIN projects p ON p.id=t.project_id
  ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
  LIMIT 500
");
$st->execute();
$tasks = $st->fetchAll();
foreach ($tasks as $t) {
  $sid = (int)$t['status_id'];
  if (!isset($tasksByStatus[$sid])) $tasksByStatus[$sid] = [];
  $tasksByStatus[$sid][] = $t;
}

include __DIR__ . '/../partials/header.php';
?>
<h1 class="h4 mb-3">Kanban</h1>

<style>
  .kb-wrap{display:flex; gap:12px; overflow:auto; padding-bottom:10px}
  .kb-col{min-width:280px; max-width:320px; flex:0 0 auto}
  .kb-col .card-header{position:sticky; top:0; z-index:2}
  .kb-list{min-height:60px}
  .kb-item{cursor:grab}
  .prio-badge{font-size:.75rem}
</style>

<div class="kb-wrap">
<?php foreach($statuses as $s): $sid=(int)$s['id']; ?>
  <div class="kb-col">
    <div class="card shadow-sm">
      <div class="card-header bg-white">
        <div class="d-flex justify-content-between align-items-center">
          <div class="fw-semibold"><?=h($s['label'])?></div>
          <span class="badge bg-secondary"><?=count($tasksByStatus[$sid] ?? [])?></span>
        </div>
        <div class="text-muted small text-mono"><?=h($s['code'])?></div>
      </div>
      <div class="card-body kb-list" data-status-id="<?=$sid?>">
        <?php foreach(($tasksByStatus[$sid] ?? []) as $t): ?>
          <div class="card mb-2 kb-item" data-task-id="<?=$t['id']?>">
            <div class="card-body py-2">
              <div class="d-flex justify-content-between gap-2">
                <div class="fw-semibold"><?=h($t['title'])?></div>
                <div class="text-mono text-muted">#<?=h((string)$t['id'])?></div>
              </div>
              <div class="d-flex justify-content-between align-items-center mt-1">
                <div class="text-muted small"><?=h($t['project_name'] ?? '—')?></div>
                <span class="badge bg-info text-dark prio-badge"><?=h($t['priority_label'])?></span>
              </div>
              <div class="small mt-1">
                <?= $t['due_date'] ? ("⏰ ".h($t['due_date'])) : "<span class='text-muted'>sin fecha</span>" ?>
              </div>
              <div class="text-end mt-2">
                <a class="btn btn-outline-secondary btn-sm" href="task_edit.php?id=<?=$t['id']?>">Abrir</a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
const lists = document.querySelectorAll('.kb-list');
lists.forEach(list => {
  new Sortable(list, {
    group: 'kb',
    animation: 150,
    onEnd: async (evt) => {
      const item = evt.item;
      const taskId = item.getAttribute('data-task-id');
      const newStatusId = evt.to.getAttribute('data-status-id');

      const form = new FormData();
      form.append('task_id', taskId);
      form.append('status_id', newStatusId);

      const res = await fetch('task_move.php', { method:'POST', body: form });
      const json = await res.json().catch(()=>null);
      if (!res.ok || !json || !json.ok) {
        alert('Error moviendo tarea: ' + (json?.error || res.status));
        // volver al origen
        evt.from.insertBefore(item, evt.from.children[evt.oldIndex] || null);
      }
    }
  });
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
PHP

# ---------- task_move.php (endpoint kanban) ----------
sudo tee "$PUB/task_move.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
require_post();

$taskId = (int)($_POST['task_id'] ?? 0);
$statusId = (int)($_POST['status_id'] ?? 0);

if ($taskId <= 0 || $statusId <= 0) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'Bad params']);
  exit;
}

try {
  // valida status activo
  $st = db()->prepare("SELECT id FROM task_statuses WHERE id=? AND is_active=1");
  $st->execute([$statusId]);
  if (!$st->fetch()) throw new Exception("Estado inválido");

  db()->prepare("UPDATE tasks SET status_id=?, updated_at=? WHERE id=?")
    ->execute([$statusId, nowUtc(), $taskId]);

  echo json_encode(['ok'=>true]);
} catch(Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
PHP

# ---------- telegram_webhook.php (compat con status_id/priority_id) ----------
sudo tee "$PUB/telegram_webhook.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/telegram.php';

$cfg = require __DIR__ . '/../config.php';

// Verifica secret token del webhook
$secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!empty($cfg['telegram']['webhook_secret']) && $secret !== $cfg['telegram']['webhook_secret']) {
  http_response_code(401);
  exit("Unauthorized");
}

$raw = file_get_contents('php://input');
$update = json_decode($raw, true);
if (!is_array($update)) { http_response_code(400); exit("Bad JSON"); }

$message = $update['message'] ?? $update['edited_message'] ?? null;
if (!$message) { echo "OK"; exit; }

$chatId = (int)($message['chat']['id'] ?? 0);
$text   = trim((string)($message['text'] ?? ''));
$tgUser = $message['from'] ?? [];
$tgUsername = $tgUser['username'] ?? null;

if ($chatId === 0 || $text === '') { echo "OK"; exit; }

function reply(int $chatId, string $text): void {
  tg_send_message($chatId, $text, null, 'bot_reply');
}

function parse_kv_pipe(string $s): array {
  $parts = array_map('trim', explode('|', $s));
  $first = array_shift($parts);
  $kv = ['_first' => trim((string)$first)];
  foreach ($parts as $p) {
    if ($p === '') continue;
    if (strpos($p, '=') !== false) {
      [$k,$v] = array_map('trim', explode('=', $p, 2));
      $kv[mb_strtolower($k)] = $v;
    } elseif (strpos($p, ':') !== false) {
      [$k,$v] = array_map('trim', explode(':', $p, 2));
      $kv[mb_strtolower($k)] = $v;
    }
  }
  return $kv;
}

function status_id_by_code(string $code): int {
  $st = db()->prepare("SELECT id FROM task_statuses WHERE code=? AND is_active=1 LIMIT 1");
  $st->execute([$code]);
  return (int)($st->fetch()['id'] ?? 0);
}

function priority_id_by_code(string $code): int {
  $st = db()->prepare("SELECT id FROM task_priorities WHERE code=? AND is_active=1 LIMIT 1");
  $st->execute([$code]);
  return (int)($st->fetch()['id'] ?? 0);
}

$cmd = $text; $args = '';
if (preg_match('~^/(\S+)(?:\s+(.*))?$~u', $text, $m)) {
  $cmd = mb_strtolower($m[1]);
  $args = trim($m[2] ?? '');
} else {
  echo "OK"; exit;
}

$linkedUser = tg_find_user_by_chat($chatId);

if ($cmd === 'start' || $cmd === 'help') {
  reply($chatId,
"🤖 <b>TareasIT Bot</b>

<b>/vincular CODIGO</b>
<b>/tarea Título | desc=... | due=YYYY-MM-DD | prio=normal|high | estado=todo|doing|blocked|done | proyecto=ID(opc) | asignar=@Nombre(opc) | sector=Nombre(opc)</b>
<b>/editar ID | titulo=... | desc=... | estado=todo|doing|blocked|done | due=YYYY-MM-DD | prio=...</b>
<b>/estado ID done</b>
<b>/listar</b>
");
  echo "OK"; exit;
}

if ($cmd === 'vincular') {
  if ($args === '') { reply($chatId, "Uso: /vincular CODIGO"); echo "OK"; exit; }
  $code = strtoupper(preg_replace('~\s+~', '', $args));
  $st = db()->prepare("SELECT * FROM telegram_link_codes WHERE code=? AND used_at IS NULL AND expires_at > ? LIMIT 1");
  $st->execute([$code, nowUtc()]);
  $row = $st->fetch();
  if (!$row) { reply($chatId, "Código inválido o vencido."); echo "OK"; exit; }

  db()->prepare("UPDATE users SET telegram_chat_id=?, telegram_username=?, updated_at=? WHERE id=?")
     ->execute([$chatId, $tgUsername, nowUtc(), (int)$row['user_id']]);
  db()->prepare("UPDATE telegram_link_codes SET used_at=? WHERE id=?")
     ->execute([nowUtc(), (int)$row['id']]);

  reply($chatId, "✅ Vinculación completa.");
  echo "OK"; exit;
}

if (!$linkedUser) {
  reply($chatId, "No estás vinculado. En el panel genera un código y envía: /vincular CODIGO");
  echo "OK"; exit;
}

$userId = (int)$linkedUser['id'];

if ($cmd === 'listar') {
  $st = db()->prepare("
    SELECT t.id,t.title,t.due_date,s.code status_code
    FROM tasks t
    JOIN task_statuses s ON s.id=t.status_id
    WHERE t.assigned_user_id=? AND s.code IN('todo','doing','blocked')
    ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
    LIMIT 30
  ");
  $st->execute([$userId]);
  $rows = $st->fetchAll();
  if (!$rows) { reply($chatId, "No tienes tareas abiertas asignadas."); echo "OK"; exit; }

  $lines = ["📋 <b>Tus tareas abiertas</b>"];
  foreach ($rows as $r) {
    $due = $r['due_date'] ? (" • vence ".$r['due_date']) : "";
    $lines[] = "• <code>{$r['id']}</code> [{$r['status_code']}] {$r['title']}{$due}";
  }
  reply($chatId, implode("\n", $lines));
  echo "OK"; exit;
}

if ($cmd === 'tarea') {
  if ($args === '') { reply($chatId, "Uso: /tarea Título | desc=... | due=YYYY-MM-DD | prio=high | estado=todo | proyecto=ID | asignar=@Nombre | sector=Nombre"); echo "OK"; exit; }

  $kv = parse_kv_pipe($args);
  $title = $kv['_first'] ?? '';
  if ($title === '') { reply($chatId, "Falta el título."); echo "OK"; exit; }

  $desc = $kv['desc'] ?? $kv['descripcion'] ?? null;
  $due  = $kv['due'] ?? $kv['vence'] ?? null;

  $prioCode = (string)($kv['prio'] ?? $kv['prioridad'] ?? 'normal');
  $statusCode = (string)($kv['estado'] ?? 'todo');

  $priorityId = priority_id_by_code($prioCode);
  if ($priorityId <= 0) $priorityId = priority_id_by_code('normal');

  $statusId = status_id_by_code($statusCode);
  if ($statusId <= 0) $statusId = status_id_by_code('todo');

  $projectId = isset($kv['proyecto']) ? (int)$kv['proyecto'] : null;

  $assignedUserId = null;
  if (!empty($kv['asignar'])) {
    $name = ltrim(trim((string)$kv['asignar']), '@');
    $st = db()->prepare("SELECT id FROM users WHERE name LIKE ? AND is_active=1 ORDER BY name LIMIT 1");
    $st->execute([$name.'%']);
    $urow = $st->fetch();
    if ($urow) $assignedUserId = (int)$urow['id'];
  }

  $assignedSectorId = null;
  if (!empty($kv['sector'])) {
    $sname = trim((string)$kv['sector']);
    $st = db()->prepare("SELECT id FROM sectors WHERE name=? LIMIT 1");
    $st->execute([$sname]);
    $srow = $st->fetch();
    if ($srow) $assignedSectorId = (int)$srow['id'];
  }

  db()->prepare("INSERT INTO tasks(title,description,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,status_id,priority_id,created_at)
                 VALUES(?,?,?,?,?,?,?,?,?,?)")
    ->execute([$title,$desc,$due ?: null,$projectId ?: null,$userId,$assignedUserId,$assignedSectorId,$statusId,$priorityId,nowUtc()]);
  $taskId = (int)db()->lastInsertId();

  reply($chatId, "✅ Tarea creada: <code>$taskId</code>\n<b>".h($title)."</b>");
  echo "OK"; exit;
}

if ($cmd === 'editar') {
  if ($args === '') { reply($chatId, "Uso: /editar ID | titulo=... | desc=... | estado=done | due=YYYY-MM-DD | prio=high"); echo "OK"; exit; }

  $kv = parse_kv_pipe($args);
  $taskId = (int)($kv['_first'] ?? 0);
  if ($taskId <= 0) { reply($chatId, "ID inválido."); echo "OK"; exit; }

  $fields = []; $vals = [];

  if (isset($kv['titulo'])) { $fields[]="title=?"; $vals[]=$kv['titulo']; }
  if (isset($kv['desc']) || isset($kv['descripcion'])) { $fields[]="description=?"; $vals[]=$kv['desc'] ?? $kv['descripcion']; }
  if (isset($kv['due']) || isset($kv['vence'])) { $fields[]="due_date=?"; $vals[]=$kv['due'] ?? $kv['vence']; }

  if (isset($kv['estado'])) {
    $sid = status_id_by_code((string)$kv['estado']);
    if ($sid>0) { $fields[]="status_id=?"; $vals[]=$sid; }
  }
  if (isset($kv['prio']) || isset($kv['prioridad'])) {
    $pid = priority_id_by_code((string)($kv['prio'] ?? $kv['prioridad']));
    if ($pid>0) { $fields[]="priority_id=?"; $vals[]=$pid; }
  }

  if (!$fields) { reply($chatId, "Nada para actualizar."); echo "OK"; exit; }

  $fields[]="updated_at=?";
  $vals[] = nowUtc();
  $vals[] = $taskId;

  db()->prepare("UPDATE tasks SET ".implode(',',$fields)." WHERE id=?")->execute($vals);
  reply($chatId, "✅ Tarea <code>$taskId</code> actualizada.");
  echo "OK"; exit;
}

if ($cmd === 'estado') {
  $parts = preg_split('~\s+~', $args);
  $taskId = (int)($parts[0] ?? 0);
  $code  = (string)($parts[1] ?? '');
  if ($taskId<=0 || $code==='') { reply($chatId, "Uso: /estado ID done|todo|doing|blocked"); echo "OK"; exit; }

  $sid = status_id_by_code($code);
  if ($sid<=0) { reply($chatId, "Estado inválido: $code"); echo "OK"; exit; }

  db()->prepare("UPDATE tasks SET status_id=?, updated_at=? WHERE id=?")->execute([$sid, nowUtc(), $taskId]);
  reply($chatId, "✅ Estado: <code>$taskId</code> → <b>".h($code)."</b>");
  echo "OK"; exit;
}

reply($chatId, "Comando no reconocido. Usa /help");
echo "OK";
PHP

# ---------- cron_reminders.php (join status code) ----------
sudo tee "$PUB/cron_reminders.php" >/dev/null <<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/telegram.php';
require_once __DIR__ . '/../lib/mailer.php';
require_once __DIR__ . '/../lib/utils.php';

$today = gmdate('Y-m-d');

$st = db()->prepare("
  SELECT t.id,t.title,t.due_date,u.id user_id,u.email,u.telegram_chat_id
  FROM tasks t
  JOIN users u ON u.id=t.assigned_user_id
  JOIN task_statuses s ON s.id=t.status_id
  WHERE t.due_date=? AND s.code IN('todo','doing','blocked')
");
$st->execute([$today]);
$rows = $st->fetchAll();

foreach ($rows as $r) {
  $text = "⏰ <b>Recordatorio</b>\nVence hoy: <code>{$r['id']}</code>\n{$r['title']}";
  if (!empty($r['telegram_chat_id'])) tg_send_message((int)$r['telegram_chat_id'], $text, (int)$r['user_id'], 'due_today');
  if (!empty($r['email'])) send_email($r['email'], "Recordatorio: tarea #{$r['id']} vence hoy", nl2br($text), (int)$r['user_id'], 'due_today');
}

echo "OK ".count($rows);
PHP

echo "✅ Pack aplicado. Revisá web y luego (si querés) seteamos webhook Telegram / HTTPS."
