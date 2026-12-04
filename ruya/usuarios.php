<?php
require_once __DIR__ . '/app/layout.php';
requiere_directivo();

$a = get('a'); $id = (int)get('id'); $datos = [];
$roles = opciones('SELECT id, nombre AS txt FROM roles ORDER BY id');

if (es_post()) {
    verificar_csrf();
    $id = (int)post('id');
    $accion = post('accion');

    if ($accion === 'aprobar' || $accion === 'rechazar') {
        $p = fila('SELECT usuario FROM usuarios WHERE id = ? AND pendiente = 1', [$id]);
        if (!$p) flash('La solicitud ya no existe o ya fue atendida.', 'error');
        elseif ($accion === 'aprobar') {
            $rol = (int)post('rol_id');
            if (!valor('SELECT COUNT(*) FROM roles WHERE id = ?', [$rol])) flash('Seleccione el rol que tendrá el usuario.', 'error');
            else {
                ejecutar('UPDATE usuarios SET pendiente = 0, activo = 1, rol_id = ? WHERE id = ?', [$rol, $id]);
                auditar('aprobar', 'usuarios', $id, 'Cuenta aprobada: ' . $p['usuario']);
                flash('Cuenta de «' . $p['usuario'] . '» aprobada.');
            }
        } else {
            ejecutar('DELETE FROM usuarios WHERE id = ? AND pendiente = 1', [$id]);
            auditar('rechazar', 'usuarios', null, 'Solicitud rechazada: ' . $p['usuario']);
            flash('Solicitud de «' . $p['usuario'] . '» rechazada y eliminada.');
        }
        ir('usuarios.php');
    }

    if ($accion === 'estado') {
        if ($id === usuario()['id']) flash('No puede desactivar su propia cuenta.', 'error');
        else {
            ejecutar('UPDATE usuarios SET activo = 1 - activo, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ? AND pendiente = 0', [$id]);
            auditar('estado', 'usuarios', $id, 'Activar/desactivar usuario');
            flash('Estado actualizado.');
        }
        ir('usuarios.php');
    }

    $datos = $_POST;
    $user = strtolower(post('usuario'));
    $clave = $_POST['clave'] ?? '';
    $correo = strtolower(post('correo'));
    $ced = post('cedula') === '' ? null : cedula_normalizada(post('cedula'));
    $err = null;
    if (!nombre_valido(post('nombre'))) $err = 'Indique nombres y apellidos (solo letras y espacios).';
    elseif (!preg_match('/^[a-z0-9._-]{3,40}$/', $user)) $err = 'El usuario debe tener 3-40 caracteres (minúsculas, números, punto, guion).';
    elseif (!valor('SELECT COUNT(*) FROM roles WHERE id = ?', [(int)post('rol_id')])) $err = 'Seleccione un rol.';
    elseif ($ced === '') $err = 'Cédula no válida. Use el formato V-12345678.';
    elseif ($correo !== '' && !correo_valido($correo)) $err = 'Correo electrónico no válido.';
    elseif (!$id && strlen($clave) < 8) $err = 'La contraseña inicial debe tener al menos 8 caracteres.';
    elseif ($id && $clave !== '' && strlen($clave) < 8) $err = 'La nueva contraseña debe tener al menos 8 caracteres.';
    elseif ($id === usuario()['id'] && (int)post('rol_id') !== 1) $err = 'No puede quitarse a sí mismo el rol Directivo.';
    if (!$err) {
        try {
            if ($id) {
                ejecutar('UPDATE usuarios SET nombre=?, usuario=?, cedula=?, correo=?, rol_id=? WHERE id=?', [post('nombre'), $user, $ced, $correo ?: null, (int)post('rol_id'), $id]);
                if ($clave !== '') ejecutar('UPDATE usuarios SET clave_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?', [password_hash($clave, PASSWORD_DEFAULT), $id]);
                auditar('editar', 'usuarios', $id, $user . ($clave !== '' ? ' (clave restablecida)' : ''));
            } else {
                ejecutar('INSERT INTO usuarios (nombre, usuario, cedula, correo, rol_id, clave_hash) VALUES (?,?,?,?,?,?)',
                         [post('nombre'), $user, $ced, $correo ?: null, (int)post('rol_id'), password_hash($clave, PASSWORD_DEFAULT)]);
                auditar('crear', 'usuarios', (int)db()->lastInsertId(), $user);
            }
            flash('Usuario guardado.'); ir('usuarios.php');
        } catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error'); $a = $id ? 'editar' : 'nuevo';
}

cabecera('Usuarios', 'usuarios.php');
if ($a === 'nuevo' || $a === 'editar') {
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM usuarios WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical" autocomplete="off">
  <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Nombres y apellidos</label><input name="nombre" maxlength="100" value="<?= $v('nombre') ?>" required>
  <label>Cédula (opcional)</label><input name="cedula" maxlength="12" placeholder="V-12345678" value="<?= $v('cedula') ?>">
  <label>Correo electrónico (para recuperar la contraseña)</label><input name="correo" type="email" maxlength="120" value="<?= $v('correo') ?>">
  <label>Usuario</label><input name="usuario" maxlength="40" value="<?= $v('usuario') ?>" required>
  <label>Rol</label><?= select('rol_id', $roles, $datos['rol_id'] ?? '') ?>
  <label><?= $a === 'editar' ? 'Nueva contraseña (dejar vacío para no cambiarla)' : 'Contraseña inicial (mín. 8 caracteres)' ?></label>
  <input name="clave" type="password" autocomplete="new-password" <?= $a === 'nuevo' ? 'required' : '' ?>>
  <p><button type="submit">Guardar</button> <a class="btn sec" href="usuarios.php">Cancelar</a></p>
</form>
<?php } else {
    $pend = consultar('SELECT * FROM usuarios WHERE pendiente = 1 ORDER BY created_at');
    $filas = consultar('SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.pendiente = 0 ORDER BY u.activo DESC, u.nombre');
    ?>
<?php if ($pend): ?>
<h2>Solicitudes pendientes (<?= count($pend) ?>)</h2>
<table>
<tr><th>Nombre</th><th>Cédula</th><th>Correo</th><th>Usuario</th><th>Solicitada</th><th>Aprobar como</th></tr>
<?php foreach ($pend as $r): ?>
<tr><td><?= e($r['nombre']) ?></td><td><?= e($r['cedula']) ?></td><td><?= e($r['correo']) ?></td><td><?= e($r['usuario']) ?></td>
<td><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
<td>
  <form method="post" style="display:flex;gap:6px;flex-wrap:wrap"><?= csrf_campo() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
    <?= select('rol_id', $roles, 3, 'Rol…') ?>
    <button name="accion" value="aprobar">Aprobar</button>
    <button name="accion" value="rechazar" class="peligro" formnovalidate onclick="return confirm('¿Rechazar y eliminar esta solicitud?')">Rechazar</button>
  </form>
</td></tr>
<?php endforeach; ?>
</table>
<h2>Usuarios</h2>
<?php endif; ?>
<div class="barra"><a class="btn" href="usuarios.php?a=nuevo">Nuevo usuario</a></div>
<table>
<tr><th>Nombre</th><th>Usuario</th><th>Correo</th><th>Rol</th><th>Último acceso</th><th>Estado</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['nombre']) ?></td><td><?= e($r['usuario']) ?></td><td><?= e($r['correo'] ?? '—') ?></td><td><?= e($r['rol']) ?></td>
<td><?= $r['ultimo_acceso'] ? e(date('d/m/Y H:i', strtotime($r['ultimo_acceso']))) : '—' ?></td>
<td><?= $r['activo'] ? '<span class="etq ok">Activo</span>' : '<span class="etq">Inactivo</span>' ?></td>
<td><a href="usuarios.php?a=editar&id=<?= $r['id'] ?>">Editar</a>
<?php if ((int)$r['id'] !== usuario()['id']): ?><form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $r['id'] ?>">
<button class="sec" style="padding:2px 8px"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
<?php }
pie();
