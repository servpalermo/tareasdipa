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
