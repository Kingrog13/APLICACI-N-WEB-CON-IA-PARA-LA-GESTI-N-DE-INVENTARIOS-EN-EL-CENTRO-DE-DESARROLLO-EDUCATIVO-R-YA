<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$a = get('a');
$id = (int)get('id');
$datos = [];
const ESTADOS_BIEN = ['bueno' => 'Bueno', 'regular' => 'Regular', 'malo' => 'Malo', 'desincorporado' => 'Desincorporado'];
$cats = opciones("SELECT id, nombre AS txt FROM categorias WHERE tipo = 'bien' ORDER BY nombre");
$planteles = opciones('SELECT id, nombre AS txt FROM planteles WHERE activo = 1 ORDER BY nombre');

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $id = (int)post('id');
    $err = null;

    if (post('accion') === 'trasladar') {
        $dest = (int)post('plantel_id') ?: null;
        if ($dest && !valor('SELECT COUNT(*) FROM planteles WHERE id = ? AND activo = 1', [$dest])) $err = 'Plantel destino no válido.';
        else {
            try { trasladar_bien($id, $dest, post('motivo')); flash('Traslado registrado.'); ir("bienes.php?a=historial&id=$id"); }
            catch (RuntimeException $e) { $err = $e->getMessage(); }
        }
        flash($err, 'error'); $a = 'trasladar';
    } else {
        $datos = $_POST;
        $codigo = strtoupper(post('codigo'));
        $fecha = post('fecha_adquisicion');
        $plantel = (int)post('plantel_id') ?: null;
        if (!preg_match('/^[A-Z0-9._-]{2,30}$/', $codigo)) $err = 'El código debe tener 2-30 caracteres (letras, números, punto, guion).';
        elseif (mb_strlen(post('descripcion')) < 3 || mb_strlen(post('descripcion')) > 150) $err = 'Indique la descripción (3-150 caracteres).';
        elseif (!valor("SELECT COUNT(*) FROM categorias WHERE id = ? AND tipo = 'bien'", [(int)post('categoria_id')])) $err = 'Seleccione una categoría.';
        elseif (!isset(ESTADOS_BIEN[post('estado')])) $err = 'Seleccione el estado del bien.';
        elseif ($fecha !== '' && (!fecha_valida($fecha) || $fecha > date('Y-m-d'))) $err = 'Fecha de adquisición no válida.';
        elseif (!$id && $plantel && !valor('SELECT COUNT(*) FROM planteles WHERE id = ? AND activo = 1', [$plantel])) $err = 'Plantel no válido.';
        elseif (mb_strlen(post('marca')) > 60 || mb_strlen(post('modelo')) > 60 || mb_strlen(post('serial')) > 60) $err = 'Marca, modelo y serial admiten máx. 60 caracteres.';

        if (!$err) {
            try {
                en_transaccion(function () use ($id, $codigo, $fecha, $plantel) {
                    $comunes = [$codigo, post('descripcion'), (int)post('categoria_id'), post('marca') ?: null, post('modelo') ?: null,
                                post('serial') ?: null, post('estado'), $fecha ?: null];
                    if ($id) {
                        ejecutar('UPDATE bienes SET codigo=?, descripcion=?, categoria_id=?, marca=?, modelo=?, serial=?, estado=?, fecha_adquisicion=? WHERE id=?',
                                 [...$comunes, $id]);
                        auditar('editar', 'bienes', $id, $codigo);
                    } else {
                        ejecutar('INSERT INTO bienes (codigo, descripcion, categoria_id, marca, modelo, serial, estado, fecha_adquisicion, plantel_id) VALUES (?,?,?,?,?,?,?,?,?)',
                                 [...$comunes, $plantel]);
                        $nuevo = (int)db()->lastInsertId();
                        if ($plantel) {
                            ejecutar('INSERT INTO movimientos_bienes (bien_id, plantel_origen_id, plantel_destino_id, motivo, usuario_id) VALUES (?,?,?,?,?)',
                                     [$nuevo, null, $plantel, 'Asignación inicial', usuario()['id']]);
                        }
                        auditar('crear', 'bienes', $nuevo, $codigo);
                    }
                });
                flash('Bien guardado.');
                ir('bienes.php');
            } catch (PDOException $e) { $err = error_bd($e); }
        }
        flash($err, 'error'); $a = $id ? 'editar' : 'nuevo';
    }
}

cabecera('Bienes muebles', 'bienes.php');

