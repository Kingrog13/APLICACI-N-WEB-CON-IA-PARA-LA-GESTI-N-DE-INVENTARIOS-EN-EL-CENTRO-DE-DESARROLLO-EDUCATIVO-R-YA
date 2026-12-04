<?php
require_once __DIR__ . '/app/layout.php';
require_once __DIR__ . '/app/correo.php';
if (usuario()) ir('index.php');

if (es_post()) {
    verificar_csrf();
    $ident = strtolower(post('identificador'));
    $u = $ident === '' ? null : fila('SELECT id, nombre, correo FROM usuarios WHERE (usuario = ? OR correo = ?) AND activo = 1 AND pendiente = 0 AND correo IS NOT NULL', [$ident, $ident]);

    // Máximo 3 solicitudes por hora y por cuenta, para que nadie pueda llenar el buzón de otra persona
    if ($u && valor('SELECT COUNT(*) FROM recuperaciones WHERE usuario_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)', [$u['id']]) < 3) {
        $token = bin2hex(random_bytes(32));
        ejecutar('UPDATE recuperaciones SET usado = 1 WHERE usuario_id = ? AND usado = 0', [$u['id']]);   // invalida enlaces anteriores
        ejecutar('INSERT INTO recuperaciones (usuario_id, token_hash, expira, ip) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . (int)MINUTOS_ENLACE_RECUPERACION . ' MINUTE), ?)',
                 [$u['id'], hash('sha256', $token), ip()]);
        $enlace = url_base() . '/restablecer.php?token=' . $token;
        $ok = enviar_correo($u['correo'], 'Recuperación de contraseña · ' . APP_NOMBRE,
            "Hola {$u['nombre']},\n\nRecibimos una solicitud para restablecer su contraseña en " . APP_NOMBRE . ".\n"
            . "Abra este enlace (válido por " . MINUTOS_ENLACE_RECUPERACION . " minutos y de un solo uso):\n\n$enlace\n\n"
            . "Si usted no lo solicitó, ignore este mensaje: su contraseña no cambiará.\n");
        auditar($ok ? 'recuperar_solicitud' : 'recuperar_error_correo', 'usuarios', (int)$u['id'], 'Solicitud de recuperación de contraseña', (int)$u['id']);
    }
    // Mismo mensaje exista o no la cuenta, para no revelar qué usuarios están registrados
    flash('Si los datos corresponden a una cuenta activa, enviamos un enlace de recuperación al correo registrado.', 'info');
    ir('recuperar.php');
}

cabecera_publica('Recuperar contraseña', 'Le enviaremos un enlace a su correo');
?>
<?php if (MAIL_DRIVER === 'archivo'): ?>
    <div class="aviso info" style="font-size:13px"><strong>Modo local:</strong> el correo no se envía; se guarda en la carpeta <code>app/correos/</code> del proyecto. Para enviar correos reales configure SMTP en <code>app/config.php</code>.</div>
<?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <label for="identificador">Usuario o correo electrónico</label>
      <input id="identificador" name="identificador" required autofocus>
      <button type="submit">Enviar enlace</button>
    </form>
    <div class="enlaces"><a href="login.php">← Volver a iniciar sesión</a></div>
<?php pie_publico();
