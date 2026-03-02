<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$u = auth_require_login();
require_post();

$taskId = (int)($_POST['task_id'] ?? 0);
$statusId = (int)($_POST['status_id'] ?? 0);

if ($taskId <= 0 || $statusId <= 0) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'Bad params']);
  exit;
}

try {
  // valida status activo
  $st = db()->prepare("SELECT id FROM task_statuses WHERE id=? AND is_active=1");
  $st->execute([$statusId]);
  if (!$st->fetch()) throw new Exception("Estado inválido");

  db()->prepare("UPDATE tasks SET status_id=?, updated_at=? WHERE id=?")
    ->execute([$statusId, nowUtc(), $taskId]);

  echo json_encode(['ok'=>true]);
} catch(Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
