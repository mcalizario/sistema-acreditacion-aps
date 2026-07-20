CREATE DATABASE IF NOT EXISTS `cormupa_acreditacion_db`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `cormupa_acreditacion_db`;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
CREATE TABLE `acreditacion_ambitos` (
  `id` int(11) NOT NULL,
  `pauta_id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `orden_visual` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_auditoria` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `modulo` varchar(100) NOT NULL,
  `accion` varchar(100) NOT NULL,
  `tabla_afectada` varchar(100) DEFAULT NULL,
  `registro_id` int(11) DEFAULT NULL,
  `detalle` text DEFAULT NULL,
  `ip_usuario` varchar(45) DEFAULT NULL,
  `fecha` datetime DEFAULT current_timestamp(),
  `restaurado` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_auditoria_detallada` (
  `id` bigint(20) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `modulo` varchar(120) NOT NULL,
  `accion` varchar(80) NOT NULL,
  `tabla_afectada` varchar(120) DEFAULT NULL,
  `registro_id` int(11) DEFAULT NULL,
  `detalle` text DEFAULT NULL,
  `datos_anteriores` mediumtext DEFAULT NULL,
  `datos_nuevos` mediumtext DEFAULT NULL,
  `ip_usuario` varchar(80) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `restaurado` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_caracteristicas` (
  `id` int(11) NOT NULL,
  `componente_id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `umbral_texto` varchar(100) DEFAULT NULL,
  `umbral_porcentaje` decimal(5,2) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `obligatoria` tinyint(1) NOT NULL DEFAULT 1,
  `orden_visual` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_componentes` (
  `id` int(11) NOT NULL,
  `ambito_id` int(11) NOT NULL,
  `codigo` varchar(50) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `orden_visual` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_config_alertas` (
  `id` int(11) NOT NULL,
  `codigo` varchar(100) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `dias_antes_vencimiento` int(11) DEFAULT 5,
  `enviar_correo` tinyint(1) NOT NULL DEFAULT 0,
  `notificacion_interna` tinyint(1) NOT NULL DEFAULT 1,
  `prioridad` enum('baja','media','alta','critica') NOT NULL DEFAULT 'media',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_correos_cola` (
  `id` int(11) NOT NULL,
  `tipo` varchar(80) NOT NULL DEFAULT 'general',
  `correo_origen` varchar(180) DEFAULT 'web.acreditacion@cormupa.cl',
  `nombre_origen` varchar(220) DEFAULT 'Información de Acreditación APS',
  `destinatario_email` varchar(180) NOT NULL,
  `destinatario_nombre` varchar(220) DEFAULT NULL,
  `asunto` varchar(255) NOT NULL,
  `cuerpo_html` mediumtext NOT NULL,
  `cuerpo_texto` mediumtext DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `instrumento_id` int(11) DEFAULT NULL,
  `asignacion_id` int(11) DEFAULT NULL,
  `estado` enum('pendiente','enviado','error','cancelado') NOT NULL DEFAULT 'pendiente',
  `intentos` int(11) NOT NULL DEFAULT 0,
  `ultimo_error` text DEFAULT NULL,
  `enviado_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_documentos_digitales` (
  `id` int(11) NOT NULL,
  `celda_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `plantilla_id` int(11) DEFAULT NULL,
  `codigo_documento` varchar(80) DEFAULT NULL,
  `nombre_documento` varchar(255) NOT NULL,
  `subtitulo` varchar(255) DEFAULT NULL,
  `tipo_documento` enum('protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro') NOT NULL DEFAULT 'procedimiento',
  `version_documental` varchar(30) NOT NULL DEFAULT '1',
  `documento_origen_id` int(11) DEFAULT NULL,
  `es_version_actual` tinyint(1) NOT NULL DEFAULT 1,
  `fecha_elaboracion` date DEFAULT NULL,
  `fecha_proxima_revision` date DEFAULT NULL,
  `fecha_vigencia_desde` date DEFAULT NULL,
  `fecha_vigencia_hasta` date DEFAULT NULL,
  `estado` enum('borrador','en_revision','observado','corregido','revisado','en_aprobacion','aprobado','vigente','obsoleto','anulado') NOT NULL DEFAULT 'borrador',
  `bloqueado` tinyint(1) NOT NULL DEFAULT 0,
  `objetivo` text DEFAULT NULL,
  `alcance` text DEFAULT NULL,
  `contenido_html` longtext DEFAULT NULL,
  `contenido_texto` longtext DEFAULT NULL,
  `observacion_actual` text DEFAULT NULL,
  `pdf_borrador_ruta` varchar(500) DEFAULT NULL,
  `pdf_final_ruta` varchar(500) DEFAULT NULL,
  `hash_documento` varchar(128) DEFAULT NULL,
  `codigo_verificacion` varchar(100) DEFAULT NULL,
  `qr_ruta` varchar(500) DEFAULT NULL,
  `evidencia_celda_id` int(11) DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `actualizado_por` int(11) DEFAULT NULL,
  `enviado_revision_por` int(11) DEFAULT NULL,
  `aprobado_por` int(11) DEFAULT NULL,
  `fecha_envio_revision` datetime DEFAULT NULL,
  `fecha_aprobacion` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_anexos` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `tipo_anexo` enum('formulario','imagen','planilla','pdf','word','otro') NOT NULL DEFAULT 'otro',
  `nombre_original` varchar(255) DEFAULT NULL,
  `nombre_archivo` varchar(255) DEFAULT NULL,
  `ruta_archivo` varchar(500) DEFAULT NULL,
  `extension` varchar(20) DEFAULT NULL,
  `mime_type` varchar(150) DEFAULT NULL,
  `peso_archivo` int(11) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `incluido_en_pdf` tinyint(1) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `subido_por` int(11) DEFAULT NULL,
  `fecha_subida` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_control_cambios` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `version_documental` varchar(30) NOT NULL DEFAULT '1',
  `revisado_por` varchar(180) DEFAULT NULL,
  `fecha_revision` date DEFAULT NULL,
  `cambios_ingresados` text DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_documento_distribucion` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `establecimiento_nombre` varchar(180) DEFAULT NULL,
  `unidad_servicio` varchar(180) DEFAULT NULL,
  `cargo_responsable` varchar(180) DEFAULT NULL,
  `responsable_nombre` varchar(180) DEFAULT NULL,
  `requiere_toma_conocimiento` tinyint(1) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_equipo_trabajo` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `nombre` varchar(180) NOT NULL,
  `cargo` varchar(180) DEFAULT NULL,
  `dependencia` varchar(180) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_documento_establecimientos` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `es_principal` tinyint(1) NOT NULL DEFAULT 0,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_documento_evidencia_vinculo` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `celda_id` int(11) NOT NULL,
  `evidencia_id` int(11) DEFAULT NULL,
  `tipo_vinculo` enum('pdf_final','borrador','anexo','respaldo','otro') NOT NULL DEFAULT 'pdf_final',
  `observacion` text DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_firmas` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `participante_id` int(11) DEFAULT NULL,
  `usuario_id` int(11) NOT NULL,
  `nombre_firmante` varchar(180) NOT NULL,
  `cargo_firmante` varchar(180) DEFAULT NULL,
  `correo_firmante` varchar(180) DEFAULT NULL,
  `tipo_firma` enum('elaboro','reviso','aprobo','tomo_conocimiento') NOT NULL,
  `estado_firma` enum('pendiente','firmado','rechazado','anulado') NOT NULL DEFAULT 'pendiente',
  `observacion` text DEFAULT NULL,
  `fecha_firma` datetime DEFAULT NULL,
  `ip_usuario` varchar(60) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `hash_documento_al_firmar` varchar(128) DEFAULT NULL,
  `hash_firma` varchar(128) DEFAULT NULL,
  `codigo_firma` varchar(100) DEFAULT NULL,
  `token_firma_hash` varchar(128) DEFAULT NULL,
  `clave_confirmada` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_historial` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `accion` varchar(100) NOT NULL,
  `detalle` text DEFAULT NULL,
  `estado_anterior` varchar(50) DEFAULT NULL,
  `estado_nuevo` varchar(50) DEFAULT NULL,
  `ip_usuario` varchar(60) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_notificaciones` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `correo_destino` varchar(180) DEFAULT NULL,
  `asunto` varchar(255) NOT NULL,
  `mensaje` text DEFAULT NULL,
  `tipo_notificacion` enum('revision','observacion','correccion','aprobacion','firma','vigencia','obsoleto','otro') NOT NULL DEFAULT 'otro',
  `estado_envio` enum('pendiente','enviado','error','omitido') NOT NULL DEFAULT 'pendiente',
  `error_envio` text DEFAULT NULL,
  `fecha_programada` datetime DEFAULT NULL,
  `fecha_envio` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_observaciones` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `seccion_id` int(11) DEFAULT NULL,
  `observado_por` int(11) DEFAULT NULL,
  `tipo_observacion` enum('general','contenido','forma','firma','vigencia','anexo','otro') NOT NULL DEFAULT 'general',
  `observacion` text NOT NULL,
  `respuesta` text DEFAULT NULL,
  `estado` enum('abierta','respondida','resuelta','rechazada','cerrada') NOT NULL DEFAULT 'abierta',
  `fecha_observacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_respuesta` datetime DEFAULT NULL,
  `respondido_por` int(11) DEFAULT NULL,
  `cerrado_por` int(11) DEFAULT NULL,
  `fecha_cierre` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_parametros` (
  `id` int(11) NOT NULL,
  `parametro` varchar(100) NOT NULL,
  `valor` text DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `editable` tinyint(1) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_participantes` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `nombre_participante` varchar(180) NOT NULL,
  `cargo_participante` varchar(180) DEFAULT NULL,
  `correo_participante` varchar(180) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `rol_documento` enum('elaborador','revisor','aprobador','lector','toma_conocimiento') NOT NULL DEFAULT 'lector',
  `orden_firma` int(11) NOT NULL DEFAULT 1,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 1,
  `estado_participacion` enum('pendiente','notificado','observado','firmado','rechazado','omitido') NOT NULL DEFAULT 'pendiente',
  `observacion` text DEFAULT NULL,
  `fecha_notificacion` datetime DEFAULT NULL,
  `fecha_accion` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_plantillas` (
  `id` int(11) NOT NULL,
  `codigo` varchar(80) NOT NULL,
  `nombre` varchar(180) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `tipo_documento` enum('protocolo','procedimiento','instructivo','manual','plan','informe','acta','pauta','indicador','otro') NOT NULL DEFAULT 'procedimiento',
  `estilo_pdf` varchar(80) NOT NULL DEFAULT 'institucional',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_plantilla_firmas` (
  `id` int(11) NOT NULL,
  `plantilla_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `tipo_firma` enum('elaboro','reviso','aprobo','tomo_conocimiento') NOT NULL,
  `etiqueta` varchar(120) NOT NULL,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 1,
  `cantidad_minima` int(11) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_plantilla_secciones` (
  `id` int(11) NOT NULL,
  `plantilla_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `codigo_seccion` varchar(80) NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `contenido_sugerido` longtext DEFAULT NULL,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 1,
  `permite_editar_titulo` tinyint(1) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_registro_historico` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `version_documental` varchar(30) NOT NULL,
  `revisado_por` text DEFAULT NULL,
  `fecha_revision` date DEFAULT NULL,
  `cambios_ingresados` text DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_secciones` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 1,
  `codigo_seccion` varchar(80) DEFAULT NULL,
  `titulo` varchar(180) NOT NULL,
  `contenido_html` longtext DEFAULT NULL,
  `contenido_texto` longtext DEFAULT NULL,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 0,
  `visible` tinyint(1) NOT NULL DEFAULT 1,
  `bloqueado` tinyint(1) NOT NULL DEFAULT 0,
  `creado_por` int(11) DEFAULT NULL,
  `actualizado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_verificaciones` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `codigo_verificacion` varchar(100) NOT NULL,
  `resultado` enum('valido','invalido','expirado','error') NOT NULL DEFAULT 'valido',
  `ip_usuario` varchar(60) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_documento_versiones` (
  `id` int(11) NOT NULL,
  `documento_id` int(11) NOT NULL,
  `version_documental` varchar(30) NOT NULL,
  `estado_documento` varchar(50) DEFAULT NULL,
  `motivo_snapshot` enum('manual','envio_revision','observacion','correccion','aprobacion','firma','pdf_final','otro') NOT NULL DEFAULT 'manual',
  `contenido_html` longtext DEFAULT NULL,
  `contenido_texto` longtext DEFAULT NULL,
  `pdf_ruta` varchar(500) DEFAULT NULL,
  `hash_snapshot` varchar(128) DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_elementos` (
  `id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `codigo` varchar(50) DEFAULT NULL,
  `descripcion` text NOT NULL,
  `orden_visual` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_elemento_punto` (
  `id` int(11) NOT NULL,
  `elemento_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `aplica` tinyint(1) NOT NULL DEFAULT 1,
  `referencia_texto` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_elemento_puntos` (
  `id` int(11) NOT NULL,
  `elemento_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_establecimiento_caracteristicas` (
  `id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `aplica` tinyint(1) NOT NULL DEFAULT 1,
  `motivo_no_aplica` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_establecimiento_puntos` (
  `id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `punto_nombre` varchar(150) NOT NULL,
  `aplica` tinyint(1) NOT NULL DEFAULT 1,
  `motivo_no_aplica` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_evaluaciones` (
  `id` int(11) NOT NULL,
  `pauta_id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `responsable_id` int(11) NOT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_cierre` date DEFAULT NULL,
  `estado` enum('abierta','en_revision','cerrada') NOT NULL DEFAULT 'abierta',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_evaluacion_celdas` (
  `id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `elemento_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `anio` smallint(5) UNSIGNED NOT NULL,
  `mes` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `estado` enum('pendiente','cumple','no_cumple','no_aplica') NOT NULL DEFAULT 'pendiente',
  `observacion` text DEFAULT NULL,
  `fecha_evaluacion` datetime DEFAULT NULL,
  `evaluado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_evidencias` (
  `id` int(11) NOT NULL,
  `evaluacion_id` int(11) NOT NULL,
  `caracteristica_id` int(11) DEFAULT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `resultado_id` int(11) DEFAULT NULL,
  `tipo_evidencia` varchar(100) DEFAULT NULL,
  `nombre_archivo` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `subido_por` int(11) DEFAULT NULL,
  `fecha_subida` datetime NOT NULL DEFAULT current_timestamp(),
  `estado_revision` enum('borrador','en_revision','aprobado','rechazado') DEFAULT 'borrador',
  `revisado_por` int(11) DEFAULT NULL,
  `fecha_revision` datetime DEFAULT NULL,
  `observacion_revision` text DEFAULT NULL,
  `documento_padre_id` int(11) DEFAULT NULL,
  `version_numero` int(11) DEFAULT 1,
  `es_version_actual` tinyint(1) DEFAULT 1,
  `eliminado` tinyint(1) DEFAULT 0,
  `eliminado_por` int(11) DEFAULT NULL,
  `eliminado_at` datetime DEFAULT NULL,
  `motivo_eliminacion` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_evidencias_celda` (
  `id` int(11) NOT NULL,
  `celda_id` int(11) NOT NULL,
  `tipo_evidencia` varchar(50) NOT NULL DEFAULT 'otro',
  `nombre_original` varchar(255) NOT NULL,
  `nombre_archivo` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `extension` varchar(20) DEFAULT NULL,
  `mime_type` varchar(150) DEFAULT NULL,
  `peso_archivo` int(11) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `codigo_documento` varchar(100) DEFAULT NULL,
  `version_documento` varchar(50) DEFAULT NULL,
  `fecha_documento` date DEFAULT NULL,
  `fecha_vigencia` date DEFAULT NULL,
  `version_de_id` int(11) DEFAULT NULL,
  `version_numero` int(11) NOT NULL DEFAULT 1,
  `es_version_actual` tinyint(1) NOT NULL DEFAULT 1,
  `estado_revision` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `observacion_revision` text DEFAULT NULL,
  `revision_por` int(11) DEFAULT NULL,
  `fecha_revision` datetime DEFAULT NULL,
  `subido_por` int(11) DEFAULT NULL,
  `fecha_subida` datetime NOT NULL DEFAULT current_timestamp(),
  `activo` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_formulario_slides_intro` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `titulo` varchar(220) NOT NULL,
  `subtitulo` varchar(220) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `icono` varchar(80) DEFAULT NULL,
  `tema` varchar(40) NOT NULL DEFAULT 'primary',
  `orden` int(11) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_lms_lotes_asignacion` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `tipo_lote` enum('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica',
  `nombre_lote` varchar(220) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `unidad_evaluada` varchar(180) DEFAULT NULL,
  `fecha_inicio` date DEFAULT NULL,
  `fecha_limite` date DEFAULT NULL,
  `total_asignados` int(11) NOT NULL DEFAULT 0,
  `instrucciones` text DEFAULT NULL,
  `creado_por` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_lms_materiales` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `tipo_material` enum('video','lectura','imagen','pdf','link','archivo') NOT NULL DEFAULT 'lectura',
  `titulo` varchar(220) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `url` text DEFAULT NULL,
  `archivo_path` varchar(500) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_lms_respuestas_detalle` (
  `id` int(11) NOT NULL,
  `aplicacion_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `opcion_id` int(11) DEFAULT NULL,
  `respuesta_texto` text DEFAULT NULL,
  `es_correcta` tinyint(1) DEFAULT NULL,
  `puntaje_obtenido` decimal(7,2) NOT NULL DEFAULT 0.00,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_notificaciones` (
  `id` int(11) NOT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `modulo` varchar(100) NOT NULL,
  `tipo` varchar(100) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `mensaje` text NOT NULL,
  `prioridad` enum('baja','media','alta','critica') NOT NULL DEFAULT 'media',
  `estado` enum('pendiente','leida','archivada') NOT NULL DEFAULT 'pendiente',
  `tabla_referencia` varchar(100) DEFAULT NULL,
  `registro_referencia_id` int(11) DEFAULT NULL,
  `url_destino` varchar(500) DEFAULT NULL,
  `fecha_programada` datetime DEFAULT NULL,
  `fecha_leida` datetime DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_observacion_aplicaciones` (
  `id` int(11) NOT NULL,
  `asignacion_id` int(11) DEFAULT NULL,
  `instrumento_id` int(11) NOT NULL,
  `evaluacion_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) NOT NULL COMMENT 'ID de cormupa_db.establecimientos',
  `unidad_evaluada` varchar(180) NOT NULL,
  `fecha_observacion` date NOT NULL,
  `rut_paciente` varchar(15) DEFAULT NULL,
  `nombre_paciente` varchar(180) DEFAULT NULL,
  `rut_funcionario_observado` varchar(15) DEFAULT NULL,
  `funcionario_observado` varchar(180) DEFAULT NULL,
  `aplicado_por` int(11) DEFAULT NULL,
  `fecha_inicio` datetime DEFAULT NULL,
  `fecha_cierre` datetime DEFAULT NULL,
  `mes_evaluacion` tinyint(3) UNSIGNED NOT NULL,
  `anio_evaluacion` smallint(5) UNSIGNED NOT NULL,
  `evaluador_id` int(11) NOT NULL COMMENT 'ID de cormupa_db.usuarios que completa la pauta',
  `responsable_calidad_id` int(11) DEFAULT NULL COMMENT 'ID de cormupa_db.usuarios responsable Calidad/IAAS',
  `funcionario_observado_usuario_id` int(11) DEFAULT NULL COMMENT 'ID de cormupa_db.usuarios si existe registrado',
  `funcionario_observado_nombre` varchar(200) NOT NULL,
  `funcionario_observado_rut` varchar(30) DEFAULT NULL,
  `funcionario_observado_cargo` varchar(160) DEFAULT NULL,
  `funcionario_observado_correo` varchar(180) DEFAULT NULL,
  `funcionario_fecha_ingreso` date DEFAULT NULL,
  `funcionario_observado_telefono` varchar(30) DEFAULT NULL,
  `funcionario_observado_direccion` varchar(255) DEFAULT NULL,
  `funcionario_observado_prevision` varchar(100) DEFAULT NULL,
  `funcionario_observado_afp` varchar(100) DEFAULT NULL,
  `usuario_creado_actualizado_id` int(11) DEFAULT NULL,
  `fecha_limite` date DEFAULT NULL,
  `observacion_general` text DEFAULT NULL,
  `firma_base64` longtext DEFAULT NULL,
  `firma_nombre` varchar(220) DEFAULT NULL,
  `firma_fecha` datetime DEFAULT NULL,
  `firma_ip` varchar(80) DEFAULT NULL,
  `firma_funcionario_data` longtext DEFAULT NULL,
  `firma_funcionario_nombre` varchar(200) DEFAULT NULL,
  `firma_funcionario_rut` varchar(30) DEFAULT NULL,
  `firma_funcionario_fecha` datetime DEFAULT NULL,
  `firma_funcionario_ip` varchar(80) DEFAULT NULL,
  `estado` enum('pendiente','en_proceso','finalizada','anulada') NOT NULL DEFAULT 'pendiente',
  `material_estudio_visto` tinyint(1) NOT NULL DEFAULT 0,
  `material_estudio_visto_at` datetime DEFAULT NULL,
  `material_estudio_progreso_json` text DEFAULT NULL,
  `material_estudio_ultima_diapositiva` int(11) NOT NULL DEFAULT 0,
  `material_estudio_total_diapositivas` int(11) NOT NULL DEFAULT 0,
  `material_estudio_porcentaje` decimal(5,2) NOT NULL DEFAULT 0.00,
  `total_items` int(11) NOT NULL DEFAULT 0,
  `cumple_items` int(11) NOT NULL DEFAULT 0,
  `no_cumple_items` int(11) NOT NULL DEFAULT 0,
  `no_aplica_items` int(11) NOT NULL DEFAULT 0,
  `porcentaje_cumplimiento` decimal(5,2) DEFAULT NULL,
  `puntaje_obtenido` decimal(7,2) DEFAULT NULL,
  `nota_final` decimal(4,1) DEFAULT NULL,
  `cumple` tinyint(1) DEFAULT NULL,
  `cumple_umbral` tinyint(1) DEFAULT NULL,
  `finalizado_por` int(11) DEFAULT NULL,
  `fecha_finalizacion` datetime DEFAULT NULL,
  `bloqueada` tinyint(1) NOT NULL DEFAULT 0,
  `bloqueada_por` int(11) DEFAULT NULL,
  `bloqueada_fecha` datetime DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_asignaciones` (
  `id` int(11) NOT NULL,
  `lote_id` int(11) DEFAULT NULL,
  `instrumento_id` int(11) NOT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `tipo_asignacion` enum('responsable_aplica','funcionario_responde','lms_individual','lms_masivo') NOT NULL DEFAULT 'responsable_aplica',
  `unidad_evaluada` varchar(180) DEFAULT NULL,
  `asignado_a_usuario_id` int(11) NOT NULL,
  `usuario_destinatario_id` int(11) DEFAULT NULL,
  `asignado_por` int(11) NOT NULL,
  `fecha_asignacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_inicio` date DEFAULT NULL,
  `fecha_limite` date DEFAULT NULL,
  `instrucciones` text DEFAULT NULL,
  `modalidad_asignacion` enum('responsable_aplica','autoaplicada','curso_induccion') NOT NULL DEFAULT 'responsable_aplica',
  `asignacion_lote_id` varchar(40) DEFAULT NULL,
  `asignado_como` enum('aplicador','respondiente') NOT NULL DEFAULT 'aplicador',
  `requiere_respuesta_personal` tinyint(1) NOT NULL DEFAULT 0,
  `observacion_resultado` text DEFAULT NULL,
  `estado` enum('pendiente','en_proceso','finalizada','vencida','anulada') NOT NULL DEFAULT 'pendiente',
  `notificado_at` datetime DEFAULT NULL,
  `recordatorio_vencimiento_at` datetime DEFAULT NULL,
  `finalizada_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_consolidados` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `evaluacion_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `establecimiento_texto` varchar(220) DEFAULT NULL,
  `unidad_evaluada` varchar(180) NOT NULL,
  `periodo_fecha` date DEFAULT NULL,
  `mes_evaluacion` tinyint(3) UNSIGNED NOT NULL,
  `anio_evaluacion` smallint(5) UNSIGNED NOT NULL,
  `cumplidas` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `porcentaje_cumplimiento` decimal(7,2) DEFAULT NULL,
  `cumple_umbral` tinyint(1) DEFAULT NULL,
  `resultado_texto` varchar(80) DEFAULT NULL,
  `observaciones` text DEFAULT NULL,
  `origen_archivo` varchar(255) DEFAULT NULL,
  `hoja_excel` varchar(150) DEFAULT NULL,
  `fila_origen` int(11) DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_evidencias` (
  `id` int(11) NOT NULL,
  `aplicacion_id` int(11) NOT NULL,
  `nombre_original` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `tipo_mime` varchar(120) DEFAULT NULL,
  `peso_bytes` int(11) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `subido_por` int(11) NOT NULL COMMENT 'ID de cormupa_db.usuarios',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_instrumentos` (
  `id` int(11) NOT NULL,
  `pauta_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `caracteristica_id` int(11) DEFAULT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `tipo_instrumento` enum('digital','formulario','consolidado_excel','mixto','induccion') NOT NULL DEFAULT 'digital',
  `codigo` varchar(80) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `origen_documento` varchar(255) DEFAULT NULL,
  `fecha_creacion_pauta` date DEFAULT NULL,
  `fecha_proxima_revision` date DEFAULT NULL,
  `fecha_inicio_publicacion` date DEFAULT NULL,
  `fecha_vencimiento_global` date DEFAULT NULL,
  `tiempo_estimado_minutos` int(10) UNSIGNED NOT NULL DEFAULT 15,
  `plazo_cumplimiento_dias` int(10) UNSIGNED NOT NULL DEFAULT 5,
  `tipo_sujeto_evaluado` enum('funcionario','paciente','unidad','documento') NOT NULL DEFAULT 'funcionario',
  `requiere_rut_paciente` tinyint(1) NOT NULL DEFAULT 0,
  `requiere_firma` tinyint(1) DEFAULT NULL,
  `notificar_asignacion` tinyint(1) NOT NULL DEFAULT 1,
  `notificar_vencimiento` tinyint(1) NOT NULL DEFAULT 1,
  `dias_aviso_vencimiento` int(10) UNSIGNED NOT NULL DEFAULT 3,
  `requiere_material_lms` tinyint(1) NOT NULL DEFAULT 0,
  `modalidad_pauta` enum('observacion_responsable','responsable_aplica','autoaplicada','formulario','lms_induccion','curso') NOT NULL DEFAULT 'observacion_responsable',
  `asignacion_masiva_habilitada` tinyint(1) NOT NULL DEFAULT 0,
  `requiere_respuesta_individual` tinyint(1) NOT NULL DEFAULT 0,
  `puntaje_aprobacion` decimal(5,2) DEFAULT NULL,
  `permite_reintento` tinyint(1) NOT NULL DEFAULT 1,
  `intentos_maximos` int(10) UNSIGNED NOT NULL DEFAULT 3,
  `version` varchar(50) DEFAULT '1.0',
  `version_de_id` int(11) DEFAULT NULL,
  `es_version_actual` tinyint(1) NOT NULL DEFAULT 1,
  `bloqueada_por_version` tinyint(1) NOT NULL DEFAULT 0,
  `bloqueada_at` datetime DEFAULT NULL,
  `bloqueada_por` int(11) DEFAULT NULL,
  `umbral_porcentaje` decimal(5,2) NOT NULL DEFAULT 75.00,
  `estado` enum('borrador','vigente','inactivo') NOT NULL DEFAULT 'borrador',
  `eliminado` tinyint(1) NOT NULL DEFAULT 0,
  `deleted_at` datetime DEFAULT NULL,
  `deleted_by` int(11) DEFAULT NULL,
  `deleted_reason` text DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_instrumento_establecimientos` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_instrumento_puntos` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_instrumento_vinculos` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `pauta_id` int(11) DEFAULT NULL,
  `caracteristica_id` int(11) DEFAULT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `tipo_vinculo` varchar(80) NOT NULL DEFAULT 'principal',
  `observacion` text DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_items` (
  `id` int(11) NOT NULL,
  `instrumento_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `criterio` text NOT NULL,
  `ayuda` text DEFAULT NULL,
  `obligatorio` tinyint(1) NOT NULL DEFAULT 1,
  `requiere_fecha` tinyint(1) NOT NULL DEFAULT 0,
  `tipo_respuesta` enum('cumple_no_cumple','si_no','valor_numerico') NOT NULL DEFAULT 'cumple_no_cumple',
  `tipo_pregunta_lms` enum('ninguna','opcion_unica','opcion_multiple','verdadero_falso','texto_libre') NOT NULL DEFAULT 'ninguna',
  `puntaje` decimal(6,2) NOT NULL DEFAULT 1.00,
  `retroalimentacion` text DEFAULT NULL,
  `seccion_formulario` varchar(220) DEFAULT NULL,
  `tipo_campo_formulario` enum('criterio','texto_corto','texto_largo','fecha','fecha_hora','numero','selector','rut','firma') NOT NULL DEFAULT 'criterio',
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_item_opciones` (
  `id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `texto_opcion` text NOT NULL,
  `valor_opcion` varchar(80) DEFAULT NULL,
  `es_correcta` tinyint(1) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_observacion_respuestas` (
  `id` int(11) NOT NULL,
  `aplicacion_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `respuesta` enum('pendiente','cumple','no_cumple','no_aplica') NOT NULL DEFAULT 'pendiente',
  `valor_numerico` decimal(10,2) DEFAULT NULL,
  `fecha_item` date DEFAULT NULL,
  `observacion` text DEFAULT NULL,
  `respondido_por` int(11) DEFAULT NULL COMMENT 'ID de cormupa_db.usuarios',
  `fecha_respuesta` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE `acreditacion_pautas` (
  `id` int(11) NOT NULL,
  `nombre` varchar(200) NOT NULL,
  `version` varchar(50) DEFAULT NULL,
  `tipo_prestador` varchar(100) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `estado` enum('borrador','vigente','inactiva') NOT NULL DEFAULT 'borrador',
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `creado_por` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_permisos_sugeridos` (
  `id` int(11) NOT NULL,
  `modulo` varchar(120) NOT NULL,
  `permiso` varchar(180) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_planes_mejora` (
  `id` int(11) NOT NULL,
  `evaluacion_id` int(11) NOT NULL,
  `resultado_id` int(11) DEFAULT NULL,
  `establecimiento_id` int(11) DEFAULT NULL,
  `caracteristica_id` int(11) DEFAULT NULL,
  `elemento_id` int(11) DEFAULT NULL,
  `punto_verificacion_id` int(11) DEFAULT NULL,
  `accion_mejora` text DEFAULT NULL,
  `titulo` varchar(255) NOT NULL,
  `descripcion` text NOT NULL,
  `responsable_id` int(11) DEFAULT NULL,
  `fecha_compromiso` date DEFAULT NULL,
  `estado` enum('pendiente','en_proceso','en_revision','cerrado','cancelado') NOT NULL DEFAULT 'pendiente',
  `avance_porcentaje` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `observacion` text DEFAULT NULL,
  `evidencia_cierre` varchar(500) DEFAULT NULL,
  `creado_por` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `cerrado_por` int(11) DEFAULT NULL,
  `fecha_cierre` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_puntos_verificacion` (
  `id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `codigo` varchar(50) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `observacion` text DEFAULT NULL,
  `orden_visual` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `acreditacion_resultados` (
  `id` int(11) NOT NULL,
  `evaluacion_id` int(11) NOT NULL,
  `elemento_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `estado` enum('cumple','no_cumple','no_aplica') DEFAULT NULL,
  `observacion` text DEFAULT NULL,
  `usuario_id` int(11) DEFAULT NULL,
  `fecha_revision` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cat_ambitos` (
  `id` int(11) NOT NULL,
  `codigo` varchar(10) NOT NULL COMMENT 'Ej: DP, GCL',
  `nombre` varchar(150) NOT NULL COMMENT 'Ej: Dignidad del Paciente',
  `descripcion` text DEFAULT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cat_caracteristicas` (
  `id` int(11) NOT NULL,
  `componente_id` int(11) NOT NULL,
  `codigo` varchar(20) NOT NULL COMMENT 'Ej: DP-1.1',
  `descripcion` text NOT NULL,
  `umbral_cumplimiento` decimal(5,2) NOT NULL COMMENT 'Porcentaje exigido. Ej: 100.00, 80.00, 66.00',
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cat_componentes` (
  `id` int(11) NOT NULL,
  `ambito_id` int(11) NOT NULL,
  `codigo` varchar(15) NOT NULL COMMENT 'Ej: DP-1',
  `descripcion` text NOT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cat_elementos_medibles` (
  `id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 0 COMMENT 'Orden de visualización en la pauta',
  `descripcion` text NOT NULL COMMENT 'Ej: Se ha designado un responsable...',
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cat_puntos_verificacion` (
  `id` int(11) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cfg_matriz_verificacion` (
  `elemento_medible_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `activo` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `org_establecimientos` (
  `id` int(11) NOT NULL,
  `nombre` varchar(200) NOT NULL,
  `tipo` enum('ADMINISTRACION','LABORATORIO','CESFAM','CECOF','POSTA_RURAL','SAPU','SAR') NOT NULL,
  `direccion` varchar(250) DEFAULT NULL,
  `activo` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `org_usuarios_establecimientos` (
  `usuario_id` int(11) NOT NULL COMMENT 'ID del usuario en cormupa_db.usuarios',
  `establecimiento_id` int(11) NOT NULL COMMENT 'ID de la sucursal asignada',
  `rol_local` enum('DIRECTOR','ENCARGADO_CALIDAD','AUDITOR','VISUALIZADOR') DEFAULT 'AUDITOR',
  `asignado_por` int(11) DEFAULT NULL COMMENT 'ID del usuario administrador que le dio el permiso',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trn_evaluaciones` (
  `id` int(11) NOT NULL,
  `establecimiento_id` int(11) NOT NULL,
  `auditor_id` int(11) NOT NULL COMMENT 'ID del usuario en cormupa_db.usuarios',
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date DEFAULT NULL COMMENT 'Fecha en que se cierra formalmente la auditoría',
  `estado` enum('BORRADOR','EN_PROCESO','CERRADA','ANULADA') DEFAULT 'BORRADOR',
  `observaciones_generales` text DEFAULT NULL,
  `created_by` int(11) NOT NULL COMMENT 'ID del usuario en cormupa_db.usuarios',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_by` int(11) DEFAULT NULL COMMENT 'ID del usuario en cormupa_db.usuarios',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trn_evaluaciones_detalle` (
  `id` bigint(20) NOT NULL,
  `evaluacion_id` int(11) NOT NULL,
  `elemento_medible_id` int(11) NOT NULL,
  `punto_verificacion_id` int(11) NOT NULL,
  `resultado` enum('CUMPLE','NO_CUMPLE','NO_APLICA') DEFAULT NULL COMMENT 'NULL indica que aún no se ha evaluado',
  `justificacion` text DEFAULT NULL COMMENT 'Obligatorio si es NO_CUMPLE o NO_APLICA',
  `evaluado_por` int(11) DEFAULT NULL COMMENT 'ID del usuario en cormupa_db.usuarios (útil si hay múltiples auditores)',
  `fecha_evaluacion` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trn_evaluaciones_evidencias` (
  `id` bigint(20) NOT NULL,
  `detalle_id` bigint(20) NOT NULL,
  `nombre_original` varchar(255) NOT NULL COMMENT 'Nombre real del archivo subido',
  `ruta_almacenamiento` varchar(500) NOT NULL COMMENT 'Ruta física en el servidor o URL (Ej: /uploads/acreditacion/doc.pdf)',
  `tipo_mime` varchar(100) DEFAULT NULL COMMENT 'application/pdf, image/jpeg, etc.',
  `peso_bytes` int(11) DEFAULT NULL,
  `subido_por` int(11) NOT NULL COMMENT 'ID del usuario en cormupa_db.usuarios',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `trn_resultados_caracteristicas` (
  `id` bigint(20) NOT NULL,
  `evaluacion_id` int(11) NOT NULL,
  `caracteristica_id` int(11) NOT NULL,
  `total_cumple` int(11) DEFAULT 0,
  `total_no_cumple` int(11) DEFAULT 0,
  `total_no_aplica` int(11) DEFAULT 0,
  `total_evaluados` int(11) DEFAULT 0,
  `porcentaje_obtenido` decimal(5,2) DEFAULT 0.00,
  `cumple_umbral` tinyint(1) DEFAULT 0 COMMENT '1 = Aprobado, 0 = Reprobado según el umbral exigido',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `vw_acreditacion_documentos_digitales_resumen`;

CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `vw_acreditacion_documentos_digitales_resumen`  AS SELECT `d`.`id` AS `id`, `d`.`celda_id` AS `celda_id`, `d`.`establecimiento_id` AS `establecimiento_id`, `d`.`caracteristica_id` AS `caracteristica_id`, `d`.`elemento_id` AS `elemento_id`, `d`.`punto_verificacion_id` AS `punto_verificacion_id`, `d`.`codigo_documento` AS `codigo_documento`, `d`.`nombre_documento` AS `nombre_documento`, `d`.`tipo_documento` AS `tipo_documento`, `d`.`version_documental` AS `version_documental`, `d`.`estado` AS `estado`, `d`.`bloqueado` AS `bloqueado`, `d`.`fecha_elaboracion` AS `fecha_elaboracion`, `d`.`fecha_proxima_revision` AS `fecha_proxima_revision`, `d`.`pdf_final_ruta` AS `pdf_final_ruta`, `d`.`codigo_verificacion` AS `codigo_verificacion`, `d`.`es_version_actual` AS `es_version_actual`, `d`.`created_at` AS `created_at`, `d`.`updated_at` AS `updated_at`, count(distinct `p`.`id`) AS `total_participantes`, sum(case when `f`.`estado_firma` = 'firmado' then 1 else 0 end) AS `total_firmas`, sum(case when `o`.`estado` in ('abierta','respondida') then 1 else 0 end) AS `observaciones_abiertas`, count(distinct `a`.`id`) AS `total_anexos` FROM ((((`acreditacion_documentos_digitales` `d` left join `acreditacion_documento_participantes` `p` on(`p`.`documento_id` = `d`.`id`)) left join `acreditacion_documento_firmas` `f` on(`f`.`documento_id` = `d`.`id`)) left join `acreditacion_documento_observaciones` `o` on(`o`.`documento_id` = `d`.`id`)) left join `acreditacion_documento_anexos` `a` on(`a`.`documento_id` = `d`.`id` and `a`.`activo` = 1)) GROUP BY `d`.`id`, `d`.`celda_id`, `d`.`establecimiento_id`, `d`.`caracteristica_id`, `d`.`elemento_id`, `d`.`punto_verificacion_id`, `d`.`codigo_documento`, `d`.`nombre_documento`, `d`.`tipo_documento`, `d`.`version_documental`, `d`.`estado`, `d`.`bloqueado`, `d`.`fecha_elaboracion`, `d`.`fecha_proxima_revision`, `d`.`pdf_final_ruta`, `d`.`codigo_verificacion`, `d`.`es_version_actual`, `d`.`created_at`, `d`.`updated_at` ;

ALTER TABLE `acreditacion_ambitos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_pauta_ambito_codigo` (`pauta_id`,`codigo`),
  ADD KEY `idx_pauta_id` (`pauta_id`);

ALTER TABLE `acreditacion_auditoria`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_auditoria_usuario` (`usuario_id`),
  ADD KEY `idx_auditoria_modulo` (`modulo`),
  ADD KEY `idx_auditoria_accion` (`accion`),
  ADD KEY `idx_auditoria_tabla` (`tabla_afectada`),
  ADD KEY `idx_auditoria_registro` (`registro_id`),
  ADD KEY `idx_auditoria_fecha` (`fecha`);

ALTER TABLE `acreditacion_auditoria_detallada`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_accion` (`accion`),
  ADD KEY `idx_tabla` (`tabla_afectada`,`registro_id`),
  ADD KEY `idx_usuario` (`usuario_id`);

ALTER TABLE `acreditacion_caracteristicas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_componente_caracteristica_codigo` (`componente_id`,`codigo`),
  ADD KEY `idx_componente_id` (`componente_id`);

ALTER TABLE `acreditacion_componentes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_ambito_componente_codigo` (`ambito_id`,`codigo`),
  ADD KEY `idx_ambito_id` (`ambito_id`);

ALTER TABLE `acreditacion_config_alertas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_config_alerta_codigo` (`codigo`);

ALTER TABLE `acreditacion_correos_cola`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_tipo` (`tipo`);

ALTER TABLE `acreditacion_documentos_digitales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_celda` (`celda_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_caracteristica` (`caracteristica_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`),
  ADD KEY `idx_plantilla` (`plantilla_id`),
  ADD KEY `idx_codigo_documento` (`codigo_documento`),
  ADD KEY `idx_tipo_documento` (`tipo_documento`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_version_actual` (`es_version_actual`),
  ADD KEY `idx_codigo_verificacion` (`codigo_verificacion`),
  ADD KEY `idx_documento_origen` (`documento_origen_id`);

ALTER TABLE `acreditacion_documento_anexos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_tipo_anexo` (`tipo_anexo`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_documento_control_cambios`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_doc` (`documento_id`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_documento_distribucion`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_documento_equipo_trabajo`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_doc` (`documento_id`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_documento_establecimientos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_doc_est` (`documento_id`,`establecimiento_id`),
  ADD KEY `idx_doc` (`documento_id`),
  ADD KEY `idx_est` (`establecimiento_id`);

ALTER TABLE `acreditacion_documento_evidencia_vinculo`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_doc_celda_tipo` (`documento_id`,`celda_id`,`tipo_vinculo`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_celda` (`celda_id`),
  ADD KEY `idx_evidencia` (`evidencia_id`);

ALTER TABLE `acreditacion_documento_firmas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_participante` (`participante_id`),
  ADD KEY `idx_usuario` (`usuario_id`),
  ADD KEY `idx_tipo_firma` (`tipo_firma`),
  ADD KEY `idx_estado_firma` (`estado_firma`),
  ADD KEY `idx_codigo_firma` (`codigo_firma`);

ALTER TABLE `acreditacion_documento_historial`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_usuario` (`usuario_id`),
  ADD KEY `idx_accion` (`accion`),
  ADD KEY `idx_fecha` (`fecha`);

ALTER TABLE `acreditacion_documento_notificaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_usuario` (`usuario_id`),
  ADD KEY `idx_estado_envio` (`estado_envio`),
  ADD KEY `idx_tipo` (`tipo_notificacion`);

ALTER TABLE `acreditacion_documento_observaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_seccion` (`seccion_id`),
  ADD KEY `idx_estado` (`estado`);

ALTER TABLE `acreditacion_documento_parametros`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_parametro` (`parametro`);

ALTER TABLE `acreditacion_documento_participantes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_usuario` (`usuario_id`),
  ADD KEY `idx_rol` (`rol_documento`),
  ADD KEY `idx_estado` (`estado_participacion`);

ALTER TABLE `acreditacion_documento_plantillas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_codigo_plantilla` (`codigo`),
  ADD KEY `idx_tipo_documento` (`tipo_documento`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_documento_plantilla_firmas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_plantilla_tipo_firma` (`plantilla_id`,`tipo_firma`,`orden`),
  ADD KEY `idx_plantilla` (`plantilla_id`);

ALTER TABLE `acreditacion_documento_plantilla_secciones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_plantilla_seccion` (`plantilla_id`,`codigo_seccion`),
  ADD KEY `idx_plantilla` (`plantilla_id`),
  ADD KEY `idx_orden` (`orden`);

ALTER TABLE `acreditacion_documento_registro_historico`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_version` (`version_documental`);

ALTER TABLE `acreditacion_documento_secciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_orden` (`orden`),
  ADD KEY `idx_visible` (`visible`);

ALTER TABLE `acreditacion_documento_verificaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_codigo` (`codigo_verificacion`),
  ADD KEY `idx_fecha` (`fecha`);

ALTER TABLE `acreditacion_documento_versiones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_documento` (`documento_id`),
  ADD KEY `idx_version_doc` (`version_documental`),
  ADD KEY `idx_motivo` (`motivo_snapshot`);

ALTER TABLE `acreditacion_elementos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_caracteristica_id` (`caracteristica_id`);

ALTER TABLE `acreditacion_elemento_punto`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_elemento_punto` (`elemento_id`,`punto_verificacion_id`),
  ADD KEY `idx_elemento_id` (`elemento_id`),
  ADD KEY `idx_punto_verificacion_id` (`punto_verificacion_id`);

ALTER TABLE `acreditacion_elemento_puntos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_elemento_punto` (`elemento_id`,`punto_verificacion_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`),
  ADD KEY `idx_activo` (`activo`);

ALTER TABLE `acreditacion_establecimiento_caracteristicas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_est_car` (`establecimiento_id`,`caracteristica_id`);

ALTER TABLE `acreditacion_establecimiento_puntos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_est_punto` (`establecimiento_id`,`punto_nombre`);

ALTER TABLE `acreditacion_evaluaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_pauta_id` (`pauta_id`),
  ADD KEY `idx_establecimiento_id` (`establecimiento_id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_responsable_id` (`responsable_id`);

ALTER TABLE `acreditacion_evaluacion_celdas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_celda` (`establecimiento_id`,`caracteristica_id`,`elemento_id`,`punto_verificacion_id`,`anio`,`mes`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_caracteristica` (`caracteristica_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`),
  ADD KEY `idx_periodo` (`anio`,`mes`);

ALTER TABLE `acreditacion_evidencias`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_evaluacion_id` (`evaluacion_id`),
  ADD KEY `idx_caracteristica_id` (`caracteristica_id`),
  ADD KEY `idx_elemento_id` (`elemento_id`),
  ADD KEY `idx_punto_verificacion_id` (`punto_verificacion_id`),
  ADD KEY `idx_resultado_id` (`resultado_id`);

ALTER TABLE `acreditacion_evidencias_celda`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_celda` (`celda_id`),
  ADD KEY `idx_tipo` (`tipo_evidencia`),
  ADD KEY `idx_revision` (`estado_revision`),
  ADD KEY `idx_version_base` (`version_de_id`);

ALTER TABLE `acreditacion_formulario_slides_intro`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`);

ALTER TABLE `acreditacion_lms_lotes_asignacion`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_fecha_limite` (`fecha_limite`);

ALTER TABLE `acreditacion_lms_materiales`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`);

ALTER TABLE `acreditacion_lms_respuestas_detalle`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_aplicacion` (`aplicacion_id`),
  ADD KEY `idx_item` (`item_id`);

ALTER TABLE `acreditacion_notificaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_usuario` (`usuario_id`),
  ADD KEY `idx_notif_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_notif_estado` (`estado`),
  ADD KEY `idx_notif_prioridad` (`prioridad`),
  ADD KEY `idx_notif_tipo` (`tipo`),
  ADD KEY `idx_notif_fecha` (`created_at`);

ALTER TABLE `acreditacion_observacion_aplicaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_periodo` (`mes_evaluacion`,`anio_evaluacion`),
  ADD KEY `idx_evaluador` (`evaluador_id`),
  ADD KEY `idx_responsable` (`responsable_calidad_id`),
  ADD KEY `fk_obs_app_evaluacion` (`evaluacion_id`);

ALTER TABLE `acreditacion_observacion_asignaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_asignado` (`asignado_a_usuario_id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_fecha_limite` (`fecha_limite`);

ALTER TABLE `acreditacion_observacion_consolidados`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_periodo` (`mes_evaluacion`,`anio_evaluacion`);

ALTER TABLE `acreditacion_observacion_evidencias`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_aplicacion` (`aplicacion_id`);

ALTER TABLE `acreditacion_observacion_instrumentos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_codigo` (`codigo`),
  ADD KEY `idx_pauta` (`pauta_id`),
  ADD KEY `idx_caracteristica` (`caracteristica_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`);

ALTER TABLE `acreditacion_observacion_instrumento_establecimientos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_instrumento_establecimiento` (`instrumento_id`,`establecimiento_id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_establecimiento` (`establecimiento_id`);

ALTER TABLE `acreditacion_observacion_instrumento_puntos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_instrumento_punto` (`instrumento_id`,`punto_verificacion_id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`);

ALTER TABLE `acreditacion_observacion_instrumento_vinculos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`),
  ADD KEY `idx_caracteristica` (`caracteristica_id`),
  ADD KEY `idx_elemento` (`elemento_id`),
  ADD KEY `idx_punto` (`punto_verificacion_id`);

ALTER TABLE `acreditacion_observacion_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_instrumento` (`instrumento_id`);

ALTER TABLE `acreditacion_observacion_item_opciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_item` (`item_id`);

ALTER TABLE `acreditacion_observacion_respuestas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_app_item` (`aplicacion_id`,`item_id`),
  ADD KEY `idx_item` (`item_id`);

ALTER TABLE `acreditacion_pautas`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_nombre` (`nombre`);

ALTER TABLE `acreditacion_permisos_sugeridos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_modulo_permiso` (`modulo`,`permiso`);

ALTER TABLE `acreditacion_planes_mejora`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_evaluacion_id` (`evaluacion_id`),
  ADD KEY `idx_caracteristica_id` (`caracteristica_id`),
  ADD KEY `idx_elemento_id` (`elemento_id`),
  ADD KEY `idx_punto_verificacion_id` (`punto_verificacion_id`),
  ADD KEY `idx_estado` (`estado`),
  ADD KEY `idx_planes_resultado` (`resultado_id`),
  ADD KEY `idx_planes_establecimiento` (`establecimiento_id`),
  ADD KEY `idx_planes_responsable` (`responsable_id`),
  ADD KEY `idx_planes_fecha_compromiso` (`fecha_compromiso`),
  ADD KEY `idx_planes_creado_por` (`creado_por`),
  ADD KEY `idx_planes_cerrado_por` (`cerrado_por`);

ALTER TABLE `acreditacion_puntos_verificacion`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_caracteristica_id` (`caracteristica_id`);

ALTER TABLE `acreditacion_resultados`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_eval_elemento_punto` (`evaluacion_id`,`elemento_id`,`punto_verificacion_id`),
  ADD KEY `idx_evaluacion_id` (`evaluacion_id`),
  ADD KEY `idx_elemento_id` (`elemento_id`),
  ADD KEY `idx_punto_verificacion_id` (`punto_verificacion_id`),
  ADD KEY `idx_estado` (`estado`);

ALTER TABLE `cat_ambitos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`);

ALTER TABLE `cat_caracteristicas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`),
  ADD KEY `idx_cat_caract_comp` (`componente_id`);

ALTER TABLE `cat_componentes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo` (`codigo`),
  ADD KEY `fk_cat_componente_ambito` (`ambito_id`);

ALTER TABLE `cat_elementos_medibles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cat_elemento_caract` (`caracteristica_id`);

ALTER TABLE `cat_puntos_verificacion`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `cfg_matriz_verificacion`
  ADD PRIMARY KEY (`elemento_medible_id`,`punto_verificacion_id`),
  ADD KEY `fk_cfg_matriz_punto` (`punto_verificacion_id`);

ALTER TABLE `org_establecimientos`
  ADD PRIMARY KEY (`id`);

ALTER TABLE `org_usuarios_establecimientos`
  ADD PRIMARY KEY (`usuario_id`,`establecimiento_id`),
  ADD KEY `fk_org_usu_est_establecimiento` (`establecimiento_id`),
  ADD KEY `fk_org_usu_est_asignador` (`asignado_por`);

ALTER TABLE `trn_evaluaciones`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_trn_eval_establecimiento` (`establecimiento_id`),
  ADD KEY `fk_trn_eval_auditor` (`auditor_id`),
  ADD KEY `fk_trn_eval_creator` (`created_by`);

ALTER TABLE `trn_evaluaciones_detalle`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_eval_elemento_punto` (`evaluacion_id`,`elemento_medible_id`,`punto_verificacion_id`),
  ADD KEY `fk_trn_det_elemento` (`elemento_medible_id`),
  ADD KEY `fk_trn_det_punto` (`punto_verificacion_id`),
  ADD KEY `fk_trn_det_evaluador` (`evaluado_por`),
  ADD KEY `idx_trn_det_evaluacion` (`evaluacion_id`);

ALTER TABLE `trn_evaluaciones_evidencias`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_trn_evidencia_detalle` (`detalle_id`),
  ADD KEY `fk_trn_evidencia_usuario` (`subido_por`);

ALTER TABLE `trn_resultados_caracteristicas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_res_eval_caract` (`evaluacion_id`,`caracteristica_id`),
  ADD KEY `fk_trn_res_caracteristica` (`caracteristica_id`);

ALTER TABLE `acreditacion_ambitos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_auditoria`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_auditoria_detallada`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_caracteristicas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_componentes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_config_alertas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_correos_cola`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documentos_digitales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_anexos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_control_cambios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_distribucion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_equipo_trabajo`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_establecimientos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_evidencia_vinculo`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_firmas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_historial`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_notificaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_observaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_parametros`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_participantes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_plantillas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_plantilla_firmas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_plantilla_secciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_registro_historico`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_secciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_verificaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_documento_versiones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_elementos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_elemento_punto`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_elemento_puntos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_establecimiento_caracteristicas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_establecimiento_puntos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_evaluaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_evaluacion_celdas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_evidencias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_evidencias_celda`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_formulario_slides_intro`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_lms_lotes_asignacion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_lms_materiales`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_lms_respuestas_detalle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_notificaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_aplicaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_asignaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_consolidados`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_evidencias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_instrumentos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_instrumento_establecimientos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_instrumento_puntos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_instrumento_vinculos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_item_opciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_observacion_respuestas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_pautas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_permisos_sugeridos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_planes_mejora`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_puntos_verificacion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_resultados`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cat_ambitos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cat_caracteristicas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cat_componentes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cat_elementos_medibles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `cat_puntos_verificacion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `org_establecimientos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `trn_evaluaciones`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE `trn_evaluaciones_detalle`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

ALTER TABLE `trn_evaluaciones_evidencias`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

ALTER TABLE `trn_resultados_caracteristicas`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

ALTER TABLE `acreditacion_ambitos`
  ADD CONSTRAINT `fk_acreditacion_ambitos_pauta` FOREIGN KEY (`pauta_id`) REFERENCES `acreditacion_pautas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_caracteristicas`
  ADD CONSTRAINT `fk_acreditacion_caracteristicas_componente` FOREIGN KEY (`componente_id`) REFERENCES `acreditacion_componentes` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_componentes`
  ADD CONSTRAINT `fk_acreditacion_componentes_ambito` FOREIGN KEY (`ambito_id`) REFERENCES `acreditacion_ambitos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documentos_digitales`
  ADD CONSTRAINT `fk_doc_digital_celda` FOREIGN KEY (`celda_id`) REFERENCES `acreditacion_evaluacion_celdas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_doc_digital_origen` FOREIGN KEY (`documento_origen_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_doc_digital_plantilla` FOREIGN KEY (`plantilla_id`) REFERENCES `acreditacion_documento_plantillas` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_documento_anexos`
  ADD CONSTRAINT `fk_doc_anexo` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_distribucion`
  ADD CONSTRAINT `fk_doc_distribucion` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_evidencia_vinculo`
  ADD CONSTRAINT `fk_doc_evid_vinc_celda` FOREIGN KEY (`celda_id`) REFERENCES `acreditacion_evaluacion_celdas` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_doc_evid_vinc_doc` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_firmas`
  ADD CONSTRAINT `fk_doc_firma_documento` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_doc_firma_participante` FOREIGN KEY (`participante_id`) REFERENCES `acreditacion_documento_participantes` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_documento_historial`
  ADD CONSTRAINT `fk_doc_historial` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_notificaciones`
  ADD CONSTRAINT `fk_doc_notificacion` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_observaciones`
  ADD CONSTRAINT `fk_doc_observacion_documento` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_doc_observacion_seccion` FOREIGN KEY (`seccion_id`) REFERENCES `acreditacion_documento_secciones` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_documento_participantes`
  ADD CONSTRAINT `fk_doc_participante` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_plantilla_firmas`
  ADD CONSTRAINT `fk_doc_plantilla_firma` FOREIGN KEY (`plantilla_id`) REFERENCES `acreditacion_documento_plantillas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_plantilla_secciones`
  ADD CONSTRAINT `fk_doc_plantilla_seccion` FOREIGN KEY (`plantilla_id`) REFERENCES `acreditacion_documento_plantillas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_registro_historico`
  ADD CONSTRAINT `fk_doc_registro_historico` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_secciones`
  ADD CONSTRAINT `fk_doc_seccion` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_verificaciones`
  ADD CONSTRAINT `fk_doc_verificacion` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_documento_versiones`
  ADD CONSTRAINT `fk_doc_version` FOREIGN KEY (`documento_id`) REFERENCES `acreditacion_documentos_digitales` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_elementos`
  ADD CONSTRAINT `fk_acreditacion_elementos_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `acreditacion_caracteristicas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_elemento_punto`
  ADD CONSTRAINT `fk_acreditacion_elemento_punto_elemento` FOREIGN KEY (`elemento_id`) REFERENCES `acreditacion_elementos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_acreditacion_elemento_punto_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `acreditacion_puntos_verificacion` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_evaluaciones`
  ADD CONSTRAINT `fk_acreditacion_evaluaciones_pauta` FOREIGN KEY (`pauta_id`) REFERENCES `acreditacion_pautas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_evidencias`
  ADD CONSTRAINT `fk_acreditacion_evidencias_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `acreditacion_caracteristicas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_acreditacion_evidencias_elemento` FOREIGN KEY (`elemento_id`) REFERENCES `acreditacion_elementos` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_acreditacion_evidencias_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `acreditacion_evaluaciones` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_acreditacion_evidencias_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `acreditacion_puntos_verificacion` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_acreditacion_evidencias_resultado` FOREIGN KEY (`resultado_id`) REFERENCES `acreditacion_resultados` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_evidencias_celda`
  ADD CONSTRAINT `fk_evidencia_celda` FOREIGN KEY (`celda_id`) REFERENCES `acreditacion_evaluacion_celdas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_formulario_slides_intro`
  ADD CONSTRAINT `fk_form_slide_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_aplicaciones`
  ADD CONSTRAINT `fk_obs_app_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `acreditacion_evaluaciones` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_obs_app_instrumento` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`);

ALTER TABLE `acreditacion_observacion_asignaciones`
  ADD CONSTRAINT `fk_obs_asig_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_consolidados`
  ADD CONSTRAINT `fk_obs_cons_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`);

ALTER TABLE `acreditacion_observacion_evidencias`
  ADD CONSTRAINT `fk_obs_evi_app` FOREIGN KEY (`aplicacion_id`) REFERENCES `acreditacion_observacion_aplicaciones` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_instrumentos`
  ADD CONSTRAINT `fk_obs_inst_car` FOREIGN KEY (`caracteristica_id`) REFERENCES `acreditacion_caracteristicas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_obs_inst_elem` FOREIGN KEY (`elemento_id`) REFERENCES `acreditacion_elementos` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_obs_inst_pauta` FOREIGN KEY (`pauta_id`) REFERENCES `acreditacion_pautas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_obs_inst_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `acreditacion_puntos_verificacion` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_observacion_instrumento_establecimientos`
  ADD CONSTRAINT `fk_obs_inst_est_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_instrumento_puntos`
  ADD CONSTRAINT `fk_obs_inst_puntos_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_instrumento_vinculos`
  ADD CONSTRAINT `fk_obs_vinc_inst` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_items`
  ADD CONSTRAINT `fk_obs_items_instrumento` FOREIGN KEY (`instrumento_id`) REFERENCES `acreditacion_observacion_instrumentos` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_observacion_respuestas`
  ADD CONSTRAINT `fk_obs_resp_app` FOREIGN KEY (`aplicacion_id`) REFERENCES `acreditacion_observacion_aplicaciones` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_obs_resp_item` FOREIGN KEY (`item_id`) REFERENCES `acreditacion_observacion_items` (`id`);

ALTER TABLE `acreditacion_planes_mejora`
  ADD CONSTRAINT `fk_acreditacion_planes_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `acreditacion_caracteristicas` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_acreditacion_planes_elemento` FOREIGN KEY (`elemento_id`) REFERENCES `acreditacion_elementos` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_acreditacion_planes_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `acreditacion_evaluaciones` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_acreditacion_planes_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `acreditacion_puntos_verificacion` (`id`) ON DELETE SET NULL;

ALTER TABLE `acreditacion_puntos_verificacion`
  ADD CONSTRAINT `fk_acreditacion_puntos_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `acreditacion_caracteristicas` (`id`) ON DELETE CASCADE;

ALTER TABLE `acreditacion_resultados`
  ADD CONSTRAINT `fk_acreditacion_resultados_elemento` FOREIGN KEY (`elemento_id`) REFERENCES `acreditacion_elementos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_acreditacion_resultados_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `acreditacion_evaluaciones` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_acreditacion_resultados_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `acreditacion_puntos_verificacion` (`id`) ON DELETE CASCADE;

ALTER TABLE `cat_caracteristicas`
  ADD CONSTRAINT `fk_cat_caracteristica_componente` FOREIGN KEY (`componente_id`) REFERENCES `cat_componentes` (`id`);

ALTER TABLE `cat_componentes`
  ADD CONSTRAINT `fk_cat_componente_ambito` FOREIGN KEY (`ambito_id`) REFERENCES `cat_ambitos` (`id`);

ALTER TABLE `cat_elementos_medibles`
  ADD CONSTRAINT `fk_cat_elemento_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `cat_caracteristicas` (`id`) ON DELETE CASCADE;

ALTER TABLE `cfg_matriz_verificacion`
  ADD CONSTRAINT `fk_cfg_matriz_elemento` FOREIGN KEY (`elemento_medible_id`) REFERENCES `cat_elementos_medibles` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_cfg_matriz_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `cat_puntos_verificacion` (`id`) ON DELETE CASCADE;

ALTER TABLE `org_usuarios_establecimientos`
  ADD CONSTRAINT `fk_org_usu_est_asignador` FOREIGN KEY (`asignado_por`) REFERENCES `cormupa_db`.`usuarios` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_org_usu_est_establecimiento` FOREIGN KEY (`establecimiento_id`) REFERENCES `org_establecimientos` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_org_usu_est_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `cormupa_db`.`usuarios` (`id`) ON DELETE CASCADE;

ALTER TABLE `trn_evaluaciones`
  ADD CONSTRAINT `fk_trn_eval_auditor` FOREIGN KEY (`auditor_id`) REFERENCES `cormupa_db`.`usuarios` (`id`),
  ADD CONSTRAINT `fk_trn_eval_creator` FOREIGN KEY (`created_by`) REFERENCES `cormupa_db`.`usuarios` (`id`),
  ADD CONSTRAINT `fk_trn_eval_establecimiento` FOREIGN KEY (`establecimiento_id`) REFERENCES `org_establecimientos` (`id`);

ALTER TABLE `trn_evaluaciones_detalle`
  ADD CONSTRAINT `fk_trn_det_elemento` FOREIGN KEY (`elemento_medible_id`) REFERENCES `cat_elementos_medibles` (`id`),
  ADD CONSTRAINT `fk_trn_det_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `trn_evaluaciones` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_trn_det_evaluador` FOREIGN KEY (`evaluado_por`) REFERENCES `cormupa_db`.`usuarios` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_trn_det_punto` FOREIGN KEY (`punto_verificacion_id`) REFERENCES `cat_puntos_verificacion` (`id`);

ALTER TABLE `trn_evaluaciones_evidencias`
  ADD CONSTRAINT `fk_trn_evidencia_detalle` FOREIGN KEY (`detalle_id`) REFERENCES `trn_evaluaciones_detalle` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_trn_evidencia_usuario` FOREIGN KEY (`subido_por`) REFERENCES `cormupa_db`.`usuarios` (`id`);

ALTER TABLE `trn_resultados_caracteristicas`
  ADD CONSTRAINT `fk_trn_res_caracteristica` FOREIGN KEY (`caracteristica_id`) REFERENCES `cat_caracteristicas` (`id`),
  ADD CONSTRAINT `fk_trn_res_evaluacion` FOREIGN KEY (`evaluacion_id`) REFERENCES `trn_evaluaciones` (`id`) ON DELETE CASCADE;

SET FOREIGN_KEY_CHECKS = 1;
