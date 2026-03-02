<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/audit.php';

$u = auth_require_login();
require_post();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit("Bad request"); }

$st = db()->prepare("SELECT * FROM task_attachments WHERE id=?");
$st->execute([$id]);
$a = $st->fetch();
if (!$a) { http_response_code(404); exit("No encontrado"); }

$can = (($u['role'] ?? '') === 'admin') || ((int)($a['uploaded_by_user_id'] ?? 0) === (int)$u['id']);
if (!$can) { http_response_code(403); exit("Forbidden"); }

$uploadsDir = realpath(__DIR__ . '/../../uploads');
$filePath = $uploadsDir ? ($uploadsDir . DIRECTORY_SEPARATOR . $a['stored_name']) : null;

try {
  db()->beginTransaction();
  db()->prepare("DELETE FROM task_attachments WHERE id=?")->execute([$id]);
  task_log((int)$a['task_id'], (int)$u['id'], 'attachment_delete', (string)$a['original_name'], null);
  db()->commit();
} catch(Throwable $e) {
  if (db()->inTransaction()) db()->rollBack();
  http_response_code(500); exit("DB error");
}

if ($filePath && is_file($filePath)) @unlink($filePath);

redirect("task_edit.php?id=".(int)$a['task_id']."&ok=1#attachments");
