<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

function auth_start_session(): void {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    $cfg = require __DIR__ . '/../config.php';
    session_name($cfg['app']['session_name']);
    session_start();
  }
}

function auth_user(): ?array {
  auth_start_session();
  return $_SESSION['user'] ?? null;
}

function auth_require_login(): array {
  $u = auth_user();
  if (!$u) { header('Location: login.php'); exit; }
  return $u;
}

function auth_login(string $email, string $password): bool {
  auth_start_session();
  $stmt = db()->prepare("SELECT id,name,email,password_hash,role,is_active,telegram_chat_id FROM users WHERE email=? LIMIT 1");
  $stmt->execute([$email]);
  $u = $stmt->fetch();
  if (!$u || (int)$u['is_active'] !== 1) return false;
  if (!password_verify($password, $u['password_hash'])) return false;

  unset($u['password_hash']);
  $_SESSION['user'] = $u;
  return true;
}

function auth_logout(): void {
  auth_start_session();
  $_SESSION = [];
  session_destroy();
}

function auth_is_admin(array $u): bool { return ($u['role'] ?? '') === 'admin'; }
