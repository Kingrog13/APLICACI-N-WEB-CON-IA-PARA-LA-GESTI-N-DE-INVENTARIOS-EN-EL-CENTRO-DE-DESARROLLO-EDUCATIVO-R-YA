<?php
require_once __DIR__ . '/app/layout.php';
if (usuario()) ir('index.php');
if (!REGISTRO_ABIERTO) { http_response_code(404); exit('El registro de usuarios está deshabilitado.'); }

$d = [];
if (es_post()) {
    verificar_csrf();
    $d = $_POST;
    $user = strtolower(post('usuario'));
    $correo = strtolower(post('correo'));
    $ced = cedula_normalizada(post('cedula'));
    $err = null;

    if (post('sitio_web') !== '') {                       // campo trampa para bots: un humano no lo ve ni lo llena
        ir('login.php');
    } elseif (!nombre_valido(post('nombre'))) $err = 'Indique sus nombres y apellidos (solo letras y espacios).';
    elseif ($ced === '') $err = 'Cédula no válida. Use el formato V-12345678.';
    elseif (!correo_valido($correo)) $err = 'Indique un correo electrónico válido (lo necesitará para recuperar su contraseña).';
    elseif (!preg_match('/^[a-z0-9._-]{3,40}$/', $user)) $err = 'El usuario debe tener 3-40 caracteres (minúsculas, números, punto o guion).';
    elseif ($e = clave_invalida($_POST['clave'] ?? '', $_POST['confirmar'] ?? '')) $err = $e;
    elseif (valor('SELECT COUNT(*) FROM usuarios WHERE pendiente = 1') >= 50) $err = 'Hay demasiadas solicitudes pendientes. Intente más tarde.';
    elseif (valor('SELECT COUNT(*) FROM usuarios WHERE usuario = ? OR correo = ? OR cedula = ?', [$user, $correo, $ced]))
        $err = 'Ya existe una cuenta con ese usuario, correo o cédula.';

    if (!$err) {
        try {
            // Siempre entra como Supervisor (solo lectura), inactivo y pendiente. Un Directivo lo aprueba y puede cambiarle el rol.
            $rol = (int)valor("SELECT id FROM roles WHERE nombre = 'Supervisor'");
            ejecutar('INSERT INTO usuarios (nombre, usuario, correo, cedula, clave_hash, rol_id, activo, pendiente) VALUES (?,?,?,?,?,?,0,1)',
                     [post('nombre'), $user, $correo, $ced, password_hash($_POST['clave'], PASSWORD_DEFAULT), $rol]);
            auditar('registro', 'usuarios', (int)db()->lastInsertId(), "Solicitud de cuenta: $user", null);
            flash('Solicitud enviada. Un Directivo debe aprobar su cuenta; después podrá iniciar sesión.', 'ok');
            ir('login.php');
        } catch (PDOException $ex) { $err = error_bd($ex); }
    }
    flash($err, 'error');
}

cabecera_publica('Crear una cuenta', 'Solicitud de nuevo usuario');
$v = fn($k) => e($d[$k] ?? '');
?>
    <form method="post" autocomplete="off">
      <?= csrf_campo() ?>
      <div class="trampa" aria-hidden="true"><label>No llenar<input name="sitio_web" tabindex="-1" autocomplete="off"></label></div>
      <label>Nombres y apellidos</label><input name="nombre" maxlength="100" required value="<?= $v('nombre') ?>">
      <label>Cédula</label><input name="cedula" maxlength="12" placeholder="V-12345678" required value="<?= $v('cedula') ?>">
      <label>Correo electrónico</label><input name="correo" type="email" maxlength="120" required value="<?= $v('correo') ?>">
      <label>Usuario</label><input name="usuario" maxlength="40" required value="<?= $v('usuario') ?>">
      <label>Contraseña (mín. 8 caracteres)</label><input name="clave" type="password" autocomplete="new-password" required>
      <label>Repetir contraseña</label><input name="confirmar" type="password" autocomplete="new-password" required>
      <button type="submit">Solicitar cuenta</button>
    </form>
    <p class="mut" style="font-size:13px">Su cuenta quedará pendiente hasta que un Directivo la apruebe.</p>
    <div class="enlaces"><a href="login.php">← Volver a iniciar sesión</a></div>
<?php pie_publico();
