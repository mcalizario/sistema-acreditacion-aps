<?php





if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'seguridad_sesion.php';
require_once 'DB/conexion.php';

$dbAcreditacion = $conn_acreditacion;
$dbPrincipal    = $conn;

if (!isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

if (!function_exists('usuarioTienePermiso')) {
    function usuarioTienePermiso($menu_item, $componente = null): bool
    {
        $menu_permissions = $_SESSION['menu_permissions'] ?? [];

        if ($componente !== null) {
            return isset($menu_permissions[$menu_item]) && in_array($componente, $menu_permissions[$menu_item], true);
        }

        return isset($menu_permissions[$menu_item]);
    }
}

if (
    !usuarioTienePermiso('Acreditación') &&
    !usuarioTienePermiso('Acreditación', 'Pautas') &&
    !usuarioTienePermiso('Acreditación', 'Estructura')
) {
    header('Location: menu.php');
    exit();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje_exito = '';
$mensaje_error = '';

function h($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

function limpiar($valor): string
{
    return trim((string)$valor);
}

function entero($valor, int $default = 0): int
{
    return is_numeric($valor) ? (int)$valor : $default;
}

function decimal($valor, float $default = 0): float
{
    return is_numeric($valor) ? (float)$valor : $default;
}

function validarCsrf(): bool
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function badgeObligatoria(int $obligatoria): string
{
    return $obligatoria === 1
        ? '<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle">Obligatoria</span>'
        : '<span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">No obligatoria</span>';
}

function normalizarCodigo(string $codigo): string
{
    $codigo = strtoupper(trim($codigo));
    $codigo = str_replace([' ', '_', '–', '—'], ['-', '-', '-', '-'], $codigo);
    $codigo = preg_replace('/[^A-Z0-9\.\-]/', '', $codigo);
    $codigo = preg_replace('/-+/', '-', $codigo);
    return trim($codigo, '-');
}

function obtenerCodigoPadre(mysqli $db, string $tabla, int $id): string
{
    $tablasPermitidas = [
        'acreditacion_ambitos',
        'acreditacion_componentes',
        'acreditacion_caracteristicas'
    ];

    if (!in_array($tabla, $tablasPermitidas, true) || $id <= 0) {
        return '';
    }

    $sql = "SELECT codigo FROM {$tabla} WHERE id = ? LIMIT 1";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return '';
    }

    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return normalizarCodigo((string)($row['codigo'] ?? ''));
}

function siguienteNumeroCodigo(mysqli $db, string $tabla, string $columnaPadre, int $idPadre, string $prefijo): int
{
    $tablasPermitidas = [
        'acreditacion_componentes',
        'acreditacion_caracteristicas',
        'acreditacion_elementos',
        'acreditacion_puntos_verificacion'
    ];

    $columnasPermitidas = [
        'ambito_id',
        'componente_id',
        'caracteristica_id'
    ];

    if (
        !in_array($tabla, $tablasPermitidas, true) ||
        !in_array($columnaPadre, $columnasPermitidas, true) ||
        $idPadre <= 0 ||
        $prefijo === ''
    ) {
        return 1;
    }

    $sql = "SELECT codigo FROM {$tabla} WHERE {$columnaPadre} = ? AND codigo LIKE ?";
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        return 1;
    }

    $like = $prefijo . '%';
    $stmt->bind_param('is', $idPadre, $like);
    $stmt->execute();
    $res = $stmt->get_result();

    $max = 0;
    $regex = '/^' . preg_quote($prefijo, '/') . '(\d+)$/i';

    while ($row = $res->fetch_assoc()) {
        $codigo = normalizarCodigo((string)($row['codigo'] ?? ''));
        if (preg_match($regex, $codigo, $m)) {
            $num = (int)$m[1];
            if ($num > $max) {
                $max = $num;
            }
        }
    }

    $stmt->close();

    return $max + 1;
}

function generarCodigoComponente(mysqli $db, int $ambito_id): string
{
    $codigoAmbito = obtenerCodigoPadre($db, 'acreditacion_ambitos', $ambito_id);
    if ($codigoAmbito === '') {
        return '';
    }

    $prefijo = $codigoAmbito . '-';
    $numero = siguienteNumeroCodigo($db, 'acreditacion_componentes', 'ambito_id', $ambito_id, $prefijo);

    return $prefijo . $numero;
}

function generarCodigoCaracteristica(mysqli $db, int $componente_id): string
{
    $codigoComponente = obtenerCodigoPadre($db, 'acreditacion_componentes', $componente_id);
    if ($codigoComponente === '') {
        return '';
    }

    $prefijo = $codigoComponente . '.';
    $numero = siguienteNumeroCodigo($db, 'acreditacion_caracteristicas', 'componente_id', $componente_id, $prefijo);

    return $prefijo . $numero;
}

function generarCodigoElemento(mysqli $db, int $caracteristica_id): string
{
    $codigoCaracteristica = obtenerCodigoPadre($db, 'acreditacion_caracteristicas', $caracteristica_id);
    if ($codigoCaracteristica === '') {
        return '';
    }

    $prefijo = $codigoCaracteristica . '-EM';
    $numero = siguienteNumeroCodigo($db, 'acreditacion_elementos', 'caracteristica_id', $caracteristica_id, $prefijo);

    return $prefijo . $numero;
}

function generarCodigoPunto(mysqli $db, int $caracteristica_id): string
{
    $codigoCaracteristica = obtenerCodigoPadre($db, 'acreditacion_caracteristicas', $caracteristica_id);
    if ($codigoCaracteristica === '') {
        return '';
    }

    $prefijo = $codigoCaracteristica . '-PV';
    $numero = siguienteNumeroCodigo($db, 'acreditacion_puntos_verificacion', 'caracteristica_id', $caracteristica_id, $prefijo);

    return $prefijo . $numero;
}

$pauta_id = isset($_GET['pauta_id']) ? entero($_GET['pauta_id']) : 0;
if ($pauta_id <= 0 && isset($_POST['pauta_id_hidden'])) {
    $pauta_id = entero($_POST['pauta_id_hidden']);
}




if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validarCsrf()) {
        $mensaje_error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $accion = limpiar($_POST['accion'] ?? '');

         
        if ($accion === 'crear_ambito') {
            $pauta_id_post = entero($_POST['pauta_id_hidden'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($pauta_id_post <= 0 || $codigo === '' || $nombre === '') {
                $mensaje_error = 'Debes completar código y nombre del ámbito.';
            } else {
                $sql = "INSERT INTO acreditacion_ambitos (pauta_id, codigo, nombre, descripcion, orden_visual)
                        VALUES (?, ?, ?, ?, ?)";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('isssi', $pauta_id_post, $codigo, $nombre, $descripcion, $orden_visual);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Ámbito creado correctamente.';
                        $pauta_id = $pauta_id_post;
                    } else {
                        $mensaje_error = 'Error al crear el ámbito: ' . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar creación de ámbito: ' . $dbAcreditacion->error;
                }
            }
        }

         
        if ($accion === 'crear_componente') {
            $pauta_id_post = entero($_POST['pauta_id_hidden'] ?? 0);
            $ambito_id = entero($_POST['ambito_id'] ?? 0);
            $codigo = normalizarCodigo(limpiar($_POST['codigo'] ?? ''));
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($ambito_id > 0 && $codigo === '') {
                $codigo = generarCodigoComponente($dbAcreditacion, $ambito_id);
            }

            if ($ambito_id <= 0 || $nombre === '') {
                $mensaje_error = 'Debes seleccionar ámbito padre y completar el nombre del componente.';
            } elseif ($codigo === '') {
                $mensaje_error = 'No fue posible generar el código automático del componente. Revisa que el ámbito tenga código.';
            } else {
                $sql = "INSERT INTO acreditacion_componentes (ambito_id, codigo, nombre, descripcion, orden_visual)
                        VALUES (?, ?, ?, ?, ?)";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('isssi', $ambito_id, $codigo, $nombre, $descripcion, $orden_visual);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Componente creado correctamente con código automático: ' . $codigo;
                        $pauta_id = $pauta_id_post;
                    } else {
                        $mensaje_error = 'Error al crear el componente: ' . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar creación de componente: ' . $dbAcreditacion->error;
                }
            }
        }

         
        if ($accion === 'crear_caracteristica') {
            $pauta_id_post = entero($_POST['pauta_id_hidden'] ?? 0);
            $componente_id = entero($_POST['componente_id'] ?? 0);
            $codigo = normalizarCodigo(limpiar($_POST['codigo'] ?? ''));
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $umbral_texto = limpiar($_POST['umbral_texto'] ?? '');
            $umbral_porcentaje = decimal($_POST['umbral_porcentaje'] ?? 0);
            $observaciones = limpiar($_POST['observaciones'] ?? '');
            $obligatoria = isset($_POST['obligatoria']) ? 1 : 0;
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($componente_id > 0 && $codigo === '') {
                $codigo = generarCodigoCaracteristica($dbAcreditacion, $componente_id);
            }

            if ($componente_id <= 0 || $nombre === '') {
                $mensaje_error = 'Debes seleccionar componente padre y completar el nombre de la característica.';
            } elseif ($codigo === '') {
                $mensaje_error = 'No fue posible generar el código automático de la característica. Revisa que el componente tenga código.';
            } else {
                $sql = "INSERT INTO acreditacion_caracteristicas
                        (componente_id, codigo, nombre, descripcion, umbral_texto, umbral_porcentaje, observaciones, obligatoria, orden_visual)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('issssdsii', $componente_id, $codigo, $nombre, $descripcion, $umbral_texto, $umbral_porcentaje, $observaciones, $obligatoria, $orden_visual);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Característica creada correctamente con código automático: ' . $codigo;
                        $pauta_id = $pauta_id_post;
                    } else {
                        $mensaje_error = 'Error al crear la característica: ' . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    $mensaje_error = 'Error al preparar creación de característica: ' . $dbAcreditacion->error;
                }
            }
        }

         
        if ($accion === 'crear_punto') {
            $pauta_id_post = entero($_POST['pauta_id_hidden'] ?? 0);
            $caracteristica_id = entero($_POST['caracteristica_id'] ?? 0);

            $codigos       = $_POST['codigo'] ?? [];
            $nombres       = $_POST['nombre'] ?? [];
            $observaciones = $_POST['observacion'] ?? [];
            $ordenes       = $_POST['orden_visual'] ?? [];

            if (!is_array($codigos))       { $codigos = [$codigos]; }
            if (!is_array($nombres))       { $nombres = [$nombres]; }
            if (!is_array($observaciones)) { $observaciones = [$observaciones]; }
            if (!is_array($ordenes))       { $ordenes = [$ordenes]; }

            if ($caracteristica_id <= 0) {
                $mensaje_error = 'Debes seleccionar la característica padre.';
            } else {
                $dbAcreditacion->begin_transaction();
                try {
                    $sql = "INSERT INTO acreditacion_puntos_verificacion
                            (caracteristica_id, codigo, nombre, observacion, orden_visual)
                            VALUES (?, ?, ?, ?, ?)";
                    $stmt = $dbAcreditacion->prepare($sql);
                    if (!$stmt) {
                        throw new Exception($dbAcreditacion->error);
                    }

                    $contador = 0;
                    $codigosCreados = [];
                    foreach ($nombres as $index => $nombreItem) {
                        $codigoItem      = normalizarCodigo(limpiar($codigos[$index] ?? ''));
                        $nombreItem      = limpiar($nombreItem ?? '');
                        $observacionItem = limpiar($observaciones[$index] ?? '');
                        $ordenItem       = entero($ordenes[$index] ?? 0);

                        if ($nombreItem === '') {
                            continue;
                        }

                        if ($codigoItem === '') {
                            $codigoItem = generarCodigoPunto($dbAcreditacion, $caracteristica_id);
                        }

                        if ($codigoItem === '') {
                            throw new Exception('No fue posible generar el código automático del punto. Revisa que la característica tenga código.');
                        }

                        $stmt->bind_param('isssi', $caracteristica_id, $codigoItem, $nombreItem, $observacionItem, $ordenItem);
                        if (!$stmt->execute()) {
                            throw new Exception($stmt->error);
                        }
                        $contador++;
                        $codigosCreados[] = $codigoItem;
                    }
                    $stmt->close();

                    if ($contador <= 0) {
                        throw new Exception('Debes ingresar al menos un nombre de punto de verificación.');
                    }

                    $dbAcreditacion->commit();
                    $mensaje_exito = 'Punto(s) de verificación creado(s) correctamente. Total: ' . $contador . '. Códigos: ' . implode(', ', $codigosCreados);
                    $pauta_id = $pauta_id_post;
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'Error al crear punto(s): ' . $e->getMessage();
                }
            }
        }

         
        if ($accion === 'crear_elemento') {
            $pauta_id_post = entero($_POST['pauta_id_hidden'] ?? 0);
            $caracteristica_id = entero($_POST['caracteristica_id'] ?? 0);
            $codigo = normalizarCodigo(limpiar($_POST['codigo'] ?? ''));
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);
            $puntosSeleccionados = $_POST['puntos_verificacion'] ?? [];

            if ($caracteristica_id > 0 && $codigo === '') {
                $codigo = generarCodigoElemento($dbAcreditacion, $caracteristica_id);
            }

            if ($caracteristica_id <= 0 || $descripcion === '') {
                $mensaje_error = 'Debes seleccionar característica padre y completar la descripción del elemento.';
            } elseif ($codigo === '') {
                $mensaje_error = 'No fue posible generar el código automático del elemento. Revisa que la característica tenga código.';
            } else {
                $dbAcreditacion->begin_transaction();
                try {
                    $sql = "INSERT INTO acreditacion_elementos (caracteristica_id, codigo, descripcion, orden_visual)
                            VALUES (?, ?, ?, ?)";
                    $stmt = $dbAcreditacion->prepare($sql);
                    if (!$stmt) {
                        throw new Exception($dbAcreditacion->error);
                    }
                    $stmt->bind_param('issi', $caracteristica_id, $codigo, $descripcion, $orden_visual);
                    if (!$stmt->execute()) {
                        throw new Exception($stmt->error);
                    }
                    $elemento_id = (int)$stmt->insert_id;
                    $stmt->close();

                    if (!empty($puntosSeleccionados) && is_array($puntosSeleccionados)) {
                        $sqlRel = "INSERT INTO acreditacion_elemento_punto (elemento_id, punto_verificacion_id, aplica)
                                   VALUES (?, ?, 1)";
                        $stmtRel = $dbAcreditacion->prepare($sqlRel);
                        if (!$stmtRel) {
                            throw new Exception($dbAcreditacion->error);
                        }
                        foreach ($puntosSeleccionados as $punto_id) {
                            $punto_id = entero($punto_id);
                            if ($punto_id > 0) {
                                $stmtRel->bind_param('ii', $elemento_id, $punto_id);
                                if (!$stmtRel->execute()) {
                                    throw new Exception($stmtRel->error);
                                }
                            }
                        }
                        $stmtRel->close();
                    }

                    $dbAcreditacion->commit();
                    $mensaje_exito = 'Elemento medible creado correctamente con código automático: ' . $codigo;
                    $pauta_id = $pauta_id_post;
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'Error al crear elemento: ' . $e->getMessage();
                }
            }
        }

         
        if ($accion === 'editar_ambito') {
            $id = entero($_POST['id_editar'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($id > 0 && $codigo !== '' && $nombre !== '') {
                $sql = "UPDATE acreditacion_ambitos SET codigo=?, nombre=?, descripcion=?, orden_visual=? WHERE id=?";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('sssii', $codigo, $nombre, $descripcion, $orden_visual, $id);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Ámbito actualizado correctamente.';
                    } else {
                        $mensaje_error = 'Error al actualizar el ámbito: ' . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }

         
        if ($accion === 'editar_componente') {
            $id = entero($_POST['id_editar'] ?? 0);
            $ambito_id = entero($_POST['ambito_id'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($id > 0 && $ambito_id > 0 && $codigo !== '' && $nombre !== '') {
                $sql = "UPDATE acreditacion_componentes SET ambito_id=?, codigo=?, nombre=?, descripcion=?, orden_visual=? WHERE id=?";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('isssii', $ambito_id, $codigo, $nombre, $descripcion, $orden_visual, $id);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Componente actualizado correctamente.';
                    } else {
                        $mensaje_error = 'Error al actualizar el componente: ' . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }

         
        if ($accion === 'editar_caracteristica') {
            $id = entero($_POST['id_editar'] ?? 0);
            $componente_id = entero($_POST['componente_id'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $nombre = limpiar($_POST['nombre'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $umbral_texto = limpiar($_POST['umbral_texto'] ?? '');
            $umbral_porcentaje = decimal($_POST['umbral_porcentaje'] ?? 0);
            $observaciones = limpiar($_POST['observaciones'] ?? '');
            $obligatoria = isset($_POST['obligatoria']) ? 1 : 0;
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($id > 0 && $componente_id > 0 && $codigo !== '' && $nombre !== '') {
                $sql = "UPDATE acreditacion_caracteristicas
                        SET componente_id=?, codigo=?, nombre=?, descripcion=?, umbral_texto=?, umbral_porcentaje=?, observaciones=?, obligatoria=?, orden_visual=?
                        WHERE id=?";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('issssdsiii', $componente_id, $codigo, $nombre, $descripcion, $umbral_texto, $umbral_porcentaje, $observaciones, $obligatoria, $orden_visual, $id);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Característica actualizada correctamente.';
                    } else {
                        $mensaje_error = 'Error al actualizar característica: ' . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }

         
        if ($accion === 'editar_punto') {
            $id = entero($_POST['id_editar'] ?? 0);
            $caracteristica_id = entero($_POST['caracteristica_id'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $nombre = limpiar($_POST['nombre'] ?? '');
            $observacion = limpiar($_POST['observacion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($id > 0 && $caracteristica_id > 0 && $nombre !== '') {
                $sql = "UPDATE acreditacion_puntos_verificacion
                        SET caracteristica_id=?, codigo=?, nombre=?, observacion=?, orden_visual=?
                        WHERE id=?";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('isssii', $caracteristica_id, $codigo, $nombre, $observacion, $orden_visual, $id);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Punto actualizado correctamente.';
                    } else {
                        $mensaje_error = 'Error al actualizar punto: ' . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }

         
        if ($accion === 'editar_elemento') {
            $id = entero($_POST['id_editar'] ?? 0);
            $caracteristica_id = entero($_POST['caracteristica_id'] ?? 0);
            $codigo = limpiar($_POST['codigo'] ?? '');
            $descripcion = limpiar($_POST['descripcion'] ?? '');
            $orden_visual = entero($_POST['orden_visual'] ?? 0);

            if ($id > 0 && $caracteristica_id > 0 && $descripcion !== '') {
                $sql = "UPDATE acreditacion_elementos SET caracteristica_id=?, codigo=?, descripcion=?, orden_visual=? WHERE id=?";
                if ($stmt = $dbAcreditacion->prepare($sql)) {
                    $stmt->bind_param('issii', $caracteristica_id, $codigo, $descripcion, $orden_visual, $id);
                    if ($stmt->execute()) {
                        $mensaje_exito = 'Elemento actualizado correctamente.';
                    } else {
                        $mensaje_error = 'Error al actualizar elemento: ' . $stmt->error;
                    }
                    $stmt->close();
                }
            }
        }

         
        $acciones_eliminar = [
            'eliminar_ambito' => 'acreditacion_ambitos',
            'eliminar_componente' => 'acreditacion_componentes',
            'eliminar_caracteristica' => 'acreditacion_caracteristicas',
            'eliminar_punto' => 'acreditacion_puntos_verificacion',
            'eliminar_elemento' => 'acreditacion_elementos'
        ];

        if (array_key_exists($accion, $acciones_eliminar)) {
            $id = entero($_POST['id_eliminar'] ?? 0);
            $tabla = $acciones_eliminar[$accion];

            if ($id > 0) {
                $dbAcreditacion->begin_transaction();
                try {
                    if ($accion === 'eliminar_elemento') {
                        if (!$dbAcreditacion->query("DELETE FROM acreditacion_elemento_punto WHERE elemento_id = " . (int)$id)) {
                            throw new Exception($dbAcreditacion->error);
                        }
                    }

                    if ($accion === 'eliminar_punto') {
                        if (!$dbAcreditacion->query("DELETE FROM acreditacion_elemento_punto WHERE punto_verificacion_id = " . (int)$id)) {
                            throw new Exception($dbAcreditacion->error);
                        }
                    }

                    $sql = "DELETE FROM `$tabla` WHERE id = ?";
                    $stmt = $dbAcreditacion->prepare($sql);
                    if (!$stmt) {
                        throw new Exception($dbAcreditacion->error);
                    }
                    $stmt->bind_param('i', $id);
                    if (!$stmt->execute()) {
                        throw new Exception($stmt->error);
                    }
                    $stmt->close();

                    $dbAcreditacion->commit();
                    $mensaje_exito = 'Registro eliminado correctamente.';
                } catch (Exception $e) {
                    $dbAcreditacion->rollback();
                    $mensaje_error = 'No se puede eliminar. Verifica que no existan registros dependientes. Detalle: ' . $e->getMessage();
                }
            }
        }
    }
}




$pautas = [];
$sqlPautas = "SELECT id, nombre, version, estado FROM acreditacion_pautas ORDER BY id DESC";
$resPautas = $dbAcreditacion->query($sqlPautas);
if ($resPautas) {
    while ($row = $resPautas->fetch_assoc()) {
        $pautas[] = $row;
    }
}

$pautaActual = null;
if ($pauta_id > 0) {
    $sql = "SELECT id, nombre, version, descripcion, estado FROM acreditacion_pautas WHERE id = ? LIMIT 1";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $pautaActual = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$ambitos = [];
if ($pauta_id > 0) {
    $sql = "SELECT id, codigo, nombre, descripcion, orden_visual FROM acreditacion_ambitos WHERE pauta_id = ? ORDER BY orden_visual ASC, id ASC";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $ambitos[] = $row;
        }
        $stmt->close();
    }
}

$componentes = [];
if ($pauta_id > 0) {
    $sql = "SELECT c.id, c.ambito_id, c.codigo, c.nombre, c.descripcion, c.orden_visual
            FROM acreditacion_componentes c
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            WHERE a.pauta_id = ?
            ORDER BY a.orden_visual ASC, a.id ASC, c.orden_visual ASC, c.id ASC";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $componentes[] = $row;
        }
        $stmt->close();
    }
}

$caracteristicas = [];
if ($pauta_id > 0) {
    $sql = "SELECT ca.id, ca.componente_id, ca.codigo, ca.nombre, ca.descripcion, ca.umbral_texto, ca.umbral_porcentaje, ca.observaciones, ca.obligatoria, ca.orden_visual
            FROM acreditacion_caracteristicas ca
            INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            WHERE a.pauta_id = ?
            ORDER BY a.orden_visual ASC, a.id ASC, c.orden_visual ASC, c.id ASC, ca.orden_visual ASC, ca.id ASC";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $caracteristicas[] = $row;
        }
        $stmt->close();
    }
}

$puntos = [];
if ($pauta_id > 0) {
    $sql = "SELECT pv.id, pv.caracteristica_id, pv.codigo, pv.nombre, pv.observacion, pv.orden_visual
            FROM acreditacion_puntos_verificacion pv
            INNER JOIN acreditacion_caracteristicas ca ON ca.id = pv.caracteristica_id
            INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            WHERE a.pauta_id = ?
            ORDER BY ca.orden_visual ASC, ca.id ASC, pv.orden_visual ASC, pv.id ASC";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $puntos[] = $row;
        }
        $stmt->close();
    }
}

$relacionesElementoPunto = [];
if ($pauta_id > 0) {
    $sql = "SELECT ep.elemento_id, ep.punto_verificacion_id
            FROM acreditacion_elemento_punto ep
            INNER JOIN acreditacion_elementos e ON e.id = ep.elemento_id
            INNER JOIN acreditacion_caracteristicas ca ON ca.id = e.caracteristica_id
            INNER JOIN acreditacion_componentes c ON c.id = ca.componente_id
            INNER JOIN acreditacion_ambitos a ON a.id = c.ambito_id
            WHERE a.pauta_id = ?";
    if ($stmt = $dbAcreditacion->prepare($sql)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $relacionesElementoPunto[(int)$row['elemento_id']][] = (int)$row['punto_verificacion_id'];
        }
        $stmt->close();
    }
}




$estructura = [];
if ($pauta_id > 0) {
    $sqlTree = "
        SELECT
            a.id AS ambito_id,
            a.codigo AS ambito_codigo,
            a.nombre AS ambito_nombre,
            a.descripcion AS ambito_descripcion,
            a.orden_visual AS ambito_orden,

            c.id AS componente_id,
            c.codigo AS componente_codigo,
            c.nombre AS componente_nombre,
            c.descripcion AS componente_descripcion,
            c.orden_visual AS componente_orden,

            ca.id AS caracteristica_id,
            ca.codigo AS caracteristica_codigo,
            ca.nombre AS caracteristica_nombre,
            ca.descripcion AS caracteristica_descripcion,
            ca.umbral_texto,
            ca.umbral_porcentaje,
            ca.observaciones AS caracteristica_observaciones,
            ca.obligatoria,
            ca.orden_visual AS caracteristica_orden,

            pv.id AS punto_id,
            pv.codigo AS punto_codigo,
            pv.nombre AS punto_nombre,
            pv.observacion AS punto_observacion,
            pv.orden_visual AS punto_orden,

            e.id AS elemento_id,
            e.codigo AS elemento_codigo,
            e.descripcion AS elemento_descripcion,
            e.orden_visual AS elemento_orden
        FROM acreditacion_ambitos a
        LEFT JOIN acreditacion_componentes c ON c.ambito_id = a.id
        LEFT JOIN acreditacion_caracteristicas ca ON ca.componente_id = c.id
        LEFT JOIN acreditacion_puntos_verificacion pv ON pv.caracteristica_id = ca.id
        LEFT JOIN acreditacion_elementos e ON e.caracteristica_id = ca.id
        WHERE a.pauta_id = ?
        ORDER BY
            a.orden_visual ASC, a.id ASC,
            c.orden_visual ASC, c.id ASC,
            ca.orden_visual ASC, ca.id ASC,
            pv.orden_visual ASC, pv.id ASC,
            e.orden_visual ASC, e.id ASC
    ";

    if ($stmt = $dbAcreditacion->prepare($sqlTree)) {
        $stmt->bind_param('i', $pauta_id);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($row = $res->fetch_assoc()) {
            $ambito_id = !empty($row['ambito_id']) ? (int)$row['ambito_id'] : 0;
            $componente_id = !empty($row['componente_id']) ? (int)$row['componente_id'] : 0;
            $caracteristica_id = !empty($row['caracteristica_id']) ? (int)$row['caracteristica_id'] : 0;
            $punto_id = !empty($row['punto_id']) ? (int)$row['punto_id'] : 0;
            $elemento_id = !empty($row['elemento_id']) ? (int)$row['elemento_id'] : 0;

            if (!isset($estructura[$ambito_id])) {
                $estructura[$ambito_id] = [
                    'id' => $ambito_id,
                    'codigo' => $row['ambito_codigo'],
                    'nombre' => $row['ambito_nombre'],
                    'descripcion' => $row['ambito_descripcion'],
                    'orden' => $row['ambito_orden'],
                    'componentes' => []
                ];
            }

            if ($componente_id > 0 && !isset($estructura[$ambito_id]['componentes'][$componente_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id] = [
                    'id' => $componente_id,
                    'ambito_id' => $ambito_id,
                    'codigo' => $row['componente_codigo'],
                    'nombre' => $row['componente_nombre'],
                    'descripcion' => $row['componente_descripcion'],
                    'orden' => $row['componente_orden'],
                    'caracteristicas' => []
                ];
            }

            if ($componente_id > 0 && $caracteristica_id > 0 && !isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id] = [
                    'id' => $caracteristica_id,
                    'componente_id' => $componente_id,
                    'codigo' => $row['caracteristica_codigo'],
                    'nombre' => $row['caracteristica_nombre'],
                    'descripcion' => $row['caracteristica_descripcion'],
                    'umbral_texto' => $row['umbral_texto'],
                    'umbral_porcentaje' => $row['umbral_porcentaje'],
                    'observaciones' => $row['caracteristica_observaciones'],
                    'obligatoria' => (int)$row['obligatoria'],
                    'orden' => $row['caracteristica_orden'],
                    'puntos' => [],
                    'elementos' => []
                ];
            }

            if ($caracteristica_id > 0 && $punto_id > 0 && !isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['puntos'][$punto_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['puntos'][$punto_id] = [
                    'id' => $punto_id,
                    'caracteristica_id' => $caracteristica_id,
                    'codigo' => $row['punto_codigo'],
                    'nombre' => $row['punto_nombre'],
                    'observacion' => $row['punto_observacion'],
                    'orden' => $row['punto_orden']
                ];
            }

            if ($caracteristica_id > 0 && $elemento_id > 0 && !isset($estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['elementos'][$elemento_id])) {
                $estructura[$ambito_id]['componentes'][$componente_id]['caracteristicas'][$caracteristica_id]['elementos'][$elemento_id] = [
                    'id' => $elemento_id,
                    'caracteristica_id' => $caracteristica_id,
                    'codigo' => $row['elemento_codigo'],
                    'descripcion' => $row['elemento_descripcion'],
                    'orden' => $row['elemento_orden'],
                    'puntos_asociados' => $relacionesElementoPunto[$elemento_id] ?? []
                ];
            }
        }
        $stmt->close();
    }
}

$totalAmbitos = count($ambitos);
$totalComponentes = count($componentes);
$totalCaracteristicas = count($caracteristicas);
$totalPuntos = count($puntos);
$totalElementos = 0;
foreach ($estructura as $ambitoTmp) {
    foreach ($ambitoTmp['componentes'] as $compTmp) {
        foreach ($compTmp['caracteristicas'] as $carTmp) {
            $totalElementos += count($carTmp['elementos']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Acreditación - Estructura</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --aps-blue: #0d6efd;
            --aps-green: #198754;
            --aps-yellow: #ffc107;
            --aps-cyan: #22b8cf;
            --aps-purple: #6f42c1;
            --soft-bg: #f4f7fb;
            --card-border: #e8edf5;
            --text-main: #111827;
        }
        body { background: var(--soft-bg); color: var(--text-main); }
        .page-card, .form-card, .tree-card, .mini-card { border: 0; border-radius: 20px; box-shadow: 0 10px 24px rgba(15, 23, 42, 0.06); }
        .section-label { font-size: .78rem; text-transform: uppercase; letter-spacing: .5px; color: #6c757d; font-weight: 800; }
        .form-label { font-size: .82rem; font-weight: 700; }
        .sticky-panel { position: sticky; top: 1rem; }
        .code-chip { display: inline-block; padding: .28rem .55rem; border-radius: 999px; background: #e9ecef; color: #495057; font-size: .72rem; font-weight: 800; white-space: nowrap; }
        .small-muted { font-size: .82rem; color: #6c757d; }
        .scroll-soft { max-height: 260px; overflow-y: auto; }
        .estructura-layout.layout-expanded #panelFormularioEstructura { display: none; }
        .estructura-layout.layout-expanded #panelArbolEstructura { width: 100%; flex: 0 0 100%; max-width: 100%; }
        .estructura-toolbar { background: #fff; border: 1px solid var(--card-border); border-radius: 18px; padding: .75rem; box-shadow: 0 8px 20px rgba(15, 23, 42, .04); }
        .stat-pill { border: 1px solid #edf1f7; background: #fff; border-radius: 16px; padding: .75rem .9rem; min-height: 76px; }
        .stat-pill .value { font-size: 1.35rem; font-weight: 900; line-height: 1; }
        .nav-pills .nav-link.active { box-shadow: 0 6px 15px rgba(13, 110, 253, .18); }
        .custom-accordion .accordion-item { background-color: transparent; }
        .custom-accordion .accordion-button { border: none; transition: all .2s ease-in-out; }
        .custom-accordion .accordion-button:focus { box-shadow: none; }
        .custom-accordion .accordion-button:not(.collapsed) { box-shadow: 0 4px 12px rgba(0,0,0,.05); }
        .tree-ambito.accordion-button { border-left: 5px solid var(--aps-blue); background: #f8fbff; color: #212529; }
        .tree-ambito.accordion-button:not(.collapsed) { background: #e9f2ff; }
        .tree-componente.accordion-button { border-left: 4px solid var(--aps-green); background: #f8fffb; color: #212529; }
        .tree-componente.accordion-button:not(.collapsed) { background: #e5fbee; }
        .tree-caracteristica.accordion-button { border-left: 4px solid var(--aps-yellow); background: #fffdf6; color: #212529; }
        .tree-caracteristica.accordion-button:not(.collapsed) { background: #fff8e1; }
        .header-content { display: flex; flex-direction: column; width: 100%; padding-right: 15px; }
        .tree-punto, .tree-elemento { border-radius: 18px; box-shadow: 0 8px 20px rgba(15, 23, 42, .05); height: 100%; }
        .tree-punto { border-left: 5px solid var(--aps-cyan); background: #eef9fc; }
        .tree-elemento { border-left: 5px solid var(--aps-purple); background: #f5f1ff; }
        .tree-punto-title { color: #0b7285; }
        .tree-elemento-title { color: #6f42c1; }
        .btn-action-small { padding: .18rem .48rem; font-size: .75rem; border-radius: 8px; }
        .tree-list-item { border-bottom: 1px solid rgba(15, 23, 42, .08); padding-bottom: .65rem; margin-bottom: .7rem; }
        .tree-list-item:last-child { border-bottom: 0; margin-bottom: 0; padding-bottom: 0; }
        .btn-soft-primary { color: #0d6efd; background: #eff6ff; border: 1px solid #dbeafe; }
        .btn-soft-danger { color: #dc3545; background: #fff1f2; border: 1px solid #ffe4e6; }
        .auto-code-box { background: #f8fafc; border-style: dashed; font-weight: 700; color: #64748b; }
        @media (max-width: 1199.98px) { .sticky-panel { position: relative; top: 0; } }
    </style>
</head>
<body>

<?php include 'navegacion.php'; ?>

<form id="formDelete" method="POST" style="display:none;">
    <input type="hidden" name="accion" id="delete_accion">
    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
    <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
    <input type="hidden" name="id_eliminar" id="delete_id">
</form>

<div class="container-fluid px-0">
    <div class="card page-card mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                <div>
                    <div class="section-label mb-1">Acreditación / Pautas y Estructura</div>
                    <h1 class="h3 fw-bold mb-1">Administración de Estructura</h1>
                    <p class="text-muted mb-0">Organiza la pauta por ámbitos, componentes, características, puntos de verificación y elementos medibles.</p>
                    <div class="alert alert-info border-0 rounded-4 py-2 px-3 small mt-3 mb-0">
                        <i class="bi bi-magic me-1"></i>
                        <strong>Códigos automáticos:</strong> componente, característica, punto y elemento se generan al guardar. Solo el ámbito mantiene código manual.
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                    <a href="AcreditacionPautas.php" class="btn btn-outline-secondary rounded-3">
                        <i class="bi bi-arrow-left me-2"></i>Volver a Pautas
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($mensaje_exito !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= h($mensaje_exito) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($mensaje_error !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= h($mensaje_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($pautaActual): ?>
        <div class="row g-3 mb-4">
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Ámbitos</div><div class="value text-primary"><?= (int)$totalAmbitos ?></div></div></div>
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Componentes</div><div class="value text-success"><?= (int)$totalComponentes ?></div></div></div>
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Características</div><div class="value text-warning"><?= (int)$totalCaracteristicas ?></div></div></div>
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Puntos</div><div class="value text-info"><?= (int)$totalPuntos ?></div></div></div>
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Elementos</div><div class="value" style="color:#6f42c1;"><?= (int)$totalElementos ?></div></div></div>
            <div class="col-md-2"><div class="stat-pill"><div class="small text-muted">Pauta</div><div class="fw-bold text-truncate"><?= h($pautaActual['nombre']) ?></div><div class="small text-muted"><?= h($pautaActual['version'] ?? '') ?></div></div></div>
        </div>
    <?php endif; ?>

    <div id="layoutEstructura" class="row g-4 estructura-layout">
        <div id="panelFormularioEstructura" class="col-xl-4">
            <div class="sticky-panel d-grid gap-4">
                <div class="card form-card">
                    <div class="card-header bg-white border-0 pt-4 px-4 pb-0">
                        <h2 class="h5 fw-bold mb-0">Configuración</h2>
                    </div>
                    <div class="card-body px-4 pb-4 pt-3">
                        <form method="GET">
                            <div class="mb-0">
                                <label class="form-label text-muted small text-uppercase fw-bold">Pauta seleccionada</label>
                                <select name="pauta_id" class="form-select rounded-3 border-primary shadow-sm" onchange="this.form.submit()">
                                    <option value="">Seleccionar pauta...</option>
                                    <?php foreach ($pautas as $p): ?>
                                        <option value="<?= (int)$p['id'] ?>" <?= ($pauta_id === (int)$p['id']) ? 'selected' : '' ?>>
                                            <?= h($p['nombre']) ?><?= !empty($p['version']) ? ' - ' . h($p['version']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <noscript><button type="submit" class="btn btn-primary rounded-3 w-100 mt-2">Cargar pauta</button></noscript>
                        </form>
                    </div>
                </div>

                <?php if ($pauta_id > 0): ?>
                    <div class="card mini-card">
                        <div class="card-header bg-white border-0 pt-4 px-3 pb-2">
                            <h2 class="h6 fw-bold mb-3 px-1">Agregar a la Estructura</h2>
                            <ul class="nav nav-pills nav-fill bg-light rounded-3 p-1" id="pills-tab" role="tablist">
                                <li class="nav-item" role="presentation"><button class="nav-link active rounded-3 small py-2 px-1 fw-semibold text-primary" data-bs-toggle="pill" data-bs-target="#pill-ambito" type="button">Ámbito</button></li>
                                <li class="nav-item" role="presentation"><button class="nav-link rounded-3 small py-2 px-1 fw-semibold text-success" data-bs-toggle="pill" data-bs-target="#pill-comp" type="button">Comp.</button></li>
                                <li class="nav-item" role="presentation"><button class="nav-link rounded-3 small py-2 px-1 fw-semibold text-warning-emphasis" data-bs-toggle="pill" data-bs-target="#pill-carac" type="button">Carac.</button></li>
                                <li class="nav-item" role="presentation"><button class="nav-link rounded-3 small py-2 px-1 fw-semibold text-info-emphasis" data-bs-toggle="pill" data-bs-target="#pill-punto" type="button">Punto</button></li>
                                <li class="nav-item" role="presentation"><button class="nav-link rounded-3 small py-2 px-1 fw-semibold" data-bs-toggle="pill" data-bs-target="#pill-elem" type="button" style="color:#6f42c1;">Elem.</button></li>
                            </ul>
                        </div>

                        <div class="card-body px-4 pb-4 pt-2">
                            <div class="tab-content">
                                <div class="tab-pane fade show active" id="pill-ambito">
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="crear_ambito">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
                                        <div class="mb-2"><label class="form-label">Código</label><input type="text" name="codigo" class="form-control rounded-3 text-uppercase" placeholder="Ej: DP, GCL, AOC, RH" required></div>
                                        <div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" class="form-control rounded-3" placeholder="Ej: Gestión Clínica" required></div>
                                        <div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" class="form-control rounded-3" rows="2"></textarea></div>
                                        <div class="mb-3"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" class="form-control rounded-3" value="0"></div>
                                        <button type="submit" class="btn btn-primary rounded-3 w-100"><i class="bi bi-plus-circle me-2"></i>Guardar Ámbito</button>
                                    </form>
                                </div>

                                <div class="tab-pane fade" id="pill-comp">
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="crear_componente">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
                                        <input type="hidden" name="codigo" value="">
                                        <div class="mb-2"><label class="form-label">Ámbito Padre</label>
                                            <select name="ambito_id" class="form-select rounded-3" required>
                                                <option value="">Seleccionar...</option>
                                                <?php foreach ($ambitos as $a): ?><option value="<?= (int)$a['id'] ?>"><?= h($a['codigo']) ?> - <?= h($a['nombre']) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-2"><label class="form-label">Código</label><input type="text" class="form-control rounded-3 auto-code-box" value="Automático al guardar. Ej: GCL-1" readonly></div>
                                        <div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" class="form-control rounded-3" placeholder="Nombre del componente" required></div>
                                        <div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" class="form-control rounded-3" rows="2"></textarea></div>
                                        <div class="mb-3"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" class="form-control rounded-3" value="0"></div>
                                        <button type="submit" class="btn btn-success rounded-3 w-100"><i class="bi bi-plus-circle me-2"></i>Guardar Componente</button>
                                    </form>
                                </div>

                                <div class="tab-pane fade" id="pill-carac">
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="crear_caracteristica">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
                                        <input type="hidden" name="codigo" value="">
                                        <div class="mb-2"><label class="form-label">Componente Padre</label>
                                            <select name="componente_id" class="form-select rounded-3" required>
                                                <option value="">Seleccionar...</option>
                                                <?php foreach ($componentes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= h($c['codigo']) ?> - <?= h($c['nombre']) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-2"><label class="form-label">Código</label><input type="text" class="form-control rounded-3 auto-code-box" value="Automático al guardar. Ej: GCL-1.1" readonly></div>
                                        <div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" class="form-control rounded-3" placeholder="Nombre característica" required></div>
                                        <div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" class="form-control rounded-3" rows="2"></textarea></div>
                                        <div class="row g-2 mb-2">
                                            <div class="col-md-6"><label class="form-label">Umbral texto</label><input type="text" name="umbral_texto" class="form-control rounded-3" placeholder="Ej: Cumple ≥ 75%"></div>
                                            <div class="col-md-6"><label class="form-label">Umbral %</label><input type="number" step="0.01" min="0" max="100" name="umbral_porcentaje" class="form-control rounded-3" placeholder="75"></div>
                                        </div>
                                        <div class="mb-2"><label class="form-label">Observaciones</label><textarea name="observaciones" class="form-control rounded-3" rows="1"></textarea></div>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="obligatoria" id="obligatoria" checked><label class="form-check-label small" for="obligatoria">Es obligatoria</label></div>
                                            <div style="width: 100px;"><input type="number" name="orden_visual" class="form-control form-control-sm rounded-3" placeholder="Orden" value="0"></div>
                                        </div>
                                        <button type="submit" class="btn btn-warning rounded-3 w-100"><i class="bi bi-plus-circle me-2"></i>Guardar Característica</button>
                                    </form>
                                </div>

                                <div class="tab-pane fade" id="pill-punto">
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="crear_punto">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
                                        <div class="mb-3">
                                            <label class="form-label">Característica Padre</label>
                                            <select name="caracteristica_id" class="form-select rounded-3" required>
                                                <option value="">Seleccionar...</option>
                                                <?php foreach ($caracteristicas as $ca): ?><option value="<?= (int)$ca['id'] ?>"><?= h($ca['codigo']) ?> - <?= h($ca['nombre']) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div id="contenedorPuntos">
                                            <div class="punto-item-form border rounded-4 p-3 mb-3 bg-light">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <strong class="small text-info-emphasis"><i class="bi bi-geo-alt-fill me-1"></i>Punto de Verificación 1</strong>
                                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-3 btnEliminarPunto d-none"><i class="bi bi-trash"></i></button>
                                                </div>
                                                <input type="hidden" name="codigo[]" value="">
                                                <div class="mb-2"><label class="form-label">Código</label><input type="text" class="form-control rounded-3 auto-code-box" value="Automático al guardar. Ej: GCL-1.1-PV1" readonly></div>
                                                <div class="mb-2"><label class="form-label">Nombre del Punto</label><input type="text" name="nombre[]" class="form-control rounded-3" placeholder="Ej: Urgencia" required></div>
                                                <div class="mb-2"><label class="form-label">Observación</label><textarea name="observacion[]" class="form-control rounded-3" rows="2"></textarea></div>
                                                <div class="mb-0"><label class="form-label">Orden visual</label><input type="number" name="orden_visual[]" class="form-control rounded-3 inputOrdenPunto" value="0"></div>
                                            </div>
                                        </div>
                                        <button type="button" id="btnAgregarPunto" class="btn btn-outline-info rounded-3 w-100 mb-3"><i class="bi bi-plus-circle me-2"></i>Agregar otro Punto</button>
                                        <button type="submit" class="btn btn-info rounded-3 w-100 text-white"><i class="bi bi-save me-2"></i>Guardar Punto(s)</button>
                                    </form>
                                </div>

                                <div class="tab-pane fade" id="pill-elem">
                                    <form method="POST">
                                        <input type="hidden" name="accion" value="crear_elemento">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>">
                                        <input type="hidden" name="codigo" value="">
                                        <div class="mb-2"><label class="form-label">Característica Padre</label>
                                            <select name="caracteristica_id" id="caracteristica_elemento" class="form-select rounded-3" required>
                                                <option value="">Seleccionar...</option>
                                                <?php foreach ($caracteristicas as $ca): ?><option value="<?= (int)$ca['id'] ?>"><?= h($ca['codigo']) ?> - <?= h($ca['nombre']) ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="mb-2"><label class="form-label">Código</label><input type="text" class="form-control rounded-3 auto-code-box" value="Automático al guardar. Ej: GCL-1.1-EM1" readonly></div>
                                        <div class="mb-2"><label class="form-label">Descripción del Elemento</label><textarea name="descripcion" class="form-control rounded-3" rows="3" placeholder="Describe el elemento medible" required></textarea></div>
                                        <div class="mb-2"><label class="form-label">Asociar a puntos de verificación</label>
                                            <div class="scroll-soft border rounded-3 p-2 bg-light">
                                                <?php if (empty($puntos)): ?>
                                                    <div class="small text-muted">Primero crea puntos de verificación.</div>
                                                <?php else: ?>
                                                    <?php foreach ($puntos as $pv): ?>
                                                        <div class="form-check punto-wrapper" data-caracteristica="<?= (int)$pv['caracteristica_id'] ?>">
                                                            <input class="form-check-input punto-item" type="checkbox" name="puntos_verificacion[]" value="<?= (int)$pv['id'] ?>" data-caracteristica="<?= (int)$pv['caracteristica_id'] ?>" id="pv<?= (int)$pv['id'] ?>">
                                                            <label class="form-check-label small" for="pv<?= (int)$pv['id'] ?>"><?= h($pv['nombre']) ?><?= !empty($pv['codigo']) ? ' · ' . h($pv['codigo']) : '' ?></label>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="mb-3"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" class="form-control rounded-3" value="0"></div>
                                        <button type="submit" class="btn rounded-3 w-100 text-white" style="background-color:#6f42c1;"><i class="bi bi-plus-circle me-2"></i>Guardar Elemento</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div id="panelArbolEstructura" class="col-xl-8">
            <div class="estructura-toolbar mb-3 d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-2">
                <div>
                    <div class="fw-bold">Herramientas de visualización</div>
                    <div class="small text-muted">Usa estas opciones para agrandar, expandir o contraer la estructura.</div>
                </div>
                <div class="d-flex gap-2 flex-wrap justify-content-lg-end">
                    <button type="button" class="btn btn-outline-primary rounded-3 btn-sm" id="btnToggleLayout"><i class="bi bi-arrows-angle-expand me-1"></i><span>Agrandar vista</span></button>
                    <button type="button" class="btn btn-outline-secondary rounded-3 btn-sm" id="btnExpandirTodo"><i class="bi bi-chevron-expand me-1"></i>Expandir todo</button>
                    <button type="button" class="btn btn-outline-secondary rounded-3 btn-sm" id="btnContraerTodo"><i class="bi bi-chevron-contract me-1"></i>Contraer todo</button>
                </div>
            </div>

            <div class="card tree-card">
                <div class="card-header bg-white border-0 pt-4 px-4">
                    <h2 class="h5 fw-bold mb-1">Estructura de la Pauta</h2>
                    <p class="text-muted small mb-0">Visualiza, edita y gestiona la jerarquía completa de la pauta.</p>
                </div>
                <div class="card-body px-4 pb-4">
                    <?php if (!$pautaActual): ?>
                        <div class="text-center text-muted py-5"><i class="bi bi-diagram-3 fs-1 d-block mb-3"></i>Selecciona una pauta para comenzar a administrar su estructura.</div>
                    <?php elseif (empty($estructura)): ?>
                        <div class="text-center text-muted py-5"><i class="bi bi-inboxes fs-1 d-block mb-3"></i>La pauta no tiene estructura registrada todavía.</div>
                    <?php else: ?>
                        <div class="accordion custom-accordion" id="accordionEstructura">
                            <?php foreach ($estructura as $ambito): ?>
                                <div class="accordion-item border-0 mb-3">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed tree-ambito rounded-4 shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAmbito<?= (int)$ambito['id'] ?>">
                                            <div class="header-content"><span class="section-label mb-1">Ámbito</span><div><span class="code-chip me-2"><?= h($ambito['codigo']) ?></span><span class="fw-bold fs-5"><?= h($ambito['nombre']) ?></span></div></div>
                                        </button>
                                    </h2>
                                    <div id="collapseAmbito<?= (int)$ambito['id'] ?>" class="accordion-collapse collapse">
                                        <div class="accordion-body pt-3 pb-1 px-2 px-md-4">
                                            <div class="d-flex justify-content-end gap-2 mb-3 flex-wrap">
                                                <button type="button" class="btn btn-action-small btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditAmbito" data-id="<?= (int)$ambito['id'] ?>" data-codigo="<?= h($ambito['codigo']) ?>" data-nombre="<?= h($ambito['nombre']) ?>" data-descripcion="<?= h($ambito['descripcion']) ?>" data-orden="<?= h($ambito['orden']) ?>"><i class="bi bi-pencil"></i> Editar Ámbito</button>
                                                <button type="button" class="btn btn-action-small btn-outline-danger" onclick="eliminarEntidad('eliminar_ambito', <?= (int)$ambito['id'] ?>, '<?= h($ambito['codigo']) ?>')"><i class="bi bi-trash"></i> Eliminar</button>
                                            </div>
                                            <?php if (!empty($ambito['descripcion'])): ?><div class="small-muted mb-4 px-2"><?= nl2br(h($ambito['descripcion'])) ?></div><?php endif; ?>
                                            <?php if (empty($ambito['componentes'])): ?>
                                                <div class="alert alert-light border rounded-4 small text-muted">Este ámbito aún no tiene componentes.</div>
                                            <?php else: ?>
                                                <div class="accordion custom-accordion" id="accordionComp<?= (int)$ambito['id'] ?>">
                                                    <?php foreach ($ambito['componentes'] as $componente): ?>
                                                        <div class="accordion-item border-0 mb-3">
                                                            <h2 class="accordion-header">
                                                                <button class="accordion-button collapsed tree-componente rounded-4 shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#collapseComp<?= (int)$componente['id'] ?>">
                                                                    <div class="header-content"><span class="section-label mb-1">Componente</span><div><span class="code-chip me-2"><?= h($componente['codigo']) ?></span><span class="fw-bold"><?= h($componente['nombre']) ?></span></div></div>
                                                                </button>
                                                            </h2>
                                                            <div id="collapseComp<?= (int)$componente['id'] ?>" class="accordion-collapse collapse">
                                                                <div class="accordion-body pt-3 pb-1 px-2 px-md-4">
                                                                    <div class="d-flex justify-content-end gap-2 mb-3 flex-wrap">
                                                                        <button type="button" class="btn btn-action-small btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditComponente" data-id="<?= (int)$componente['id'] ?>" data-ambito="<?= (int)$componente['ambito_id'] ?>" data-codigo="<?= h($componente['codigo']) ?>" data-nombre="<?= h($componente['nombre']) ?>" data-descripcion="<?= h($componente['descripcion']) ?>" data-orden="<?= h($componente['orden']) ?>"><i class="bi bi-pencil"></i> Editar Componente</button>
                                                                        <button type="button" class="btn btn-action-small btn-outline-danger" onclick="eliminarEntidad('eliminar_componente', <?= (int)$componente['id'] ?>, '<?= h($componente['codigo']) ?>')"><i class="bi bi-trash"></i> Eliminar</button>
                                                                    </div>
                                                                    <?php if (!empty($componente['descripcion'])): ?><div class="small-muted mb-4 px-2"><?= nl2br(h($componente['descripcion'])) ?></div><?php endif; ?>
                                                                    <?php if (empty($componente['caracteristicas'])): ?>
                                                                        <div class="alert alert-light border rounded-4 small text-muted">Este componente aún no tiene características.</div>
                                                                    <?php else: ?>
                                                                        <div class="accordion custom-accordion" id="accordionCar<?= (int)$componente['id'] ?>">
                                                                            <?php foreach ($componente['caracteristicas'] as $caracteristica): ?>
                                                                                <div class="accordion-item border-0 mb-3">
                                                                                    <h2 class="accordion-header">
                                                                                        <button class="accordion-button collapsed tree-caracteristica rounded-4 shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCar<?= (int)$caracteristica['id'] ?>">
                                                                                            <div class="header-content">
                                                                                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                                                                                    <div><span class="section-label d-block mb-1">Característica</span><span class="code-chip me-2"><?= h($caracteristica['codigo']) ?></span><span class="fw-bold"><?= h($caracteristica['nombre']) ?></span></div>
                                                                                                    <div class="d-flex gap-2 align-items-center mt-2 mt-md-0 flex-wrap"><?= badgeObligatoria((int)$caracteristica['obligatoria']) ?><?php if (!empty($caracteristica['umbral_texto'])): ?><span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle"><?= h($caracteristica['umbral_texto']) ?></span><?php endif; ?></div>
                                                                                                </div>
                                                                                            </div>
                                                                                        </button>
                                                                                    </h2>
                                                                                    <div id="collapseCar<?= (int)$caracteristica['id'] ?>" class="accordion-collapse collapse">
                                                                                        <div class="accordion-body px-2 px-md-4 pt-3">
                                                                                            <div class="d-flex justify-content-end gap-2 mb-3 flex-wrap">
                                                                                                <button type="button" class="btn btn-action-small btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modalEditCaracteristica" data-id="<?= (int)$caracteristica['id'] ?>" data-componente="<?= (int)$caracteristica['componente_id'] ?>" data-codigo="<?= h($caracteristica['codigo']) ?>" data-nombre="<?= h($caracteristica['nombre']) ?>" data-descripcion="<?= h($caracteristica['descripcion']) ?>" data-umbtexto="<?= h($caracteristica['umbral_texto']) ?>" data-umbporc="<?= h($caracteristica['umbral_porcentaje']) ?>" data-obs="<?= h($caracteristica['observaciones']) ?>" data-obli="<?= (int)$caracteristica['obligatoria'] ?>" data-orden="<?= h($caracteristica['orden']) ?>"><i class="bi bi-pencil"></i> Editar</button>
                                                                                                <button type="button" class="btn btn-action-small btn-outline-danger" onclick="eliminarEntidad('eliminar_caracteristica', <?= (int)$caracteristica['id'] ?>, '<?= h($caracteristica['codigo']) ?>')"><i class="bi bi-trash"></i></button>
                                                                                            </div>
                                                                                            <?php if (!empty($caracteristica['descripcion'])): ?><div class="small-muted mb-3"><?= nl2br(h($caracteristica['descripcion'])) ?></div><?php endif; ?>
                                                                                            <?php if (!empty($caracteristica['observaciones'])): ?><div class="alert alert-warning border-0 rounded-4 py-2 px-3 small mb-3"><strong>Observaciones:</strong> <?= nl2br(h($caracteristica['observaciones'])) ?></div><?php endif; ?>
                                                                                            <div class="row g-3 mt-2">
                                                                                                <div class="col-lg-5">
                                                                                                    <div class="tree-punto p-3">
                                                                                                        <div class="section-label mb-2 tree-punto-title">Puntos de Verificación</div>
                                                                                                        <?php if (empty($caracteristica['puntos'])): ?><div class="small text-muted">Sin puntos.</div><?php else: ?>
                                                                                                            <ul class="mb-0 ps-3 small">
                                                                                                                <?php foreach ($caracteristica['puntos'] as $punto): ?>
                                                                                                                    <li class="tree-list-item">
                                                                                                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                                                                                                            <div><strong><?= h($punto['nombre']) ?></strong><?php if (!empty($punto['codigo'])): ?><span class="text-muted"> (<?= h($punto['codigo']) ?>)</span><?php endif; ?></div>
                                                                                                                            <div class="d-flex gap-1 flex-shrink-0">
                                                                                                                                <button type="button" class="btn btn-action-small btn-soft-primary" data-bs-toggle="modal" data-bs-target="#modalEditPunto" data-id="<?= (int)$punto['id'] ?>" data-caracteristica="<?= (int)$punto['caracteristica_id'] ?>" data-codigo="<?= h($punto['codigo']) ?>" data-nombre="<?= h($punto['nombre']) ?>" data-obs="<?= h($punto['observacion']) ?>" data-orden="<?= h($punto['orden']) ?>"><i class="bi bi-pencil"></i></button>
                                                                                                                                <button type="button" class="btn btn-action-small btn-soft-danger" onclick="eliminarEntidad('eliminar_punto', <?= (int)$punto['id'] ?>, 'este punto')"><i class="bi bi-trash"></i></button>
                                                                                                                            </div>
                                                                                                                        </div>
                                                                                                                        <?php if (!empty($punto['observacion'])): ?><div class="text-muted mt-1" style="font-size:.75rem;"><?= nl2br(h($punto['observacion'])) ?></div><?php endif; ?>
                                                                                                                    </li>
                                                                                                                <?php endforeach; ?>
                                                                                                            </ul>
                                                                                                        <?php endif; ?>
                                                                                                    </div>
                                                                                                </div>
                                                                                                <div class="col-lg-7">
                                                                                                    <div class="tree-elemento p-3">
                                                                                                        <div class="section-label mb-2 tree-elemento-title">Elementos Medibles</div>
                                                                                                        <?php if (empty($caracteristica['elementos'])): ?><div class="small text-muted">Sin elementos.</div><?php else: ?>
                                                                                                            <ol class="mb-0 ps-3 small">
                                                                                                                <?php foreach ($caracteristica['elementos'] as $elemento): ?>
                                                                                                                    <li class="tree-list-item">
                                                                                                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                                                                                                            <div><?php if (!empty($elemento['codigo'])): ?><span class="code-chip me-1 py-0 px-2"><?= h($elemento['codigo']) ?></span><?php endif; ?><?= h($elemento['descripcion']) ?><?php if (!empty($elemento['puntos_asociados'])): ?><div class="small text-muted mt-1"><i class="bi bi-link-45deg"></i> Asociado a <?= count($elemento['puntos_asociados']) ?> punto(s).</div><?php endif; ?></div>
                                                                                                                            <div class="d-flex gap-1 flex-shrink-0">
                                                                                                                                <button type="button" class="btn btn-action-small btn-soft-primary" data-bs-toggle="modal" data-bs-target="#modalEditElemento" data-id="<?= (int)$elemento['id'] ?>" data-caracteristica="<?= (int)$elemento['caracteristica_id'] ?>" data-codigo="<?= h($elemento['codigo']) ?>" data-desc="<?= h($elemento['descripcion']) ?>" data-orden="<?= h($elemento['orden']) ?>"><i class="bi bi-pencil"></i></button>
                                                                                                                                <button type="button" class="btn btn-action-small btn-soft-danger" onclick="eliminarEntidad('eliminar_elemento', <?= (int)$elemento['id'] ?>, 'este elemento')"><i class="bi bi-trash"></i></button>
                                                                                                                            </div>
                                                                                                                        </div>
                                                                                                                    </li>
                                                                                                                <?php endforeach; ?>
                                                                                                            </ol>
                                                                                                        <?php endif; ?>
                                                                                                    </div>
                                                                                                </div>
                                                                                            </div>
                                                                                        </div>
                                                                                    </div>
                                                                                </div>
                                                                            <?php endforeach; ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

 
<div class="modal fade" id="modalEditAmbito" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0 shadow"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Editar Ámbito</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><form method="POST"><input type="hidden" name="accion" value="editar_ambito"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>"><input type="hidden" name="id_editar" id="edit_ambito_id"><div class="mb-2"><label class="form-label">Código</label><input type="text" name="codigo" id="edit_ambito_codigo" class="form-control rounded-3 text-uppercase" required></div><div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" id="edit_ambito_nombre" class="form-control rounded-3" required></div><div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" id="edit_ambito_desc" class="form-control rounded-3" rows="2"></textarea></div><div class="mb-4"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" id="edit_ambito_orden" class="form-control rounded-3"></div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary rounded-3">Guardar Cambios</button></div></form></div></div></div></div>

<div class="modal fade" id="modalEditComponente" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0 shadow"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Editar Componente</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><form method="POST"><input type="hidden" name="accion" value="editar_componente"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>"><input type="hidden" name="id_editar" id="edit_comp_id"><div class="mb-2"><label class="form-label">Ámbito Padre</label><select name="ambito_id" id="edit_comp_ambito" class="form-select rounded-3" required><?php foreach ($ambitos as $a): ?><option value="<?= (int)$a['id'] ?>"><?= h($a['codigo']) ?> - <?= h($a['nombre']) ?></option><?php endforeach; ?></select></div><div class="mb-2"><label class="form-label">Código</label><input type="text" name="codigo" id="edit_comp_codigo" class="form-control rounded-3" required readonly></div><div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" id="edit_comp_nombre" class="form-control rounded-3" required></div><div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" id="edit_comp_desc" class="form-control rounded-3" rows="2"></textarea></div><div class="mb-4"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" id="edit_comp_orden" class="form-control rounded-3"></div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-success rounded-3">Guardar Cambios</button></div></form></div></div></div></div>

<div class="modal fade" id="modalEditCaracteristica" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content rounded-4 border-0 shadow"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Editar Característica</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><form method="POST"><input type="hidden" name="accion" value="editar_caracteristica"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>"><input type="hidden" name="id_editar" id="edit_carac_id"><div class="mb-2"><label class="form-label">Componente Padre</label><select name="componente_id" id="edit_carac_comp" class="form-select rounded-3" required><?php foreach ($componentes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= h($c['codigo']) ?> - <?= h($c['nombre']) ?></option><?php endforeach; ?></select></div><div class="row g-2 mb-2"><div class="col-md-4"><label class="form-label">Código</label><input type="text" name="codigo" id="edit_carac_codigo" class="form-control rounded-3" required readonly></div><div class="col-md-8"><label class="form-label">Nombre</label><input type="text" name="nombre" id="edit_carac_nombre" class="form-control rounded-3" required></div></div><div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" id="edit_carac_desc" class="form-control rounded-3" rows="2"></textarea></div><div class="row g-2 mb-2"><div class="col-md-6"><label class="form-label">Umbral texto</label><input type="text" name="umbral_texto" id="edit_carac_umbtexto" class="form-control rounded-3"></div><div class="col-md-6"><label class="form-label">Umbral %</label><input type="number" step="0.01" name="umbral_porcentaje" id="edit_carac_umbporc" class="form-control rounded-3"></div></div><div class="mb-2"><label class="form-label">Observaciones</label><textarea name="observaciones" id="edit_carac_obs" class="form-control rounded-3" rows="2"></textarea></div><div class="d-flex justify-content-between align-items-center mb-4"><div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="obligatoria" id="edit_carac_obli"><label class="form-check-label small" for="edit_carac_obli">Es obligatoria</label></div><div style="width:120px;"><label class="form-label small mb-0">Orden visual</label><input type="number" name="orden_visual" id="edit_carac_orden" class="form-control form-control-sm rounded-3"></div></div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-warning rounded-3">Guardar Cambios</button></div></form></div></div></div></div>

<div class="modal fade" id="modalEditPunto" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0 shadow"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Editar Punto de Verificación</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><form method="POST"><input type="hidden" name="accion" value="editar_punto"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>"><input type="hidden" name="id_editar" id="edit_punto_id"><div class="mb-2"><label class="form-label">Característica Padre</label><select name="caracteristica_id" id="edit_punto_carac" class="form-select rounded-3" required><?php foreach ($caracteristicas as $ca): ?><option value="<?= (int)$ca['id'] ?>"><?= h($ca['codigo']) ?> - <?= h($ca['nombre']) ?></option><?php endforeach; ?></select></div><div class="mb-2"><label class="form-label">Código</label><input type="text" name="codigo" id="edit_punto_codigo" class="form-control rounded-3"></div><div class="mb-2"><label class="form-label">Nombre</label><input type="text" name="nombre" id="edit_punto_nombre" class="form-control rounded-3" required></div><div class="mb-2"><label class="form-label">Observación</label><textarea name="observacion" id="edit_punto_obs" class="form-control rounded-3" rows="2"></textarea></div><div class="mb-4"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" id="edit_punto_orden" class="form-control rounded-3"></div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-info text-white rounded-3">Guardar Cambios</button></div></form></div></div></div></div>

<div class="modal fade" id="modalEditElemento" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content rounded-4 border-0 shadow"><div class="modal-header border-0 pb-0"><h5 class="modal-title fw-bold">Editar Elemento Medible</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body p-4"><form method="POST"><input type="hidden" name="accion" value="editar_elemento"><input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="pauta_id_hidden" value="<?= (int)$pauta_id ?>"><input type="hidden" name="id_editar" id="edit_elem_id"><div class="mb-2"><label class="form-label">Característica Padre</label><select name="caracteristica_id" id="edit_elem_carac" class="form-select rounded-3" required><?php foreach ($caracteristicas as $ca): ?><option value="<?= (int)$ca['id'] ?>"><?= h($ca['codigo']) ?> - <?= h($ca['nombre']) ?></option><?php endforeach; ?></select></div><div class="mb-2"><label class="form-label">Código</label><input type="text" name="codigo" id="edit_elem_codigo" class="form-control rounded-3"></div><div class="mb-2"><label class="form-label">Descripción</label><textarea name="descripcion" id="edit_elem_desc" class="form-control rounded-3" rows="3" required></textarea></div><div class="mb-4"><label class="form-label">Orden visual</label><input type="number" name="orden_visual" id="edit_elem_orden" class="form-control rounded-3"></div><div class="alert alert-light border small text-muted"><i class="bi bi-info-circle me-1"></i> Para modificar asociaciones con puntos, crea un nuevo elemento o ajusta la relación según corresponda.</div><div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn text-white rounded-3" style="background-color:#6f42c1;">Guardar Cambios</button></div></form></div></div></div></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function guardarEstadoEstructura() {
    sessionStorage.setItem('estructuraScrollY', String(window.scrollY || window.pageYOffset || 0));
    const abiertos = [];
    document.querySelectorAll('.accordion-collapse.show').forEach(item => { if (item.id) abiertos.push(item.id); });
    sessionStorage.setItem('estructuraAcordeonesAbiertos', JSON.stringify(abiertos));
    const activeTab = document.querySelector('button[data-bs-toggle="pill"].active');
    if (activeTab) sessionStorage.setItem('activeEstructuraTab', activeTab.getAttribute('data-bs-target'));
    const layout = document.getElementById('layoutEstructura');
    if (layout) sessionStorage.setItem('estructuraLayoutExpandido', layout.classList.contains('layout-expanded') ? '1' : '0');
}
function eliminarEntidad(accion, id, nombre) {
    if (confirm('¿Estás seguro de eliminar ' + nombre + '?\n\nEsta acción no se puede deshacer.')) {
        guardarEstadoEstructura();
        document.getElementById('delete_accion').value = accion;
        document.getElementById('delete_id').value = id;
        document.getElementById('formDelete').submit();
    }
}
function restaurarAcordeonesAbiertos() {
    const raw = sessionStorage.getItem('estructuraAcordeonesAbiertos');
    if (!raw) return;
    try { JSON.parse(raw).forEach(id => { const el = document.getElementById(id); if (el) bootstrap.Collapse.getOrCreateInstance(el, {toggle:false}).show(); }); } catch(e) {}
}
function restaurarScroll() {
    const y = sessionStorage.getItem('estructuraScrollY');
    if (y === null) return;
    setTimeout(() => { window.scrollTo({top: parseInt(y, 10) || 0, behavior:'auto'}); sessionStorage.removeItem('estructuraScrollY'); }, 450);
}
function restaurarPestanaActiva() {
    const activeTab = sessionStorage.getItem('activeEstructuraTab');
    if (!activeTab) return;
    const tab = document.querySelector(`button[data-bs-target="${activeTab}"]`);
    if (tab) new bootstrap.Tab(tab).show();
}
function activarGuardadoAntesDePost() { document.querySelectorAll('form[method="POST"]').forEach(form => form.addEventListener('submit', guardarEstadoEstructura)); }
function activarFiltroPuntosElemento() {
    const select = document.getElementById('caracteristica_elemento');
    if (!select) return;
    const aplicar = () => {
        const id = select.value;
        document.querySelectorAll('.punto-wrapper').forEach(w => {
            const visible = !id || w.getAttribute('data-caracteristica') === id;
            w.style.display = visible ? '' : 'none';
            if (!visible) { const input = w.querySelector('input[type="checkbox"]'); if (input) input.checked = false; }
        });
    };
    select.addEventListener('change', aplicar);
    aplicar();
}
function activarAgregarPuntos() {
    const btn = document.getElementById('btnAgregarPunto');
    const cont = document.getElementById('contenedorPuntos');
    if (!btn || !cont) return;
    const refrescar = () => {
        const items = cont.querySelectorAll('.punto-item-form');
        items.forEach((item, idx) => {
            const title = item.querySelector('strong');
            if (title) title.innerHTML = '<i class="bi bi-geo-alt-fill me-1"></i>Punto de Verificación ' + (idx + 1);
            const del = item.querySelector('.btnEliminarPunto');
            if (del) del.classList.toggle('d-none', items.length === 1);
        });
    };
    btn.addEventListener('click', () => {
        const first = cont.querySelector('.punto-item-form');
        if (!first) return;
        const clone = first.cloneNode(true);
        clone.querySelectorAll('input, textarea').forEach(input => {
            if (input.name === 'orden_visual[]') input.value = '0'; else input.value = '';
        });
        cont.appendChild(clone);
        refrescar();
    });
    cont.addEventListener('click', e => {
        const btnDel = e.target.closest('.btnEliminarPunto');
        if (!btnDel) return;
        const item = btnDel.closest('.punto-item-form');
        if (item && cont.querySelectorAll('.punto-item-form').length > 1) item.remove();
        refrescar();
    });
    refrescar();
}
function activarModalesEdicion() {
    const setValue = (id, val) => { const el = document.getElementById(id); if (el) el.value = val || ''; };
    const modalAmbito = document.getElementById('modalEditAmbito');
    if (modalAmbito) modalAmbito.addEventListener('show.bs.modal', e => { const b=e.relatedTarget; setValue('edit_ambito_id', b.dataset.id); setValue('edit_ambito_codigo', b.dataset.codigo); setValue('edit_ambito_nombre', b.dataset.nombre); setValue('edit_ambito_desc', b.dataset.descripcion); setValue('edit_ambito_orden', b.dataset.orden); });
    const modalComp = document.getElementById('modalEditComponente');
    if (modalComp) modalComp.addEventListener('show.bs.modal', e => { const b=e.relatedTarget; setValue('edit_comp_id', b.dataset.id); setValue('edit_comp_ambito', b.dataset.ambito); setValue('edit_comp_codigo', b.dataset.codigo); setValue('edit_comp_nombre', b.dataset.nombre); setValue('edit_comp_desc', b.dataset.descripcion); setValue('edit_comp_orden', b.dataset.orden); });
    const modalCarac = document.getElementById('modalEditCaracteristica');
    if (modalCarac) modalCarac.addEventListener('show.bs.modal', e => { const b=e.relatedTarget; setValue('edit_carac_id', b.dataset.id); setValue('edit_carac_comp', b.dataset.componente); setValue('edit_carac_codigo', b.dataset.codigo); setValue('edit_carac_nombre', b.dataset.nombre); setValue('edit_carac_desc', b.dataset.descripcion); setValue('edit_carac_umbtexto', b.dataset.umbtexto); setValue('edit_carac_umbporc', b.dataset.umbporc); setValue('edit_carac_obs', b.dataset.obs); setValue('edit_carac_orden', b.dataset.orden); const chk=document.getElementById('edit_carac_obli'); if (chk) chk.checked = (b.dataset.obli === '1'); });
    const modalPunto = document.getElementById('modalEditPunto');
    if (modalPunto) modalPunto.addEventListener('show.bs.modal', e => { const b=e.relatedTarget; setValue('edit_punto_id', b.dataset.id); setValue('edit_punto_carac', b.dataset.caracteristica); setValue('edit_punto_codigo', b.dataset.codigo); setValue('edit_punto_nombre', b.dataset.nombre); setValue('edit_punto_obs', b.dataset.obs); setValue('edit_punto_orden', b.dataset.orden); });
    const modalElem = document.getElementById('modalEditElemento');
    if (modalElem) modalElem.addEventListener('show.bs.modal', e => { const b=e.relatedTarget; setValue('edit_elem_id', b.dataset.id); setValue('edit_elem_carac', b.dataset.caracteristica); setValue('edit_elem_codigo', b.dataset.codigo); setValue('edit_elem_desc', b.dataset.desc); setValue('edit_elem_orden', b.dataset.orden); });
}
function activarHerramientasVista() {
    const layout = document.getElementById('layoutEstructura');
    const btn = document.getElementById('btnToggleLayout');
    if (layout && sessionStorage.getItem('estructuraLayoutExpandido') === '1') layout.classList.add('layout-expanded');
    if (btn && layout) btn.addEventListener('click', () => { layout.classList.toggle('layout-expanded'); guardarEstadoEstructura(); });
    document.getElementById('btnExpandirTodo')?.addEventListener('click', () => document.querySelectorAll('.accordion-collapse').forEach(el => bootstrap.Collapse.getOrCreateInstance(el, {toggle:false}).show()));
    document.getElementById('btnContraerTodo')?.addEventListener('click', () => document.querySelectorAll('.accordion-collapse').forEach(el => bootstrap.Collapse.getOrCreateInstance(el, {toggle:false}).hide()));
}
document.addEventListener('DOMContentLoaded', () => {
    restaurarPestanaActiva();
    restaurarAcordeonesAbiertos();
    restaurarScroll();
    activarGuardadoAntesDePost();
    activarFiltroPuntosElemento();
    activarAgregarPuntos();
    activarModalesEdicion();
    activarHerramientasVista();
});
</script>
</body>
</html>
