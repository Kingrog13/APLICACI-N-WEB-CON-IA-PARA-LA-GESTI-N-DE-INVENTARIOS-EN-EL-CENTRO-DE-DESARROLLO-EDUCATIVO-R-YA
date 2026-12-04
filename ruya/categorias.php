<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    try {
        if (post('accion') === 'borrar') {
            ejecutar('DELETE FROM categorias WHERE id = ?', [(int)post('id')]);
            auditar('eliminar', 'categorias', (int)post('id'), 'Categoría eliminada');
            flash('Categoría eliminada.');
        } else {
            $nombre = post('nombre');
            if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 60) flash('Indique el nombre (2-60 caracteres).', 'error');
            elseif (!in_array(post('tipo'), ['insumo', 'bien'], true)) flash('Seleccione el tipo.', 'error');
            else {
                ejecutar('INSERT INTO categorias (nombre, tipo) VALUES (?,?)', [$nombre, post('tipo')]);
                auditar('crear', 'categorias', (int)db()->lastInsertId(), $nombre);
                flash('Categoría creada.');
            }
        }
    } catch (PDOException $e) { flash(error_bd($e), 'error'); }
    ir('categorias.php');
}

cabecera('Categorías', 'categorias.php');
if (puede_escribir()): ?>
<form method="post" class="tarjeta barra">
  <?= csrf_campo() ?>
  <input name="nombre" placeholder="Nombre de la categoría" maxlength="60" required>
  <?= select('tipo', [['insumo', 'De insumos'], ['bien', 'De bienes muebles']], '', 'Tipo…') ?>
  <button type="submit">Agregar</button>
</form>
<?php endif;
$filas = consultar('SELECT * FROM categorias ORDER BY tipo, nombre'); ?>
<table>
<tr><th>Nombre</th><th>Tipo</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['nombre']) ?></td><td><?= $r['tipo'] === 'insumo' ? 'Insumos' : 'Bienes muebles' ?></td>
<td><?php if (puede_escribir()): ?><form method="post" onsubmit="return confirm('¿Eliminar esta categoría?')"><?= csrf_campo() ?>
<input type="hidden" name="accion" value="borrar"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="sec" style="padding:2px 8px">Eliminar</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</table>
<p class="mut">Una categoría en uso no se puede eliminar.</p>
<?php pie();
