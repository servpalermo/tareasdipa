<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

auth_require_login();
require_post();

$statusId = (int)($_POST['status_id'] ?? 0);
$idsJson  = (string)($_POST['ids'] ?? '');

$ids = json_decode($idsJson, true);
if ($statusId <= 0 || !is_array($ids)) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>'Bad params']);
  exit;
}

try {
  db()->beginTransaction();

  // Reindex: 10,20,30...
  $pos = 10;
  $upd = db()->prepare("UPDATE tasks SET sort_in_status=? WHERE id=? AND status_id=?");
  foreach ($ids as $id) {
    $tid = (int)$id;
    if ($tid <= 0) continue;
    $upd->execute([$pos, $tid, $statusId]);
    $pos += 10;
  }

  db()->commit();
  echo json_encode(['ok'=>true]);
} catch(Throwable $e) {
  if (db()->inTransaction()) db()->rollBack();
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
