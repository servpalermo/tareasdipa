<?php declare(strict_types=1); require_once __DIR__ . '/../lib/auth.php'; $u = auth_user(); ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>TareasIT</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .container-narrow{max-width:1100px}
    .badge-status{font-size:.85rem}
    .text-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace}
  </style>
</head>
<body class="bg-light">
<?php include __DIR__ . '/nav.php'; ?>
<main class="container container-narrow py-3">
