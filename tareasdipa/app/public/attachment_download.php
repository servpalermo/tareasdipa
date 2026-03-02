<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

auth_require_login();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); exit("Bad request"); }

$st = db()->prepare("
  SELECT a.*, t.id task_id
  FROM task_attachments a
  JOIN tasks t ON t.id=a.task_id
  WHERE a.id=?
");
$st->execute([$id]);
$a = $st->fetch();
if (!$a) { http_response_code(404); exit("No encontrado"); }

$uploadsDir = realpath(__DIR__ . '/../../uploads');
$filePath = $uploadsDir . DIRECTORY_SEPARATOR . $a['stored_name'];

if (!$uploadsDir || !is_file($filePath)) { http_response_code(404); exit("Archivo no encontrado"); }

// Headers
$mime = $a['mime_type'] ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($filePath));
header('X-Content-Type-Options: nosniff');

// Forzar descarga (cambia a inline si querés previsualizar imágenes/pdf)
$downloadName = preg_replace('~[^\w\.\-\s\(\)\[\]]+~u', '_', (string)$a['original_name']);
header('Content-Disposition: attachment; filename="' . $downloadName . '"');

readfile($filePath);
exit;