if ($a === 'nuevo' || $a === 'editar') {
    if (!puede_escribir()) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM bienes WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?>
  <input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Código del bien</label><input name="codigo" maxlength="30" value="<?= $v('codigo') ?>" required>
  <label>Descripción</label><input name="descripcion" maxlength="150" value="<?= $v('descripcion') ?>" required>
  <label>Categoría</label><?= select('categoria_id', $cats, $datos['categoria_id'] ?? '') ?>
  <label>Marca (opcional)</label><input name="marca" maxlength="60" value="<?= $v('marca') ?>">
  <label>Modelo (opcional)</label><input name="modelo" maxlength="60" value="<?= $v('modelo') ?>">
  <label>Serial (opcional)</label><input name="serial" maxlength="60" value="<?= $v('serial') ?>">
  <label>Estado</label><?= select('estado', array_map(fn($k, $t) => [$k, $t], array_keys(ESTADOS_BIEN), ESTADOS_BIEN), $datos['estado'] ?? '') ?>
  <label>Fecha de adquisición (opcional)</label><input type="date" name="fecha_adquisicion" max="<?= date('Y-m-d') ?>" value="<?= $v('fecha_adquisicion') ?>">
  <?php if ($a === 'nuevo'): ?>
    <label>Plantel asignado (opcional)</label><?= select('plantel_id', $planteles, $datos['plantel_id'] ?? '', 'Sin asignar', false) ?>
  <?php else: ?><p class="mut">Para cambiar la ubicación use «Trasladar», así queda trazabilidad.</p><?php endif; ?>
  <p><button type="submit">Guardar</button> <a class="btn sec" href="bienes.php">Cancelar</a></p>
</form>
<?php
} elseif ($a === 'trasladar') {
    if (!puede_escribir()) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    $b = fila('SELECT b.codigo, b.descripcion, p.nombre AS plantel FROM bienes b LEFT JOIN planteles p ON p.id = b.plantel_id WHERE b.id = ?', [$id]);
    if (!$b) { echo '<p>Bien no encontrado.</p>'; pie(); exit; }
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="trasladar"><input type="hidden" name="id" value="<?= $id ?>">
  <p><strong><?= e($b['codigo']) ?></strong> · <?= e($b['descripcion']) ?><br><span class="mut">Ubicación actual: <?= e($b['plantel'] ?? 'Sin asignar') ?></span></p>
  <label>Nuevo destino</label><?= select('plantel_id', $planteles, '', 'Sin asignar', false) ?>
  <label>Motivo (opcional)</label><input name="motivo" maxlength="150">
  <p><button type="submit">Registrar traslado</button> <a class="btn sec" href="bienes.php">Cancelar</a></p>
</form>
<?php
} elseif ($a === 'historial') {
    $b = fila('SELECT codigo, descripcion FROM bienes WHERE id = ?', [$id]);
    $h = consultar('SELECT m.fecha, o.nombre AS origen, d.nombre AS destino, m.motivo, u.usuario
                    FROM movimientos_bienes m JOIN usuarios u ON u.id = m.usuario_id
                    LEFT JOIN planteles o ON o.id = m.plantel_origen_id LEFT JOIN planteles d ON d.id = m.plantel_destino_id
                    WHERE m.bien_id = ? ORDER BY m.id DESC', [$id]);
    ?>
<p><a href="bienes.php">← Volver</a> · <strong><?= e($b['codigo'] ?? '') ?></strong> <?= e($b['descripcion'] ?? '') ?></p>
<table>
<tr><th>Fecha</th><th>Origen</th><th>Destino</th><th>Motivo</th><th>Usuario</th></tr>
<?php foreach ($h as $r): ?>
<tr><td><?= e(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td><td><?= e($r['origen'] ?? 'Sin asignar') ?></td>
<td><?= e($r['destino'] ?? 'Sin asignar') ?></td><td><?= e($r['motivo']) ?></td><td><?= e($r['usuario']) ?></td></tr>
<?php endforeach; if (!$h): ?><tr><td colspan="5" class="mut">Sin traslados registrados.</td></tr><?php endif; ?>
</table>
<?php
} else {
    $q = get('q'); $fp = (int)get('plantel'); $fe = get('estado');
    $w = ['(b.codigo LIKE ? OR b.descripcion LIKE ? OR b.serial LIKE ?)']; $p = ["%$q%", "%$q%", "%$q%"];
    if ($fp === -1) $w[] = 'b.plantel_id IS NULL';
    elseif ($fp) { $w[] = 'b.plantel_id = ?'; $p[] = $fp; }
    if (isset(ESTADOS_BIEN[$fe])) { $w[] = 'b.estado = ?'; $p[] = $fe; }
    $filas = consultar('SELECT b.*, c.nombre AS categoria, pl.nombre AS plantel FROM bienes b
                        JOIN categorias c ON c.id = b.categoria_id LEFT JOIN planteles pl ON pl.id = b.plantel_id
                        WHERE ' . implode(' AND ', $w) . ' ORDER BY b.codigo LIMIT 300', $p);
    ?>
<div class="barra">
  <form>
    <input name="q" placeholder="Código, descripción o serial" value="<?= e($q) ?>">
    <?= select('plantel', [...$planteles, [-1, 'Sin asignar']], $fp ?: '', 'Todos los planteles', false) ?>
    <?= select('estado', array_map(fn($k, $t) => [$k, $t], array_keys(ESTADOS_BIEN), ESTADOS_BIEN), $fe, 'Todos los estados', false) ?>
    <button class="sec">Filtrar</button>
  </form>
  <?php if (puede_escribir()): ?><a class="btn" href="bienes.php?a=nuevo">Nuevo bien</a><?php endif; ?>
</div>
<table>
<tr><th>Código</th><th>Descripción</th><th>Categoría</th><th>Marca / Modelo</th><th>Estado</th><th>Ubicación</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['codigo']) ?></td><td><?= e($r['descripcion']) ?><?= $r['serial'] ? '<br><span class="mut">S/N ' . e($r['serial']) . '</span>' : '' ?></td>
<td><?= e($r['categoria']) ?></td><td><?= e(trim(($r['marca'] ?? '') . ' ' . ($r['modelo'] ?? ''))) ?></td>
<td><?= e(ESTADOS_BIEN[$r['estado']]) ?></td>
<td><?= $r['plantel'] ? e($r['plantel']) : '<span class="etq alerta">Sin asignar</span>' ?></td>
<td><a href="bienes.php?a=historial&id=<?= $r['id'] ?>">Historial</a>
<?php if (puede_escribir()): ?> · <a href="bienes.php?a=editar&id=<?= $r['id'] ?>">Editar</a> · <a href="bienes.php?a=trasladar&id=<?= $r['id'] ?>">Trasladar</a><?php endif; ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="7" class="mut">Sin resultados.</td></tr><?php endif; ?>
</table>
<?php }
pie();
