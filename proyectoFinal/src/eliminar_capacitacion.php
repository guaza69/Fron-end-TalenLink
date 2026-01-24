<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Redireccionar si no hay sesión activa
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$rolGlobal = $_SESSION['id_rol'] ?? null;
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;

// Inicializar mensaje y tipo de mensaje
$_SESSION['mensaje_capacitacion'] = '';
$_SESSION['tipo_mensaje_capacitacion'] = 'danger';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['id_capacitacion'])) {
    $idCapacitacion = filter_input(INPUT_POST, 'id_capacitacion', FILTER_VALIDATE_INT);

    if (!$idCapacitacion) {
        $_SESSION['mensaje_capacitacion'] = 'ID de capacitación no válido para eliminar.';
        header("Location: capacitaciones.php");
        exit();
    }

    try {
        $link = getDbConnection();
        
        if (!$link) {
            throw new Exception("No se pudo establecer conexión con la base de datos.");
        }

        // Obtener el creador_id de la capacitación
        $stmt_creador = $link->prepare("SELECT creador_id FROM CAPACITACION WHERE id = ?");
        $stmt_creador->execute([$idCapacitacion]);
        $capacitacion = $stmt_creador->fetch(PDO::FETCH_ASSOC);

        if (!$capacitacion) {
            $_SESSION['mensaje_capacitacion'] = 'Capacitación no encontrada.';
            header("Location: capacitaciones.php");
            exit();
        }

        $creadorIdCapacitacion = $capacitacion['creador_id'];

        // Verificar permisos para eliminar: Creador de la capacitación, ADMINISTRADOR global o Administrador de Empresa
        $puedeEliminar = ($creadorIdCapacitacion == $userId || $rolGlobal == 1 || $rolEmpresa == 1);

        if (!$puedeEliminar) {
            $_SESSION['mensaje_capacitacion'] = 'No tienes permiso para eliminar esta capacitación.';
            header("Location: capacitaciones.php");
            exit();
        }

        // Eliminar la capacitación
        $stmt_delete = $link->prepare("DELETE FROM CAPACITACION WHERE id = ?");
        if ($stmt_delete->execute([$idCapacitacion])) {
            $_SESSION['mensaje_capacitacion'] = 'Capacitación eliminada exitosamente.';
            $_SESSION['tipo_mensaje_capacitacion'] = 'success';
        } else {
            $_SESSION['mensaje_capacitacion'] = 'Error al eliminar la capacitación: ' . implode(" - ", $stmt_delete->errorInfo());
        }

    } catch (PDOException $e) {
        error_log("Error PDO al eliminar capacitación: " . $e->getMessage());
        $_SESSION['mensaje_capacitacion'] = "Error de base de datos al eliminar la capacitación.";
    } catch (Exception $e) {
        error_log("Error general al eliminar capacitación: " . $e->getMessage());
        $_SESSION['mensaje_capacitacion'] = "Ocurrió un error inesperado al eliminar la capacitación.";
    }
} else {
    $_SESSION['mensaje_capacitacion'] = 'Solicitud no válida para eliminar capacitación.';
}

header("Location: capacitaciones.php");
exit();
?>
