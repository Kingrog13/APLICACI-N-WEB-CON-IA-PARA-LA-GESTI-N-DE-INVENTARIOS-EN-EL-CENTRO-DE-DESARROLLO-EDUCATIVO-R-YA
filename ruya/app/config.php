<?php
// Configuración. Valores por defecto de XAMPP: usuario root y sin clave.
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'ruya_db';
const DB_USER = 'root';
const DB_PASS = '';

const APP_NOMBRE = 'SIGIB–Rüya';
const MAX_INTENTOS = 5;      // intentos fallidos de login antes de bloquear
const MINUTOS_BLOQUEO = 10;

// Registro de nuevos usuarios: la cuenta queda PENDIENTE hasta que un Directivo la apruebe.
const REGISTRO_ABIERTO = true;

// Dirección pública del sistema, usada en los enlaces de recuperación.
// Déjela vacía en local (se detecta sola). Ej. en producción: 'https://ruya.midominio.com'
const APP_URL = '';
const MINUTOS_ENLACE_RECUPERACION = 30;

// ---------- Correo (recuperación de contraseña) ----------
// 'archivo': NO envía nada; guarda cada correo como .txt en app/correos/ (ideal en local, sin configurar nada).
// 'smtp'   : envía correo real. Con Gmail (gratis): active la verificación en 2 pasos y cree una
//            "contraseña de aplicación" en https://myaccount.google.com/apppasswords
const MAIL_DRIVER = 'archivo';
const MAIL_REMITENTE = 'no-responder@ruya.local';   // con Gmail: su misma cuenta de Gmail
const SMTP_HOST = 'smtp.gmail.com';
const SMTP_PUERTO = 587;
const SMTP_SEGURIDAD = 'tls';       // 'tls' = STARTTLS (587) · 'ssl' = SSL directo (465) · '' = sin cifrado
const SMTP_USUARIO = '';            // su cuenta de Gmail
const SMTP_CLAVE = '';              // la contraseña de aplicación (¡no suba este archivo a GitHub con la clave!)
const SMTP_VERIFICAR_CERT = true;   // si XAMPP da error de certificado, configure openssl.cafile en php.ini o ponga false

date_default_timezone_set('America/Caracas');
