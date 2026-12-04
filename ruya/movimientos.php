<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$datos = [];
if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $datos = $_POST;
    $cant = numero(post('cantidad'));
    $tipo = post('tipo');
    $plantel = (int)post('plantel_id') ?: null;
    $err = null;
    if (!valor('SELECT COUNT(*) FROM insumos WHERE id = ? AND activo = 1', [(int)post('insumo_id')])) $err = 'Seleccione un insumo activo.';
    elseif (!in_array($tipo, ['entrada', 'salida'], true)) $err = 'Seleccione el tipo de movimiento.';
    elseif ($cant === null) $err = 'La cantidad debe ser un número mayor que 0 (máx. 2 decimales).';
    elseif ($plantel && !valor('SELECT COUNT(*) FROM planteles WHERE id = ?', [$plantel])) $err = 'Plantel no válido.';
    elseif (mb_strlen(post('motivo')) > 150) $err = 'El motivo admite máx. 150 caracteres.';
    if (!$err) {
        try {
            registrar_movimiento((int)post('insumo_id'), $tipo, $cant, $plantel, post('motivo'));
            flash('Movimiento registrado.');
            ir('movimientos.php?insumo=' . (int)post('insumo_id'));
        } catch (RuntimeException $e) { $err = $e->getMessage(); }
        catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error');
}

$filtro = (int)get('insumo');
cabecera('Movimientos de inventario', 'movimientos.php');

if (puede_escribir()):
    $ins = opciones("SELECT id, CONCAT(codigo, ' · ', nombre, ' (', stock_actual+0, ' ', unidad, ')') AS txt FROM insumos WHERE activo = 1 ORDER BY nombre");
    $pl = opciones('SELECT id, nombre AS txt FROM planteles WHERE activo = 1 ORDER BY nombre');
    $sel = $datos['insumo_id'] ?? ($filtro ?: '');
?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?>
  <label>Insumo</label><?= select('insumo_id', $ins, $sel) ?>
  <label>Tipo</label><?= select('tipo', [['entrada', 'Entrada (ingreso)'], ['salida', 'Salida (egreso)']], $datos['tipo'] ?? '') ?>
  <label>Cantidad</label><input name="cantidad" inputmode="decimal" value="<?= e($datos['cantidad'] ?? '') ?>" required>
  <label>Plantel (opcional)</label><?= select('plantel_id', $pl, $datos['plantel_id'] ?? '', 'Ninguno', false) ?>
  <label>Motivo (opcional)</label><input name="motivo" maxlength="150" value="<?= e($datos['motivo'] ?? '') ?>">
  <p><button type="submit">Registrar movimiento</button></p>
</form>
<?php endif;

$sql = "SELECT m.fecha, i.codigo, i.nombre, i.unidad, m.tipo, m.cantidad, p.nombre AS plantel, m.motivo, u.usuario
        FROM movimientos_inventario m
        JOIN insumos i ON i.id = m.insumo_id
        JOIN usuarios u ON u.id = m.usuario_id
        LEFT JOIN planteles p ON p.id = m.plantel_id " . ($filtro ? 'WHERE m.insumo_id = ? ' : '') . 'ORDER BY m.id DESC LIMIT 200';
$filas = consultar($sql, $filtro ? [$filtro] : []);
?>
<h2>Historial <?= $filtro ? '<a href="movimientos.php" class="mut" style="font-size:13px">(ver todos)</a>' : '(últimos 200)' ?></h2>
<table>
<tr><th>Fecha</th><th>Insumo</th><th>Tipo</th><th class="num">Cantidad</th><th>Plantel</th><th>Motivo</th><th>Usuario</th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td><td><?= e($r['codigo'] . ' · ' . $r['nombre']) ?></td>
<td><?= e(ucfirst($r['tipo'])) ?></td><td class="num"><?= e($r['cantidad'] + 0) ?> <?= e($r['unidad']) ?></td>
<td><?= e($r['plantel']) ?></td><td><?= e($r['motivo']) ?></td><td><?= e($r['usuario']) ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="7" class="mut">Sin movimientos.</td></tr><?php endif; ?>
</table>
<?php pie();
