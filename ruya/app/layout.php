<?php
require_once __DIR__ . '/servicios.php';
require_once __DIR__ . '/iconos.php';

// ---------- Colores (cambie aquí la paleta del sistema) ----------
// Paleta Fundación Rüya: rubí vino + dorado elegante sobre fondo crema.
const COLOR_MARCA = '#800020';   // Rojo rubí vino

// Menú lateral: cada grupo tiene su color acorde a la identidad de la Fundación Rüya.
function menu(): array {
    $m = [
        ['titulo' => '',                   'color' => '#800020',   'items' => [['Inicio', 'index.php', 'home']]],
        ['titulo' => 'Inventario',         'color' => '#5a6e1f',   'items' => [['Insumos', 'insumos.php', 'package'], ['Movimientos', 'movimientos.php', 'repeat']]],
        ['titulo' => 'Bienes muebles',     'color' => '#C5A059',   'items' => [['Bienes', 'bienes.php', 'monitor']]],
        ['titulo' => 'Programas sociales', 'color' => '#A31545',   'items' => [['Programas', 'programas.php', 'gift'], ['Beneficiarios', 'beneficiarios.php', 'users'], ['Entregas', 'entregas.php', 'check']]],
        ['titulo' => 'Catálogos',          'color' => '#D4AF37',   'items' => [['Planteles', 'planteles.php', 'pin'], ['Categorías', 'categorias.php', 'tag']]],
        ['titulo' => '',                   'color' => '#7a4a1e',   'items' => [['Reportes', 'reportes.php', 'chart']]],
        ['titulo' => '',                   'color' => '#D4AF37',   'items' => [['Inteligencia Artificial', 'ia.php', 'chart']]],
    ];
    if (es_directivo()) {
        $m[] = ['titulo' => 'Administración', 'color' => '#800020', 'items' => [['Usuarios', 'usuarios.php', 'user-check'], ['Auditoría', 'auditoria.php', 'clipboard']]];
    }
    return $m;
}

// Color e icono de una página (para títulos y acentos)
function tema(string $archivo): array {
    foreach (menu() as $g) foreach ($g['items'] as $it) {
        if ($it[1] === $archivo) return ['color' => $g['color'], 'icono' => $it[2]];
    }
    return ['color' => COLOR_MARCA, 'icono' => $archivo === 'perfil.php' ? 'key' : 'home'];
}

// Logo: coloque su archivo como assets/logo.png (o .svg, .jpg, .jpeg, .webp) y aparece solo.
function logo_url(): ?string {
    foreach (['svg', 'png', 'jpg', 'jpeg', 'webp'] as $ext) {
        $f = __DIR__ . '/../assets/logo.' . $ext;
        if (is_file($f)) return 'assets/logo.' . $ext . '?v=' . filemtime($f);
    }
    return null;
}

function html_head(string $titulo): void {
    $logo = logo_url();
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title><?= e($titulo) ?> · <?= e(APP_NOMBRE) ?></title>
<?php if ($logo): ?><link rel="icon" href="<?= e($logo) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/style.css">
<script src="assets/app.js" defer></script>
</head>
<?php
}

function cabecera(string $titulo, string $activo = ''): void {
    requiere_login();
    $u = usuario();
    $t = tema($activo);
    $logo = logo_url();
    $pend = es_directivo() ? (int)valor('SELECT COUNT(*) FROM usuarios WHERE pendiente = 1') : 0;
    html_head($titulo);
    ?>
<body style="--acento: <?= e($t['color']) ?>">
<aside class="lateral">
  <div class="marca">
    <?php if ($logo): ?><img class="logo" src="<?= e($logo) ?>" alt="Logo"><?php endif; ?>
    <span><?= e(APP_NOMBRE) ?></span>
  </div>
  <nav>
<?php foreach (menu() as $g): ?>
<?php if ($g['titulo'] !== ''): ?>    <div class="grupo" style="--a: <?= e($g['color']) ?>"><?= e($g['titulo']) ?></div>
<?php endif; ?>
<?php foreach ($g['items'] as [$txt, $url, $ic]): ?>
    <a href="<?= e($url) ?>" class="<?= $activo === $url ? 'activo' : '' ?>" style="--a: <?= e($g['color']) ?>"><?= icono($ic) ?><span><?= e($txt) ?></span><?= ($url === 'usuarios.php' && $pend) ? '<b class="insignia" title="Solicitudes pendientes">' . $pend . '</b>' : '' ?></a>
<?php endforeach; endforeach; ?>
  </nav>
  <div class="usuario">
    <strong><?= e($u['nombre']) ?></strong>
    <span><?= e($u['rol']) ?></span>
    <a href="perfil.php"><?= icono('key', 15) ?> Mi cuenta</a>
    <a href="logout.php"><?= icono('logout', 15) ?> Salir</a>
  </div>
</aside>
<main>
<h1 class="titulo"><span class="ico-t"><?= icono($t['icono'], 20) ?></span><?= e($titulo) ?></h1>
<?php if ($f = flash()): ?>
<div class="aviso <?= e($f[1]) ?>"><?= e($f[0]) ?></div>
<?php endif;
}

function pie(): void {
    echo "</main>\n</body>\n</html>";
}

// ---------- Páginas públicas (login, registro, recuperación) ----------
function cabecera_publica(string $titulo, string $subtitulo = ''): void {
    $logo = logo_url();
    html_head($titulo);
    ?>
<body>
<div class="centro">
  <div class="tarjeta publica">
    <?php if ($logo): ?><img class="logo" src="<?= e($logo) ?>" alt="Logo"><?php endif; ?>
    <h1 class="marca-pub"><?= e(APP_NOMBRE) ?></h1>
    <p class="mut sub"><?= e($subtitulo ?: $titulo) ?></p>
<?php if ($f = flash()): ?>
    <div class="aviso <?= e($f[1]) ?>"><?= e($f[0]) ?></div>
<?php endif;
}

function pie_publico(): void {
    echo "  </div>\n</div>\n</body>\n</html>";
}

// <select> reutilizable. $opciones = [[id, texto], ...]. Sin valor preseleccionado salvo que se indique.
function select(string $nombre, array $opciones, $seleccion = '', string $vacio = 'Seleccione…', bool $requerido = true): string {
    $h = '<select name="' . e($nombre) . '"' . ($requerido ? ' required' : '') . '>';
    $h .= '<option value="">' . e($vacio) . '</option>';
    foreach ($opciones as [$id, $txt]) {
        $h .= '<option value="' . e($id) . '"' . ((string)$seleccion === (string)$id ? ' selected' : '') . '>' . e($txt) . '</option>';
    }
    return $h . '</select>';
}
function opciones(string $sql, array $p = []): array {
    return array_map(fn($r) => [$r['id'], $r['txt']], consultar($sql, $p));
}
