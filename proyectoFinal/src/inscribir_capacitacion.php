<?php
require_once 'configuraciónInicial.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validación de sesión
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    $_SESSION['mensaje_capacitacion'] = "Debes iniciar sesión para inscribirte.";
    $_SESSION['tipo_mensaje_capacitacion'] = "danger";
    header("Location: bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$capacitacionId = isset($_POST['id_capacitacion']) ? (int)$_POST['id_capacitacion'] : 0;
$accion = $_POST['accion'] ?? '';

if (!$capacitacionId) {
    $_SESSION['mensaje_capacitacion'] = "Capacitación no especificada.";
    $_SESSION['tipo_mensaje_capacitacion'] = "danger";
    header("Location: capacitaciones.php");
    exit();
}

try {
    $link = getDbConnection();

    // Verificar si la capacitación existe
    $stmt_check_cap = $link->prepare("SELECT COUNT(*) FROM CAPACITACION WHERE id = ?");
    $stmt_check_cap->execute([$capacitacionId]);
    if ($stmt_check_cap->fetchColumn() == 0) {
        throw new Exception("La capacitación seleccionada no existe.");
    }

    if ($accion === 'inscribir') {
        // Verificar si ya está inscrito
        $stmt_check = $link->prepare("SELECT COUNT(*) FROM INSCRIPCION WHERE id_usuario = ? AND id_capacitacion = ?");
        $stmt_check->execute([$userId, $capacitacionId]);

        if ($stmt_check->fetchColumn() > 0) {
            $_SESSION['mensaje_capacitacion'] = "Ya estás inscrito en esta capacitación.";
            $_SESSION['tipo_mensaje_capacitacion'] = "warning";
        } else {
            // Realizar inscripción
            $stmt_insert = $link->prepare("INSERT INTO INSCRIPCION (id_usuario, id_capacitacion, fecha_inscripcion, estado_inscripcion) VALUES (?, ?, NOW(), 'Inscrito')");
            $stmt_insert->execute([$userId, $capacitacionId]);
            $_SESSION['mensaje_capacitacion'] = "¡Te has inscrito correctamente en la capacitación!";
            $_SESSION['tipo_mensaje_capacitacion'] = "success";
        }
    } elseif ($accion === 'cancelar') {
        // Realizar cancelación
        $stmt_delete = $link->prepare("DELETE FROM INSCRIPCION WHERE id_usuario = ? AND id_capacitacion = ?");
        $stmt_delete->execute([$userId, $capacitacionId]);
        
        if ($stmt_delete->rowCount() > 0) {
            $_SESSION['mensaje_capacitacion'] = "Tu inscripción ha sido cancelada.";
            $_SESSION['tipo_mensaje_capacitacion'] = "info";
        } else {
            $_SESSION['mensaje_capacitacion'] = "No se encontró una inscripción para cancelar.";
            $_SESSION['tipo_mensaje_capacitacion'] = "warning";
        }
    } else {
        $_SESSION['mensaje_capacitacion'] = "Acción no válida.";
        $_SESSION['tipo_mensaje_capacitacion'] = "danger";
    }

} catch (PDOException $e) {
    error_log("Error en base de datos al gestionar inscripción: " . $e->getMessage());
    $_SESSION['mensaje_capacitacion'] = "Error al procesar tu solicitud. Por favor intenta nuevamente.";
    $_SESSION['tipo_mensaje_capacitacion'] = "danger";
} catch (Exception $e) {
    error_log("Error general al gestionar inscripción: " . $e->getMessage());
    $_SESSION['mensaje_capacitacion'] = $e->getMessage();
    $_SESSION['tipo_mensaje_capacitacion'] = "danger";
}

header("Location: capacitaciones.php");
exit();
?>
    