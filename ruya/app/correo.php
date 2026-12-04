<?php
// Envío de correo sin librerías externas.
//  MAIL_DRIVER = 'archivo' → guarda el correo en app/correos/ (para trabajar en local sin configurar nada)
//  MAIL_DRIVER = 'smtp'    → lo envía por SMTP (p. ej. Gmail con "contraseña de aplicación")
require_once __DIR__ . '/config.php';

function smtp_enviar(array $cfg, string $para, string $asunto, string $cuerpo): void {
    $limpiar = fn(string $s) => str_replace(["\r", "\n", '<', '>'], '', $s);
    $para = $limpiar($para);
    $de = $limpiar($cfg['remitente']);

    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => $cfg['verificar_cert'], 'verify_peer_name' => $cfg['verificar_cert'],
    ]]);
    $destino = ($cfg['seguridad'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $cfg['puerto'];
    $fp = @stream_socket_client($destino, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("No se pudo conectar a {$cfg['host']}:{$cfg['puerto']} ($errstr)");
    stream_set_timeout($fp, 15);

    $leer = function () use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 1024)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] !== '-') break;   // "250-..." continúa; "250 ..." termina
        }
        return $r;
    };
    $cmd = function (string $c, array $ok) use ($fp, $leer): string {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $leer();
        if (!in_array(substr($r, 0, 3), $ok, true)) throw new RuntimeException('Respuesta SMTP inesperada: ' . trim($r));
        return $r;
    };

    try {
        $cmd('', ['220']);
        $cmd('EHLO localhost', ['250']);
        if ($cfg['seguridad'] === 'tls') {
            $cmd('STARTTLS', ['220']);
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo establecer la conexión cifrada (TLS). Revise SMTP_VERIFICAR_CERT en config.php.');
            }
            $cmd('EHLO localhost', ['250']);
        }
        if ($cfg['usuario'] !== '') {
            $cmd('AUTH LOGIN', ['334']);
            $cmd(base64_encode($cfg['usuario']), ['334']);
            $cmd(base64_encode($cfg['clave']), ['235']);
        }
        $cmd("MAIL FROM:<$de>", ['250']);
        $cmd("RCPT TO:<$para>", ['250', '251']);
        $cmd('DATA', ['354']);

        $enc = fn(string $s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
        $cabeceras = 'Date: ' . date('r') . "\r\n"
            . 'From: ' . $enc($cfg['nombre']) . " <$de>\r\n"
            . "To: <$para>\r\n"
            . 'Subject: ' . $enc($asunto) . "\r\n"
            . 'Message-ID: <' . bin2hex(random_bytes(8)) . "@ruya>\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        // El cuerpo va en base64, así que ninguna línea puede empezar con "." (no hace falta escapar)
        fwrite($fp, $cabeceras . chunk_split(base64_encode($cuerpo), 76, "\r\n") . ".\r\n");
        $cmd('', ['250']);
        try { $cmd('QUIT', ['221']); } catch (Throwable $e) { /* el servidor ya aceptó el mensaje */ }
    } finally {
        fclose($fp);
    }
}

function enviar_correo(string $para, string $asunto, string $cuerpo): bool {
    try {
        if (MAIL_DRIVER === 'smtp') {
            smtp_enviar([
                'host' => SMTP_HOST, 'puerto' => SMTP_PUERTO, 'seguridad' => SMTP_SEGURIDAD,
                'usuario' => SMTP_USUARIO, 'clave' => SMTP_CLAVE, 'verificar_cert' => SMTP_VERIFICAR_CERT,
                'remitente' => MAIL_REMITENTE, 'nombre' => APP_NOMBRE,
            ], $para, $asunto, $cuerpo);
        } else {
            $dir = __DIR__ . '/correos';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $archivo = $dir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.txt';
            file_put_contents($archivo, "Para: $para\nAsunto: $asunto\nFecha: " . date('d/m/Y H:i:s') . "\n\n$cuerpo\n");
        }
        return true;
    } catch (Throwable $e) {
        error_log('[correo] ' . $e->getMessage());
        return false;
    }
}
