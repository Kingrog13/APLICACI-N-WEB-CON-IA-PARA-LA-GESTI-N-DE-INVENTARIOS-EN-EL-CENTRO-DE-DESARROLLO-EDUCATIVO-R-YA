<?php
require_once __DIR__ . '/app/layout.php';
requiere_directivo();

$accion = get('accion'); $uid = (int)get('usuario'); $desde = get('desde'); $hasta = get('hasta');
if ($desde !== '' && !fecha_valida($desde)) $desde = '';
if ($hasta !== '' && !fecha_valida($hasta)) $hasta = '';
$w = []; $p = [];
if ($accion !== '') { $w[] = 'a.accion = ?'; $p[] = $accion; }
if ($uid) { $w[] = 'a.usuario_id = ?'; $p[] = $uid; }
if ($desde) { $w[] = 'DATE(a.fecha) >= ?'; $p[] = $desde; }
if ($hasta) { $w[] = 'DATE(a.fecha) <= ?'; $p[] = $hasta; }

$filas = consultar('SELECT a.*, u.usuario FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id '
    . ($w ? 'WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY a.id DESC LIMIT 300', $p);
$acciones = array_map(fn($r) => [$r['accion'], $r['accion']], consultar('SELECT DISTINCT accion FROM auditoria ORDER BY accion'));
$usuarios = opciones('SELECT id, usuario AS txt FROM usuarios ORDER BY usuario');

cabecera('Auditoría', 'auditoria.php');
?>
<form class="tarjeta barra" method="get">
  <?= select('accion', $acciones, $accion, 'Todas las acciones', false) ?>
  <?= select('usuario', $usuarios, $uid ?: '', 'Todos los usuarios', false) ?>
  <label class="mut">Desde <input type="date" name="desde" value="<?= e($desde) ?>"></label>
  <label class="mut">Hasta <input type="date" name="hasta" value="<?= e($hasta) ?>"></label>
  <button type="submit">Filtrar</button>
</form>
<table>
<tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Tabla</th><th>Registro</th><th>Detalle</th><th>IP</th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e(date('d/m/Y H:i:s', strtotime($r['fecha']))) ?></td><td><?= e($r['usuario'] ?? '—') ?></td><td><?= e($r['accion']) ?></td>
<td><?= e($r['tabla']) ?></td><td><?= e($r['registro_id']) ?></td><td><?= e($r['detalle']) ?></td><td><?= e($r['ip']) ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="7" class="mut">Sin registros.</td></tr><?php endif; ?>
</table>
<p class="mut">Se muestran los 300 eventos más recientes que cumplan el filtro.</p>
<?php pie();
