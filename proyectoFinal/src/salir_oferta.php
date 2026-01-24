<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$userId = $_SESSION['user_id'] ?? null;

if (!$userId || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ofertas_empleo.php");
    exit;
}

$id_oferta = $_POST['id_oferta'] ?? null;

if (!$id_oferta) {
    header("Location: ofertas_empleo.php");
    exit;
}

$conexion = getDbConnection();

// Verificar si está postulado
$stmt = $conexion->prepare("SELECT COUNT(*) FROM POSTULACION WHERE id_usuario = ? AND id_oferta = ?");
$stmt->execute([$userId, $id_oferta]);
if ($stmt->fetchColumn() == 0) {
    $_SESSION['mensaje'] = "No estás postulado a esta oferta.";
    header("Location: ofertas_empleo.php");
    exit;
}

// Eliminar postulación
$stmt = $conexion->prepare("DELETE FROM POSTULACION WHERE id_usuario = ? AND id_oferta = ?");
$stmt->execute([$userId, $id_oferta]);

// Eliminar de conversación si existe
$stmt = $conexion->prepare("
    SELECT id_conversacion FROM CONVERSACION 
    WHERE tipo_conversacion = 'oferta' AND id_proyecto = ?
");
$stmt->execute([$id_oferta]);
$idConversacion = $stmt->fetchColumn();

if ($idConversacion) {
    $stmt = $conexion->prepare("
        DELETE FROM CONVERSACION_PARTICIPANTE 
        WHERE id_conversacion = ? AND id_usuario = ?
    ");
    $stmt->execute([$idConversacion, $userId]);
}

$_SESSION['mensaje'] = "Has salido de la oferta correctamente.";
header("Location: ofertas_empleo.php");
exit;
