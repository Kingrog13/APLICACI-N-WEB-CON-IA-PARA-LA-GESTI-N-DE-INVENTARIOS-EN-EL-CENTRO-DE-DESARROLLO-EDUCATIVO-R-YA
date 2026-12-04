<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

const IA_URL = 'http://127.0.0.1:8000';

// Consulta al microservicio Python con timeout de 4 segundos
function ia_get(string $endpoint): ?array {
    $ctx = stream_context_create(['http' => [
        'timeout'        => 4,
        'ignore_errors'  => true,
    ]]);
    $raw = @file_get_contents(IA_URL . $endpoint, false, $ctx);
    if ($raw === false) return null;
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

$datos = ia_get('/analisis-completo');
$ia_activa = $datos !== null;

cabecera('Inteligencia Artificial', 'ia.php');
?>

<?php if (!$ia_activa): ?>
<div class="aviso error">
  <?= icono('alert', 16) ?>
  <strong>El servidor de IA no está activo.</strong>
  Abre una terminal, entra a la carpeta <code>ruya/ia/</code> y ejecuta <code>iniciar.bat</code>.
  Luego recarga esta página.
</div>
<?php else: ?>

<?php
  $resumen      = $datos['resumen']      ?? [];
  $predicciones = $datos['predicciones'] ?? [];
  $anomalias    = $datos['anomalias']    ?? [];
  $alertas      = array_filter($predicciones, fn($p) => $p['alerta']);
?>

<!-- ── Resumen general ─────────────────────────────────────── -->
<div class="cifras" style="margin-bottom:24px">
  <div class="cifra" style="--a:#800020">
    <?= icono('package', 22) ?>
    <b><?= e($resumen['total_insumos'] ?? 0) ?></b>
    <span>Insumos activos</span>
  </div>
  <div class="cifra" style="--a:#A31545">
    <?= icono('alert', 22) ?>
    <b><?= e($resumen['bajo_minimo'] ?? 0) ?></b>
    <span>Bajo el mínimo</span>
  </div>
  <div class="cifra" style="--a:#C5A059">
    <?= icono('repeat', 22) ?>
    <b><?= e($resumen['movimientos_30d'] ?? 0) ?></b>
    <span>Movimientos (30 días)</span>
  </div>
  <div class="cifra" style="--a:#5a6e1f">
    <?= icono('chart', 22) ?>
    <b><?= count($predicciones) ?></b>
    <span>Insumos analizados</span>
  </div>
  <div class="cifra" style="--a:#8b1a10">
    <?= icono('clipboard', 22) ?>
    <b><?= count($anomalias) ?></b>
    <span>Anomalías detectadas</span>
  </div>
</div>
<p class="mut" style="margin:-12px 0 20px;font-size:12px">
  <?= icono('home', 13) ?> Análisis generado el <?= e($resumen['fecha_analisis'] ?? '') ?>
</p>

<!-- ── Predicciones de demanda ────────────────────────────── -->
<h2><?= icono('chart', 17) ?> Predicción de demanda — próximo mes</h2>
<?php if (!$predicciones): ?>
  <p class="mut">No hay suficiente historial de salidas para generar predicciones. Registra movimientos y vuelve a consultar.</p>
<?php else: ?>
<table>
  <tr>
    <th>Insumo</th>
    <th class="num">Stock actual</th>
    <th class="num">Demanda proyectada</th>
    <th class="num">Déficit estimado</th>
    <th>Confianza</th>
    <th>Estado</th>
  </tr>
  <?php foreach ($predicciones as $p): ?>
  <tr>
    <td>
      <strong><?= e($p['insumo']) ?></strong>
      <br><small class="mut"><?= e($p['metodo']) ?> · <?= e($p['meses_datos']) ?> mes(es) de datos</small>
    </td>
    <td class="num"><?= e($p['stock_actual']) ?> <small><?= e($p['unidad']) ?></small></td>
    <td class="num"><strong><?= e($p['prediccion']) ?></strong> <small><?= e($p['unidad']) ?></small></td>
    <td class="num">
      <?php if ($p['deficit_proyectado'] > 0): ?>
        <span class="etq alerta"><?= icono('alert', 12) ?> <?= e($p['deficit_proyectado']) ?> <?= e($p['unidad']) ?></span>
      <?php else: ?>
        <span class="etq ok"><?= icono('check', 12) ?> Sin déficit</span>
      <?php endif; ?>
    </td>
    <td>
      <div class="barra-conf" title="Confianza <?= e($p['confianza']) ?>%">
        <div class="barra-conf-fill" style="width:<?= e($p['confianza']) ?>%;background:<?= $p['confianza'] >= 70 ? '#5a6e1f' : '#C5A059' ?>"></div>
      </div>
      <small class="mut"><?= e($p['confianza']) ?>%</small>
    </td>
    <td>
      <?php if ($p['alerta']): ?>
        <span class="etq alerta"><?= icono('alert', 12) ?> Atención</span>
      <?php else: ?>
        <span class="etq ok"><?= icono('check', 12) ?> Normal</span>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

<!-- ── Anomalías ──────────────────────────────────────────── -->
<h2 style="margin-top:28px"><?= icono('alert', 17) ?> Anomalías detectadas en movimientos</h2>
<?php if (!$anomalias): ?>
  <p class="mut">
    <?= icono('check', 15) ?>
    No se detectaron anomalías. Los movimientos están dentro de los rangos normales.
  </p>
<?php else: ?>
<div class="aviso info" style="margin-bottom:12px">
  Se encontraron <strong><?= count($anomalias) ?></strong> movimiento(s) cuya cantidad se aleja significativamente del patrón histórico del insumo.
</div>
<table>
  <tr>
    <th>Fecha</th>
    <th>Insumo</th>
    <th>Tipo</th>
    <th class="num">Cantidad registrada</th>
    <th class="num">Promedio histórico</th>
    <th>Severidad</th>
  </tr>
  <?php foreach ($anomalias as $a): ?>
  <tr>
    <td><?= e($a['fecha']) ?></td>
    <td><?= e($a['insumo']) ?></td>
    <td><?= e(ucfirst($a['tipo'])) ?></td>
    <td class="num">
      <strong><?= e($a['cantidad']) ?></strong> <?= e($a['unidad']) ?>
      <br><small class="mut">Z = <?= e($a['z_score']) ?></small>
    </td>
    <td class="num"><?= e($a['promedio']) ?> <?= e($a['unidad']) ?></td>
    <td>
      <?php if ($a['severidad'] === 'alta'): ?>
        <span class="etq alerta"><?= icono('alert', 12) ?> Alta</span>
      <?php else: ?>
        <span class="etq pend"><?= icono('alert', 12) ?> Media</span>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>
<?php endif; ?>

<?php endif; // ia_activa ?>

<style>
.barra-conf { height: 6px; background: var(--b); border-radius: 3px; width: 80px; display: inline-block; vertical-align: middle; margin-right: 4px; }
.barra-conf-fill { height: 100%; border-radius: 3px; transition: width .4s; }
</style>

<?php pie();
