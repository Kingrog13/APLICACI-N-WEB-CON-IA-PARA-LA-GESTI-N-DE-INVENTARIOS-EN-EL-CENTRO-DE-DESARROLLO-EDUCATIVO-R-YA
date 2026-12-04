<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$datos = [];
if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $datos = $_POST;
    $err = null;
    $ced = strtoupper(str_replace([' ', '.'], '', post('cedula')));
    if (preg_match('/^([VE])-?(\d{5,9})$/', $ced, $m)) $ced = $m[1] . '-' . $m[2];
    $ben = fila('SELECT id FROM beneficiarios WHERE cedula = ?', [$ced]);
    $insumo = (int)post('insumo_id') ?: null;
    $cant = numero(post('cantidad'));
    $fecha = post('fecha') ?: date('Y-m-d');

    if (!valor('SELECT COUNT(*) FROM programas_sociales WHERE id = ? AND activo = 1', [(int)post('programa_id')])) $err = 'Seleccione un programa activo.';
    elseif (!$ben) $err = 'No existe un beneficiario con esa cédula. Regístrelo primero en Beneficiarios.';
    elseif ($cant === null) $err = 'La cantidad debe ser un número mayor que 0.';
    elseif (!fecha_valida($fecha) || $fecha > date('Y-m-d')) $err = 'Fecha no válida (no puede ser futura).';
    elseif (mb_strlen(post('observacion')) > 150) $err = 'La observación admite máx. 150 caracteres.';
    if (!$err) {
        try {
            registrar_entrega((int)post('programa_id'), (int)$ben['id'], $insumo, $cant, $fecha, post('observacion'));
            flash('Entrega registrada.' . ($insumo ? ' Se descontó del inventario.' : ''));
            ir('entregas.php');
        } catch (RuntimeException $e) { $err = $e->getMessage(); }
        catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error');
}

cabecera('Entregas de programas', 'entregas.php');
if (puede_escribir()):
    $progs = opciones('SELECT id, nombre AS txt FROM programas_sociales WHERE activo = 1 ORDER BY nombre');
    $ins = opciones("SELECT id, CONCAT(codigo, ' · ', nombre, ' (', stock_actual+0, ' ', unidad, ')') AS txt FROM insumos WHERE activo = 1 ORDER BY nombre");
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?>
  <label>Programa</label><?= select('programa_id', $progs, $datos['programa_id'] ?? '') ?>
  <label>Cédula del beneficiario</label><input name="cedula" maxlength="12" placeholder="V-12345678" value="<?= e($datos['cedula'] ?? '') ?>" required>
  <label>Insumo entregado (opcional; descuenta del inventario)</label><?= select('insumo_id', $ins, $datos['insumo_id'] ?? '', 'No descuenta inventario', false) ?>
  <label>Cantidad</label><input name="cantidad" inputmode="decimal" value="<?= e($datos['cantidad'] ?? '') ?>" required>
  <label>Fecha (si se deja vacía, se usa hoy)</label><input type="date" name="fecha" max="<?= date('Y-m-d') ?>" value="<?= e($datos['fecha'] ?? '') ?>">
  <label>Observación (opcional)</label><input name="observacion" maxlength="150" value="<?= e($datos['observacion'] ?? '') ?>">
  <p><button type="submit">Registrar entrega</button></p>
</form>
<?php endif;
$filas = consultar('SELECT e.fecha, p.nombre AS programa, b.cedula, b.nombre AS beneficiario, i.nombre AS insumo, i.unidad, e.cantidad, u.usuario
                    FROM entregas_programa e
                    JOIN programas_sociales p ON p.id = e.programa_id JOIN beneficiarios b ON b.id = e.beneficiario_id
                    JOIN usuarios u ON u.id = e.usuario_id LEFT JOIN insumos i ON i.id = e.insumo_id
                    ORDER BY e.id DESC LIMIT 200'); ?>
<h2>Historial (últimas 200)</h2>
<table>
<tr><th>Fecha</th><th>Programa</th><th>Beneficiario</th><th>Insumo</th><th class="num">Cantidad</th><th>Registró</th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e(date('d/m/Y', strtotime($r['fecha']))) ?></td><td><?= e($r['programa']) ?></td>
<td><?= e($r['cedula'] . ' · ' . $r['beneficiario']) ?></td><td><?= e($r['insumo'] ?? '—') ?></td>
<td class="num"><?= e($r['cantidad'] + 0) ?> <?= e($r['unidad']) ?></td><td><?= e($r['usuario']) ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="6" class="mut">Sin entregas registradas.</td></tr><?php endif; ?>
</table>
<?php pie();
