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
  if (!empty($r['telegram_chat_id'])) tg_send_message((int), , null, (int), 'due_today');
  if (!empty($r['email'])) send_email($r['email'], "Recordatorio: tarea #{$r['id']} vence hoy", nl2br($text), (int)$r['user_id'], 'due_today');
}

echo "OK ".count($rows);
