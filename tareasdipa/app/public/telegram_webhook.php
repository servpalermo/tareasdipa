<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';
require_once __DIR__ . '/../lib/telegram.php';

$cfg = require __DIR__ . '/../config.php';

// --- Seguridad: secret header del webhook ---
$secret = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!empty($cfg['telegram']['webhook_secret']) && $secret !== $cfg['telegram']['webhook_secret']) {
  http_response_code(401);
  exit("Unauthorized");
}

$raw = file_get_contents('php://input');
$update = json_decode($raw, true);
if (!is_array($update)) { http_response_code(400); exit("Bad JSON"); }

// -------------------- Estado del wizard (DB) --------------------
function state_get(int $chatId): ?array {
  $st = db()->prepare("SELECT chat_id,user_id,state,data FROM telegram_chat_state WHERE chat_id=?");
  $st->execute([$chatId]);
  $r = $st->fetch();
  if (!$r) return null;
  $r['data'] = $r['data'] ? json_decode($r['data'], true) : [];
  if (!is_array($r['data'])) $r['data'] = [];
  return $r;
}
function state_set(int $chatId, ?int $userId, string $state, array $data): void {
  db()->prepare("REPLACE INTO telegram_chat_state(chat_id,user_id,state,data,updated_at) VALUES(?,?,?,?,?)")
    ->execute([$chatId, $userId, $state, json_encode($data, JSON_UNESCAPED_UNICODE), nowUtc()]);
}
function state_clear(int $chatId): void {
  db()->prepare("DELETE FROM telegram_chat_state WHERE chat_id=?")->execute([$chatId]);
}

// -------------------- UI helpers --------------------
function reply(int $chatId, string $text, ?array $markup=null, ?int $userId=null): void {
  tg_send_message($chatId, $text, $markup, $userId, 'bot');
}

function menu_markup(): array {
  return [
    'inline_keyboard' => [
      [ ['text'=>'➕ Crear tarea', 'callback_data'=>'m:create_task'] ],
      [ ['text'=>'📋 Mis tareas abiertas', 'callback_data'=>'m:list_my'] ],
      [ ['text'=>'🔗 Vincular cuenta', 'callback_data'=>'m:link_info'] ],
      [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ],
    ]
  ];
}

function priorities_markup(): array {
  $rows = db()->query("SELECT id,label FROM task_priorities WHERE is_active=1 ORDER BY sort,id")->fetchAll();
  $kb = [];
  foreach ($rows as $r) $kb[] = [ ['text'=>$r['label'], 'callback_data'=>"p:".$r['id']] ];
  $kb[] = [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ];
  return ['inline_keyboard'=>$kb];
}
function statuses_markup(): array {
  $rows = db()->query("SELECT id,label FROM task_statuses WHERE is_active=1 ORDER BY sort,id")->fetchAll();
  $kb = [];
  foreach ($rows as $r) $kb[] = [ ['text'=>$r['label'], 'callback_data'=>"s:".$r['id']] ];
  $kb[] = [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ];
  return ['inline_keyboard'=>$kb];
}
function assign_markup(): array {
  return [
    'inline_keyboard' => [
      [ ['text'=>'👤 Asignarme a mí', 'callback_data'=>"a:me"] ],
      [ ['text'=>'🙅 Sin asignar', 'callback_data'=>"a:none"] ],
      [ ['text'=>'🏢 Asignar a un sector', 'callback_data'=>"a:sector"] ],
      [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ],
    ]
  ];
}
function sectors_markup(): array {
  $rows = db()->query("SELECT id,name FROM sectors ORDER BY name")->fetchAll();
  $kb = [];
  foreach ($rows as $r) $kb[] = [ ['text'=>$r['name'], 'callback_data'=>"sec:".$r['id']] ];
  $kb[] = [ ['text'=>'⬅️ Volver', 'callback_data'=>'m:create_task'] ];
  $kb[] = [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ];
  return ['inline_keyboard'=>$kb];
}

