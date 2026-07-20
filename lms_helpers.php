<?php
 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/DB/conexion.php';

function lms_requireLogin() {
    if (!isset($_SESSION['nombre_cuenta'])) {
        header('Location: index.php');
        exit();
    }
}

function lms_getUsername() {
    return $_SESSION['nombre_cuenta'] ?? null;
}

 
function lms_getFuncionarioNombre() {
    return $_SESSION['funcionario_nombre'] ?? null;
}
function lms_getFuncionarioRut() {
    return $_SESSION['funcionario_rut'] ?? null;
}
function lms_getFuncionarioCargo() {
    return $_SESSION['funcionario_cargo'] ?? null;
}

function lms_e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
