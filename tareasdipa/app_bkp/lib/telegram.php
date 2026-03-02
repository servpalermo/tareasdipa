<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utils.php';

function tg_api(string $method, array $params): array {
  $cfg = require __DIR__ . '/../config.php';
  $url = "https://api.telegram.org/bot" . $cfg['telegram']['bot_token'] . "/" . $method;

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POSTFIELDS => $params,
    CURLOPT_TIMEOUT => 10,
  ]);
  $resp = curl_exec($ch);
  $err  = curl_error($ch);
  $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);

  if ($resp === false) return ['ok'=>false,'error'=>$err,'http'=>$code];
  $json = json_decode($resp, true);
  if (!is_array($json)) return ['ok'=>false,'error'=>'Invalid JSON','raw'=>$resp,'http'=>$code];
  return $json;
}

function tg_send_message(int|string $chatId, string $text, ?array $replyMarkup = null, ?int $userId=null, string $event='generic'): bool {
  $params = [
    'chat_id' => $chatId,
    'text' => $text,
    'parse_mode' => 'HTML',
    'disable_web_page_preview' => 1
  ];
  if ($replyMarkup) $params['reply_markup'] = json_encode($replyMarkup);

  $res = tg_api('sendMessage', $params);

  $ok = !empty($res['ok']);
  $stmt = db()->prepare("INSERT INTO notification_log(type,event,user_id,target,payload,status,error,created_at,sent_at)
                         VALUES('telegram',?,?,?,?,?,?,?,?)");
  $stmt->execute([
    $event,
    $userId,
    (string)$chatId,
    json_encode(['text'=>$text,'response'=>$res], JSON_UNESCAPED_UNICODE),
    $ok ? 'sent' : 'failed',
    $ok ? null : json_encode($res, JSON_UNESCAPED_UNICODE),
    nowUtc(),
    $ok ? nowUtc() : null
  ]);

  return $ok;
}

function tg_answer_callback_query(string $callbackQueryId, string $text = '', bool $showAlert=false): void {
  tg_api('answerCallbackQuery', [
    'callback_query_id' => $callbackQueryId,
    'text' => $text,
    'show_alert' => $showAlert ? 1 : 0
  ]);
}

function tg_find_user_by_chat(int $chatId): ?array {
  $stmt = db()->prepare("SELECT id,name,email,role,telegram_chat_id FROM users WHERE telegram_chat_id=? LIMIT 1");
  $stmt->execute([$chatId]);
  $u = $stmt->fetch();
  return $u ?: null;
}
