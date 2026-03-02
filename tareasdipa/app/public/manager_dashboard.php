<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
if (!in_array($u['role'] ?? '', ['admin','manager'], true)) { http_response_code(403); exit('Forbidden'); }

// Abiertas por estado
$byStatus = db()->query("
  SELECT s.label, s.code, COUNT(*) c
  FROM tasks t
  JOIN task_statuses s ON s.id=t.status_id
  WHERE s.code IN('todo','doing','blocked')
  GROUP BY s.id
  ORDER BY s.sort, s.id
")->fetchAll();

// Abiertas por sector asignado
$bySector = db()->query("
  SELECT COALESCE(sec.name,'(sin sector)') sector, COUNT(*) c
  FROM tasks t
  JOIN task_statuses s ON s.id=t.status_id
  LEFT JOIN sectors sec ON sec.id=t.assigned_sector_id
  WHERE s.code IN('todo','doing','blocked')
  GROUP BY sec.id
  ORDER BY c DESC
")->fetchAll();

// Top tareas más viejas (aging)
$oldest = db()->query("
  SELECT t.id,t.title,t.created_at, DATEDIFF(UTC_TIMESTAMP(), t.created_at) age_days,
         s.label status_label, u.name assigned_user, sec.name sector_name
  FROM tasks t
  JOIN task_statuses s ON s.id=t.status_id
  LEFT JOIN users u ON u.id=t.assigned_user_id
  LEFT JOIN sectors sec ON sec.id=t.assigned_sector_id
  WHERE s.code IN('todo','doing','blocked')
  ORDER BY t.created_at ASC
  LIMIT 20
")->fetchAll();

// Handoff: última asignación (usuario/sector) y cuánto tiempo pasó
$handoff = db()->query("
  SELECT t.id,t.title,
    MAX(CASE WHEN h.event IN('assign_user','assign_sector') THEN h.created_at ELSE NULL END) last_assign_at,
    TIMESTAMPDIFF(DAY,
      MAX(CASE WHEN h.event IN('assign_user','assign_sector') THEN h.created_at ELSE t.created_at END),
      UTC_TIMESTAMP()
    ) days_since_assign
  FROM tasks t
  LEFT JOIN task_history h ON h.task_id=t.id
  JOIN task_statuses s ON s.id=t.status_id
  WHERE s.code IN('todo','doing','blocked')
  GROUP BY t.id
  ORDER BY days_since_assign DESC
  LIMIT 20
")->fetchAll();

include __DIR__ . '/../partials/header.php';
?>
<h1 class="h4 mb-3">Dashboard (Gerencia)</h1>

<div class="row g-3">
  <div class="col-12 col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">Abiertas por estado</div>
      <div class="card-body">
        <?php foreach($byStatus as $r): ?>
          <div class="d-flex justify-content-between">
            <div><?=h($r['label'])?></div>
            <div class="badge bg-secondary"><?=h((string)$r['c'])?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">Abiertas por sector</div>
      <div class="card-body">
        <?php foreach($bySector as $r): ?>
          <div class="d-flex justify-content-between">
            <div><?=h($r['sector'])?></div>
            <div class="badge bg-secondary"><?=h((string)$r['c'])?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold">Top “aging” (más viejas)</div>
      <div class="card-body small">
        <?php foreach($oldest as $r): ?>
          <div class="mb-2">
            <div class="d-flex justify-content-between gap-2">
              <div class="fw-semibold">
                <a href="task_edit.php?id=<?=$r['id']?>">#<?=h((string)$r['id'])?></a> <?=h($r['title'])?>
              </div>
              <div class="badge bg-danger"><?=h((string)$r['age_days'])?> d</div>
            </div>
            <div class="text-muted">
              <?=h($r['status_label'])?> · <?=h($r['assigned_user'] ?? '—')?> · <?=h($r['sector_name'] ?? '—')?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<div class="card shadow-sm mt-3">
  <div class="card-header bg-white fw-semibold">Demora desde última asignación (handoff)</div>
  <div class="card-body table-responsive">
    <table class="table table-sm align-middle">
      <thead><tr><th>Tarea</th><th>Última asignación</th><th>Días desde asignación</th></tr></thead>
      <tbody>
      <?php foreach($handoff as $r): ?>
        <tr>
          <td><a href="task_edit.php?id=<?=$r['id']?>">#<?=h((string)$r['id'])?></a> <?=h($r['title'])?></td>
          <td class="text-mono small"><?=h((string)($r['last_assign_at'] ?? '—'))?></td>
          <td>
            <?php $d=(int)$r['days_since_assign']; ?>
            <span class="badge <?= $d>=15 ? 'bg-danger' : ($d>=7 ? 'bg-warning text-dark' : 'bg-success') ?>">
              <?=h((string)$d)?> días
            </span>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/../partials/footer.php'; ?>
