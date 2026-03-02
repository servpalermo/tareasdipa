<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/utils.php';

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $email = trim($_POST['email'] ?? '');
  $pass  = (string)($_POST['password'] ?? '');
  if (auth_login($email, $pass)) redirect('index.php');
  $error = "Credenciales inválidas";
}

include __DIR__ . '/../partials/header.php';
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-6">
    <div class="card shadow-sm">
      <div class="card-body">
        <h1 class="h4 mb-3">Entrar</h1>
        <?php if ($error): ?><div class="alert alert-danger"><?=h($error)?></div><?php endif; ?>
        <form method="post" class="vstack gap-2">
          <input class="form-control" name="email" type="email" placeholder="Email" required>
          <input class="form-control" name="password" type="password" placeholder="Password" required>
          <button class="btn btn-primary">Entrar</button>
          <a class="btn btn-link" href="register.php">Crear usuario</a>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
