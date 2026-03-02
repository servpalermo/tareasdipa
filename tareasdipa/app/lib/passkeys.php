<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function passkeys_cfg(): array {
  $c = require __DIR__ . '/../config.php';
  return $c['passkeys'] ?? [];
}

function passkeys_rp_id(): string { return (string)(passkeys_cfg()['rp_id'] ?? ''); }
function passkeys_rp_name(): string { return (string)(passkeys_cfg()['rp_name'] ?? ''); }
function passkeys_origin(): string { return (string)(passkeys_cfg()['origin'] ?? ''); }

function passkeys_login_user_id(int $userId): void {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();

  $st = db()->prepare("SELECT * FROM users WHERE id=? AND is_active=1");
  $st->execute([$userId]);
  $u = $st->fetch();
  if (!$u) throw new Exception("Usuario inválido/inactivo");

  $_SESSION['user'] = $u; // ✅ tu auth.php usa $_SESSION['user']
}

function passkeys_get_credential(string $credIdBinary): ?array {
  $st = db()->prepare("SELECT * FROM user_passkeys WHERE credential_id=? LIMIT 1");
  $st->execute([$credIdBinary]);
  $r = $st->fetch();
  return $r ?: null;
}
