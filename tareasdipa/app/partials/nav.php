<?php declare(strict_types=1); require_once __DIR__ . '/../lib/auth.php'; require_once __DIR__ . '/../lib/utils.php'; $u = auth_user(); ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container container-narrow">
    <a class="navbar-brand" href="index.php">TareasIT</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <?php if ($u): ?>
          <li class="nav-item"><a class="nav-link" href="tasks.php">Tareas</a></li>
          <li class="nav-item"><a class="nav-link" href="kanban.php">Kanban</a></li>
          <li class="nav-item"><a class="nav-link" href="projects.php">Proyectos</a></li>
          <li class="nav-item"><a class="nav-link" href="sectors.php">Sectores</a></li>

          <?php if (in_array(($u['role'] ?? ''), ['admin','manager'], true)): ?>
            <li class="nav-item"><a class="nav-link" href="manager_dashboard.php">Dashboard</a></li>
          <?php endif; ?>

          <?php if (($u['role'] ?? '') === 'admin'): ?>
            <li class="nav-item"><a class="nav-link" href="users.php">Usuarios</a></li>
            <li class="nav-item"><a class="nav-link" href="task_statuses.php">Estados</a></li>
            <li class="nav-item"><a class="nav-link" href="task_priorities.php">Prioridades</a></li>
          <?php endif; ?>
        <?php endif; ?>
      </ul>
      <ul class="navbar-nav">
        <?php if ($u): ?>
          <li class="nav-item"><a class="nav-link" href="profile.php"><?=h($u['name'])?></a></li>
          <li class="nav-item"><a class="nav-link" href="logout.php">Salir</a></li>
        <?php else: ?>
          <li class="nav-item"><a class="nav-link" href="login.php">Entrar</a></li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>
