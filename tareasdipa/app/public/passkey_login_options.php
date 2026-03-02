<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/passkeys.php';
require_once __DIR__ . '/../../vendor/autoload.php';

$rpId = passkeys_rp_id();
$rpName = passkeys_rp_name();
$origin = passkeys_origin();

$webauthn = new \lbuchs\WebAuthn\WebAuthn($rpName, $rpId, $origin);

$rows = db()->query("SELECT credential_id FROM user_passkeys ORDER BY id DESC LIMIT 200")->fetchAll();
$allow = [];
foreach ($rows as $r) $allow[] = $r['credential_id'];

$getArgs = $webauthn->getGetArgs($allow, 60, true);

$challenge = $getArgs->publicKey->challenge ?? '';
if ($challenge === '') {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'No challenge from WebAuthn getGetArgs']);
  exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION['webauthn_login_challenge'] = $challenge;

echo json_encode($getArgs);
