<?php
require_once __DIR__ . '/app/layout.php';
if (usuario()) ir('index.php');

$token = strtolower(get('token') ?: post('token'));
$r = preg_match('/^[a-f0-9]{64}$/', $token)
    ? fila('SELECT r.id, r.usuario_id FROM recuperaciones r JOIN usuarios u ON u.id = r.usuario_id
            WHERE r.token_hash = ? AND r.usado = 0 AND r.expira > NOW() AND u.activo = 1 AND u.pendiente = 0', [hash('sha256', $token)])
    : null;

if (!$r) {
    flash('El enlace no es válido o ya venció. Solicite uno nuevo.', 'error');
    ir('recuperar.php');
}

if (es_post()) {
    verificar_csrf();
    if ($e = clave_invalida($_POST['clave'] ?? '', $_POST['confirmar'] ?? '')) flash($e, 'error');
    else {
        en_transaccion(function () use ($r) {
            ejecutar('UPDATE usuarios SET clave_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?',
                     [password_hash($_POST['clave'], PASSWORD_DEFAULT), $r['usuario_id']]);
            ejecutar('UPDATE recuperaciones SET usado = 1 WHERE usuario_id = ?', [$r['usuario_id']]);   // todos los enlaces quedan inservibles
            auditar('recuperar_clave', 'usuarios', (int)$r['usuario_id'], 'Contraseña restablecida con enlace', (int)$r['usuario_id']);
        });
        flash('Contraseña actualizada. Ya puede iniciar sesión.', 'ok');
        ir('login.php');
    }
}

cabecera_publica('Nueva contraseña', 'Elija su nueva contraseña');
?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <label>Nueva contraseña (mín. 8 caracteres)</label><input name="clave" type="password" autocomplete="new-password" required autofocus>
      <label>Repetir nueva contraseña</label><input name="confirmar" type="password" autocomplete="new-password" required>
      <button type="submit">Guardar contraseña</button>
    </form>
<?php pie_publico();
