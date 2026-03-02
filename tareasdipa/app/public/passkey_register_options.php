<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/passkeys.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use lbuchs\WebAuthn\Binary\ByteBuffer;

$u = auth_require_login();

$rpId = passkeys_rp_id();
$rpName = passkeys_rp_name();
$origin = passkeys_origin();

if ($rpId === '' || $rpName === '' || $origin === '') {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'Config passkeys incompleta (rp_id/rp_name/origin)']);
  exit;
}

$webauthn = new \lbuchs\WebAuthn\WebAuthn($rpName, $rpId, $origin);

// Excluir credenciales del usuario
$st = db()->prepare("SELECT credential_id FROM user_passkeys WHERE user_id=?");
$st->execute([(int)$u['id']]);
$exclude = [];
foreach ($st->fetchAll() as $r) $exclude[] = $r['credential_id'];

$createArgs = $webauthn->getCreateArgs(
  (string)$u['id'],
  (string)$u['email'],
  (string)$u['name'],
  60,
  true,
  true,
  $exclude
);

$pub = $createArgs->publicKey ?? null;
if (!$pub) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'No publicKey in getCreateArgs']);
  exit;
}

// challenge -> base64url
if ($pub->challenge instanceof ByteBuffer) {
  $pub->challenge = $pub->challenge->getBase64Url();
} elseif (!is_string($pub->challenge ?? null)) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'Invalid challenge type']);
  exit;
}

// user.id -> base64url (para JS)
if (isset($pub->user->id) && $pub->user->id instanceof ByteBuffer) {
  $pub->user->id = $pub->user->id->getBase64Url();
}

// excludeCredentials ids -> base64url
if (!empty($pub->excludeCredentials) && is_array($pub->excludeCredentials)) {
  foreach ($pub->excludeCredentials as $c) {
    if (isset($c->id) && $c->id instanceof ByteBuffer) {
      $c->id = $c->id->getBase64Url();
    }
  }
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['webauthn_register_challenge'] = (string)$pub->challenge;

echo json_encode($createArgs);
