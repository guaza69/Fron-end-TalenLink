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

// Determinar si el usuario tiene permiso para crear capacitaciones
// (ADMINISTRADOR global, o Administrador/Contratador de empresa)
$puedeCrearCapacitacion = ($rolGlobal == 1 || in_array($rolEmpresa, [1, 2]));

if (!$puedeCrearCapacitacion) {
    $_SESSION['mensaje_capacitacion'] = 'No tienes permiso para crear capacitaciones.';
    header("Location: capacitaciones.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['crear_capacitacion'])) {
    // Recopilar y validar datos del formulario
    $nombre_capacitacion = filter_input(INPUT_POST, 'nombre_capacitacion', FILTER_SANITIZE_STRING);
    $descripcion = filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_STRING);
    $fecha_inicio = filter_input(INPUT_POST, 'fecha_inicio', FILTER_SANITIZE_STRING);
    $fecha_fin = filter_input(INPUT_POST, 'fecha_fin', FILTER_SANITIZE_STRING);
    $costo = filter_input(INPUT_POST, 'costo', FILTER_VALIDATE_FLOAT);

    // Validaciones básicas
    if (empty($nombre_capacitacion) || empty($descripcion) || empty($fecha_inicio) || empty($fecha_fin) || $costo === false || $costo < 0) {
        $_SESSION['mensaje_capacitacion'] = 'Todos los campos son obligatorios y el costo debe ser un número válido.';
        header("Location: capacitaciones.php");
        exit();
    }

    // Validar fechas
    $dateInicio = new DateTime($fecha_inicio);
    $dateFin = new DateTime($fecha_fin);
    $hoy = new DateTime();
    $hoy->setTime(0, 0, 0); // Establecer la hora a 0 para comparar solo la fecha

    if ($dateInicio < $hoy) {
        $_SESSION['mensaje_capacitacion'] = 'La fecha de inicio de la capacitación no puede ser anterior a hoy.';
        header("Location: capacitaciones.php");
        exit();
    }
    
    if ($dateFin < $dateInicio) {
        $_SESSION['mensaje_capacitacion'] = 'La fecha de fin de la capacitación no puede ser anterior a la fecha de inicio.';
        header("Location: capacitaciones.php");
        exit();
    }

    try {
        $link = getDbConnection();
        
        if (!$link) {
            throw new Exception("No se pudo establecer conexión con la base de datos.");
        }

        // Iniciar transacción
        $link->beginTransaction();

        // Preparar la inserción de la nueva capacitación
        $sql = "INSERT INTO CAPACITACION (nombre_capacitacion, descripcion, fecha_inicio, fecha_fin, costo, creador_id) 
                VALUES (:nombre_capacitacion, :descripcion, :fecha_inicio, :fecha_fin, :costo, :creador_id)";
        $stmt = $link->prepare($sql);

        $stmt->bindParam(':nombre_capacitacion', $nombre_capacitacion);
        $stmt->bindParam(':descripcion', $descripcion);
        $stmt->bindParam(':fecha_inicio', $fecha_inicio);
        $stmt->bindParam(':fecha_fin', $fecha_fin);
        $stmt->bindParam(':costo', $costo);
        $stmt->bindParam(':creador_id', $userId); // Asignar el ID del usuario actual como creador

        if ($stmt->execute()) {
            // Si la capacitación se insertó correctamente, generar notificaciones
            $newCapacitacionId = $link->lastInsertId(); // Obtener el ID de la nueva capacitación
            // El nombre de la capacitación ya lo tenemos en $nombre_capacitacion

            // --- INICIO: Lógica para insertar notificación de nueva capacitación ---

            // Obtener todos los usuarios con rol 'USUARIO' (id_rol = 2)
            // Ajusta el id_rol si los usuarios que deben recibir notificaciones de capacitaciones tienen otro rol
            $stmtUsers = $link->prepare("SELECT id FROM USUARIO WHERE id_rol = 2"); 
            $stmtUsers->execute();
            $allUsers = $stmtUsers->fetchAll(PDO::FETCH_COLUMN);

            $notificationMessage = "¡Nueva capacitación disponible: " . htmlspecialchars($nombre_capacitacion) . "!";
            $notificationUrl = BASE_URL . "capacitaciones.php"; // Enlace a la página de capacitaciones

            foreach ($allUsers as $userIdToNotify) {
                // Evitar notificar al propio creador de la capacitación si no es necesario
                // if ($userIdToNotify == $_SESSION['user_id']) continue; 

                $stmtInsertNotification = $link->prepare("
                    INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, fecha_creacion, leida, url_redireccion)
                    VALUES (?, ?, ?, ?, NOW(), 0, ?)
                ");
                $stmtInsertNotification->execute([
                    $userIdToNotify,
                    $notificationMessage,
                    'info', // Tipo de notificación (ej: 'info', 'success', 'warning')
                    'fas fa-chalkboard-teacher', // Icono para nuevas capacitaciones (ej: un pizarrón)
                    $notificationUrl
                ]);
            }
            // --- FIN: Lógica para insertar notificación de nueva capacitación ---

            $link->commit(); // Confirmar la transacción
            $_SESSION['mensaje_capacitacion'] = 'Capacitación publicada exitosamente.';
            $_SESSION['tipo_mensaje_capacitacion'] = 'success';
        } else {
            $link->rollBack(); // Revertir si la capacitación no se insertó
            $_SESSION['mensaje_capacitacion'] = 'Error al publicar la capacitación: ' . implode(" - ", $stmt->errorInfo());
            $_SESSION['tipo_mensaje_capacitacion'] = 'danger';
        }

    } catch (PDOException $e) {
        if ($link->inTransaction()) {
            $link->rollBack(); // Asegurarse de hacer rollback en caso de error PDO
        }
        error_log("Error PDO al crear capacitación: " . $e->getMessage());
        $_SESSION['mensaje_capacitacion'] = "Error de base de datos al crear la capacitación.";
        $_SESSION['tipo_mensaje_capacitacion'] = 'danger';
    } catch (Exception $e) {
        if ($link->inTransaction()) {
            $link->rollBack(); // Asegurarse de hacer rollback en caso de error general
        }
        error_log("Error general al crear capacitación: " . $e->getMessage());
        $_SESSION['mensaje_capacitacion'] = "Ocurrió un error inesperado al crear la capacitación.";
        $_SESSION['tipo_mensaje_capacitacion'] = 'danger';
    }
} else {
    $_SESSION['mensaje_capacitacion'] = 'Solicitud no válida para crear capacitación.';
    $_SESSION['tipo_mensaje_capacitacion'] = 'danger';
}

header("Location: capacitaciones.php");
exit();
?>
