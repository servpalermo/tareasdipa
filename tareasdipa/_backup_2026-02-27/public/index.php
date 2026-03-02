<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();

$stats = [
  'tasks_open' => (int)db()->query("SELECT COUNT(*) c FROM tasks WHERE status IN ('todo','doing','blocked')")->fetch()['c'],
  'tasks_done' => (int)db()->query("SELECT COUNT(*) c FROM tasks WHERE status='done'")->fetch()['c'],
  'projects'   => (int)db()->query("SELECT COUNT(*) c FROM projects")->fetch()['c'],
];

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
    <div class="text-muted">Tareas abiertas</div><div class="display-6"><?=$stats['tasks_open']?></div>
  </div></div></div>
  <div class="col-12 col-md-4"><div class="card shadow-sm"><div class="card-body">
    <div class="text-muted">Tareas hechas</div><div class="display-6"><?=$stats['tasks_done']?></div>
  </div></div></div>
  <div class="col-12 col-md-4"><div class="card shadow-sm"><div class="card-body">
    <div class="text-muted">Proyectos</div><div class="display-6"><?=$stats['projects']?></div>
  </div></div></div>
</div>

<hr class="my-4">

<?php
$stmt = db()->prepare("SELECT t.*, p.name project_name
                       FROM tasks t
                       LEFT JOIN projects p ON p.id=t.project_id
                       WHERE t.status IN('todo','doing','blocked')
                       ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
                       LIMIT 15");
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
      <td><span class="badge bg-secondary"><?=h($r['status'])?></span></td>
      <td><?=h($r['due_date'] ?? '—')?></td>
      <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="task_edit.php?id=<?=$r['id']?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
