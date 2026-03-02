<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utils.php';

function send_email(string $to, string $subject, string $html, ?int $userId = null, string $event = 'generic'): bool {
  $cfg = require __DIR__ . '/../config.php';
  $fromEmail = $cfg['mail']['from_email'];
  $fromName  = $cfg['mail']['from_name'];

  $headers  = "MIME-Version: 1.0\r\n";
  $headers .= "Content-type: text/html; charset=UTF-8\r\n";
  $headers .= "From: " . mb_encode_mimeheader($fromName) . " <{$fromEmail}>\r\n";

  $ok = false; $err = null;
  try {
    if (!empty($cfg['mail']['use_mail'])) $ok = mail($to, $subject, $html, $headers);
  } catch (Throwable $e) {
    $ok = false; $err = $e->getMessage();
  }

  $stmt = db()->prepare("INSERT INTO notification_log(type,event,user_id,target,payload,status,error,created_at,sent_at)
                         VALUES('email',?,?,?,?,?,?,?,?)");
  $status = $ok ? 'sent' : 'failed';
  $stmt->execute([
    $event,
    $userId,
    $to,
    json_encode(['subject'=>$subject], JSON_UNESCAPED_UNICODE),
    $status,
    $err,
    nowUtc(),
    $ok ? nowUtc() : null
  ]);

  return $ok;
}
