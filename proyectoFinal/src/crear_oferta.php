<?php
require_once 'configuraciónInicial.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validación de sesión y permisos
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true || !in_array($_SESSION['id_rol_empresa'] ?? null, [1, 2])) {
    $_SESSION['error'] = "Acceso no autorizado";
    header("Location: bienvenida.php");
    exit();
}

// Conexión a la base de datos
try {
    $link = getDbConnection();
    
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        // Obtener y validar datos
        $titulo = trim($_POST['titulo'] ?? '');
        $descripcion = trim($_POST['descripcion'] ?? '');
        $min = floatval($_POST['presupuesto_min'] ?? 0);
        $max = floatval($_POST['presupuesto_max'] ?? 0);
        $ubicacion = trim($_POST['ubicacion'] ?? '');
        $modalidad = trim($_POST['modalidad'] ?? '');
        $fechaCierre = $_POST['fecha_cierre'] ?? '';
        $requisitos = trim($_POST['requisitos'] ?? '');
        $limite = intval($_POST['limite_postulantes'] ?? 0);

        // Validaciones
        if (empty($titulo)) {
            throw new Exception("El título es obligatorio");
        }
        
        if (empty($descripcion)) {
            throw new Exception("La descripción es obligatoria");
        }
        
        if ($min > $max) {
            throw new Exception("El salario mínimo no puede ser mayor al máximo");
        }

        // Validar fecha
        $fechaObj = DateTime::createFromFormat('Y-m-d', $fechaCierre);
        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fechaCierre) {
            throw new Exception("Formato de fecha inválido");
        }

        // Iniciar transacción
        $link->beginTransaction();

        // Insertar en la base de datos
        $stmt = $link->prepare("INSERT INTO OFERTA_TRABAJO 
            (id_empresa, id_creador_oferta, titulo_oferta, descripcion_oferta, 
             presupuesto_min, presupuesto_max, ubicacion, modalidad, 
             fecha_cierre, requisitos, estado_oferta, limite_participantes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Abierta', ?)");
        
        $stmt->execute([
            $_SESSION['id_empresa'],
            $_SESSION['user_id'],
            $titulo,
            $descripcion,
            $min,
            $max,
            $ubicacion,
            $modalidad,
            $fechaCierre,
            $requisitos,
            $limite
        ]);

        // Si la oferta se insertó correctamente, generar notificaciones
        if ($stmt->rowCount() > 0) { 
            $newOfferId = $link->lastInsertId(); // Obtener el ID de la nueva oferta
            // El título ya lo tenemos en $titulo

            // --- INICIO: Lógica para insertar notificación de nueva oferta ---

            // Obtener todos los usuarios con rol 'USUARIO' (id_rol = 2)
            // Ajusta el id_rol si los usuarios que deben recibir notificaciones de ofertas tienen otro rol
            $stmtUsers = $link->prepare("SELECT id FROM USUARIO WHERE id_rol = 2"); 
            $stmtUsers->execute();
            $allUsers = $stmtUsers->fetchAll(PDO::FETCH_COLUMN);

            $notificationMessage = "¡Nueva oferta de empleo: " . htmlspecialchars($titulo) . "!";
            $notificationUrl = BASE_URL . "ofertas_empleo.php"; // Enlace a la página de ofertas

            foreach ($allUsers as $userIdToNotify) {
                // Evitar notificar al propio creador de la oferta si no es necesario,
                // aunque para ofertas de empleo, es común notificar a todos los posibles candidatos.
                // if ($userIdToNotify == $_SESSION['user_id']) continue; 

                $stmtInsertNotification = $link->prepare("
                    INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, fecha_creacion, leida, url_redireccion)
                    VALUES (?, ?, ?, ?, NOW(), 0, ?)
                ");
                $stmtInsertNotification->execute([
                    $userIdToNotify,
                    $notificationMessage,
                    'success', // Tipo de notificación
                    'fas fa-briefcase', // Icono para nuevas ofertas (maletín)
                    $notificationUrl
                ]);
            }
            // --- FIN: Lógica para insertar notificación de nueva oferta ---

            $link->commit(); // Confirmar la transacción
            $_SESSION['mensaje'] = "Oferta creada correctamente";
            header("Location: ofertas_empleo.php");
            exit();

        } else {
            $link->rollBack(); // Revertir si la oferta no se insertó
            throw new Exception("No se pudo insertar la oferta.");
        }
    }
} catch (PDOException $e) {
    if ($link->inTransaction()) {
        $link->rollBack(); // Asegurarse de hacer rollback en caso de error PDO
    }
    error_log("Error en base de datos al crear oferta: " . $e->getMessage());
    $_SESSION['error'] = "Error al guardar la oferta. Por favor intenta nuevamente.";
} catch (Exception $e) {
    if ($link->inTransaction()) {
        $link->rollBack(); // Asegurarse de hacer rollback en caso de error general
    }
    error_log("Error de validación o lógico al crear oferta: " . $e->getMessage());
    $_SESSION['error'] = $e->getMessage();
}

// Redirigir siempre al final si no se ha hecho antes
header("Location: ofertas_empleo.php");
exit();
?>
<!-- Resto del formulario HTML permanece igual -->
<div class="container mt-4">
    <h2>Crear Nueva Oferta</h2>
    <form method="POST">
        <div class="mb-3">
            <label class="form-label">Título</label>
            <input type="text" name="titulo_oferta" class="form-control" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Descripción</label>
            <textarea name="descripcion_oferta" class="form-control" rows="4" required></textarea>
        </div>
        <div class="mb-3 row">
            <div class="col">
                <label>Salario Mínimo</label>
                <input type="number" name="presupuesto_min" class="form-control" required>
            </div>
            <div class="col">
                <label>Salario Máximo</label>
                <input type="number" name="presupuesto_max" class="form-control" required>
            </div>
        </div>
        <div class="mb-3">
            <label>Ubicación</label>
            <input type="text" name="ubicacion" class="form-control" required>
        </div>
        <div class="mb-3">
            <label>Modalidad</label>
            <select name="modalidad" class="form-control" required>
                <option value="Presencial">Presencial</option>
                <option value="Remoto">Remoto</option>
                <option value="Híbrido">Híbrido</option>
            </select>
        </div>
        <div class="mb-3">
            <label>Fecha de Cierre</label>
            <input type="date" name="fecha_cierre" class="form-control" required>
        </div>
        <div class="mb-3">
            <label>Requisitos</label>
            <textarea name="requisitos" class="form-control" required></textarea>
        </div>
        <div class="mb-3">
            <label>Límite de Participantes</label>
            <input type="number" name="limite_participantes" class="form-control" required>
        </div>
        <button type="submit" class="btn btn-primary">Publicar Oferta</button>
    </form>
</div>
