<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';

auth_require_login();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); exit("Bad request"); }

$st = db()->prepare("SELECT * FROM task_attachments WHERE id=?");
$st->execute([$id]);
$a = $st->fetch();
if (!$a) { http_response_code(404); exit("No encontrado"); }

$uploadsDir = realpath(__DIR__ . '/../../uploads');
$filePath = $uploadsDir . DIRECTORY_SEPARATOR . $a['stored_name'];
if (!$uploadsDir || !is_file($filePath)) { http_response_code(404); exit("Archivo no encontrado"); }

$mime = $a['mime_type'] ?: 'application/octet-stream';

// solo inline para tipos “previewables”
$inlineAllowed = false;
if (str_starts_with($mime, 'image/')) $inlineAllowed = true;
if ($mime === 'application/pdf') $inlineAllowed = true;

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($filePath));
header('X-Content-Type-Options: nosniff');

$disposition = $inlineAllowed ? 'inline' : 'attachment';
$filename = preg_replace('~[^\w\.\-\s\(\)\[\]]+~u', '_', (string)$a['original_name']);
header('Content-Disposition: '.$disposition.'; filename="'.$filename.'"');

readfile($filePath);
exit;
