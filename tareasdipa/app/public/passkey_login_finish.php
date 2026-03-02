<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/passkeys.php';
require_once __DIR__ . '/../lib/utils.php';

require_post();

require_once __DIR__ . '/../../vendor/autoload.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$challenge = (string)($_SESSION['webauthn_login_challenge'] ?? '');
if ($challenge === '') { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'No challenge']); exit; }

$rpId = passkeys_rp_id();
$rpName = passkeys_rp_name();
$origin = passkeys_origin();

$webauthn = new \lbuchs\WebAuthn\WebAuthn($rpName, $rpId, $origin);

$clientDataJSON    = (string)($_POST['clientDataJSON'] ?? '');
$authenticatorData = (string)($_POST['authenticatorData'] ?? '');
$signature         = (string)($_POST['signature'] ?? '');
$credentialId      = (string)($_POST['credentialId'] ?? '');
$userHandle        = (string)($_POST['userHandle'] ?? '');

if ($credentialId === '') { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'No credentialId']); exit; }

// en lbuchs, el credentialId llega binario (si lo mandás como base64url desde JS, hay que decodificar)
// nosotros lo vamos a mandar desde JS como base64url, y acá lo decodeamos:
$credIdBin = \lbuchs\WebAuthn\Binary\ByteBuffer::fromBase64Url($credentialId)->getBinaryString();

$cred = passkeys_get_credential($credIdBin);
if (!$cred) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'Credencial no registrada']); exit; }

try {
  $newCounter = $webauthn->processGet(
    $clientDataJSON,
    $authenticatorData,
    $signature,
    $cred['public_key'],
    $challenge,
    (int)$cred['sign_count'],
    $userHandle,
    true
  );

  db()->prepare("UPDATE user_passkeys SET sign_count=?, last_used_at=? WHERE id=?")
    ->execute([(int)$newCounter, nowUtc(), (int)$cred['id']]);

  // login OK
  passkeys_login_user_id((int)$cred['user_id']);

  unset($_SESSION['webauthn_login_challenge']);
  echo json_encode(['ok'=>true,'redirect'=>'index.php']);
} catch(Throwable $e) {
  http_response_code(403);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
