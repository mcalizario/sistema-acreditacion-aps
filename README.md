# Sistema de Gestión y Seguimiento de Pautas de Acreditación APS

Proyecto de título desarrollado por Michael Calizario Dinamarca para la carrera de Ingeniería Informática.

## Descripción

Aplicación web responsive destinada a centralizar la gestión de pautas de acreditación en establecimientos de Atención Primaria de Salud. Permite administrar pautas, evaluaciones, evidencias, observaciones, documentos digitales, notificaciones, auditoría y planes de mejora mediante perfiles y permisos diferenciados.

## Componentes solicitados

- **Frontend:** vistas PHP, estilos de `css/`, scripts de `js/` y recursos gráficos de `img/`.
- **Backend:** controladores y procesos PHP, autenticación con verificación en dos pasos, gestión de sesiones, permisos, notificaciones y acceso a datos.
- **Base de datos:** scripts estructurales disponibles en `base_datos/`.

## Estructura principal

```text
.
├── Acreditacion*.php
├── auth_*.php
├── css/
├── js/
├── img/
├── DB/
│   └── conexion.php
├── base_datos/
│   ├── 01_cormupa_db_estructura_acceso.sql
│   └── 02_cormupa_acreditacion_db_estructura.sql
├── mail/
├── uploads/
├── composer.json
└── composer.lock
```

## Requisitos

- PHP 8 o superior.
- MySQL o MariaDB.
- Extensiones PHP `mysqli`, `mbstring`, `openssl`, `json` y `zip`.
- Servidor Apache o equivalente.
- Composer para instalar dependencias.

## Instalación resumida

1. Crear las bases de datos `cormupa_db` y `cormupa_acreditacion_db`.
2. Importar `base_datos/01_cormupa_db_estructura_acceso.sql` en `cormupa_db`.
3. Importar `base_datos/02_cormupa_acreditacion_db_estructura.sql` en `cormupa_acreditacion_db`.
4. Ejecutar `composer install` en la raíz del proyecto.
5. Configurar las variables de entorno descritas en `.env.example`.
6. Otorgar permisos de escritura al directorio `uploads/`.
7. Publicar la carpeta en el servidor web e ingresar mediante `index.php`.

## Configuración segura

Las claves de base de datos no se almacenan en el repositorio. La conexión utiliza variables de entorno:

- `CORMUPA_DB_HOST`
- `CORMUPA_DB_PORT`
- `CORMUPA_DB_USER`
- `CORMUPA_DB_PASSWORD`
- `CORMUPA_DB_PRINCIPAL`
- `CORMUPA_DB_ACREDITACION`
- `ACREDITACION_BASE_URL`

Los scripts SQL incluidos contienen estructura, no contraseñas de acceso al servidor de producción.

## Sitio de demostración

http://54.204.49.5/

Las cuentas de demostración se entregan directamente a la comisión evaluadora y no se publican en este repositorio.
