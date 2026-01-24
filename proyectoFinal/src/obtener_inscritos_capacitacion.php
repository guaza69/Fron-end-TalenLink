<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

// 1. Validar sesión
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    $response['message'] = 'Acceso no autorizado. Por favor, inicia sesión.';
    echo json_encode($response);
    exit();
}

$userId = $_SESSION["user_id"];
$rolGlobal = $_SESSION['id_rol'] ?? null;
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null; // Rol en la empresa actual, si aplica

// 2. Obtener el ID de la capacitación de la solicitud
$idCapacitacion = filter_input(INPUT_GET, 'id_capacitacion', FILTER_VALIDATE_INT);

if (!$idCapacitacion) {
    $response['message'] = 'ID de capacitación no válido.';
    echo json_encode($response);
    exit();
}

try {
    $link = getDbConnection();
    
    if (!$link) {
        throw new Exception("No se pudo establecer conexión con la base de datos.");
    }

    // 3. Verificar permisos: El creador de la capacitación, el ADMINISTRADOR global o el Administrador de Empresa pueden ver los inscritos.
    $stmt_capacitacion = $link->prepare("SELECT creador_id FROM CAPACITACION WHERE id = ?");
    $stmt_capacitacion->execute([$idCapacitacion]);
    $capacitacion = $stmt_capacitacion->fetch(PDO::FETCH_ASSOC);

    if (!$capacitacion) {
        $response['message'] = 'Capacitación no encontrada.';
        echo json_encode($response);
        exit();
    }

    $creadorIdCapacitacion = $capacitacion['creador_id'];

    $puedeVerInscritos = ($creadorIdCapacitacion == $userId || $rolGlobal == 1 || $rolEmpresa == 1);

    if (!$puedeVerInscritos) {
        $response['message'] = 'No tienes permiso para ver los inscritos de esta capacitación.';
        echo json_encode($response);
        exit();
    }

    // 4. Si tiene permisos, obtener la lista de inscritos
    $sql_inscritos = "
        SELECT 
            U.nombre, 
            U.email, 
            I.fecha_inscripcion,
            I.estado_inscripcion
        FROM INSCRIPCION I
        JOIN USUARIO U ON I.id_usuario = U.id
        WHERE I.id_capacitacion = ?
        ORDER BY I.fecha_inscripcion DESC
    ";
    $stmt_inscritos = $link->prepare($sql_inscritos);
    $stmt_inscritos->execute([$idCapacitacion]);
    $inscritos = $stmt_inscritos->fetchAll(PDO::FETCH_ASSOC);

    // Formatear la fecha de inscripción
    foreach ($inscritos as &$inscrito) {
        $inscrito['fecha_inscripcion_fmt'] = (new DateTime($inscrito['fecha_inscripcion']))->format('d/m/Y H:i');
    }
    unset($inscrito); // Romper la referencia

    $response['success'] = true;
    $response['inscritos'] = $inscritos;

} catch (PDOException $e) {
    error_log("Error PDO al obtener inscritos: " . $e->getMessage());
    $response['message'] = "Error de base de datos al cargar inscritos.";
} catch (Exception $e) {
    error_log("Error general al obtener inscritos: " . $e->getMessage());
    $response['message'] = "Ocurrió un error inesperado al cargar inscritos.";
}

echo json_encode($response);
?>
