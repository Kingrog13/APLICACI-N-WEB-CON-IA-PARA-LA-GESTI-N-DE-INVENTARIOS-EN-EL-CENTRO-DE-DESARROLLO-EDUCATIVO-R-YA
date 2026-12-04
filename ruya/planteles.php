<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$a = get('a'); $id = (int)get('id'); $datos = [];

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $id = (int)post('id');
    if (post('accion') === 'estado') {
        ejecutar('UPDATE planteles SET activo = 1 - activo WHERE id = ?', [$id]);
        auditar('estado', 'planteles', $id, 'Activar/desactivar plantel');
        flash('Estado actualizado.'); ir('planteles.php');
    }
    $datos = $_POST;
    $codigo = strtoupper(post('codigo'));
    $mat = numero_cero(post('matricula'));
    $err = null;
    if (!preg_match('/^[A-Z0-9._-]{2,20}$/', $codigo)) $err = 'El código debe tener 2-20 caracteres (letras, números, punto, guion).';
    elseif (mb_strlen(post('nombre')) < 3 || mb_strlen(post('nombre')) > 120) $err = 'Indique el nombre del plantel (3-120 caracteres).';
    elseif (mb_strlen(post('direccion')) > 200) $err = 'La dirección admite máx. 200 caracteres.';
    elseif ($mat === null || str_contains($mat, '.')) $err = 'La matrícula debe ser un número entero (0 o mayor).';
    if (!$err) {
        try {
            if ($id) {
                ejecutar('UPDATE planteles SET codigo=?, nombre=?, direccion=?, matricula=? WHERE id=?', [$codigo, post('nombre'), post('direccion') ?: null, (int)$mat, $id]);
                auditar('editar', 'planteles', $id, $codigo);
            } else {
                ejecutar('INSERT INTO planteles (codigo, nombre, direccion, matricula) VALUES (?,?,?,?)', [$codigo, post('nombre'), post('direccion') ?: null, (int)$mat]);
                auditar('crear', 'planteles', (int)db()->lastInsertId(), $codigo);
            }
            flash('Plantel guardado.'); ir('planteles.php');
        } catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error'); $a = $id ? 'editar' : 'nuevo';
}

cabecera('Planteles', 'planteles.php');
if ($a === 'nuevo' || $a === 'editar') {
    if (!puede_escribir()) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM planteles WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Código</label><input name="codigo" maxlength="20" value="<?= $v('codigo') ?>" required>
  <label>Nombre</label><input name="nombre" maxlength="120" value="<?= $v('nombre') ?>" required>
  <label>Dirección (opcional)</label><input name="direccion" maxlength="200" value="<?= $v('direccion') ?>">
  <label>Matrícula (n.º de estudiantes)</label><input name="matricula" inputmode="numeric" placeholder="0" value="<?= $v('matricula') ?>" required>
  <p><button type="submit">Guardar</button> <a class="btn sec" href="planteles.php">Cancelar</a></p>
</form>
<?php } else {
    $filas = consultar('SELECT * FROM planteles ORDER BY activo DESC, nombre'); ?>
<div class="barra"><?php if (puede_escribir()): ?><a class="btn" href="planteles.php?a=nuevo">Nuevo plantel</a><?php endif; ?></div>
<table>
<tr><th>Código</th><th>Nombre</th><th>Dirección</th><th class="num">Matrícula</th><th>Estado</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['codigo']) ?></td><td><?= e($r['nombre']) ?></td><td><?= e($r['direccion']) ?></td><td class="num"><?= e($r['matricula']) ?></td>
<td><?= $r['activo'] ? '<span class="etq ok">Activo</span>' : '<span class="etq">Inactivo</span>' ?></td>
<td><?php if (puede_escribir()): ?><a href="planteles.php?a=editar&id=<?= $r['id'] ?>">Editar</a>
<form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $r['id'] ?>">
<button class="sec" style="padding:2px 8px"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="6" class="mut">Aún no hay planteles registrados.</td></tr><?php endif; ?>
</table>
<?php }
pie();
