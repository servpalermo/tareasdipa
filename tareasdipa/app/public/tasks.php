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
  SELECT t.id,t.title,t.due_date,t.created_at,t.updated_at,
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
    <th>ID</th><th>Título</th><th>Proyecto</th><th>Asignado</th><th>Estado</th><th>Prioridad</th><th>Vence</th><th>Creada</th><th>Actualizada</th><th></th>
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
        <td class="text-mono small"><?=h((string)$r['created_at'])?></td>
        <td class="text-mono small"><?=h((string)($r['updated_at'] ?? '—'))?></td>
        <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="task_edit.php?id=<?=$r['id']?>">Editar</a></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
