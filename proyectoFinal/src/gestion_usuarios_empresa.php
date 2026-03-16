<?php
// Asegúrate de iniciar la sesión y cargar la configuración inicial
// directamente en este archivo, ya que puede ser accedido vía AJAX.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'configuraciónInicial.php';

// Obtener la conexión a la base de datos
$link = getDbConnection();

// Inicializar variables de sesión para este script
$userId = $_SESSION["user_id"] ?? null;
$userEmpresaId = $_SESSION["id_empresa"] ?? null;
$userRolEmpresa = $_SESSION["id_rol_empresa"] ?? null;

// Definir el ID del rol 'USUARIO' normal. Ajusta si es diferente en tu base de datos.
$ROL_USUARIO_NORMAL_ID = 2; 
// Definir el ID del rol global para "TRABAJADOR". Ajusta si es diferente en tu base de datos.
$ROL_GLOBAL_TRABAJADOR_ID = 3; 

// --- Lógica de procesamiento de POST para eliminar usuario de la empresa ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['eliminar_usuario_id'])) {
    $userToDeleteId = $_POST['eliminar_usuario_id'];
    $currentCompanyId = $_SESSION['id_empresa'] ?? null; // ID de la empresa actual

    if (!$currentCompanyId) {
        $_SESSION['mensaje'] = "Error: No se pudo determinar la empresa actual.";
        $_SESSION['tipo'] = "danger";
        header("Location: mi_empresa.php"); // Redirigir al archivo padre
        exit();
    }

    try {
        $link->beginTransaction();

        // 1. Eliminar la asociación del usuario con la empresa
        $stmtDeleteAssociation = $link->prepare("
            DELETE FROM USUARIO_EMPRESA
            WHERE id_usuario = ? AND id_empresa = ?
        ");
        $stmtDeleteAssociation->execute([$userToDeleteId, $currentCompanyId]);

        // 2. Restablecer el rol global del usuario a 'USUARIO' (id_rol = 2)
        // Esto solo se hace si el usuario no tiene otras asociaciones de empresa
        // o si el rol de empresa era el único que lo hacía "no-usuario".
        // Para simplificar, lo haremos directamente.
        $stmtUpdateUserRole = $link->prepare("
            UPDATE USUARIO
            SET id_rol = ?
            WHERE id = ?
        ");
        $stmtUpdateUserRole->execute([$ROL_USUARIO_NORMAL_ID, $userToDeleteId]);

        // 3. Marcar el perfil de búsqueda de empleo como disponible (TRUE)
        // Esto revierte la visibilidad del perfil si el usuario ya no está asociado a una empresa.
        $stmtUpdateProfileAvailability = $link->prepare("
            UPDATE PERFIL_BUSQUEDA_EMPLEO
            SET esta_disponible = TRUE
            WHERE id_usuario = ?
        ");
        $stmtUpdateProfileAvailability->execute([$userToDeleteId]);


        $link->commit();
        $_SESSION['mensaje'] = "Usuario eliminado de la empresa y rol restablecido correctamente.";
        $_SESSION['tipo'] = "success";

    } catch (PDOException $e) {
        $link->rollBack();
        error_log("Error al eliminar usuario de empresa o restablecer rol: " . $e->getMessage());
        $_SESSION['mensaje'] = "Error al procesar la eliminación del usuario: " . $e->getMessage();
        $_SESSION['tipo'] = "danger";
    } catch (Exception $e) {
        $link->rollBack();
        error_log("Error general al eliminar usuario de empresa o restablecer rol: " . $e->getMessage());
        $_SESSION['mensaje'] = "Ocurrió un error inesperado al eliminar el usuario.";
        $_SESSION['tipo'] = "danger";
    }

    // Redirigir al archivo padre después de procesar la solicitud POST
    header("Location: mi_empresa.php");
    exit();
}

// --- Lógica de procesamiento de POST para enviar solicitud de contratación ---
// Este bloque reemplaza la lógica anterior de 'agregar usuario a la empresa'
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'send_hiring_request_by_dni') {
    // Iniciar el búfer de salida para capturar cualquier salida inesperada
    ob_start(); 
    header('Content-Type: application/json');

    $dniUsuario = trim($_POST['dni_usuario']);
    $rolEmpresaOfrecido = (int)$_POST['rol_empresa_ofrecido']; // Rol que se ofrecerá en la empresa
    $mensajeContratacion = trim($_POST['mensaje_contratacion'] ?? '');
    $currentCompanyId = $_SESSION['id_empresa'] ?? null;
    $contratadorId = $_SESSION['user_id'];

    // Inicializar salario y horas como NULL
    $salarioOfrecido = null;
    $horasSemanalesOfrecidas = null;

    try {
        // Validar y asignar salario_ofrecido
        if (isset($_POST['salario_ofrecido']) && trim($_POST['salario_ofrecido']) !== '') {
            $parsedSalario = filter_var(trim($_POST['salario_ofrecido']), FILTER_VALIDATE_FLOAT);
            if ($parsedSalario === false) {
                throw new Exception("El salario ofrecido no es un número válido.");
            }
            $salarioOfrecido = $parsedSalario;
        } else {
            // Si el campo está vacío y no es requerido por HTML, se mantiene como NULL
            // Si es requerido por HTML, este else no se debería alcanzar con un campo vacío
        }

        // Validar y asignar horas_semanales_ofrecidas
        if (isset($_POST['horas_semanales_ofrecidas']) && trim($_POST['horas_semanales_ofrecidas']) !== '') {
            $parsedHoras = filter_var(trim($_POST['horas_semanales_ofrecidas']), FILTER_VALIDATE_FLOAT);
            if ($parsedHoras === false) {
                throw new Exception("Las horas semanales ofrecidas no son un número válido.");
            }
            // NUEVA VALIDACIÓN: Rango de horas semanales
            if ($parsedHoras < 0 || $parsedHoras > 168) { // 168 horas en una semana (24*7)
                throw new Exception("Las horas semanales ofrecidas deben estar entre 0 y 168.");
            }
            $horasSemanalesOfrecidas = $parsedHoras;
        } else {
            // Si el campo está vacío y no es requerido por HTML, se mantiene como NULL
        }

        if (!$currentCompanyId) {
            throw new Exception("No se pudo determinar la empresa actual para enviar la solicitud.");
        }

        $link->beginTransaction();

        // 1. Buscar el ID del usuario por DNI
        $stmtFindUser = $link->prepare("SELECT id, nombre FROM USUARIO WHERE DNI = ?");
        $stmtFindUser->execute([$dniUsuario]);
        $targetUser = $stmtFindUser->fetch(PDO::FETCH_ASSOC);

        if (!$targetUser) {
            throw new Exception("No se encontró ningún usuario con el DNI proporcionado.");
        }
        $targetUserId = $targetUser['id'];
        $targetUserName = $targetUser['nombre'];

        // 2. Verificar si el usuario ya está asociado a *alguna* empresa
        $stmtCheckAnyAssociation = $link->prepare("
            SELECT UE.id_empresa, E.nombre_empresa
            FROM USUARIO_EMPRESA UE
            JOIN EMPRESA E ON UE.id_empresa = E.id_empresa
            WHERE UE.id_usuario = ?
        ");
        $stmtCheckAnyAssociation->execute([$targetUserId]);
        $existingCompany = $stmtCheckAnyAssociation->fetch(PDO::FETCH_ASSOC);

        if ($existingCompany) {
            // Si el usuario ya está en otra empresa, rechazar la solicitud y notificar al contratador
            $nombreEmpresaExistente = htmlspecialchars($existingCompany['nombre_empresa']);
            $notificationMessageToContractor = "La solicitud de contratación para " . htmlspecialchars($targetUserName) . " ha sido RECHAZADA automáticamente. Este usuario ya está asociado a la empresa: " . $nombreEmpresaExistente . ".";
            $notificationUrlToContractor = BASE_URL . "mi_empresa.php"; // O una página para ver solicitudes enviadas

            $stmtInsertNotifToContractor = $link->prepare("
                INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion)
                VALUES (?, ?, 'warning', 'fas fa-exclamation-triangle', ?)
            ");
            $stmtInsertNotifToContractor->execute([$contratadorId, $notificationMessageToContractor, $notificationUrlToContractor]);

            $link->commit(); // Confirmar la notificación al contratador
            ob_end_clean(); // Limpiar el búfer antes de enviar la respuesta
            echo json_encode(['success' => false, 'message' => "El usuario " . htmlspecialchars($targetUserName) . " ya está asociado a la empresa: " . $nombreEmpresaExistente . ". Se ha notificado al contratador."]);
            exit(); // Terminar la ejecución aquí
        }

        // 3. Verificar si el usuario ya está asociado a *esta* empresa (redundante si el paso 2 es más general, pero se mantiene para claridad)
        $stmtCheckAssociation = $link->prepare("SELECT COUNT(*) FROM USUARIO_EMPRESA WHERE id_usuario = ? AND id_empresa = ?");
        $stmtCheckAssociation->execute([$targetUserId, $currentCompanyId]);
        if ($stmtCheckAssociation->fetchColumn() > 0) {
            throw new Exception("El usuario ya está asociado a esta empresa. No se puede enviar una nueva solicitud.");
        }

        // 4. Insertar la solicitud de contratación en la nueva tabla SOLICITUD_CONTRATACION
        $stmtInsertRequest = $link->prepare("
            INSERT INTO SOLICITUD_CONTRATACION (id_empresa, id_contratador, id_usuario_solicitado, salario_ofrecido, horas_semanales_ofrecidas, mensaje, estado, id_rol_empresa_ofrecido)
            VALUES (:id_empresa, :id_contratador, :id_usuario_solicitado, :salario_ofrecido, :horas_semanales_ofrecidas, :mensaje, 'Pendiente', :id_rol_empresa_ofrecido)
        ");
        $stmtInsertRequest->bindParam(':id_empresa', $currentCompanyId, PDO::PARAM_INT);
        $stmtInsertRequest->bindParam(':id_contratador', $contratadorId, PDO::PARAM_INT);
        $stmtInsertRequest->bindParam(':id_usuario_solicitado', $targetUserId, PDO::PARAM_INT);
        
        // Bind salario_ofrecido
        if ($salarioOfrecido === null) {
            $stmtInsertRequest->bindValue(':salario_ofrecido', null, PDO::PARAM_NULL);
        } else {
            $stmtInsertRequest->bindValue(':salario_ofrecido', $salarioOfrecido, PDO::PARAM_STR); // Use PARAM_STR for float/double
        }

        // Bind horas_semanales_ofrecidas
        if ($horasSemanalesOfrecidas === null) {
            $stmtInsertRequest->bindValue(':horas_semanales_ofrecidas', null, PDO::PARAM_NULL);
        } else {
            $stmtInsertRequest->bindValue(':horas_semanales_ofrecidas', $horasSemanalesOfrecidas, PDO::PARAM_STR); // Use PARAM_STR for float/double
        }
        
        $stmtInsertRequest->bindParam(':mensaje', $mensajeContratacion, PDO::PARAM_STR);
        // NUEVO: Bind id_rol_empresa_ofrecido
        $stmtInsertRequest->bindParam(':id_rol_empresa_ofrecido', $rolEmpresaOfrecido, PDO::PARAM_INT);
        
        $stmtInsertRequest->execute();
        
        $solicitudContratacionId = $link->lastInsertId();

        // Obtener nombre de la empresa para la notificación
        $stmtEmpresaNombre = $link->prepare("SELECT nombre_empresa FROM EMPRESA WHERE id_empresa = ?");
        $stmtEmpresaNombre->execute([$currentCompanyId]);
        $nombreEmpresa = $stmtEmpresaNombre->fetchColumn();

        // 5. Crear notificación para el usuario solicitado
        $notificationMessage = "¡Has recibido una solicitud de contratación de " . htmlspecialchars($nombreEmpresa) . "! Haz clic para ver los detalles y responder.";
        $notificationUrl = BASE_URL . "responder_solicitud_contratacion.php?solicitud_id=" . $solicitudContratacionId;
        $stmtInsertNotif = $link->prepare("
            INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, solicitud_contratacion_id)
            VALUES (?, ?, 'contratacion', 'fas fa-handshake', ?, ?)
        ");
        $stmtInsertNotif->execute([$targetUserId, $notificationMessage, $notificationUrl, $solicitudContratacionId]);

        $link->commit();
        ob_end_clean(); // Limpiar el búfer antes de enviar la respuesta
        echo json_encode(['success' => true, 'message' => 'Solicitud de contratación enviada a ' . htmlspecialchars($targetUserName) . ' correctamente.']);

    } catch (PDOException $e) {
        $link->rollBack();
        error_log("Error PDO al enviar solicitud de contratación por DNI: " . $e->getMessage());
        ob_end_clean(); // Limpiar el búfer antes de enviar la respuesta
        echo json_encode(['success' => false, 'message' => 'Error de base de datos al enviar la solicitud: ' . $e->getMessage()]);
    } catch (Exception $e) {
        $link->rollBack();
        error_log("Error general al enviar solicitud de contratación por DNI: " . $e->getMessage());
        ob_end_clean(); // Limpiar el búfer antes de enviar la respuesta
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit();
}
// --- Fin de la lógica de procesamiento de POST ---


// Aquí solo obtenemos los usuarios de la empresa para mostrar.
$usuarios = [];
try {
    $stmt = $link->prepare("
        SELECT U.id, U.nombre, U.email, U.foto_perfil, UE.id_rol_empresa, R.nombre_rol_empresa
        FROM USUARIO U
        JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario
        JOIN ROL_EMPRESA R ON UE.id_rol_empresa = R.id_rol_empresa
        WHERE UE.id_empresa = ?
        ORDER BY UE.id_rol_empresa, U.nombre
    ");
    $stmt->execute([$userEmpresaId]);
    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Si hay un error, se puede establecer un mensaje para mostrar en el archivo padre
    $_SESSION['mensaje'] = "Error al obtener usuarios: " . $e->getMessage();
    $_SESSION['tipo'] = "danger";
}
?>
<!-- Contenido HTML de la sección de gestión de usuarios -->
<!-- Header y controles premium -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h3 class="mb-1 text-dark fw-bold">Gestión de Equipo</h3>
        <p class="text-muted mb-0">Administra los accesos y roles de los miembros de tu organización.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <div class="position-relative">
            <i class="fas fa-search position-absolute text-muted" style="top:50%; transform:translateY(-50%); left:12px;"></i>
            <input type="text" id="filtro-nombre" class="form-control" placeholder="Buscar usuario..." style="max-width: 250px; padding-left: 35px; border-radius:12px;">
        </div>
        <button class="btn btn-outline-primary" style="border-radius:12px; font-weight:600; border-width: 2px;" onclick="abrirModal('contratador')">
            <i class="fas fa-user-tie me-1"></i> Añadir Contratador
        </button>
        <button class="btn btn-premium m-0 text-white" style="padding: 0.5rem 1.25rem; font-size: 0.95rem; border-radius: 12px; height:auto;" onclick="abrirModal('trabajador')">
            <i class="fas fa-user-plus me-1"></i> Invitar Trabajador
        </button>
    </div>
</div>

<!-- Tabla Premium de Usuarios -->
<div class="card shadow-sm border-0" style="border-radius: 12px; overflow: hidden;">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.95rem;">
                <thead class="bg-light text-muted" style="border-bottom: 2px solid #f1f5f9;">
                    <tr>
                        <th class="ps-4 fw-semibold border-0 py-3" style="width: 40%;">Usuario</th>
                        <th class="fw-semibold border-0 py-3" style="width: 20%;">Rol</th>
                        <th class="fw-semibold border-0 py-3" style="width: 25%;">Email</th>
                        <th class="text-end pe-4 fw-semibold border-0 py-3">Acciones</th>
                    </tr>
                </thead>
                <tbody id="lista-usuarios">
                    <?php if (empty($usuarios)): ?>
                        <tr><td colspan="4" class="text-center py-4 text-muted">No hay usuarios en la empresa.</td></tr>
                    <?php endif; ?>
                    
                    <?php foreach ($usuarios as $usuario): ?>
                        <tr class="usuario-item bg-white" data-nombre="<?= strtolower($usuario['nombre']) ?>" style="border-bottom: 1px solid #f8fafc;">
                            <td class="ps-4 py-3">
                                <div class="d-flex align-items-center">
                                    <img src="<?= getProfileImageUrl($usuario['foto_perfil'] ?? null) ?>" 
                                         alt="Avatar" 
                                         class="rounded-circle me-3 border" 
                                         style="width: 42px; height: 42px; object-fit: cover;">
                                    <div>
                                        <div class="fw-semibold text-dark mb-0">
                                            <?= htmlspecialchars($usuario['nombre']) ?>
                                            <?php if ($usuario['id'] == $userId) echo '<span class="text-muted ms-1" style="font-size:0.85em;">(Tú)</span>'; ?>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3">
                                <span class="badge" style="background-color: <?= $usuario['id_rol_empresa'] == 1 ? '#e0e7ff; color: #4338ca;' : ($usuario['id_rol_empresa'] == 2 ? '#dbeafe; color: #1e40af;' : '#f1f5f9; color: #475569;') ?>; padding: 6px 12px; font-weight: 500; border-radius: 6px;">
                                    <?= htmlspecialchars($usuario['nombre_rol_empresa']) ?>
                                </span>
                            </td>
                            <td class="py-3 text-muted">
                                <?= htmlspecialchars($usuario['email']) ?>
                            </td>
                            <td class="text-end pe-4 py-3">
                                <div class="d-flex justify-content-end gap-2 align-items-center">
                                    <?php if (in_array($userRolEmpresa, [1, 2]) && $usuario['id'] != $userId): ?>
                                        <button type="button" class="btn btn-sm btn-light border" title="Desempeño"
                                            data-bs-toggle="modal" data-bs-target="#modalSeguimientoDesempeno"
                                            data-user-id="<?= $usuario['id'] ?>" data-user-name="<?= htmlspecialchars($usuario['nombre']) ?>">
                                            <i class="fas fa-chart-line text-primary"></i>
                                        </button>
                                        <a href="<?= BASE_URL ?>generar_nominas.php?id_empleado=<?= $usuario['id'] ?>" class="btn btn-sm btn-light border" title="Nómina">
                                            <i class="fas fa-file-invoice-dollar text-success"></i>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($usuario['id_rol_empresa'] != 1): ?>
                                        <form method="POST" class="d-inline delete-user-form m-0 p-0">
                                            <input type="hidden" name="eliminar_usuario_id" value="<?= $usuario['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-light border text-danger" title="Eliminar de empresa">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalAgregarUsuario" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="formSendHiringRequestByDNI" method="POST" class="w-100">
      <input type="hidden" name="action" value="send_hiring_request_by_dni">
      <div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-light border-0 px-4 py-3">
          <h5 class="modal-title fw-bold text-dark"><i class="fas fa-paper-plane text-primary me-2"></i>Enviar Solicitud a <span id="tipoUsuarioText" class="text-primary"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body px-4 pt-4">
          <div class="mb-3">
            <label class="form-label">DNI del usuario:</label>
            <input type="text" name="dni_usuario" class="form-control" required>
            <small class="text-muted">Ingrese el DNI del usuario al que desea enviar la solicitud.</small>
          </div>
          <input type="hidden" name="rol_empresa_ofrecido" id="rolEmpresaAgregar">
          
          <div class="mb-3">
              <label for="salarioOfrecidoDNI" class="form-label">Salario Ofrecido (USD)</label>
              <input type="number" step="0.01" class="form-control" id="salarioOfrecidoDNI" name="salario_ofrecido"
                  placeholder="Ej: 1800.00" required>
          </div>

          <div class="mb-3">
              <label for="horasSemanalesOfrecidasDNI" class="form-label">Horas Semanales Ofrecidas</label>
              <input type="number" step="0.01" class="form-control" id="horasSemanalesOfrecidasDNI" name="horas_semanales_ofrecidas"
                  placeholder="Ej: 40" required min="0" max="168">
          </div>

          <div class="mb-3">
              <label for="mensajeContratacionDNI" class="form-label">Mensaje para el Candidato</label>
              <textarea class="form-control" id="mensajeContratacionDNI" name="mensaje_contratacion" rows="3"
                  placeholder="Ej: Nos gustaría ofrecerte un puesto en nuestro equipo... (opcional)"></textarea>
          </div>

        </div>
        <div class="modal-footer border-0 px-4 pb-4 bg-white">
          <button type="button" class="btn btn-light border fw-bold" data-bs-dismiss="modal" style="border-radius:10px;">Cancelar</button>
          <button type="submit" class="btn btn-premium m-0 text-white" style="border-radius:10px;">Enviar Solicitud</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Modal para Seguimiento de Desempeño -->
<div class="modal fade" id="modalSeguimientoDesempeno" tabindex="-1" aria-labelledby="modalSeguimientoDesempenoLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" class="w-100">
      <input type="hidden" name="form_type" value="seguimiento_desempeno">
      <input type="hidden" name="id_usuario_evaluado" id="idUsuarioEvaluado">
      <div class="modal-content border-0 shadow-lg">
        <div class="modal-header bg-light border-0 px-4 py-3">
          <h5 class="modal-title fw-bold text-dark" id="modalSeguimientoDesempenoLabel"><i class="fas fa-chart-line" style="color:#00b894;"></i> Desempeño: <span id="nombreUsuarioEvaluado" style="color:#00b894;"></span></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body px-4 pt-4">
          <div class="mb-3">
            <label for="fecha_evaluacion" class="form-label">Fecha de Evaluación:</label>
            <input type="date" name="fecha_evaluacion" id="fecha_evaluacion" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="mb-3">
            <label for="tipo_evaluacion" class="form-label">Tipo de Evaluación:</label>
            <select name="tipo_evaluacion" id="tipo_evaluacion" class="form-select" required>
              <option value="">Seleccione un tipo</option>
              <option value="Mensual">Mensual</option>
              <option value="Trimestral">Trimestral</option>
              <option value="Anual">Anual</option>
              <option value="Especial">Especial</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="puntuacion" class="form-label">Puntuación (0-5):</label>
            <input type="number" name="puntuacion" id="puntuacion" class="form-control" step="0.1" min="0" max="5" required>
          </div>
          <div class="mb-3">
            <label for="comentarios" class="form-label">Comentarios Generales:</label>
            <textarea class="form-control" id="comentarios" name="comentarios" rows="3" maxlength="500"></textarea>
          </div>
          <div class="mb-3">
            <label for="objetivos_logrados" class="form-label">Objetivos Logrados / Áreas a Mejorar:</label>
            <textarea class="form-control" id="objetivos_logrados" name="objetivos_logrados" rows="3" maxlength="500"></textarea>
          </div>
        </div>
        <div class="modal-footer border-0 px-4 pb-4 bg-white">
          <button type="button" class="btn btn-light border fw-bold" data-bs-dismiss="modal" style="border-radius:10px;">Cancelar</button>
          <button type="submit" class="btn btn-premium m-0 text-white" style="border-radius:10px;">Guardar Desempeño</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Modales de Confirmación y Alerta (reutilizados) -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmModalLabel">Confirmar Acción</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="confirmModalBody">
                <!-- El mensaje de confirmación se insertará aquí -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="confirmActionButton">Confirmar</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="alertDialog" tabindex="-1" aria-labelledby="alertDialogLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="alertDialogLabel">Mensaje</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" id="alertDialogBody">
                <!-- El mensaje de alerta se insertará aquí -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Aceptar</button>
            </div>
        </div>
    </div>
</div>

<script>
// Función para mostrar un modal de alerta personalizado
function customAlert(message) {
    const alertDialogBody = document.getElementById('alertDialogBody');
    if (alertDialogBody) {
        alertDialogBody.textContent = message;
        const alertDialog = new bootstrap.Modal(document.getElementById('alertDialog'));
        alertDialog.show();
    }
}

// Función para mostrar un modal de confirmación personalizado
let confirmCallback = null; // Para almacenar la función a ejecutar si se confirma

function customConfirm(message, callback) {
    const confirmModalBody = document.getElementById('confirmModalBody');
    const confirmActionButton = document.getElementById('confirmActionButton');
    if (confirmModalBody && confirmActionButton) {
        confirmModalBody.textContent = message;
        confirmCallback = callback; // Guarda la función de callback
        const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
        confirmModal.show();

        // Asegúrate de que el evento solo se adjunte una vez
        confirmActionButton.onclick = () => {
            if (confirmCallback) {
                confirmCallback();
            }
            confirmModal.hide(); // Oculta el modal después de la acción
        };
    }
}

// Función para abrir modal de agregar usuario (ahora para enviar solicitud)
function abrirModal(tipo) {
    // El rol se pasa al modal para indicar qué tipo de solicitud se está enviando (Trabajador/Contratador)
    const rol = tipo === 'contratador' ? 2 : 3; // 2 para Contratador, 3 para Empleado Interno (Trabajador)
    const tipoTexto = tipo === 'contratador' ? 'Contratador' : 'Trabajador';
    document.getElementById('tipoUsuarioText').textContent = tipoTexto;
    document.getElementById('rolEmpresaAgregar').value = rol; // Se usa para 'rol_empresa_ofrecido'
    
    // Limpiar campos del formulario al abrir el modal
    document.getElementById('formSendHiringRequestByDNI').reset();
    
    new bootstrap.Modal(document.getElementById('modalAgregarUsuario')).show();
}

// Manejador para el envío del formulario de solicitud de contratación por DNI
const formSendHiringRequestByDNI = document.getElementById('formSendHiringRequestByDNI');
if (formSendHiringRequestByDNI) {
    formSendHiringRequestByDNI.addEventListener('submit', function(event) {
        event.preventDefault(); // Prevenir el envío normal del formulario

        const dniUsuario = this.querySelector('input[name="dni_usuario"]').value;
        const rolEmpresaOfrecido = this.querySelector('input[name="rol_empresa_ofrecido"]').value;
        const salarioOfrecido = this.querySelector('input[name="salario_ofrecido"]').value;
        const horasSemanalesOfrecidas = this.querySelector('input[name="horas_semanales_ofrecidas"]').value;
        const mensajeContratacion = this.querySelector('textarea[name="mensaje_contratacion"]').value;

        customConfirm(`¿Estás seguro de enviar una solicitud de contratación al usuario con DNI ${dniUsuario}?`, () => {
            const formData = new URLSearchParams();
            formData.append('action', 'send_hiring_request_by_dni');
            formData.append('dni_usuario', dniUsuario);
            formData.append('rol_empresa_ofrecido', rolEmpresaOfrecido);
            formData.append('salario_ofrecido', salarioOfrecido);
            formData.append('horas_semanales_ofrecidas', horasSemanalesOfrecidas);
            formData.append('mensaje_contratacion', mensajeContratacion);

            fetch('gestion_usuarios_empresa.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: formData.toString()
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    customAlert(data.message);
                    const modalInstance = bootstrap.Modal.getInstance(document.getElementById('modalAgregarUsuario'));
                    if (modalInstance) {
                        modalInstance.hide();
                    }
                    // No recargamos la página aquí, ya que la interacción es a través de la notificación del candidato.
                } else {
                    customAlert(`Error: ${data.message}`);
                }
            })
            .catch(error => {
                console.error('Error al enviar solicitud de contratación por DNI:', error);
                customAlert('Hubo un error al intentar enviar la solicitud. Inténtalo de nuevo.');
            });
        });
    });
}


// Función para abrir modal de seguimiento de desempeño
document.getElementById('modalSeguimientoDesempeno').addEventListener('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    const userId = button.getAttribute('data-user-id');
    const userName = button.getAttribute('data-user-name');

    const modalTitle = this.querySelector('#nombreUsuarioEvaluado');
    const inputUserId = this.querySelector('#idUsuarioEvaluado');
    const form = this.querySelector('form');

    modalTitle.textContent = userName;
    inputUserId.value = userId;

    form.reset();
    document.getElementById('fecha_evaluacion').value = new Date().toISOString().slice(0, 10);
});

// Filtro de búsqueda
document.getElementById('filtro-nombre').addEventListener('input', function () {
    const filtro = this.value.toLowerCase();
    document.querySelectorAll('.usuario-item').forEach(item => {
        const nombre = item.dataset.nombre;
        item.style.display = nombre.includes(filtro) ? 'block' : 'none';
    });
});

// Manejador para el formulario de eliminación de usuario
document.querySelectorAll('.delete-user-form').forEach(form => {
    form.addEventListener('submit', function(event) {
        event.preventDefault(); // Evitar el envío normal del formulario
        const userIdToDelete = this.querySelector('input[name="eliminar_usuario_id"]').value;
        
        customConfirm('¿Estás seguro de eliminar este usuario de la empresa? Su rol global será restablecido a Usuario General.', () => {
            // Si el usuario confirma, enviar el formulario programáticamente
            this.submit(); 
        });
    });
});

</script>
