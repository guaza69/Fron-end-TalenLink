<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

// MODIFICACIÓN: Obtener solicitudId de GET o POST
$solicitudId = $_GET['solicitud_id'] ?? ($_POST['solicitud_id'] ?? null);
$solicitudData = null;
$errorMessage = '';
$successMessage = '';
$companyLogo = BASE_URL . 'images/default-company.png'; // Inicializar con logo por defecto

try {
    // Obtener la foto y nombre del usuario actual para notificaciones y mensajes
    $stmtUser = $link->prepare("SELECT nombre, foto_perfil FROM USUARIO WHERE id = ?");
    $stmtUser->execute([$userId]);
    $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);
    $currentUserName = htmlspecialchars($userData['nombre'] ?? 'Usuario');

    if (!$solicitudId || !is_numeric($solicitudId)) {
        $errorMessage = "ID de solicitud de contratación inválido.";
        error_log("DEBUG: responder_solicitud_contratacion.php - ID de solicitud inválido: " . var_export($solicitudId, true));
    } else {
        // Obtener datos de la solicitud de contratación y verificar que pertenece al usuario actual
        // MODIFICACIÓN: Añadir id_rol_empresa_ofrecido y nombre_rol_empresa
        $stmtSolicitud = $link->prepare("
            SELECT SC.id_solicitud, SC.id_empresa, SC.id_contratador, SC.id_usuario_solicitado,
                   SC.salario_ofrecido, SC.horas_semanales_ofrecidas, SC.mensaje, SC.estado,
                   SC.id_rol_empresa_ofrecido,
                   E.nombre_empresa, E.logo_ruta,
                   U_CONTRATADOR.nombre AS contratador_nombre, U_CONTRATADOR.email AS contratador_email,
                   RE.nombre_rol_empresa AS nombre_rol_ofrecido
            FROM SOLICITUD_CONTRATACION SC
            JOIN EMPRESA E ON SC.id_empresa = E.id_empresa
            JOIN USUARIO U_CONTRATADOR ON SC.id_contratador = U_CONTRATADOR.id
            LEFT JOIN ROL_EMPRESA RE ON SC.id_rol_empresa_ofrecido = RE.id_rol_empresa
            WHERE SC.id_solicitud = ? AND SC.id_usuario_solicitado = ?
        ");
        $stmtSolicitud->execute([$solicitudId, $userId]);
        $solicitudData = $stmtSolicitud->fetch(PDO::FETCH_ASSOC);

        if (!$solicitudData) {
            $errorMessage = "No se encontró la solicitud de contratación o no tienes permiso para responderla.";
            error_log("DEBUG: responder_solicitud_contratacion.php - Solicitud no encontrada o sin permiso. Solicitud ID: " . $solicitudId . ", User ID: " . $userId);
        } else {
            // Determinar la ruta pública del logo de la empresa
            if (!empty($solicitudData['logo_ruta'])) {
                // Modificado para usar la misma carpeta que info_empresa.php
                $logoAbsolutePath = ROOT_PATH . 'uploads/logos_empresa/' . basename($solicitudData['logo_ruta']);
                $logoPublicPath = BASE_URL . 'uploads/logos_empresa/' . basename($solicitudData['logo_ruta']);
                if (file_exists($logoAbsolutePath)) {
                    $companyLogo = $logoPublicPath;
                }
            }
        }
    }

    // Manejo de acciones AJAX (POST requests)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');

        if (!$solicitudData) {
            echo json_encode(['success' => false, 'message' => 'Solicitud no válida para esta acción.']);
            exit();
        }

        switch ($_POST['action']) {
            case 'accept_hiring_request':
                if ($solicitudData['estado'] !== 'Pendiente') {
                    echo json_encode(['success' => false, 'message' => 'Esta solicitud no está en estado de ser aceptada.']);
                    exit();
                }

                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la solicitud actual a 'Aceptada'
                    $stmtUpdateSolicitud = $link->prepare("UPDATE SOLICITUD_CONTRATACION SET estado = 'Aceptada', fecha_respuesta = NOW() WHERE id_solicitud = ? AND id_usuario_solicitado = ?");
                    $stmtUpdateSolicitud->execute([$solicitudId, $userId]);

                    // 2. Insertar/Actualizar al usuario en USUARIO_EMPRESA con el rol ofrecido
                    $rolEmpresaParaAsignar = $solicitudData['id_rol_empresa_ofrecido'];
                    $horasSemanales = $solicitudData['horas_semanales_ofrecidas'];

                    $stmtInsertUserCompany = $link->prepare("
                        INSERT INTO USUARIO_EMPRESA (id_usuario, id_empresa, id_rol_empresa, horas_semanales_estandar)
                        VALUES (?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE id_rol_empresa = VALUES(id_rol_empresa), horas_semanales_estandar = VALUES(horas_semanales_estandar)
                    ");
                    $stmtInsertUserCompany->execute([$userId, $solicitudData['id_empresa'], $rolEmpresaParaAsignar, $horasSemanales]);

                    // 3. Actualizar el rol global del usuario a 'TRABAJADOR' (ID 3)
                    $ROL_GLOBAL_TRABAJADOR_ID = 3; 
                    $stmtUpdateUserGlobalRole = $link->prepare("
                        UPDATE USUARIO
                        SET id_rol = ?
                        WHERE id = ? AND id_rol != ?
                    ");
                    $stmtUpdateUserGlobalRole->execute([$ROL_GLOBAL_TRABAJADOR_ID, $userId, $ROL_GLOBAL_TRABAJADOR_ID]);

                    // 4. Marcar el perfil de búsqueda de empleo como no disponible
                    $stmtUpdateProfileAvailability = $link->prepare("UPDATE PERFIL_BUSQUEDA_EMPLEO SET esta_disponible = FALSE WHERE id_usuario = ?");
                    $stmtUpdateProfileAvailability->execute([$userId]);

                    // 5. Notificar al contratador de la solicitud aceptada
                    $notificationMessage = htmlspecialchars($currentUserName) . " ha ACEPTADO tu solicitud de contratación para " . htmlspecialchars($solicitudData['nombre_empresa']) . " como " . htmlspecialchars($solicitudData['nombre_rol_ofrecido']) . ".";
                    $notificationUrl = BASE_URL . "mi_empresa.php?seccion=usuarios";
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, solicitud_contratacion_id)
                        VALUES (?, ?, 'success', 'fas fa-handshake', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$solicitudData['id_contratador'], $notificationMessage, $notificationUrl, $solicitudId]);

                    // 6. Insertar mensaje de sistema en el chat privado (si existe)
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'perfil_publico'
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$solicitudData['id_contratador'], $userId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if ($conversationId) {
                        $messageContent = htmlspecialchars($currentUserName) . " ha ACEPTADO la solicitud de contratación para el rol de " . htmlspecialchars($solicitudData['nombre_rol_ofrecido']) . ".";
                        $stmtInsertMessage = $link->prepare("
                            INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                            VALUES (?, ?, ?, 'solicitud_contratacion_aceptada', NOW())
                        ");
                        $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);
                    }

                    // 7. Rechazar automáticamente otras solicitudes pendientes para este usuario
                    $stmtOtherPendingRequests = $link->prepare("
                        SELECT id_solicitud, id_contratador, id_empresa
                        FROM SOLICITUD_CONTRATACION
                        WHERE id_usuario_solicitado = ? AND estado = 'Pendiente' AND id_solicitud != ?
                    ");
                    $stmtOtherPendingRequests->execute([$userId, $solicitudId]);
                    $otherPendingRequests = $stmtOtherPendingRequests->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($otherPendingRequests as $otherRequest) {
                        $stmtDeclineOther = $link->prepare("UPDATE SOLICITUD_CONTRATACION SET estado = 'Rechazada', fecha_respuesta = NOW() WHERE id_solicitud = ?");
                        $stmtDeclineOther->execute([$otherRequest['id_solicitud']]);

                        // Notificar a los contratadores de las solicitudes rechazadas automáticamente
                        $stmtEmpresaNombreOther = $link->prepare("SELECT nombre_empresa FROM EMPRESA WHERE id_empresa = ?");
                        $stmtEmpresaNombreOther->execute([$otherRequest['id_empresa']]);
                        $otherEmpresaNombre = $stmtEmpresaNombreOther->fetchColumn();

                        $notificationMessageOther = htmlspecialchars($currentUserName) . " ha ACEPTADO OTRA solicitud de contratación y, por lo tanto, ha RECHAZADO automáticamente tu solicitud para " . htmlspecialchars($otherEmpresaNombre) . ".";
                        $notificationUrlOther = BASE_URL . "mi_empresa.php?seccion=usuarios"; // Enlace a la gestión de usuarios de la empresa
                        $stmtInsertNotifOther = $link->prepare("
                            INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, solicitud_contratacion_id)
                            VALUES (?, ?, 'warning', 'fas fa-info-circle', ?, ?)
                        ");
                        $stmtInsertNotifOther->execute([$otherRequest['id_contratador'], $notificationMessageOther, $notificationUrlOther, $otherRequest['id_solicitud']]);
                    }

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => '¡Felicidades! Has aceptado la solicitud de contratación y ahora eres ' . htmlspecialchars($solicitudData['nombre_rol_ofrecido']) . ' en ' . htmlspecialchars($solicitudData['nombre_empresa']) . '. Las otras solicitudes pendientes han sido rechazadas.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al aceptar solicitud de contratación: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al aceptar la solicitud: ' . $e->getMessage()]);
                }
                break;

            case 'decline_hiring_request':
                if ($solicitudData['estado'] !== 'Pendiente') {
                    echo json_encode(['success' => false, 'message' => 'Esta solicitud no está en estado de ser rechazada.']);
                    exit();
                }

                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la solicitud
                    $stmtUpdateSolicitud = $link->prepare("UPDATE SOLICITUD_CONTRATACION SET estado = 'Rechazada', fecha_respuesta = NOW() WHERE id_solicitud = ? AND id_usuario_solicitado = ?");
                    $stmtUpdateSolicitud->execute([$solicitudId, $userId]);

                    // 2. Notificar al contratador
                    $notificationMessage = htmlspecialchars($currentUserName) . " ha RECHAZADO tu solicitud de contratación para " . htmlspecialchars($solicitudData['nombre_empresa']) . ".";
                    $notificationUrl = BASE_URL . "mi_empresa.php?seccion=usuarios"; // Enlace a la gestión de usuarios de la empresa
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, solicitud_contratacion_id)
                        VALUES (?, ?, 'danger', 'fas fa-times-circle', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$solicitudData['id_contratador'], $notificationMessage, $notificationUrl, $solicitudId]);

                    // 3. Insertar mensaje de sistema en el chat privado (si existe)
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'perfil_publico'
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$solicitudData['id_contratador'], $userId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if ($conversationId) {
                        $messageContent = htmlspecialchars($currentUserName) . " ha RECHAZADO la solicitud de contratación.";
                        $stmtInsertMessage = $link->prepare("
                            INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                            VALUES (?, ?, ?, 'solicitud_contratacion_rechazada', NOW())
                        ");
                        $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);
                    }

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => 'Has rechazado la solicitud de contratación.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al rechazar solicitud de contratación: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al rechazar la solicitud: ' . $e->getMessage()]);
                }
                break;

            default:
                echo json_encode(['success' => false, 'message' => 'Acción no reconocida.']);
                break;
        }
        exit();
    }

} catch (PDOException $e) {
    error_log("Error general en responder_solicitud_contratacion.php: " . $e->getMessage());
    $errorMessage = "Error al cargar la página. Inténtalo de nuevo más tarde.";
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Responder Solicitud de Contratación - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f4f7f6;
            color: #333;
        }
        .container {
            max-width: 800px;
        }
        .request-card {
            border: none;
            border-radius: 1rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08);
        }
        .request-status-badge {
            font-size: 1em;
            padding: 0.5em 1em;
            border-radius: 0.75rem;
        }
        .status-Pendiente { background-color: #ffc107; color: #212529; }
        .status-Aceptada { background-color: #198754; color: white; }
        .status-Rechazada { background-color: #dc3545; color: white; }

        /* Estilos para los modales personalizados */
        .modal-content.rounded-3 {
            border-radius: 0.75rem !important;
        }
        .modal-content.shadow-lg {
            box-shadow: 0 1rem 3rem rgba(0, 0, 0, 0.175) !important;
        }
        .modal-header.bg-light {
            background-color: #f8f9fa !important;
        }
        .modal-footer.bg-light {
            background-color: #f8f9fa !important;
        }
        .modal-title.fs-5 {
            font-size: 1.25rem !important;
            font-weight: 600;
        }
        .modal-body.text-secondary {
            color: #6c757d !important;
        }
        /* Estilo para el logo de la empresa */
        .company-logo-display {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #eee;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container my-4">
        <h1 class="text-center my-4 fw-bold text-dark">Responder Solicitud de Contratación</h1>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <strong>Error:</strong> <?= htmlspecialchars($errorMessage) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($successMessage)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <strong>Éxito:</strong> <?= htmlspecialchars($successMessage) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <?php if ($solicitudData): ?>
            <div class="card request-card p-4">
                <div class="card-body">
                    <div class="text-center mb-4">
                        <img src="<?= htmlspecialchars($companyLogo) ?>" alt="Logo de la empresa" class="company-logo-display mb-3">
                        <h2 class="card-title text-primary mb-1"><?= htmlspecialchars($solicitudData['nombre_empresa']) ?></h2>
                        <p class="text-muted">Solicitud de Contratación</p>
                    </div>

                    <hr class="my-4">

                    <h4 class="mb-3 text-dark">Detalles de la Solicitud</h4>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p class="card-text mb-1"><strong>Contratador:</strong> <?= htmlspecialchars($solicitudData['contratador_nombre']) ?></p>
                            <p class="card-text mb-1"><strong>Email:</strong> <?= htmlspecialchars($solicitudData['contratador_email']) ?></p>
                        </div>
                        <div class="col-md-6">
                            <p class="card-text mb-1"><strong>Rol Ofrecido:</strong> <span class="badge bg-info"><?= htmlspecialchars($solicitudData['nombre_rol_ofrecido'] ?? 'No especificado') ?></span></p>
                            <p class="card-text mb-1"><strong>Salario Ofrecido:</strong> <?= $solicitudData['salario_ofrecido'] ? '$' . number_format($solicitudData['salario_ofrecido'], 2) : 'No especificado' ?></p>
                            <p class="card-text mb-1"><strong>Horas Semanales:</strong> <?= $solicitudData['horas_semanales_ofrecidas'] ? htmlspecialchars($solicitudData['horas_semanales_ofrecidas']) . ' horas' : 'No especificadas' ?></p>
                        </div>
                    </div>

                    <h4 class="mb-3 text-dark">Mensaje del Contratador:</h4>
                    <div class="card bg-light p-3 mb-4 rounded-3">
                        <p class="card-text mb-0"><?= nl2br(htmlspecialchars($solicitudData['mensaje'])) ?></p>
                    </div>
                    
                    <hr class="my-4">

                    <div class="text-center">
                        <p class="card-text fs-5"><strong>Estado de tu Solicitud:</strong>
                            <span class="badge request-status-badge status-<?= htmlspecialchars($solicitudData['estado']) ?>">
                                <?= htmlspecialchars($solicitudData['estado']) ?>
                            </span>
                        </p>
                    </div>

                    <?php if ($solicitudData['estado'] === 'Pendiente'): ?>
                        <div class="d-flex justify-content-center gap-3 mt-4">
                            <button type="button" class="btn btn-success btn-lg rounded-pill action-btn"
                                    data-action="accept_hiring_request"
                                    data-solicitud-id="<?= $solicitudId ?>">
                                <i class="bi bi-check-circle-fill me-2"></i>Aceptar Solicitud
                            </button>
                            <button type="button" class="btn btn-danger btn-lg rounded-pill action-btn"
                                    data-action="decline_hiring_request"
                                    data-solicitud-id="<?= $solicitudId ?>">
                                <i class="bi bi-x-circle-fill me-2"></i>Rechazar Solicitud
                            </button>
                        </div>
                    <?php elseif ($solicitudData['estado'] === 'Aceptada'): ?>
                        <div class="alert alert-success text-center mt-4" role="alert">
                            ¡Has aceptado esta solicitud! Ahora eres parte de <?= htmlspecialchars($solicitudData['nombre_empresa']) ?> como <?= htmlspecialchars($solicitudData['nombre_rol_ofrecido'] ?? 'empleado') ?>.
                        </div>
                    <?php elseif ($solicitudData['estado'] === 'Rechazada'): ?>
                        <div class="alert alert-danger text-center mt-4" role="alert">
                            Has rechazado esta solicitud de contratación.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center mt-4" role="alert">
                            El estado actual de esta solicitud no permite realizar acciones.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning text-center" role="alert">
                No se pudo cargar la información de la solicitud. Asegúrate de que el enlace es correcto.
            </div>
        <?php endif; ?>
    </div>

    <!-- Modales de Confirmación y Alerta (reutilizados) -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 shadow-lg">
                <div class="modal-header bg-light p-3 border-bottom-0">
                    <h5 class="modal-title fs-5 text-dark" id="confirmModalLabel">Confirmar Acción</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4 text-secondary" id="confirmModalBody">
                    <!-- El mensaje de confirmación se insertará aquí -->
                </div>
                <div class="modal-footer bg-light p-3 border-top-0 d-flex justify-content-end">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary rounded-pill px-4" id="confirmActionButton">Confirmar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="alertDialog" tabindex="-1" aria-labelledby="alertDialogLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-3 shadow-lg">
                <div class="modal-header bg-light p-3 border-bottom-0">
                    <h5 class="modal-title fs-5 text-dark" id="alertDialogLabel">Mensaje</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4 text-secondary" id="alertDialogBody">
                    <!-- El mensaje de alerta se insertará aquí -->
                </div>
                <div class="modal-footer bg-light p-3 border-top-0 d-flex justify-content-end">
                    <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-dismiss="modal">Aceptar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Funciones de modales personalizados (reutilizadas)
        function customAlert(message) {
            const alertDialogBody = document.getElementById('alertDialogBody');
            if (alertDialogBody) {
                alertDialogBody.textContent = message;
                const alertDialog = new bootstrap.Modal(document.getElementById('alertDialog'));
                alertDialog.show();
            }
        }

        let confirmCallback = null;
        function customConfirm(message, callback) {
            const confirmModalBody = document.getElementById('confirmModalBody');
            const confirmActionButton = document.getElementById('confirmActionButton');
            if (confirmModalBody && confirmActionButton) {
                confirmModalBody.textContent = message;
                confirmCallback = callback;
                const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
                confirmModal.show();

                confirmActionButton.onclick = () => {
                    if (confirmCallback) {
                        confirmCallback();
                    }
                    confirmModal.hide();
                };
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.action-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const action = this.dataset.action;
                    const solicitudId = this.dataset.solicitudId;
                    let message = '';
                    let confirmBtnClass = 'btn-primary'; // Default

                    switch (action) {
                        case 'accept_hiring_request':
                            message = '¿Estás seguro de que quieres ACEPTAR esta solicitud de contratación? Al aceptar, tu perfil de búsqueda se ocultará y serás vinculado a la empresa con el rol ofrecido. Cualquier otra solicitud pendiente para ti será rechazada automáticamente.';
                            confirmBtnClass = 'btn-success';
                            break;
                        case 'decline_hiring_request':
                            message = '¿Estás seguro de que quieres RECHAZAR esta solicitud de contratación?';
                            confirmBtnClass = 'btn-danger';
                            break;
                    }

                    // Set the button class dynamically
                    document.getElementById('confirmActionButton').className = `btn ${confirmBtnClass} rounded-pill px-4`;

                    customConfirm(message, () => {
                        fetch('responder_solicitud_contratacion.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=${action}&solicitud_id=${solicitudId}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                customAlert(data.message);
                                window.location.reload(); // Recargar para actualizar el estado
                            } else {
                                customAlert(`Error: ${data.message}`);
                            }
                        })
                        .catch(error => {
                            console.error('Error en la solicitud AJAX:', error);
                            customAlert('Hubo un error en la comunicación con el servidor. Inténtalo de nuevo.');
                        });
                    });
                });
            });
        });
    </script>
</body>
</html>
