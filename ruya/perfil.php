<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

if (es_post()) {
    verificar_csrf();
    $u = fila('SELECT clave_hash FROM usuarios WHERE id = ?', [usuario()['id']]);
    if (!password_verify($_POST['actual'] ?? '', $u['clave_hash'])) flash('La contraseña actual no es correcta.', 'error');
    elseif (post('accion') === 'correo') {
        $correo = strtolower(post('correo'));
        if (!correo_valido($correo)) flash('Correo electrónico no válido.', 'error');
        else {
            try {
                ejecutar('UPDATE usuarios SET correo = ? WHERE id = ?', [$correo, usuario()['id']]);
                auditar('cambio_correo', 'usuarios', usuario()['id'], 'Cambio de correo propio');
                flash('Correo actualizado.'); ir('perfil.php');
            } catch (PDOException $e) { flash(error_bd($e), 'error'); }
        }
    } elseif ($e = clave_invalida($_POST['nueva'] ?? '', $_POST['confirmar'] ?? '')) flash($e, 'error');
    else {
        ejecutar('UPDATE usuarios SET clave_hash = ? WHERE id = ?', [password_hash($_POST['nueva'], PASSWORD_DEFAULT), usuario()['id']]);
        auditar('cambio_clave', 'usuarios', usuario()['id'], 'Cambio de contraseña propia');
        flash('Contraseña actualizada.');
        ir('perfil.php');
    }
}

$correoActual = (string)valor('SELECT correo FROM usuarios WHERE id = ?', [usuario()['id']]);
cabecera('Mi cuenta', 'perfil.php');
?>
<form method="post" class="tarjeta vertical" autocomplete="off">
  <h2 style="margin-top:0">Cambiar contraseña</h2>
  <?= csrf_campo() ?>
  <label>Contraseña actual</label><input type="password" name="actual" required>
  <label>Nueva contraseña (mín. 8 caracteres)</label><input type="password" name="nueva" autocomplete="new-password" required>
  <label>Repetir nueva contraseña</label><input type="password" name="confirmar" autocomplete="new-password" required>
  <p><button type="submit">Cambiar contraseña</button></p>
</form>
<form method="post" class="tarjeta vertical" autocomplete="off">
  <h2 style="margin-top:0">Correo para recuperar la contraseña</h2>
  <?= csrf_campo() ?><input type="hidden" name="accion" value="correo">
  <?php if ($correoActual === ''): ?><div class="aviso info">No tiene correo registrado: sin él no podrá recuperar su contraseña si la olvida.</div><?php endif; ?>
  <label>Correo electrónico</label><input name="correo" type="email" maxlength="120" value="<?= e($correoActual) ?>" required>
  <label>Contraseña actual (para confirmar)</label><input type="password" name="actual" required>
  <p><button type="submit">Guardar correo</button></p>
</form>
<?php pie();
