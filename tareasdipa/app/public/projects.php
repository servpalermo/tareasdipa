<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

auth_require_login();

$rows = db()->query("
  SELECT p.id,p.name,p.created_at,p.updated_at,
         s.label status_label, s.code status_code,
         sec.name sector_name,
         u.name owner_name
  FROM projects p
  LEFT JOIN task_statuses s ON s.id=p.status_id
  LEFT JOIN sectors sec ON sec.id=p.sector_id
  JOIN users u ON u.id=p.owner_user_id
  ORDER BY p.created_at DESC
")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-3">
  <h1 class="h4 m-0">Proyectos</h1>
  <a class="btn btn-primary btn-sm" href="project_edit.php">+ Nuevo</a>
</div>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead>
    <tr>
      <th>ID</th><th>Nombre</th><th>Estado</th><th>Sector</th><th>Owner</th><th>Creado</th><th></th>
    </tr>
  </thead>
  <tbody>
  <?php foreach($rows as $r): ?>
    <tr>
      <td class="text-mono"><?=h((string)$r['id'])?></td>
      <td><?=h($r['name'])?></td>
      <td><span class="badge bg-secondary"><?=h($r['status_label'] ?? '—')?></span></td>
      <td class="text-muted"><?=h($r['sector_name'] ?? '—')?></td>
      <td><?=h($r['owner_name'])?></td>
      <td class="text-mono small"><?=h((string)$r['created_at'])?></td>
      <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="project_edit.php?id=<?=$r['id']?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
