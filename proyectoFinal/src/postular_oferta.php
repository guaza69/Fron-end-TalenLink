<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$userId = $_SESSION['user_id'] ?? null;
$userRolGlobal = $_SESSION['id_rol'] ?? null;

if (!$userId || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ofertas_empleo.php");
    exit;
}

$id_oferta = $_POST['id_oferta'] ?? null;
$mensaje_postulacion = trim($_POST['mensaje_postulacion'] ?? '');

if (!$id_oferta) {
    header("Location: ofertas_empleo.php");
    exit;
}

// Solo usuarios (rol 2) pueden postularse
if ($userRolGlobal != 2) {
    $_SESSION['mensaje'] = "Solo los usuarios pueden postularse a ofertas.";
    header("Location: ofertas_empleo.php");
    exit;
}

$conexion = getDbConnection();

// Verificar si ya está postulado
$stmt = $conexion->prepare("SELECT COUNT(*) FROM POSTULACION WHERE id_usuario = ? AND id_oferta = ?");
$stmt->execute([$userId, $id_oferta]);
if ($stmt->fetchColumn() > 0) {
    $_SESSION['mensaje'] = "Ya estás postulado a esta oferta.";
    header("Location: ofertas_empleo.php");
    exit;
}

// Insertar postulación
$stmt = $conexion->prepare("
    INSERT INTO POSTULACION (id_oferta, id_usuario, mensaje_postulacion)
    VALUES (?, ?, ?)
");
$stmt->execute([$id_oferta, $userId, $mensaje_postulacion]);

// Crear conversación si no existe
$stmt = $conexion->prepare("
    SELECT id_conversacion FROM CONVERSACION 
    WHERE tipo_conversacion = 'oferta' AND id_proyecto = ?
");
$stmt->execute([$id_oferta]);
$conversacion = $stmt->fetchColumn();

if (!$conversacion) {
    $stmt = $conexion->prepare("
    INSERT INTO CONVERSACION (tipo_conversacion, id_proyecto) VALUES ('oferta_grupal', ?)
");
    $stmt->execute([$id_oferta]);
    $conversacion = $conexion->lastInsertId();
}

// Añadir participante a la conversación
$stmt = $conexion->prepare("
    INSERT IGNORE INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario)
    VALUES (?, ?)
");
$stmt->execute([$conversacion, $userId]);

$_SESSION['mensaje'] = "Te has postulado correctamente.";
header("Location: ofertas_empleo.php");
exit;
