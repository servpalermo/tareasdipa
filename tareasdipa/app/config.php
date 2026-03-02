<?php
declare(strict_types=1);

return [
  'app' => [
    'base_url' => 'https://web.dipa.ar/tareasdipa/app/public',
    'session_name' => 'tareasit_session',
  ],
  'db' => [
    'host' => 'localhost',
    'name' => 'tareasdipa',
    'user' => 'root',
    'pass' => 'LP684426',
    'charset' => 'utf8mb4',
  ],
  'telegram' => [
    'bot_token' => '8121518994:AAEvyP5bETso8HPBJvR1CkeC4ZvV2ZrynY4',
    'webhook_secret' => '2238ce4fc49c81645f7e385f9ac02e40a72a9544104f18d5235fede7b7d0f033',
  ],
  'mail' => [
    'from_email' => 'no-reply@tudominio.com',
    'from_name'  => 'TareasIT',
    'use_mail'   => true,
  ],
];
