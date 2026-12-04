<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$REPORTES = [
    'stock_bajo'  => 'Insumos con stock bajo o en el mínimo',
    'inventario'  => 'Inventario actual de insumos',
    'movimientos' => 'Movimientos de inventario (por fechas)',
    'bienes'      => 'Bienes muebles por plantel y estado',
    'sin_asignar' => 'Bienes sin asignar',
    'entregas'    => 'Entregas de programas (por fechas)',
    'cobertura'   => 'Cobertura de programas vs. matrícula por plantel',
    'consistencia'=> 'Verificación de consistencia de stock',
];
$r = get('r');
$desde = get('desde'); $hasta = get('hasta'); $prog = (int)get('programa');
if ($desde !== '' && !fecha_valida($desde)) $desde = '';
if ($hasta !== '' && !fecha_valida($hasta)) $hasta = '';

// Devuelve [columnas, filas]
function generar(string $r, string $desde, string $hasta, int $prog): array {
    switch ($r) {
        case 'stock_bajo':
            return [['Código', 'Insumo', 'Unidad', 'Stock actual', 'Stock mínimo'],
                consultar('SELECT codigo, nombre, unidad, stock_actual+0, stock_minimo+0 FROM insumos WHERE activo = 1 AND stock_actual <= stock_minimo ORDER BY nombre')];
        case 'inventario':
            return [['Código', 'Insumo', 'Categoría', 'Unidad', 'Stock actual', 'Stock mínimo'],
                consultar('SELECT i.codigo, i.nombre, c.nombre, i.unidad, i.stock_actual+0, i.stock_minimo+0 FROM insumos i JOIN categorias c ON c.id = i.categoria_id WHERE i.activo = 1 ORDER BY i.nombre')];
        case 'movimientos':
            $w = []; $p = [];
            if ($desde) { $w[] = 'DATE(m.fecha) >= ?'; $p[] = $desde; }
            if ($hasta) { $w[] = 'DATE(m.fecha) <= ?'; $p[] = $hasta; }
            return [['Fecha', 'Insumo', 'Tipo', 'Cantidad', 'Unidad', 'Plantel', 'Motivo', 'Usuario'],
                consultar('SELECT DATE_FORMAT(m.fecha, "%d/%m/%Y %H:%i"), i.nombre, m.tipo, m.cantidad+0, i.unidad, pl.nombre, m.motivo, u.usuario
                           FROM movimientos_inventario m JOIN insumos i ON i.id = m.insumo_id JOIN usuarios u ON u.id = m.usuario_id
                           LEFT JOIN planteles pl ON pl.id = m.plantel_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY m.id DESC LIMIT 5000', $p)];
        case 'bienes':
            return [['Plantel', 'Estado', 'Cantidad de bienes'],
                consultar("SELECT COALESCE(p.nombre, 'Sin asignar'), b.estado, COUNT(*) FROM bienes b LEFT JOIN planteles p ON p.id = b.plantel_id GROUP BY p.nombre, b.estado ORDER BY p.nombre, b.estado")];
        case 'sin_asignar':
            return [['Código', 'Descripción', 'Categoría', 'Estado'],
                consultar("SELECT b.codigo, b.descripcion, c.nombre, b.estado FROM bienes b JOIN categorias c ON c.id = b.categoria_id WHERE b.plantel_id IS NULL AND b.estado <> 'desincorporado' ORDER BY b.codigo")];
        case 'entregas':
            $w = []; $p = [];
            if ($desde) { $w[] = 'e.fecha >= ?'; $p[] = $desde; }
            if ($hasta) { $w[] = 'e.fecha <= ?'; $p[] = $hasta; }
            if ($prog)  { $w[] = 'e.programa_id = ?'; $p[] = $prog; }
            return [['Fecha', 'Programa', 'Cédula', 'Beneficiario', 'Insumo', 'Cantidad'],
                consultar('SELECT DATE_FORMAT(e.fecha, "%d/%m/%Y"), pr.nombre, b.cedula, b.nombre, i.nombre, e.cantidad+0
                           FROM entregas_programa e JOIN programas_sociales pr ON pr.id = e.programa_id JOIN beneficiarios b ON b.id = e.beneficiario_id
                           LEFT JOIN insumos i ON i.id = e.insumo_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY e.fecha DESC, e.id DESC LIMIT 5000', $p)];
        case 'cobertura':
            $on = ''; $p = [];
            if ($prog)  { $on .= ' AND e.programa_id = ?'; $p[] = $prog; }
            if ($desde) { $on .= ' AND e.fecha >= ?'; $p[] = $desde; }
            if ($hasta) { $on .= ' AND e.fecha <= ?'; $p[] = $hasta; }
            return [['Código', 'Plantel', 'Matrícula', 'Beneficiarios atendidos', 'Cobertura %'],
                consultar('SELECT p.codigo, p.nombre, p.matricula, COUNT(DISTINCT e.beneficiario_id), IF(p.matricula > 0, ROUND(100 * COUNT(DISTINCT e.beneficiario_id) / p.matricula, 1), NULL)
                           FROM planteles p LEFT JOIN beneficiarios b ON b.plantel_id = p.id LEFT JOIN entregas_programa e ON e.beneficiario_id = b.id' . $on . '
                           WHERE p.activo = 1 GROUP BY p.id ORDER BY p.nombre', $p)];
        case 'consistencia':
            return [['Código', 'Insumo', 'Stock registrado', 'Stock según movimientos', 'Diferencia'],
                consultar("SELECT codigo, nombre, registrado+0, calculado+0, (registrado - calculado)+0
                           FROM (SELECT i.codigo, i.nombre, i.stock_actual AS registrado,
                                        COALESCE(SUM(IF(m.tipo='entrada', m.cantidad, -m.cantidad)), 0) AS calculado
                                 FROM insumos i LEFT JOIN movimientos_inventario m ON m.insumo_id = i.id GROUP BY i.id) t
                           WHERE registrado <> calculado ORDER BY nombre")];
    }
    return [[], []];
}

$cols = $filas = [];
if (isset($REPORTES[$r])) {
    [$cols, $raw] = generar($r, $desde, $hasta, $prog);
    foreach ($raw as $f) $filas[] = array_values($f);

    if (get('export') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="reporte_' . $r . '_' . date('Ymd') . '.csv"');
        $o = fopen('php://output', 'w');
        fwrite($o, "\xEF\xBB\xBF"); // BOM para que Excel lea bien los acentos
        fputcsv($o, $cols, ';');
        foreach ($filas as $f) fputcsv($o, array_map(fn($x) => $x ?? '', $f), ';');
        auditar('exportar', 'reportes', null, $r);
        exit;
    }
}

cabecera('Reportes', 'reportes.php');
$progs = opciones('SELECT id, nombre AS txt FROM programas_sociales ORDER BY nombre');
$usaFechas = in_array($r, ['movimientos', 'entregas', 'cobertura'], true);
$usaProg = in_array($r, ['entregas', 'cobertura'], true);
?>
<form class="tarjeta barra" method="get">
  <?= select('r', array_map(fn($k, $t) => [$k, $t], array_keys($REPORTES), $REPORTES), $r, 'Seleccione un reporte…') ?>
  <label class="mut">Desde <input type="date" name="desde" value="<?= e($desde) ?>"></label>
  <label class="mut">Hasta <input type="date" name="hasta" value="<?= e($hasta) ?>"></label>
  <?= select('programa', $progs, $prog ?: '', 'Todos los programas', false) ?>
  <button type="submit">Generar</button>
</form>
<p class="mut no-imprimir">Las fechas aplican a movimientos, entregas y cobertura; el programa, a entregas y cobertura.</p>
<?php if (isset($REPORTES[$r])): ?>
<div class="barra no-imprimir">
  <a class="btn sec" href="reportes.php?<?= e(http_build_query(['r' => $r, 'desde' => $desde, 'hasta' => $hasta, 'programa' => $prog ?: '', 'export' => 'csv'])) ?>">Exportar a Excel (CSV)</a>
  <button class="sec" onclick="window.print()">Imprimir / guardar PDF</button>
</div>
<h2><?= e($REPORTES[$r]) ?> <span class="mut" style="font-size:13px">· <?= date('d/m/Y H:i') ?></span></h2>
<table>
<tr><?php foreach ($cols as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr>
<?php foreach ($filas as $f): ?><tr><?php foreach ($f as $x): ?><td><?= e($x ?? '—') ?></td><?php endforeach; ?></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="<?= count($cols) ?>" class="mut">
<?= $r === 'consistencia' ? 'Todo consistente: el stock coincide con los movimientos.' : 'Sin datos para los filtros elegidos.' ?></td></tr><?php endif; ?>
</table>
<?php endif;
pie();
