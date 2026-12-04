<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$a = get('a'); $id = (int)get('id'); $datos = [];

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $id = (int)post('id');
    if (post('accion') === 'estado') {
        ejecutar('UPDATE programas_sociales SET activo = 1 - activo WHERE id = ?', [$id]);
        auditar('estado', 'programas_sociales', $id, 'Activar/desactivar programa');
        flash('Estado actualizado.'); ir('programas.php');
    }
    $datos = $_POST;
    $err = null;
    if (mb_strlen(post('nombre')) < 3 || mb_strlen(post('nombre')) > 100) $err = 'Indique el nombre del programa (3-100 caracteres).';
    elseif (mb_strlen(post('descripcion')) > 255) $err = 'La descripción admite máx. 255 caracteres.';
    if (!$err) {
        try {
            if ($id) {
                ejecutar('UPDATE programas_sociales SET nombre=?, descripcion=? WHERE id=?', [post('nombre'), post('descripcion') ?: null, $id]);
                auditar('editar', 'programas_sociales', $id, post('nombre'));
            } else {
                ejecutar('INSERT INTO programas_sociales (nombre, descripcion) VALUES (?,?)', [post('nombre'), post('descripcion') ?: null]);
                auditar('crear', 'programas_sociales', (int)db()->lastInsertId(), post('nombre'));
            }
            flash('Programa guardado.'); ir('programas.php');
        } catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error'); $a = $id ? 'editar' : 'nuevo';
}

cabecera('Programas sociales', 'programas.php');
if ($a === 'nuevo' || $a === 'editar') {
    if (!puede_escribir()) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM programas_sociales WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Nombre</label><input name="nombre" maxlength="100" value="<?= $v('nombre') ?>" required>
  <label>Descripción (opcional)</label><input name="descripcion" maxlength="255" value="<?= $v('descripcion') ?>">
  <p><button type="submit">Guardar</button> <a class="btn sec" href="programas.php">Cancelar</a></p>
</form>
<?php } else {
    $filas = consultar('SELECT p.*, (SELECT COUNT(*) FROM entregas_programa e WHERE e.programa_id = p.id) AS entregas FROM programas_sociales p ORDER BY activo DESC, nombre'); ?>
<div class="barra"><?php if (puede_escribir()): ?><a class="btn" href="programas.php?a=nuevo">Nuevo programa</a><?php endif; ?></div>
<table>
<tr><th>Programa</th><th>Descripción</th><th class="num">Entregas</th><th>Estado</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['nombre']) ?></td><td><?= e($r['descripcion']) ?></td><td class="num"><?= e($r['entregas']) ?></td>
<td><?= $r['activo'] ? '<span class="etq ok">Activo</span>' : '<span class="etq">Inactivo</span>' ?></td>
<td><?php if (puede_escribir()): ?><a href="programas.php?a=editar&id=<?= $r['id'] ?>">Editar</a>
<form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $r['id'] ?>">
<button class="sec" style="padding:2px 8px"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
<?php }
pie();
