<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/telegram.php';
require_once __DIR__ . '/../lib/mailer.php';

$cfg = require __DIR__ . '/../config.php';

$secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($cfg['telegram']['webhook_secret'] && $secret !== $cfg['telegram']['webhook_secret']) {
  http_response_code(401);
  exit("Unauthorized");
}

$raw = file_get_contents('php://input');
$update = json_decode($raw, true);
if (!is_array($update)) { http_response_code(400); exit("Bad JSON"); }

$message = $update['message'] ?? $update['edited_message'] ?? null;
if (!$message) { echo "OK"; exit; }

$chatId = (int)($message['chat']['id'] ?? 0);
$text   = trim((string)($message['text'] ?? ''));
$tgUser = $message['from'] ?? [];
$tgUsername = $tgUser['username'] ?? null;

if ($chatId === 0 || $text === '') { echo "OK"; exit; }

function reply(int $chatId, string $text): void {
  tg_send_message($chatId, $text, null, 'bot_reply');
}

function parse_kv_pipe(string $s): array {
  $parts = array_map('trim', explode('|', $s));
  $first = array_shift($parts);
  $kv = ['_first' => trim($first)];
  foreach ($parts as $p) {
    if ($p === '') continue;
    if (strpos($p, '=') !== false) {
      [$k,$v] = array_map('trim', explode('=', $p, 2));
      $kv[mb_strtolower($k)] = $v;
    } elseif (strpos($p, ':') !== false) {
      [$k,$v] = array_map('trim', explode(':', $p, 2));
      $kv[mb_strtolower($k)] = $v;
    }
  }
  return $kv;
}

$cmd = $text;
$args = '';
if (preg_match('~^/(\S+)(?:\s+(.*))?$~u', $text, $m)) {
  $cmd = mb_strtolower($m[1]);
  $args = trim($m[2] ?? '');
} else {
  echo "OK"; exit;
}

$linkedUser = tg_find_user_by_chat($chatId);