function parse_date_friendly(string $t): ?string {
  $t = mb_strtolower(trim($t));
  if ($t === 'sin' || $t === 'no' || $t === 'ninguna' || $t === '-') return null;
  if ($t === 'hoy') return gmdate('Y-m-d');
  if ($t === 'mañana' || $t === 'manana') return gmdate('Y-m-d', time()+86400);
  if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $t)) return $t;
  return 'INVALID';
}

function wizard_show_confirm(int $chatId, int $linkedUserId, array $w): void {
  $prio = db()->prepare("SELECT label FROM task_priorities WHERE id=?");
  $prio->execute([(int)($w['priority_id'] ?? 0)]);
  $prioLabel = (string)($prio->fetch()['label'] ?? '');

  $sta = db()->prepare("SELECT label FROM task_statuses WHERE id=?");
  $sta->execute([(int)($w['status_id'] ?? 0)]);
  $staLabel = (string)($sta->fetch()['label'] ?? '');

  $assignTxt = "Sin asignar";
  if (!empty($w['assigned_user_id'])) {
    $u = db()->prepare("SELECT name FROM users WHERE id=?");
    $u->execute([(int)$w['assigned_user_id']]);
    $assignTxt = "Usuario: " . (string)($u->fetch()['name'] ?? ('ID '.$w['assigned_user_id']));
  }
  if (!empty($w['assigned_sector_id'])) {
    $s = db()->prepare("SELECT name FROM sectors WHERE id=?");
    $s->execute([(int)$w['assigned_sector_id']]);
    $assignTxt = "Sector: " . (string)($s->fetch()['name'] ?? ('ID '.$w['assigned_sector_id']));
  }

  $txt = "✅ <b>Confirmar tarea</b>\n"
       . "Título: ".h((string)$w['title'])."\n"
       . "Desc: ".h((string)($w['description'] ?? '—'))."\n"
       . "Fecha: ".h((string)($w['due_date'] ?? '—'))."\n"
       . "Prioridad: ".h($prioLabel)."\n"
       . "Estado: ".h($staLabel)."\n"
       . "Asignación: ".h($assignTxt);

  $mk = ['inline_keyboard'=>[
    [ ['text'=>'✅ Crear', 'callback_data'=>'c:create'] ],
    [ ['text'=>'❌ Cancelar', 'callback_data'=>'m:cancel'] ],
  ]];

  reply($chatId, $txt, $mk, $linkedUserId);
}

