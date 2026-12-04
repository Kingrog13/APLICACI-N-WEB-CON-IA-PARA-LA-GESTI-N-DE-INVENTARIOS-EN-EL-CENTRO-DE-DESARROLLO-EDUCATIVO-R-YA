<?php
require_once __DIR__ . '/app/layout.php';
requiere_login();

$a = get('a'); $id = (int)get('id'); $datos = [];
const TIPOS_BEN = ['estudiante' => 'Estudiante', 'docente' => 'Docente', 'comunidad' => 'Comunidad'];
$planteles = opciones('SELECT id, nombre AS txt FROM planteles WHERE activo = 1 ORDER BY nombre');

if (es_post()) {
    requiere_escritura();
    verificar_csrf();
    $id = (int)post('id');
    $datos = $_POST;
    $ced = strtoupper(str_replace([' ', '.'], '', post('cedula')));
    if (preg_match('/^([VE])-?(\d{5,9})$/', $ced, $m)) $ced = $m[1] . '-' . $m[2]; else $ced = '';
    $plantel = (int)post('plantel_id') ?: null;
    $err = null;
    if ($ced === '') $err = 'Cédula no válida. Use el formato V-12345678 o E-12345678.';
    elseif (!nombre_valido(post('nombre'))) $err = 'Indique nombres y apellidos (solo letras, espacios, punto, guion o apóstrofo).';
    elseif (!isset(TIPOS_BEN[post('tipo')])) $err = 'Seleccione el tipo de beneficiario.';
    elseif ($plantel && !valor('SELECT COUNT(*) FROM planteles WHERE id = ? AND activo = 1', [$plantel])) $err = 'Plantel no válido.';
    if (!$err) {
        try {
            if ($id) {
                ejecutar('UPDATE beneficiarios SET cedula=?, nombre=?, tipo=?, plantel_id=? WHERE id=?', [$ced, post('nombre'), post('tipo'), $plantel, $id]);
                auditar('editar', 'beneficiarios', $id, $ced);
            } else {
                ejecutar('INSERT INTO beneficiarios (cedula, nombre, tipo, plantel_id) VALUES (?,?,?,?)', [$ced, post('nombre'), post('tipo'), $plantel]);
                auditar('crear', 'beneficiarios', (int)db()->lastInsertId(), $ced);
            }
            flash('Beneficiario guardado.'); ir('beneficiarios.php');
        } catch (PDOException $e) { $err = error_bd($e); }
    }
    flash($err, 'error'); $a = $id ? 'editar' : 'nuevo';
}

cabecera('Beneficiarios', 'beneficiarios.php');
if ($a === 'nuevo' || $a === 'editar') {
    if (!puede_escribir()) { echo '<p>Acceso denegado.</p>'; pie(); exit; }
    if ($a === 'editar' && !$datos) $datos = fila('SELECT * FROM beneficiarios WHERE id = ?', [$id]) ?: [];
    $v = fn($k) => e($datos[$k] ?? '');
    ?>
<form method="post" class="tarjeta vertical">
  <?= csrf_campo() ?><input type="hidden" name="id" value="<?= $a === 'editar' ? $id : 0 ?>">
  <label>Cédula</label><input name="cedula" maxlength="12" placeholder="V-12345678" value="<?= $v('cedula') ?>" required>
  <label>Nombres y apellidos</label><input name="nombre" maxlength="100" value="<?= $v('nombre') ?>" required>
  <label>Tipo</label><?= select('tipo', array_map(fn($k, $t) => [$k, $t], array_keys(TIPOS_BEN), TIPOS_BEN), $datos['tipo'] ?? '') ?>
  <label>Plantel (opcional)</label><?= select('plantel_id', $planteles, $datos['plantel_id'] ?? '', 'Ninguno', false) ?>
  <p><button type="submit">Guardar</button> <a class="btn sec" href="beneficiarios.php">Cancelar</a></p>
</form>
<?php } else {
    $q = get('q');
    $filas = consultar('SELECT b.*, p.nombre AS plantel FROM beneficiarios b LEFT JOIN planteles p ON p.id = b.plantel_id
                        WHERE b.cedula LIKE ? OR b.nombre LIKE ? ORDER BY b.nombre LIMIT 300', ["%$q%", "%$q%"]); ?>
<div class="barra">
  <form><input name="q" placeholder="Buscar cédula o nombre" value="<?= e($q) ?>"><button class="sec">Buscar</button></form>
  <?php if (puede_escribir()): ?><a class="btn" href="beneficiarios.php?a=nuevo">Nuevo beneficiario</a><?php endif; ?>
</div>
<table>
<tr><th>Cédula</th><th>Nombre</th><th>Tipo</th><th>Plantel</th><th></th></tr>
<?php foreach ($filas as $r): ?>
<tr><td><?= e($r['cedula']) ?></td><td><?= e($r['nombre']) ?></td><td><?= e(TIPOS_BEN[$r['tipo']]) ?></td><td><?= e($r['plantel']) ?></td>
<td><?php if (puede_escribir()): ?><a href="beneficiarios.php?a=editar&id=<?= $r['id'] ?>">Editar</a><?php endif; ?></td></tr>
<?php endforeach; if (!$filas): ?><tr><td colspan="5" class="mut">Sin resultados.</td></tr><?php endif; ?>
</table>
<?php }
pie();
