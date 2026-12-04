<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$a = get('a');
$id = (int)get('id');
$datos = [];
$cats = opciones("SELECT id, nombre AS txt FROM categorias WHERE tipo = 'insumo' ORDER BY nombre");

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $id = (int)post('id');

    if (post('accion') === 'estado') {
        ejecutar('UPDATE insumos SET activo = 1 - activo WHERE id = ?', [$id]);
        auditar('estado', 'insumos', $id, 'Activar/desactivar insumo');
        flash('Estado actualizado.');
        ir('insumos.php');
    }

    $datos = $_POST;
    $codigo = strtoupper(post('codigo'));
    $min = numero_cero(post('stock_minimo'));
    $err = null;
    if (!preg_match('/^[A-Z0-9._-]{2,20}$/', $codigo)) $err = 'El código debe tener 2-20 caracteres (letras, números, punto, guion).';
    elseif (mb_strlen(post('nombre')) < 2 || mb_strlen(post('nombre')) > 120) $err = 'Indique el nombre del insumo (2-120 caracteres).';
    elseif (!valor("SELECT COUNT(*) FROM categorias WHERE id = ? AND tipo = 'insumo'", [(int)post('categoria_id')])) $err = 'Seleccione una categoría.';
    elseif (post('unidad') === '' || mb_strlen(post('unidad')) > 20) $err = 'Indique la unidad de medida (ej. kg, unidad, caja).';
    elseif ($min === null) $err = 'El stock mínimo debe ser un número (0 o mayor, máx. 2 decimales).';

    if ($err) { flash($err, 'error'); $a = $id ? 'editar' : 'nuevo'; }
    else {
        try {
            if ($id) {
                ejecutar('UPDATE insumos SET codigo=?, nombre=?, categoria_id=?, unidad=?, stock_minimo=? WHERE id=?',
                         [$codigo, post('nombre'), (int)post('categoria_id'), post('unidad'), $min, $id]);
                auditar('editar', 'insumos', $id, $codigo);
            } else {
                ejecutar('INSERT INTO insumos (codigo, nombre, categoria_id, unidad, stock_minimo) VALUES (?,?,?,?,?)',
                         [$codigo, post('nombre'), (int)post('categoria_id'), post('unidad'), $min]);
                auditar('crear', 'insumos', (int)db()->lastInsertId(), $codigo);
            }
            flash('Insumo guardado.');
            ir('insumos.php');
        } catch (PDOException $e) { flash(error_bd($e), 'error'); $a = $id ? 'editar' : 'nuevo'; }
    }
}

cabecera('Insumos', 'insumos.php');

if ($a === 'nuevo' || $a === 'editar') {
    if (puede_escribir() === false) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM insumos WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?>
  <input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Código</label><input name="codigo" maxlength="20" value="<?= $v('codigo') ?>" required>
  <label>Nombre</label><input name="nombre" maxlength="120" value="<?= $v('nombre') ?>" required>
  <label>Categoría</label><?= select('categoria_id', $cats, $datos['categoria_id'] ?? '') ?>
  <label>Unidad de medida</label><input name="unidad" maxlength="20" placeholder="kg, unidad, caja…" value="<?= $v('unidad') ?>" required>
  <label>Stock mínimo (alerta)</label><input name="stock_minimo" inputmode="decimal" placeholder="0" value="<?= $v('stock_minimo') ?>" required>
  <?php if ($a === 'nuevo'): ?><p class="mut">El stock inicial se carga desde Movimientos → Entrada.</p><?php endif; ?>
  <p><button type="submit">Guardar</button> <a class="btn sec" href="insumos.php">Cancelar</a></p>
</form>
<?php
} else {
    $q = get('q');
    $filas = consultar("SELECT i.*, c.nombre AS categoria FROM insumos i JOIN categorias c ON c.id = i.categoria_id
                        WHERE (i.codigo LIKE ? OR i.nombre LIKE ?) ORDER BY i.activo DESC, i.nombre LIMIT 300", ["%$q%", "%$q%"]);
    ?>
<div class="barra">
  <form><input name="q" placeholder="Buscar código o nombre" value="<?= e($q) ?>"><button class="sec">Buscar</button></form>
  <?php if (puede_escribir()): ?><a class="btn" href="insumos.php?a=nuevo">Nuevo insumo</a><?php endif; ?>
</div>
<table>
<tr><th>Código</th><th>Nombre</th><th>Categoría</th><th class="num">Stock</th><th class="num">Mínimo</th><th>Estado</th><th></th></tr>
<?php foreach ($filas as $r): $bajo = $r['activo'] && $r['stock_actual'] <= $r['stock_minimo']; ?>
<tr>
  <td><?= e($r['codigo']) ?></td><td><?= e($r['nombre']) ?></td><td><?= e($r['categoria']) ?></td>
  <td class="num"><?= e($r['stock_actual'] + 0) ?> <?= e($r['unidad']) ?> <?= $bajo ? '<span class="etq alerta">Bajo</span>' : '' ?></td>
  <td class="num"><?= e($r['stock_minimo'] + 0) ?></td>
  <td><?= $r['activo'] ? '<span class="etq ok">Activo</span>' : '<span class="etq">Inactivo</span>' ?></td>
  <td>
    <a href="movimientos.php?insumo=<?= $r['id'] ?>">Movimientos</a>
    <?php if (puede_escribir()): ?>
      · <a href="insumos.php?a=editar&id=<?= $r['id'] ?>">Editar</a>
      <form method="post" style="display:inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="estado"><input type="hidden" name="id" value="<?= $r['id'] ?>">
      <button class="sec" style="padding:2px 8px"><?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
    <?php endif; ?>
  </td>
</tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="7" class="mut">Sin resultados.</td></tr><?php endif; ?>
</table>
<?php }
pie();
