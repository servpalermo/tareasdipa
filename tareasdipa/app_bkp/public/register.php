<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/utils.php';

$msg=null; $err=null;

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $name = trim($_POST['name'] ?? '');
  $email = trim($_POST['email'] ?? '');
  $pass = (string)($_POST['password'] ?? '');
  if ($name==='' || $email==='' || strlen($pass)<6) {
    $err="Completa todo (password mínimo 6).";
  } else {
    try{
      $stmt=db()->prepare("INSERT INTO users(name,email,password_hash,role,is_active,created_at) VALUES(?,?,?,?,1,?)");
      $stmt->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),'user',nowUtc()]);
      $msg="Usuario creado. Ya puedes iniciar sesión.";
    } catch(Throwable $e){
      $err="Error: ".$e->getMessage();
    }
  }
}

include __DIR__ . '/../partials/header.php';
?>
<div class="row justify-content-center">
  <div class="col-12 col-md-7">
    <div class="card shadow-sm">
      <div class="card-body">
        <h1 class="h4 mb-3">Registro</h1>
        <?php if($msg): ?><div class="alert alert-success"><?=h($msg)?></div><?php endif; ?>
        <?php if($err): ?><div class="alert alert-danger"><?=h($err)?></div><?php endif; ?>
        <form method="post" class="vstack gap-2">
          <input class="form-control" name="name" placeholder="Nombre" required>
          <input class="form-control" name="email" type="email" placeholder="Email" required>
          <input class="form-control" name="password" type="password" placeholder="Password" required>
          <button class="btn btn-primary">Crear</button>
          <a class="btn btn-link" href="login.php">Volver</a>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../partials/footer.php'; ?>
