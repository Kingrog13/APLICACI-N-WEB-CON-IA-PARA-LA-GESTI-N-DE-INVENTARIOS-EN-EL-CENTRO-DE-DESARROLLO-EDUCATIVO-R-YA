# SIGIB–Rüya (versión 2)

Sistema web para la gestión de inventarios, bienes muebles y programas sociales del Centro de Desarrollo Educativo Rüya.
PHP 8.1+ (sin frameworks) · MariaDB/MySQL · HTML + CSS + un poco de JS. Funciona en local con XAMPP.

## Instalación nueva (XAMPP + VS Code)

1. Instale XAMPP e inicie **Apache** y **MySQL**.
2. Copie esta carpeta a `C:\xampp\htdocs\ruya` (debe quedar `C:\xampp\htdocs\ruya\index.php`).
3. En `http://localhost/phpmyadmin` → **Importar**, en este orden: `db/schema.sql` → `db/seed.sql` → `db/demo.sql` *(demo es opcional)*.
4. Abra `http://localhost/ruya` e inicie sesión.
5. Si su MySQL tiene clave de root, ajústela en `app/config.php`.

## Si ya tenía la versión 1 instalada

No borre nada: copie los archivos nuevos encima y en phpMyAdmin importe **solo** `db/actualizacion_v2.sql`
(agrega correo y registro con aprobación a los usuarios y la tabla de recuperación; conserva todos sus datos y se puede ejecutar más de una vez).
Los usuarios que ya existen no tienen correo: pídales que lo agreguen en **Mi cuenta**, o hágalo usted en **Usuarios → Editar**.

## Usuarios iniciales

| Usuario | Clave | Rol |
|---|---|---|
| `admin` | `Ruya2026*` | Directivo |
| `administrativo` | `Demo2026*` | Administrativo (solo con `demo.sql`) |
| `supervisor` | `Demo2026*` | Supervisor (solo con `demo.sql`) |

Cambie la clave de `admin` al entrar (**Mi cuenta**) y agréguele un correo.

## Novedades de la versión 2

- **Logo:** guarde su archivo como `assets/logo.png` (también sirve `.svg`, `.jpg`, `.jpeg` o `.webp`). Aparece solo en el login, el menú lateral y la pestaña del navegador. Mientras no exista, no se muestra nada.
- **Colores e iconos:** cada módulo tiene su color (Inventario verde, Bienes naranja, Programas sociales morado, Catálogos turquesa, Reportes azul, Administración rojo) en el menú, el título, los botones y las tarjetas del inicio. Para cambiarlos, edite la función `menu()` en `app/layout.php` (colores) y `assets/style.css` (`--marca`).
- **Ojito** para ver/ocultar la contraseña en todos los campos de contraseña.
- **Registro de nuevos usuarios** (`Crear una cuenta` en el login): la solicitud queda **pendiente** y entra como Supervisor (solo lectura). Un Directivo la aprueba o rechaza en **Usuarios** y elige el rol; el menú muestra una insignia roja con las solicitudes pendientes. Para desactivar el registro: `REGISTRO_ABIERTO = false` en `app/config.php`.
- **Recuperar contraseña** (`¿Olvidó su contraseña?`): se envía un enlace al correo, válido 30 minutos y de un solo uso; máx. 3 solicitudes por hora por cuenta; el sistema no revela si una cuenta existe.

## Recuperación de contraseña: correo en local y real

Por defecto (`MAIL_DRIVER = 'archivo'`) **no se envía ningún correo**: cada mensaje se guarda como `.txt` en `app/correos/`; ábralo y copie el enlace. Es ideal para desarrollar y para la demostración.

Para enviar correos de verdad con Gmail (gratis), en `app/config.php`:

1. En su cuenta de Google active la verificación en 2 pasos y cree una **contraseña de aplicación** (https://myaccount.google.com/apppasswords).
2. Cambie a `MAIL_DRIVER = 'smtp'` y complete `MAIL_REMITENTE` (su Gmail), `SMTP_USUARIO` (su Gmail) y `SMTP_CLAVE` (la contraseña de aplicación).
3. Si el servidor está en Internet, ponga además `APP_URL` con su dirección pública, para que los enlaces salgan bien.

Si XAMPP da error de certificado, configure `openssl.cafile` en `php.ini` (o, solo en local, `SMTP_VERIFICAR_CERT = false`).
**No suba `app/config.php` a GitHub con la contraseña escrita.**

## Roles

- **Directivo**: todo, incluidos usuarios (y aprobar solicitudes) y auditoría.
- **Administrativo**: registra y edita inventario, bienes, programas, beneficiarios y entregas; ve reportes.
- **Supervisor**: solo lectura y reportes.

## Módulos

Inventario (insumos y movimientos) · Bienes muebles (con traslados e historial) · Programas sociales (programas, beneficiarios, entregas que descuentan inventario) · Reportes (8 reportes, exportación a CSV para Excel e impresión/PDF) · Seguridad (login, registro con aprobación, recuperación, roles, bloqueo tras 5 intentos, CSRF, auditoría).

## Base de datos (13 tablas, InnoDB)

`roles` → `usuarios` → `recuperaciones` · `planteles` · `categorias` · `insumos` → `movimientos_inventario` · `bienes` → `movimientos_bienes` · `programas_sociales` · `beneficiarios` → `entregas_programa` (enlazada a `movimientos_inventario`) · `auditoria`.

Incluye llaves foráneas, `UNIQUE` y `CHECK` (stock ≥ 0, cantidades > 0, coherencia entrega↔movimiento).
**No se agregaron índices extra ni triggers**, para que los añada después.

### Para cuando agreguen índices y triggers

- **Trigger principal**: hoy el stock se actualiza en `registrar_movimiento()` (`app/servicios.php`). Puede pasar a un `AFTER INSERT` sobre `movimientos_inventario`; al hacerlo, se elimina ese `UPDATE` en PHP.
- Otros triggers candidatos: auditoría automática de `insumos` y `bienes`; limpieza de `recuperaciones` vencidas.
- Índices candidatos: `movimientos_inventario(insumo_id, fecha)`, `entregas_programa(fecha)`, `bienes(serial)`, `auditoria(fecha)`, `beneficiarios(nombre)`, `recuperaciones(expira)`.
- El reporte **Verificación de consistencia de stock** sirve para comprobar que el trigger funciona bien.

## Estructura

```
index.php, login.php, registro.php, recuperar.php, restablecer.php, ...   páginas
app/        configuración, BD, sesión/roles, reglas de negocio, correo, iconos, plantilla
assets/     style.css, app.js (ojito), logo.png (suyo)
db/         schema.sql, seed.sql, demo.sql, actualizacion_v2.sql
```

## Nota sobre el anteproyecto

El anteproyecto propone React + FastAPI + PostgreSQL + Docker. Esta fase usa PHP + MariaDB para correr en XAMPP sin instalar más. El **módulo de IA** (predicción de demanda y detección de anomalías) queda como siguiente fase en un microservicio Python que lea esta misma base de datos. Conviene avisar al tutor del cambio de stack.
