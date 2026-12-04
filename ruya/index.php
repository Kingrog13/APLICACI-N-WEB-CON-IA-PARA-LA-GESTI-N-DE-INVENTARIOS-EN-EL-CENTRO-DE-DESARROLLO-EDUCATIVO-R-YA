<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

// [valor, color del módulo, icono]
$c = [
    'Insumos activos'      => [valor('SELECT COUNT(*) FROM insumos WHERE activo = 1'), '#2e7d32', 'package'],
    'Insumos bajo mínimo'  => [valor('SELECT COUNT(*) FROM insumos WHERE activo = 1 AND stock_actual <= stock_minimo'), '#c62828', 'alert'],
    'Bienes registrados'   => [valor("SELECT COUNT(*) FROM bienes WHERE estado <> 'desincorporado'"), '#ef6c00', 'monitor'],
    'Bienes sin asignar'   => [valor("SELECT COUNT(*) FROM bienes WHERE plantel_id IS NULL AND estado <> 'desincorporado'"), '#ef6c00', 'pin'],
    'Beneficiarios'        => [valor('SELECT COUNT(*) FROM beneficiarios'), '#7b1fa2', 'users'],
    'Entregas del mes'     => [valor("SELECT COUNT(*) FROM entregas_programa WHERE fecha >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"), '#7b1fa2', 'gift'],
];
$pendientes = es_directivo() ? (int)valor('SELECT COUNT(*) FROM usuarios WHERE pendiente = 1') : 0;
$bajos = consultar('SELECT codigo, nombre, stock_actual, stock_minimo, unidad FROM insumos
                    WHERE activo = 1 AND stock_actual <= stock_minimo ORDER BY (stock_actual / NULLIF(stock_minimo,0)) LIMIT 10');
$ultimos = consultar('SELECT m.fecha, i.nombre, m.tipo, m.cantidad, i.unidad FROM movimientos_inventario m
                      JOIN insumos i ON i.id = m.insumo_id ORDER BY m.id DESC LIMIT 8');

cabecera('Inicio', 'index.php');
?>
<?php if ($pendientes): ?>
<div class="aviso info"><?= $pendientes ?> solicitud(es) de cuenta esperan su aprobación. <a href="usuarios.php">Revisar</a></div>
<?php endif; ?>
<div class="cifras">
<?php foreach ($c as $t => [$n, $col, $ic]): ?>
  <div class="cifra" style="--a: <?= e($col) ?>"><?= icono($ic, 22) ?><b><?= e($n) ?></b><span><?= e($t) ?></span></div>
<?php endforeach; ?>
</div>

<h2>Insumos con stock bajo o en el mínimo</h2>
<?php if (!$bajos): ?><p class="mut">Ningún insumo en alerta.</p><?php else: ?>
<table>
<tr><th>Código</th><th>Insumo</th><th class="num">Stock</th><th class="num">Mínimo</th></tr>
<?php foreach ($bajos as $r): ?>
<tr><td><?= e($r['codigo']) ?></td><td><?= e($r['nombre']) ?></td>
<td class="num"><span class="etq alerta"><?= icono('alert', 13) ?> <?= e($r['stock_actual'] + 0) ?> <?= e($r['unidad']) ?></span></td>
<td class="num"><?= e($r['stock_minimo'] + 0) ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>

<h2>Últimos movimientos de inventario</h2>
<?php if (!$ultimos): ?><p class="mut">Aún no hay movimientos.</p><?php else: ?>
<table>
<tr><th>Fecha</th><th>Insumo</th><th>Tipo</th><th class="num">Cantidad</th></tr>
<?php foreach ($ultimos as $r): ?>
<tr><td><?= e(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td><td><?= e($r['nombre']) ?></td>
<td><?= e(ucfirst($r['tipo'])) ?></td><td class="num"><?= e($r['cantidad'] + 0) ?> <?= e($r['unidad']) ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php pie();
