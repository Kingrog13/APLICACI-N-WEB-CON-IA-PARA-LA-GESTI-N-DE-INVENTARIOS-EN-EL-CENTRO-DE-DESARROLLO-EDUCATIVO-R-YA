<?php
require_once __DIR__ . '/db.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

// ---------- utilidades ----------
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function ir(string $url): never { header('Location: ' . $url); exit; }
function es_post(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function post(string $k): string { return trim((string)($_POST[$k] ?? '')); }
function get(string $k): string { return trim((string)($_GET[$k] ?? '')); }
function ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }
function error_bd(PDOException $e): string {
    return $e->getCode() === '23000'
        ? 'No se pudo guardar: el código/cédula/nombre ya existe, o el registro está en uso por otros datos.'
        : 'Error de base de datos. Revise los datos e intente de nuevo.';
}

function flash(?string $msg = null, string $tipo = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $tipo]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}

// Acepta "12,5" o "12.5"; devuelve string con máx. 2 decimales o null si es inválido/<= 0
function numero(string $s): ?string {
    $s = str_replace(',', '.', trim($s));
    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $s) || (float)$s <= 0) return null;
    return $s;
}
function numero_cero(string $s): ?string { // permite 0 (para stock mínimo, matrícula)
    $s = str_replace(',', '.', trim($s));
    return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $s) ? $s : null;
}
function nombre_valido(string $s): bool {
    return (bool)preg_match("/^[\p{L}][\p{L}\s.'-]{1,99}$/u", $s);
}
function correo_valido(string $s): bool {
    return mb_strlen($s) <= 120 && filter_var($s, FILTER_VALIDATE_EMAIL) !== false;
}
// "v 12.345.678" → "V-12345678"; devuelve '' si no es una cédula válida
function cedula_normalizada(string $s): string {
    $s = strtoupper(str_replace([' ', '.'], '', trim($s)));
    return preg_match('/^([VE])-?(\d{5,9})$/', $s, $m) ? $m[1] . '-' . $m[2] : '';
}
function clave_invalida(string $clave, string $confirmacion): ?string {
    if (strlen($clave) < 8) return 'La contraseña debe tener al menos 8 caracteres.';
    if ($clave !== $confirmacion) return 'La confirmación de la contraseña no coincide.';
    return null;
}
// Dirección base del sistema para armar enlaces (ver APP_URL en config.php)
function url_base(): string {
    if (APP_URL !== '') return rtrim(APP_URL, '/');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    return ($https ? 'https' : 'http') . '://' . $host . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
}
function fecha_valida(string $s): bool {
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

// ---------- CSRF ----------
function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_campo(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function verificar_csrf(): void {
    $sesion = $_SESSION['csrf'] ?? '';
    if ($sesion === '' || !hash_equals($sesion, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Petición inválida o sesión expirada. Recargue la página e intente de nuevo.');
    }
}

// ---------- autenticación y roles ----------
function usuario(): ?array { return $_SESSION['usuario'] ?? null; }

function requiere_login(): void {
    if (!usuario()) ir('login.php');
}
function puede_escribir(): bool {
    return in_array(usuario()['rol'] ?? '', ['Directivo', 'Administrativo'], true);
}
function es_directivo(): bool { return (usuario()['rol'] ?? '') === 'Directivo'; }

function requiere_escritura(): void {
    requiere_login();
    if (!puede_escribir()) { http_response_code(403); exit('Acceso denegado: su rol es de solo lectura.'); }
}
function requiere_directivo(): void {
    requiere_login();
    if (!es_directivo()) { http_response_code(403); exit('Acceso denegado: solo el rol Directivo.'); }
}

function auditar(string $accion, string $tabla = '', ?int $id = null, string $detalle = '', ?int $usuarioId = null): void {
    ejecutar('INSERT INTO auditoria (usuario_id, accion, tabla, registro_id, detalle, ip) VALUES (?,?,?,?,?,?)', [
        $usuarioId ?? (usuario()['id'] ?? null), $accion, $tabla ?: null, $id, mb_substr($detalle, 0, 255) ?: null, ip(),
    ]);
}

// Devuelve null si entra bien, o un mensaje de error
function iniciar_sesion(string $user, string $clave): ?string {
    $u = fila('SELECT u.*, r.nombre AS rol FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.usuario = ?', [$user]);
    $generico = 'Usuario o contraseña incorrectos.';
    if (!$u) return $generico;
    if ($u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta']) > time()) {
        return 'Cuenta bloqueada temporalmente por intentos fallidos. Intente más tarde.';
    }
    $claveOk = password_verify($clave, $u['clave_hash']);
    if (!$claveOk || (!$u['activo'] && !$u['pendiente'])) {
        $n = (int)$u['intentos_fallidos'] + 1;
        if ($n >= MAX_INTENTOS) {
            ejecutar('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = DATE_ADD(NOW(), INTERVAL ' . MINUTOS_BLOQUEO . ' MINUTE) WHERE id = ?', [$u['id']]);
            auditar('bloqueo', 'usuarios', (int)$u['id'], 'Bloqueo por intentos fallidos', (int)$u['id']);
        } else {
            ejecutar('UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?', [$n, $u['id']]);
        }
        auditar('login_fallido', 'usuarios', (int)$u['id'], 'Intento fallido', (int)$u['id']);
        return $generico;
    }
    if ($u['pendiente']) return 'Su cuenta está pendiente de aprobación por un Directivo. Podrá entrar cuando la aprueben.';
    ejecutar('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_acceso = NOW() WHERE id = ?', [$u['id']]);
    session_regenerate_id(true);
    $_SESSION['usuario'] = ['id' => (int)$u['id'], 'nombre' => $u['nombre'], 'usuario' => $u['usuario'], 'rol' => $u['rol']];
    auditar('login', 'usuarios', (int)$u['id'], 'Inicio de sesión');
    return null;
}
