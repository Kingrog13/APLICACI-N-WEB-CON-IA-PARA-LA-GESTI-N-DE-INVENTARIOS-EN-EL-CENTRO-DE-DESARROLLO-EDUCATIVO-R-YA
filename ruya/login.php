<?php
require_once __DIR__ . '/app/layout.php';
if (usuario()) ir('index.php');

$error = null;
if (es_post()) {
    verificar_csrf();
    $error = iniciar_sesion(post('usuario'), $_POST['clave'] ?? '');
    if ($error === null) ir('index.php');
    flash($error, 'error');
}

cabecera_publica('Iniciar sesión', 'Gestión de inventarios, bienes y programas sociales');
?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <label for="usuario">Usuario</label>
      <input id="usuario" name="usuario" required autofocus value="<?= e($error ? post('usuario') : '') ?>">
      <label for="clave">Contraseña</label>
      <input id="clave" name="clave" type="password" required>
      <button type="submit">Entrar</button>
    </form>
    <div class="enlaces">
      <a href="recuperar.php">¿Olvidó su contraseña?</a>
      <?php if (REGISTRO_ABIERTO): ?><a href="registro.php">Crear una cuenta</a><?php endif; ?>
    </div>
<?php pie_publico();
