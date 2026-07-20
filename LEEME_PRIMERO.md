# Sistema Web de Gestión y Seguimiento de Pautas de Acreditación APS

Proyecto de título de Michael Calizario Dinamarca.

## Qué contiene esta entrega

- Código completo de las funciones asociadas al sistema de acreditación.
- Inicio de sesión, verificación en dos pasos, roles, permisos y control de establecimientos.
- Dependencias PHP ya instaladas en `vendor` para PDF y envío de correo.
- Carpetas vacías requeridas para evidencias, documentos digitales, planes de mejora y material de apoyo.
- Dos archivos SQL de **estructura**, sin pacientes, funcionarios, contraseñas, documentos ni evidencias reales.

No se incluyen los otros módulos del sistema institucional CORMUPA porque no forman parte del proyecto de título.

## Por qué existen dos bases de datos

El sistema necesita ambas; no deben unirse ni eliminarse:

1. `cormupa_db`: contiene únicamente la estructura compartida necesaria para usuarios, roles, permisos, establecimientos, contraseñas y 2FA.
2. `cormupa_acreditacion_db`: contiene la estructura funcional del proyecto: pautas, evaluaciones, evidencias, documentos digitales, planes de mejora, auditoría, notificaciones y reportes.

## Instalación local resumida

1. Copiar esta carpeta dentro de `htdocs` de XAMPP o en el directorio público del servidor web.
2. Crear/importar primero `base_datos/01_cormupa_db_estructura_acceso.sql`.
3. Importar después `base_datos/02_cormupa_acreditacion_db_estructura.sql`.
4. Revisar `DB/conexion.php`. Por defecto usa `127.0.0.1`, usuario `root`, contraseña vacía y puerto `3306`, configuración habitual de XAMPP.
5. Para otro servidor, definir las variables `CORMUPA_DB_HOST`, `CORMUPA_DB_PORT`, `CORMUPA_DB_USER`, `CORMUPA_DB_PASSWORD`, `CORMUPA_DB_PRINCIPAL` y `CORMUPA_DB_ACREDITACION`. Para los enlaces enviados por correo también se recomienda definir `ACREDITACION_BASE_URL` con la URL pública del sistema.
6. Dar permiso de escritura a la carpeta `uploads` para que PHP pueda guardar evidencias y documentos generados.
7. Abrir `index.php` desde el navegador.

Requisitos recomendados: Apache, PHP 8.0 o superior, MariaDB/MySQL, extensión `mysqli`, OpenSSL y conexión a internet para Bootstrap, iconos, gráficos y TinyMCE cargados desde CDN.

## Seguridad y datos de acceso

- La entrega no contiene claves reales de base de datos, correo, cifrado ni cuentas institucionales.
- La llave de cifrado debe configurarse en el servidor mediante `APP_CRYPTO_KEY_HEX` con 64 caracteres hexadecimales.
- `CORMUPA_LEGACY_CRYPTO_KEY` solo se requiere si se migran contraseñas SMTP cifradas con el formato antiguo; no es necesaria para una instalación nueva.
- Para usar 2FA y notificaciones por correo se debe registrar una cuenta SMTP en la tabla `establecimientos` y configurar la llave anterior.
- Los datos de acceso de los dos perfiles solicitados para la evaluación se entregan en el formulario de NETI junto con el enlace del sitio desplegado; no se publican dentro del ZIP.

## Archivos que se entregan por separado en NETI

- Informe final en formato Word.
- Presentación en formato PowerPoint.
- Formulario de autorización RIA.
- Este código comprimido en formato ZIP.
- Enlace al sistema desplegado y credenciales de dos perfiles diferenciados.

## Alcance excluido deliberadamente

No se incorporan respaldos completos de bases de datos, archivos clínicos, pacientes, exámenes, estadísticas, videos, documentos institucionales cargados, logs, phpMyAdmin ni otros módulos de CORMUPA. Esos elementos no corresponden al proyecto académico de acreditación y podrían contener información sensible.
