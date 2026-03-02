<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

auth_require_login();

$statuses = db()->query("SELECT id,code,label FROM task_statuses WHERE is_active=1 ORDER BY sort ASC, id ASC")->fetchAll();

$tasksByStatus = [];
foreach ($statuses as $s) $tasksByStatus[(int)$s['id']] = [];

$st = db()->prepare("
  SELECT t.id,t.title,t.due_date,t.status_id,t.sort_in_status,
         pr.label priority_label,
         p.name project_name
  FROM tasks t
  JOIN task_priorities pr ON pr.id=t.priority_id
  LEFT JOIN projects p ON p.id=t.project_id
  ORDER BY t.status_id ASC, t.sort_in_status ASC, (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
  LIMIT 1000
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
  .kb-wrap{display:flex; gap:12px; overflow:auto; padding-bottom:12px}
  .kb-col{min-width:290px; max-width:340px; flex:0 0 auto}
  .kb-col .card-header{position:sticky; top:0; z-index:2}
  .kb-list{min-height:60px}
  .kb-item{cursor:default}
  .kb-handle{cursor:grab; user-select:none; padding:2px 8px; border-radius:6px; background:#f1f3f5}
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

              <div class="d-flex justify-content-between align-items-start gap-2">
                <div class="fw-semibold"><?=h($t['title'])?></div>
                <div class="d-flex align-items-center gap-2">
                  <span class="kb-handle" title="Arrastrar">☰</span>
                  <span class="text-mono text-muted">#<?=h((string)$t['id'])?></span>
                </div>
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
async function postForm(url, data){
  const form = new FormData();
  for (const [k,v] of Object.entries(data)) form.append(k, v);
  const res = await fetch(url, {method:'POST', body: form});
  const json = await res.json().catch(()=>null);
  if (!res.ok || !json || !json.ok) throw new Error(json?.error || ('HTTP '+res.status));
  return json;
}

document.querySelectorAll('.kb-list').forEach(list => {
  new Sortable(list, {
    group: 'kb',
    animation: 150,

    // ✅ mobile fix: drag solo desde handle
    handle: '.kb-handle',

    // ✅ no interferir con clicks en links/botones
    filter: 'a,button',
    preventOnFilter: false,

    onEnd: async (evt) => {
      const item = evt.item;
      const taskId = item.getAttribute('data-task-id');
      const toList = evt.to;
      const newStatusId = toList.getAttribute('data-status-id');

      try {
        // 1) si cambió columna -> actualizar status y poner al final
        if (evt.from !== evt.to) {
          await postForm('task_move.php', {task_id: taskId, status_id: newStatusId});
        }

        // 2) guardar orden completo de la columna destino
        const ids = [...toList.querySelectorAll('.kb-item')].map(x => x.getAttribute('data-task-id'));
        await postForm('task_reorder.php', {status_id: newStatusId, ids: JSON.stringify(ids)});

      } catch (e) {
        alert('Error: ' + e.message);
        // revertir
        evt.from.insertBefore(item, evt.from.children[evt.oldIndex] || null);
      }
    }
  });
});
</script>

<?php include __DIR__ . '/../partials/footer.php'; ?>
