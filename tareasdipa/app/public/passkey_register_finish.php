<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/passkeys.php';
require_once __DIR__ . '/../lib/audit.php';

$u = auth_require_login();
require_post();

require_once __DIR__ . '/../../vendor/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$challenge = (string)($_SESSION['webauthn_register_challenge'] ?? '');
if ($challenge === '') { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'No challenge']); exit; }

$rpId = passkeys_rp_id();
$rpName = passkeys_rp_name();
$origin = passkeys_origin();

$webauthn = new \lbuchs\WebAuthn\WebAuthn($rpName, $rpId, $origin);

$clientDataJSON = (string)($_POST['clientDataJSON'] ?? '');
$attestationObject = (string)($_POST['attestationObject'] ?? '');
$transports = (string)($_POST['transports'] ?? '');

try {
  // processCreate devuelve: credentialId (binary), publicKey (PEM), signCount
  $data = $webauthn->processCreate($clientDataJSON, $attestationObject, $challenge, true);

  db()->prepare("INSERT INTO user_passkeys(user_id, credential_id, public_key, sign_count, transports, created_at)
                 VALUES(?,?,?,?,?,?)")
    ->execute([(int)$u['id'], $data->credentialId, $data->credentialPublicKey, (int)$data->signCount, $transports ?: null, nowUtc()]);

  task_log(0, (int)$u['id'], 'passkey_register', null, 'Passkey registrada'); // si tu task_log requiere task_id>0, sacalo.
  unset($_SESSION['webauthn_register_challenge']);

  echo json_encode(['ok'=>true]);
} catch(Throwable $e) {
  http_response_code(400);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