// -------------------- CALLBACKS (botones) --------------------
$callback = $update['callback_query'] ?? null;
if ($callback) {
  $cbId = (string)($callback['id'] ?? '');
  $chatId = (int)($callback['message']['chat']['id'] ?? 0);
  $data = (string)($callback['data'] ?? '');

  tg_answer_callback_query($cbId);

  if ($chatId === 0) { echo "OK"; exit; }

  if ($data === 'm:cancel') {
    state_clear($chatId);
    reply($chatId, "Cancelado. Escribí /menu para empezar.", menu_markup(), null);
    echo "OK"; exit;
  }

  if ($data === 'm:link_info') {
    reply($chatId, "Para vincular: en la web -> Perfil -> Generar código.\nLuego aquí: /vincular CODIGO", null, null);
    echo "OK"; exit;
  }

  $linked = tg_find_user_by_chat($chatId);
  $linkedUserId = $linked ? (int)$linked['id'] : null;
  if (!$linkedUserId) {
    reply($chatId, "No estás vinculado. En la web generá un código y enviá /vincular CODIGO");
    echo "OK"; exit;
  }

  if ($data === 'm:create_task') {
    state_set($chatId, $linkedUserId, 'create_title', []);
    reply($chatId, "➕ Crear tarea\n\n1/6 Enviá el <b>TÍTULO</b>:", null, $linkedUserId);
    echo "OK"; exit;
  }

  if ($data === 'm:list_my') {
    $st = db()->prepare("
      SELECT t.id,t.title,t.due_date, s.code status_code
      FROM tasks t
      JOIN task_statuses s ON s.id=t.status_id
      WHERE t.assigned_user_id=? AND s.code IN('todo','doing','blocked')
      ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC
      LIMIT 30
    ");
    $st->execute([$linkedUserId]);
    $rows = $st->fetchAll();
    if (!$rows) reply($chatId, "No tenés tareas abiertas asignadas.", menu_markup(), $linkedUserId);
    else {
      $lines = ["📋 <b>Tus tareas abiertas</b>"];
      foreach ($rows as $r) {
        $due = $r['due_date'] ? (" • ".$r['due_date']) : "";
        $lines[] = "• <code>{$r['id']}</code> [{$r['status_code']}] {$r['title']}{$due}";
      }
      reply($chatId, implode("\n", $lines), menu_markup(), $linkedUserId);
    }
    echo "OK"; exit;
  }

  $stState = state_get($chatId);
  if (!$stState) {
    reply($chatId, "Usá /menu para empezar.", menu_markup(), $linkedUserId);
    echo "OK"; exit;
  }
  $w = $stState['data'] ?? [];
  $state = (string)$stState['state'];

  // prioridad
  if (str_starts_with($data, 'p:') && $state === 'create_pick_priority') {
    $pid = (int)substr($data, 2);
    $w['priority_id'] = $pid;
    state_set($chatId, $linkedUserId, 'create_pick_status', $w);
    reply($chatId, "4/6 Elegí el <b>ESTADO</b>:", statuses_markup(), $linkedUserId);
    echo "OK"; exit;
  }

  // estado
  if (str_starts_with($data, 's:') && $state === 'create_pick_status') {
    $sid = (int)substr($data, 2);
    $w['status_id'] = $sid;
    state_set($chatId, $linkedUserId, 'create_assign', $w);
    reply($chatId, "5/6 ¿A quién asigno?", assign_markup(), $linkedUserId);
    echo "OK"; exit;
  }

  // asignación
  if ($data === 'a:me' && $state === 'create_assign') {
    $w['assigned_user_id'] = $linkedUserId;
    $w['assigned_sector_id'] = null;
    state_set($chatId, $linkedUserId, 'create_confirm', $w);
    wizard_show_confirm($chatId, $linkedUserId, $w);
    echo "OK"; exit;
  }

  if ($data === 'a:none' && $state === 'create_assign') {
    $w['assigned_user_id'] = null;
    $w['assigned_sector_id'] = null;
    state_set($chatId, $linkedUserId, 'create_confirm', $w);
    wizard_show_confirm($chatId, $linkedUserId, $w);
    echo "OK"; exit;
  }

  if ($data === 'a:sector' && $state === 'create_assign') {
    state_set($chatId, $linkedUserId, 'create_pick_sector', $w);
    reply($chatId, "Elegí el sector:", sectors_markup(), $linkedUserId);
    echo "OK"; exit;
  }

  if (str_starts_with($data, 'sec:') && $state === 'create_pick_sector') {
    $secId = (int)substr($data, 4);
    $w['assigned_sector_id'] = $secId;
    $w['assigned_user_id'] = null;
    state_set($chatId, $linkedUserId, 'create_confirm', $w);
    wizard_show_confirm($chatId, $linkedUserId, $w);
    echo "OK"; exit;
  }

  // crear
  if ($data === 'c:create') {
    $st2 = state_get($chatId);
    if (!$st2 || (string)$st2['state'] !== 'create_confirm') {
      reply($chatId, "Usá /menu para empezar.", menu_markup(), $linkedUserId);
      echo "OK"; exit;
    }
    $w = $st2['data'] ?? [];

    db()->prepare("INSERT INTO tasks(title,description,due_date,project_id,created_by_user_id,assigned_user_id,assigned_sector_id,status_id,priority_id,created_at)
                   VALUES(?,?,?,?,?,?,?,?,?,?)")
      ->execute([
        (string)($w['title'] ?? ''),
        (string)($w['description'] ?? ''),
        $w['due_date'] ?? null,
        null,
        $linkedUserId,
        $w['assigned_user_id'] ?? null,
        $w['assigned_sector_id'] ?? null,
        (int)($w['status_id'] ?? 0),
        (int)($w['priority_id'] ?? 0),
        nowUtc()
      ]);

    $taskId = (int)db()->lastInsertId();
    state_clear($chatId);

    reply($chatId, "✅ Tarea creada: <code>$taskId</code>", menu_markup(), $linkedUserId);
    echo "OK"; exit;
  }

  // si estaba en confirm y tocan otra cosa, re-mostrar
  if ($state === 'create_confirm') {
    wizard_show_confirm($chatId, $linkedUserId, $w);
    echo "OK"; exit;
  }

  reply($chatId, "Usá /menu para empezar.", menu_markup(), $linkedUserId);
  echo "OK"; exit;
}

// -------------------- MENSAJES (texto) --------------------
$message = $update['message'] ?? $update['edited_message'] ?? null;
if (!$message) { echo "OK"; exit; }

$chatId = (int)($message['chat']['id'] ?? 0);
$text = trim((string)($message['text'] ?? ''));
if ($chatId === 0 || $text === '') { echo "OK"; exit; }

$linked = tg_find_user_by_chat($chatId);
$linkedUserId = $linked ? (int)$linked['id'] : null;

// comandos
if (preg_match('~^/(\S+)(?:\s+(.*))?$~u', $text, $m)) {
  $cmd = mb_strtolower($m[1]);
  $cmd = explode('@', $cmd, 2)[0]; // soporta /cmd@bot
  $args = trim($m[2] ?? '');

  if ($cmd === 'menu' || $cmd === 'start') {
    reply($chatId, "📌 Menú:", menu_markup(), $linkedUserId);
    echo "OK"; exit;
  }

  if ($cmd === 'help') {
    reply($chatId, "Usá /menu para modo guiado.\n\nComandos:\n/menu\n/vincular CODIGO", menu_markup(), $linkedUserId);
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
      ->execute([$chatId, ($message['from']['username'] ?? null), nowUtc(), (int)$row['user_id']]);
    db()->prepare("UPDATE telegram_link_codes SET used_at=? WHERE id=?")
      ->execute([nowUtc(), (int)$row['id']]);

    reply($chatId, "✅ Vinculación completa. Ahora usá /menu", menu_markup(), (int)$row['user_id']);
    echo "OK"; exit;
  }
}

// wizard por texto (título/desc/fecha)
$st = state_get($chatId);
if (!$st) { echo "OK"; exit; }

if (!$linkedUserId) {
  reply($chatId, "No estás vinculado. En la web generá un código y enviá /vincular CODIGO");
  echo "OK"; exit;
}

$w = $st['data'] ?? [];
$state = (string)$st['state'];

if ($state === 'create_title') {
  $w['title'] = $text;
  state_set($chatId, $linkedUserId, 'create_desc', $w);
  reply($chatId, "2/6 Enviá la <b>DESCRIPCIÓN</b> (o '-' para omitir):", null, $linkedUserId);
  echo "OK"; exit;
}

if ($state === 'create_desc') {
  $w['description'] = ($text === '-' ? '' : $text);
  state_set($chatId, $linkedUserId, 'create_due', $w);
  reply($chatId, "3/6 Enviá la <b>FECHA</b> (YYYY-MM-DD) o 'hoy' / 'mañana' / 'sin':", null, $linkedUserId);
  echo "OK"; exit;
}

if ($state === 'create_due') {
  $d = parse_date_friendly($text);
  if ($d === 'INVALID') {
    reply($chatId, "Fecha inválida. Usá YYYY-MM-DD o 'hoy'/'mañana'/'sin'.", null, $linkedUserId);
    echo "OK"; exit;
  }
  $w['due_date'] = $d;
  state_set($chatId, $linkedUserId, 'create_pick_priority', $w);
  reply($chatId, "4/6 Elegí la <b>PRIORIDAD</b>:", priorities_markup(), $linkedUserId);
  echo "OK"; exit;
}

echo "OK";
