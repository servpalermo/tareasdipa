<?php
declare(strict_types=1);
ini_set('log_errors', '1');
ini_set('error_log', '/tmp/tareasdipa_php.log');
error_log("task_edit.php start OK id=" . ($_GET['id'] ?? ''));

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/telegram.php';
require_once __DIR__ . '/../lib/mailer.php';
require_once __DIR__ . '/../lib/audit.php';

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
    if (!empty($t['telegram_chat_id'])) tg_send_message((int)$t['telegram_chat_id'], $text, null, (int)$t['id'], 'task_sector_assigned');
    if (!empty($t['email'])) send_email($t['email'], "Tarea #$taskId asignada a tu sector", nl2br($text), (int)$t['id'], 'task_sector_assigned');
  }
}

// -------------------- POST (guardar / comentar / adjuntar) --------------------
if ($_SERVER['REQUEST_METHOD']==='POST') {
  try {
    // 1) comentar
    if (isset($_POST['action']) && $_POST['action'] === 'comment') {
      if (!$id) throw new Exception("Primero guardá la tarea para comentar.");
      $comment = trim((string)($_POST['comment'] ?? ''));
      if ($comment === '') throw new Exception("El comentario no puede estar vacío.");

      db()->beginTransaction();
      db()->prepare("INSERT INTO task_comments(task_id,user_id,comment,created_at) VALUES(?,?,?,?)")
        ->execute([$id, (int)$u['id'], $comment, nowUtc()]);
      task_log($id, (int)$u['id'], 'comment', null, mb_substr($comment, 0, 200));
      db()->commit();

      redirect("task_edit.php?id=$id&ok=1#comments");
    }

    // 2) subir adjuntos
    if (isset($_POST['action']) && $_POST['action'] === 'upload') {
      if (!$id) throw new Exception("Primero guardá la tarea para adjuntar archivos.");
      if (empty($_FILES['files']) || !is_array($_FILES['files']['name'])) throw new Exception("No se recibieron archivos.");

      $uploadsDir = realpath(__DIR__ . "/../../uploads");
      if (!$uploadsDir) throw new Exception("Uploads dir no existe.");

      $allowedExt = ["jpg","jpeg","png","gif","webp","pdf","txt","log","doc","docx","xls","xlsx","zip","rar","7z","csv"];
      $maxBytes = 20 * 1024 * 1024; // 20MB por archivo

      db()->beginTransaction();
      $ins = db()->prepare("INSERT INTO task_attachments(task_id,uploaded_by_user_id,original_name,stored_name,mime_type,size_bytes,created_at)
                            VALUES(?,?,?,?,?,?,?)");

      $count = count($_FILES['files']['name']);
      for ($i=0; $i<$count; $i++) {
        $name = (string)$_FILES['files']['name'][$i];
        $tmp  = (string)$_FILES['files']['tmp_name'][$i];
        $errU = (int)($_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        $size = (int)($_FILES['files']['size'][$i] ?? 0);

        if ($errU === UPLOAD_ERR_NO_FILE) continue;
        if ($errU !== UPLOAD_ERR_OK) throw new Exception("Error subiendo: $name (code $errU)");
        if ($size <= 0) throw new Exception("Archivo vacío: $name");
        if ($size > $maxBytes) throw new Exception("Archivo muy grande (max 20MB): $name");
        if (!is_uploaded_file($tmp)) throw new Exception("Upload inválido: $name");

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext === '') $ext = 'bin';
        if (!in_array($ext, $allowedExt, true)) throw new Exception("Extensión no permitida: .$ext");

        $stored = bin2hex(random_bytes(16)) . ".$ext";
        $dest = $uploadsDir . DIRECTORY_SEPARATOR . $stored;

        $mime = null;
        if (function_exists("finfo_open")) {
          $fi = finfo_open(FILEINFO_MIME_TYPE);
          if ($fi) { $mime = finfo_file($fi, $tmp) ?: null; finfo_close($fi); }
        }

        if (!move_uploaded_file($tmp, $dest)) throw new Exception("No se pudo guardar: $name");
        @chmod($dest, 0640);

        $ins->execute([$id,(int)$u['id'],$name,$stored,$mime,$size,nowUtc()]);
        task_log($id, (int)$u['id'], "attachment_add", null, $name);
      }

      db()->commit();
      redirect("task_edit.php?id=$id&ok=1#attachments");
    }

    // 3) guardar tarea
    $title = trim((string)($_POST['title'] ?? ''));
    $desc  = trim((string)($_POST['description'] ?? ''));
    $due   = (($_POST['due_date'] ?? '') !== '') ? (string)$_POST['due_date'] : null;

    $project_id = (($_POST['project_id'] ?? '') !== '') ? (int)$_POST['project_id'] : null;
    $assigned_user_id = (($_POST['assigned_user_id'] ?? '') !== '') ? (int)$_POST['assigned_user_id'] : null;
    $assigned_sector_id = (($_POST['assigned_sector_id'] ?? '') !== '') ? (int)$_POST['assigned_sector_id'] : null;

    $status_id = (int)($_POST['status_id'] ?? 0);
    $priority_id = (int)($_POST['priority_id'] ?? 0);

    if ($title === '') throw new Exception("El título es obligatorio.");
    if ($status_id <= 0) throw new Exception("Estado inválido.");
    if ($priority_id <= 0) throw new Exception("Prioridad inválida.");

    db()->beginTransaction();

    if ($id) {
      $st = db()->prepare("SELECT status_id,priority_id,assigned_user_id,assigned_sector_id,due_date,title FROM tasks WHERE id=?");
      $st->execute([$id]);
      $old = $st->fetch() ?: [];

      db()->prepare("UPDATE tasks
        SET title=?, description=?, due_date=?, project_id=?, assigned_user_id=?, assigned_sector_id=?, status_id=?, priority_id=?, updated_at=?
        WHERE id=?")
        ->execute([$title,$desc,$due,$project_id,$assigned_user_id,$assigned_sector_id,$status_id,$priority_id,nowUtc(),$id]);

      if ((int)($old['status_id'] ?? 0) !== $status_id) task_log($id,(int)$u['id'],'status_change',task_label_status((int)($old['status_id'] ?? 0)),task_label_status($status_id));
      if ((int)($old['priority_id'] ?? 0) !== $priority_id) task_log($id,(int)$u['id'],'priority_change',task_label_priority((int)($old['priority_id'] ?? 0)),task_label_priority($priority_id));
      if ((int)($old['assigned_user_id'] ?? 0) !== (int)($assigned_user_id ?? 0)) task_log($id,(int)$u['id'],'assign_user',task_label_user((int)($old['assigned_user_id'] ?? 0)),task_label_user($assigned_user_id));
      if ((int)($old['assigned_sector_id'] ?? 0) !== (int)($assigned_sector_id ?? 0)) task_log($id,(int)$u['id'],'assign_sector',task_label_sector((int)($old['assigned_sector_id'] ?? 0)),task_label_sector($assigned_sector_id));
      if (($old['due_date'] ?? null) !== $due) task_log($id,(int)$u['id'],'due_change',(string)($old['due_date'] ?? '—'),(string)($due ?? '—'));
      if (($old['title'] ?? '') !== $title) task_log($id,(int)$u['id'],'title_change',(string)($old['title'] ?? ''),$title);

    } else {
      db()->prepare("INSERT INTO tasks(title,description,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,status_id,priority_id,created_at)
                     VALUES(?,?,?,?,?,?,?,?,?,?)")
        ->execute([$title,$desc,$due,$project_id,(int)$u['id'],$assigned_user_id,$assigned_sector_id,$status_id,$priority_id,nowUtc()]);
      $id = (int)db()->lastInsertId();
      task_log($id, (int)$u['id'], 'create', null, $title);
    }

    $st = db()->prepare("SELECT label FROM task_statuses WHERE id=?");
    $st->execute([$status_id]);
    $statusLabel = (string)($st->fetch()['label'] ?? 'Estado');

    db()->commit();

    if ($assigned_user_id) notify_user_assignment($id, $title, $statusLabel, $due, $assigned_user_id);
    if ($assigned_sector_id) notify_sector_assignment($id, $title, $statusLabel, $due, $assigned_sector_id);

    redirect("task_edit.php?id=".$id."&ok=1");
  } catch(Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    $err="Error: ".$e->getMessage();
  }
}

if (isset($_GET['ok'])) $msg = "Guardado.";

if ($id) {
  $st = db()->prepare("SELECT * FROM tasks WHERE id=?");
  $st->execute([$id]);
  $task = $st->fetch() ?: $task;
}

$comments = [];
$history = [];
$atts = [];
if ($id) {
  $st = db()->prepare("SELECT c.*, u.name user_name FROM task_comments c JOIN users u ON u.id=c.user_id WHERE c.task_id=? ORDER BY c.created_at DESC LIMIT 200");
  $st->execute([$id]);
  $comments = $st->fetchAll();

  $st = db()->prepare("SELECT h.*, u.name by_name FROM task_history h LEFT JOIN users u ON u.id=h.by_user_id WHERE h.task_id=? ORDER BY h.created_at DESC LIMIT 300");
  $st->execute([$id]);
  $history = $st->fetchAll();

  // Si todavía no creaste la tabla task_attachments, esto tira error => creala con el SQL.
  $st = db()->prepare("SELECT a.*, u.name uploader FROM task_attachments a LEFT JOIN users u ON u.id=a.uploaded_by_user_id WHERE a.task_id=? ORDER BY a.created_at DESC LIMIT 300");
  $st->execute([$id]);
  $atts = $st->fetchAll();
}

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0"><?= $id ? "Editar tarea #".h((string)$id) : "Nueva tarea" ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="tasks.php">Volver</a>
</div>

<?php if($msg): ?><div class="alert alert-success"><?=$msg?></div><?php endif; ?>
<?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>

<?php if($id): ?>
  <div class="small text-muted mb-2">
    Creada: <span class="text-mono"><?=h((string)($task['created_at'] ?? ''))?></span>
    · Actualizada: <span class="text-mono"><?=h((string)($task['updated_at'] ?? '—'))?></span>
  </div>
<?php endif; ?>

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
            <option value="<?=$p['id']?>" <?=((int)($task['project_id'] ?? 0) === (int)$p['id'] ? 'selected' : '')?>>
  <?=h($p['name'])?>
</option>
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

    <div class="d-flex gap-2 flex-wrap">
      <button class="btn btn-primary" type="submit">Guardar</button>
      <a class="btn btn-outline-secondary" href="kanban.php">Ir a Kanban</a>
      <?php if($id): ?><a class="btn btn-outline-secondary" href="#attachments">Adjuntos</a><?php endif; ?>
      <?php if($id): ?><a class="btn btn-outline-secondary" href="#comments">Comentarios</a><?php endif; ?>
      <?php if($id): ?><a class="btn btn-outline-secondary" href="#history">Historial</a><?php endif; ?>
    </div>

    <script>
    (() => {
      const form = document.querySelector('form');
      if (!form) return;
      form.addEventListener('submit', () => {
        const btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; btn.innerText = 'Guardando...'; }
      });
    })();
    </script>

  </div>
</form>

<?php if($id): ?>
  <div class="row g-3 mt-2">

    <div class="col-12" id="attachments">
      <div class="card shadow-sm">
        <div class="card-header bg-white">
          <div class="fw-semibold">Adjuntos</div>
          <div class="text-muted small">Subí fotos, PDFs, planillas, etc.</div>
        </div>
        <div class="card-body">
          <form method="post" enctype="multipart/form-data" class="vstack gap-2 mb-3">
            <input type="hidden" name="action" value="upload">
            <input class="form-control" type="file" name="files[]" multiple>
            <div class="text-muted small">Máx 20MB por archivo. Permitidos: jpg/png/pdf/docx/xlsx/zip/csv...</div>
            <button class="btn btn-primary btn-sm" type="submit">Subir archivos</button>
          </form>

          <?php if(!$atts): ?>
            <div class="text-muted">Sin adjuntos todavía.</div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle">
                <thead><tr><th>Archivo</th><th>Tamaño</th><th>Subido por</th><th>Fecha</th><th></th></tr></thead>
                <tbody>
                <?php foreach($atts as $a): ?>
                  <tr>
                    <td><?=h($a['original_name'])?></td>
                    <td class="text-mono small"><?=h((string)round(((int)$a['size_bytes'])/1024,1))?> KB</td>
                    <td><?=h($a['uploader'] ?? '—')?></td>
                    <td class="text-mono small"><?=h((string)$a['created_at'])?></td>
                    <td class="text-end d-flex gap-1 justify-content-end flex-wrap">
                      <a class="btn btn-outline-secondary btn-sm" target="_blank" href="attachment_view.php?id=<?=$a['id']?>">Ver</a>
                      <a class="btn btn-outline-secondary btn-sm" href="attachment_download.php?id=<?=$a['id']?>">Descargar</a>
                      <?php if((($u['role'] ?? '') === 'admin') || ((int)($a['uploaded_by_user_id'] ?? 0) === (int)$u['id'])): ?>
                        <form method="post" action="attachment_delete.php" onsubmit="return confirm('¿Borrar adjunto?')">
                          <input type="hidden" name="id" value="<?=$a['id']?>">
                          <button class="btn btn-outline-danger btn-sm">Borrar</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6" id="comments">
      <div class="card shadow-sm">
        <div class="card-header bg-white">
          <div class="fw-semibold">Comentarios</div>
          <div class="text-muted small">Se muestran como acordeón</div>
        </div>
        <div class="card-body">
          <form method="post" class="vstack gap-2 mb-3">
            <input type="hidden" name="action" value="comment">
            <textarea class="form-control" name="comment" rows="3" placeholder="Escribí un comentario..." required></textarea>
            <button class="btn btn-primary btn-sm" type="submit">Agregar comentario</button>
          </form>

          <div class="accordion" id="accComments">
            <?php if(!$comments): ?>
              <div class="text-muted">Todavía no hay comentarios.</div>
            <?php endif; ?>

            <?php foreach($comments as $i=>$c): $cid=(int)$c['id']; ?>
              <div class="accordion-item">
                <h2 class="accordion-header" id="cHead<?=$cid?>">
                  <button class="accordion-button <?= $i===0 ? '' : 'collapsed' ?>" type="button"
                          data-bs-toggle="collapse" data-bs-target="#cBody<?=$cid?>">
                    <span class="me-2 fw-semibold"><?=h($c['user_name'])?></span>
                    <span class="text-muted small text-mono"><?=h((string)$c['created_at'])?></span>
                  </button>
                </h2>
                <div id="cBody<?=$cid?>" class="accordion-collapse collapse <?= $i===0 ? 'show' : '' ?>" data-bs-parent="#accComments">
                  <div class="accordion-body"><div style="white-space:pre-wrap"><?=h($c['comment'])?></div></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6" id="history">
      <div class="card shadow-sm">
        <div class="card-header bg-white">
          <div class="fw-semibold">Historial (log)</div>
          <div class="text-muted small">Quién cambió qué y cuándo</div>
        </div>
        <div class="card-body">
          <?php if(!$history): ?>
            <div class="text-muted">Sin eventos todavía.</div>
          <?php else: ?>
            <ul class="list-group list-group-flush">
              <?php foreach($history as $h): ?>
                <li class="list-group-item">
                  <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div>
                      <span class="badge bg-secondary"><?=h($h['event'])?></span>
                      <span class="ms-2"><?=h($h['by_name'] ?? 'sistema')?></span>
                      <?php if($h['from_value'] !== null || $h['to_value'] !== null): ?>
                        <div class="small text-muted mt-1">
                          <?=h((string)($h['from_value'] ?? ''))?> → <?=h((string)($h['to_value'] ?? ''))?>
                        </div>
                      <?php endif; ?>
                    </div>
                    <div class="text-mono small text-muted"><?=h((string)$h['created_at'])?></div>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div>
<?php endif; ?>

<?php include __DIR__ . '/../partials/footer.php'; ?>