if ($cmd === 'start' || $cmd === 'help') {
  reply($chatId,
"🤖 <b>TareasIT Bot</b>

<b>/vincular CODIGO</b>
<b>/tarea Título | desc=... | due=YYYY-MM-DD | prio=normal|high | proyecto=ID(opc) | asignar=@Nombre(opc) | sector=Nombre(opc)</b>
<b>/editar ID | titulo=... | desc=... | estado=todo|doing|blocked|done | due=YYYY-MM-DD | prio=...</b>
<b>/estado ID done</b>
<b>/proyecto Nombre | desc=... | sector=Nombre(opc)</b>
<b>/listar</b>
");
  echo "OK"; exit;
}

if ($cmd === 'vincular') {
  if ($args === '') { reply($chatId, "Uso: /vincular CODIGO"); echo "OK"; exit; }
  $code = strtoupper(preg_replace('~\s+~', '', $args));
  $st = db()->prepare("SELECT * FROM telegram_link_codes WHERE code=? AND used_at IS NULL AND expires_at > ? LIMIT 1");
  $st->execute([$code, nowUtc()]);
  $row = $st->fetch();
  if (!$row) { reply($chatId, "Código inválido o vencido."); echo "OK"; exit; }

  db()->prepare("UPDATE users SET telegram_chat_id=?, telegram_username=?, updated_at=? WHERE id=?")
     ->execute([$chatId, $tgUsername, nowUtc(), (int)$row['user_id']]);
  db()->prepare("UPDATE telegram_link_codes SET used_at=? WHERE id=?")
     ->execute([nowUtc(), (int)$row['id']]);

  reply($chatId, "✅ Vinculación completa.");
  echo "OK"; exit;
}

if (!$linkedUser) {
  reply($chatId, "No estás vinculado. En el panel genera un código y envía: /vincular CODIGO");
  echo "OK"; exit;
}

$userId = (int)$linkedUser['id'];

if ($cmd === 'listar') {
  $st = db()->prepare("SELECT id,title,status,due_date FROM tasks
                       WHERE assigned_user_id=? AND status IN('todo','doing','blocked')
                       ORDER BY (due_date IS NULL), due_date ASC, created_at DESC
                       LIMIT 30");
  $st->execute([$userId]);
  $rows = $st->fetchAll();
  if (!$rows) { reply($chatId, "No tienes tareas abiertas asignadas."); echo "OK"; exit; }

  $lines = ["📋 <b>Tus tareas abiertas</b>"];
  foreach ($rows as $r) {
    $due = $r['due_date'] ? (" • vence ".$r['due_date']) : "";
    $lines[] = "• <code>{$r['id']}</code> [{$r['status']}] {$r['title']}{$due}";
  }
  reply($chatId, implode("\n", $lines));
  echo "OK"; exit;
}

if ($cmd === 'tarea') {
  if ($args === '') { reply($chatId, "Uso: /tarea Título | desc=... | due=YYYY-MM-DD | prio=high | proyecto=ID | asignar=@Nombre | sector=Nombre"); echo "OK"; exit; }

  $kv = parse_kv_pipe($args);
  $title = $kv['_first'] ?? '';
  if ($title === '') { reply($chatId, "Falta el título."); echo "OK"; exit; }

  $desc = $kv['desc'] ?? $kv['descripcion'] ?? null;
  $due  = $kv['due'] ?? $kv['vence'] ?? null;
  $prio = $kv['prio'] ?? $kv['prioridad'] ?? 'normal';
  $projectId = isset($kv['proyecto']) ? (int)$kv['proyecto'] : null;

  $assignedUserId = null;
  if (!empty($kv['asignar'])) {
    $name = ltrim(trim((string)$kv['asignar']), '@');
    $st = db()->prepare("SELECT id FROM users WHERE name LIKE ? AND is_active=1 ORDER BY name LIMIT 1");
    $st->execute([$name.'%']);
    $urow = $st->fetch();
    if ($urow) $assignedUserId = (int)$urow['id'];
  }

  $assignedSectorId = null;
  if (!empty($kv['sector'])) {
    $sname = trim((string)$kv['sector']);
    $st = db()->prepare("SELECT id FROM sectors WHERE name=? LIMIT 1");
    $st->execute([$sname]);
    $srow = $st->fetch();
    if ($srow) $assignedSectorId = (int)$srow['id'];
  }

  db()->prepare("INSERT INTO tasks(title,description,status,priority,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,created_at)
                 VALUES(?,?,?,?,?,?,?,?,?,?)")
    ->execute([$title,$desc,'todo',$prio,$due ?: null,$projectId ?: null,$userId,$assignedUserId,$assignedSectorId,nowUtc()]);
  $taskId = (int)db()->lastInsertId();

  reply($chatId, "✅ Tarea creada: <code>$taskId</code>\n<b>".h($title)."</b>");
  echo "OK"; exit;
}

if ($cmd === 'editar') {
  if ($args === '') { reply($chatId, "Uso: /editar ID | titulo=... | desc=... | estado=done | due=YYYY-MM-DD | prio=high"); echo "OK"; exit; }
  $kv = parse_kv_pipe($args);
  $taskId = (int)($kv['_first'] ?? 0);
  if ($taskId <= 0) { reply($chatId, "ID inválido."); echo "OK"; exit; }

  $fields = []; $vals = [];
  if (isset($kv['titulo'])) { $fields[]="title=?"; $vals[]=$kv['titulo']; }
  if (isset($kv['desc']) || isset($kv['descripcion'])) { $fields[]="description=?"; $vals[]=$kv['desc'] ?? $kv['descripcion']; }
  if (isset($kv['estado'])) { $fields[]="status=?"; $vals[]=$kv['estado']; }
  if (isset($kv['due']) || isset($kv['vence'])) { $fields[]="due_date=?"; $vals[]=$kv['due'] ?? $kv['vence']; }
  if (isset($kv['prio']) || isset($kv['prioridad'])) { $fields[]="priority=?"; $vals[]=$kv['prio'] ?? $kv['prioridad']; }

  if (!$fields) { reply($chatId, "Nada para actualizar."); echo "OK"; exit; }

  $fields[]="updated_at=?";
  $vals[] = nowUtc();
  $vals[] = $taskId;

  db()->prepare("UPDATE tasks SET ".implode(',',$fields)." WHERE id=?")->execute($vals);
  reply($chatId, "✅ Tarea <code>$taskId</code> actualizada.");
  echo "OK"; exit;
}

if ($cmd === 'estado') {
  $parts = preg_split('~\s+~', $args);
  $taskId = (int)($parts[0] ?? 0);
  $newSt  = (string)($parts[1] ?? '');
  if ($taskId<=0 || $newSt==='') { reply($chatId, "Uso: /estado ID done|todo|doing|blocked"); echo "OK"; exit; }
  db()->prepare("UPDATE tasks SET status=?, updated_at=? WHERE id=?")->execute([$newSt, nowUtc(), $taskId]);
  reply($chatId, "✅ Estado: <code>$taskId</code> → <b>".h($newSt)."</b>");
  echo "OK"; exit;
}

if ($cmd === 'proyecto') {
  if ($args === '') { reply($chatId, "Uso: /proyecto Nombre | desc=... | sector=Nombre"); echo "OK"; exit; }
  $kv = parse_kv_pipe($args);
  $name = $kv['_first'] ?? '';
  if ($name === '') { reply($chatId, "Falta el nombre."); echo "OK"; exit; }

  $desc = $kv['desc'] ?? $kv['descripcion'] ?? null;
  $sectorId = null;
  if (!empty($kv['sector'])) {
    $st = db()->prepare("SELECT id FROM sectors WHERE name=? LIMIT 1");
    $st->execute([trim((string)$kv['sector'])]);
    $s = $st->fetch();
    if ($s) $sectorId = (int)$s['id'];
  }

  db()->prepare("INSERT INTO projects(name,description,status,owner_user_id,sector_id,created_at)
                 VALUES(?,?,?,?,?,?)")
    ->execute([$name,$desc,'active',$userId,$sectorId,nowUtc()]);
  $pid = (int)db()->lastInsertId();

  reply($chatId, "✅ Proyecto creado: <code>$pid</code>\n<b>".h($name)."</b>");
  echo "OK"; exit;
}

reply($chatId, "Comando no reconocido. Usa /help");
echo "OK";
