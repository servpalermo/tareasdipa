<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
$rows = db()->query("SELECT p.*, s.name sector_name FROM projects p LEFT JOIN sectors s ON s.id=p.sector_id ORDER BY p.created_at DESC LIMIT 200")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 m-0">Proyectos</h1>
  <a class="btn btn-primary btn-sm" href="project_edit.php">+ Nuevo</a>
</div>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr><th>ID</th><th>Nombre</th><th>Estado</th><th>Sector</th><th></th></tr></thead>
  <tbody>
  <?php foreach($rows as $r): ?>
    <tr>
      <td class="text-mono"><?=h((string)$r['id'])?></td>
      <td><?=h($r['name'])?></td>
      <td><span class="badge bg-secondary"><?=h($r['status'])?></span></td>
      <td class="text-muted"><?=h($r['sector_name'] ?? '—')?></td>
      <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="project_edit.php?id=<?=$r['id']?>">Editar</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
