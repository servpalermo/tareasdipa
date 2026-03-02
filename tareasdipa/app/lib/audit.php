<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utils.php';

function task_log(int $taskId, ?int $byUserId, string $event, ?string $from=null, ?string $to=null): void {
  db()->prepare("INSERT INTO task_history(task_id,by_user_id,event,from_value,to_value,created_at)
                 VALUES(?,?,?,?,?,?)")
    ->execute([$taskId, $byUserId, $event, $from, $to, nowUtc()]);
}

function task_label_user(?int $id): string {
  if (!$id) return '—';
  $st = db()->prepare("SELECT name FROM users WHERE id=?");
  $st->execute([$id]);
  return (string)($st->fetch()['name'] ?? ('#'.$id));
}

function task_label_sector(?int $id): string {
  if (!$id) return '—';
  $st = db()->prepare("SELECT name FROM sectors WHERE id=?");
  $st->execute([$id]);
  return (string)($st->fetch()['name'] ?? ('#'.$id));
}

function task_label_status(?int $id): string {
  if (!$id) return '—';
  $st = db()->prepare("SELECT label FROM task_statuses WHERE id=?");
  $st->execute([$id]);
  return (string)($st->fetch()['label'] ?? ('#'.$id));
}

function task_label_priority(?int $id): string {
  if (!$id) return '—';
  $st = db()->prepare("SELECT label FROM task_priorities WHERE id=?");
  $st->execute([$id]);
  return (string)($st->fetch()['label'] ?? ('#'.$id));
}
