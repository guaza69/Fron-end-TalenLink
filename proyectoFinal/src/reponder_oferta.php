<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

$postulacionId = $_GET['postulacion_id'] ?? null;
$postulacionData = null;
$offerData = null;
$errorMessage = '';
$successMessage = '';

try {
    if (!$postulacionId || !is_numeric($postulacionId)) {
        $errorMessage = "ID de postulación inválido.";
    } else {
        // Obtener datos de la postulación y verificar que pertenece al usuario actual
        $stmtPostulacion = $link->prepare("
            SELECT P.id_postulacion, P.id_oferta, P.id_usuario, P.estado_postulacion, OT.titulo_oferta, OT.descripcion_oferta, OT.id_creador_oferta, U_CREADOR.nombre AS creador_nombre
            FROM POSTULACION P
            JOIN OFERTA_TRABAJO OT ON P.id_oferta = OT.id_oferta
            JOIN USUARIO U_CREADOR ON OT.id_creador_oferta = U_CREADOR.id
            WHERE P.id_postulacion = ? AND P.id_usuario = ?
        ");
        $stmtPostulacion->execute([$postulacionId, $userId]);
        $postulacionData = $stmtPostulacion->fetch(PDO::FETCH_ASSOC);

        if (!$postulacionData) {
            $errorMessage = "No se encontró la postulación o no tienes permiso para verla.";
        } else {
            $offerData = [
                'id_oferta' => $postulacionData['id_oferta'],
                'titulo_oferta' => $postulacionData['titulo_oferta'],
                'descripcion_oferta' => $postulacionData['descripcion_oferta'],
                'creador_nombre' => $postulacionData['creador_nombre'],
                'id_creador_oferta' => $postulacionData['id_creador_oferta']
            ];
        }
    }

    // Obtener los IDs de los roles 'USUARIO' y 'TRABAJADOR'
    $stmtRolUsuario = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'USUARIO'");
    $stmtRolUsuario->execute();
    $rolUsuarioId = $stmtRolUsuario->fetchColumn();

    $stmtRolTrabajador = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'TRABAJADOR'");
    $stmtRolTrabajador->execute();
    $rolTrabajadorId = $stmtRolTrabajador->fetchColumn();

    // Manejo de acciones AJAX (POST requests)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');

        if (!$postulacionData) {
            echo json_encode(['success' => false, 'message' => 'Postulación no válida para esta acción.']);
            exit();
        }

        switch ($_POST['action']) {
            case 'accept_offer':
                if ($postulacionData['estado_postulacion'] !== 'Oferta Enviada') {
                    echo json_encode(['success' => false, 'message' => 'Esta oferta no está en estado de ser aceptada.']);
                    exit();
                }

                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la postulación
                    $stmtUpdatePostulacion = $link->prepare("UPDATE POSTULACION SET estado_postulacion = 'Oferta Aceptada' WHERE id_postulacion = ?");
                    $stmtUpdatePostulacion->execute([$postulacionId]);

                    // 2. Actualizar el rol global del usuario a 'TRABAJADOR'
                    $stmtUpdateUserRole = $link->prepare("UPDATE USUARIO SET id_rol = ? WHERE id = ?");
                    $stmtUpdateUserRole->execute([$rolTrabajadorId, $userId]);

                    // 3. Marcar el perfil de búsqueda de empleo como no disponible
                    $stmtUpdateProfileAvailability = $link->prepare("UPDATE PERFIL_BUSQUEDA_EMPLEO SET esta_disponible = FALSE WHERE id_usuario = ?");
                    $stmtUpdateProfileAvailability->execute([$userId]);

                    // 4. Notificar al creador de la oferta
                    $notificationMessage = htmlspecialchars($_SESSION['user_name']) . " ha ACEPTADO tu oferta de empleo para '" . htmlspecialchars($offerData['titulo_oferta']) . "'.";
                    $notificationUrl = BASE_URL . "gestionar_postulaciones.php?id_oferta=" . $offerData['id_oferta'];
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, postulacion_id)
                        VALUES (?, ?, 'success', 'fas fa-check-circle', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$offerData['id_creador_oferta'], $notificationMessage, $notificationUrl, $postulacionId]);

                    // 5. Insertar mensaje de sistema en el chat privado (si existe)
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'oferta_privada'
                          AND C.id_proyecto = ?
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$offerData['id_oferta'], $offerData['id_creador_oferta'], $userId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if ($conversationId) {
                        $messageContent = htmlspecialchars($_SESSION['user_name']) . " ha ACEPTADO la oferta de empleo.";
                        $stmtInsertMessage = $link->prepare("
                            INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                            VALUES (?, ?, ?, 'oferta_aceptada', NOW())
                        ");
                        $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);
                    }

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => '¡Felicidades! Has aceptado la oferta y tu rol ha sido actualizado.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al aceptar oferta: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al aceptar la oferta: ' . $e->getMessage()]);
                }
                break;

            case 'decline_offer':
                if ($postulacionData['estado_postulacion'] !== 'Oferta Enviada') {
                    echo json_encode(['success' => false, 'message' => 'Esta oferta no está en estado de ser rechazada.']);
                    exit();
                }

                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la postulación
                    $stmtUpdatePostulacion = $link->prepare("UPDATE POSTULACION SET estado_postulacion = 'Oferta Rechazada' WHERE id_postulacion = ?");
                    $stmtUpdatePostulacion->execute([$postulacionId]);

                    // 2. Notificar al creador de la oferta
                    $notificationMessage = htmlspecialchars($_SESSION['user_name']) . " ha RECHAZADO tu oferta de empleo para '" . htmlspecialchars($offerData['titulo_oferta']) . "'.";
                    $notificationUrl = BASE_URL . "gestionar_postulaciones.php?id_oferta=" . $offerData['id_oferta'];
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, postulacion_id)
                        VALUES (?, ?, 'danger', 'fas fa-times-circle', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$offerData['id_creador_oferta'], $notificationMessage, $notificationUrl, $postulacionId]);

                    // 3. Insertar mensaje de sistema en el chat privado (si existe)
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'oferta_privada'
                          AND C.id_proyecto = ?
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$offerData['id_oferta'], $offerData['id_creador_oferta'], $userId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if ($conversationId) {
                        $messageContent = htmlspecialchars($_SESSION['user_name']) . " ha RECHAZADO la oferta de empleo.";
                        $stmtInsertMessage = $link->prepare("
                            INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                            VALUES (?, ?, ?, 'oferta_rechazada', NOW())
                        ");
                        $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);
                    }

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => 'Has rechazado la oferta de empleo.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al rechazar oferta: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al rechazar la oferta: ' . $e->getMessage()]);
                }
                break;

            default:
                echo json_encode(['success' => false, 'message' => 'Acción no reconocida.']);
                break;
        }
        exit();
    }

} catch (PDOException $e) {
    error_log("Error general en responder_oferta.php: " . $e->getMessage());
    $errorMessage = "Error al cargar la página. Inténtalo de nuevo más tarde.";
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Responder Oferta - TalentLink</title>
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
        .offer-card {
            border: none;
            border-radius: 1rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08);
        }
        .offer-status-badge {
            font-size: 1em;
            padding: 0.5em 1em;
            border-radius: 0.75rem;
        }
        .status-Oferta-Enviada { background-color: #ffc107; color: #212529; }
        .status-Oferta-Aceptada { background-color: #198754; color: white; }
        .status-Oferta-Rechazada { background-color: #dc3545; color: white; }
        .status-Postulado { background-color: #0d6efd; color: white; }
        .status-Contratado { background-color: #6c757d; color: white; }
        .status-Rechazado { background-color: #6c757d; color: white; }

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
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container my-4">
        <h1 class="text-center my-4 fw-bold text-dark">Responder Oferta de Empleo</h1>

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

        <?php if ($postulacionData && $offerData): ?>
            <div class="card offer-card p-4">
                <div class="card-body">
                    <h2 class="card-title text-primary mb-3">Oferta para: <?= htmlspecialchars($offerData['titulo_oferta']) ?></h2>
                    <p class="card-text"><strong>Enviada por:</strong> <?= htmlspecialchars($offerData['creador_nombre']) ?></p>
                    <p class="card-text"><strong>Descripción de la Oferta:</strong></p>
                    <p class="card-text"><?= nl2br(htmlspecialchars($offerData['descripcion_oferta'])) ?></p>
                    <hr>
                    <p class="card-text"><strong>Estado de tu Postulación:</strong>
                        <span class="badge offer-status-badge status-<?= str_replace(' ', '-', $postulacionData['estado_postulacion']) ?>">
                            <?= htmlspecialchars($postulacionData['estado_postulacion']) ?>
                        </span>
                    </p>

                    <?php if ($postulacionData['estado_postulacion'] === 'Oferta Enviada'): ?>
                        <div class="d-flex justify-content-center gap-3 mt-4">
                            <button type="button" class="btn btn-success btn-lg rounded-pill action-btn"
                                    data-action="accept_offer"
                                    data-postulacion-id="<?= $postulacionId ?>">
                                <i class="bi bi-check-circle-fill me-2"></i>Aceptar Oferta
                            </button>
                            <button type="button" class="btn btn-danger btn-lg rounded-pill action-btn"
                                    data-action="decline_offer"
                                    data-postulacion-id="<?= $postulacionId ?>">
                                <i class="bi bi-x-circle-fill me-2"></i>Rechazar Oferta
                            </button>
                        </div>
                    <?php elseif ($postulacionData['estado_postulacion'] === 'Oferta Aceptada'): ?>
                        <div class="alert alert-success text-center mt-4" role="alert">
                            ¡Has aceptado esta oferta! Felicidades por tu nuevo empleo.
                        </div>
                    <?php elseif ($postulacionData['estado_postulacion'] === 'Oferta Rechazada'): ?>
                        <div class="alert alert-danger text-center mt-4" role="alert">
                            Has rechazado esta oferta.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center mt-4" role="alert">
                            El estado actual de esta postulación no permite responder a una oferta.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning text-center" role="alert">
                No se pudo cargar la información de la oferta. Asegúrate de que el enlace es correcto.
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
                    const postulacionId = this.dataset.postulacionId;
                    let message = '';
                    let confirmBtnClass = 'btn-primary'; // Default

                    switch (action) {
                        case 'accept_offer':
                            message = '¿Estás seguro de que quieres ACEPTAR esta oferta de empleo? Al aceptar, tu perfil de búsqueda se ocultará y tu rol se actualizará a Trabajador.';
                            confirmBtnClass = 'btn-success';
                            break;
                        case 'decline_offer':
                            message = '¿Estás seguro de que quieres RECHAZAR esta oferta de empleo?';
                            confirmBtnClass = 'btn-danger';
                            break;
                    }

                    // Set the button class dynamically
                    document.getElementById('confirmActionButton').className = `btn ${confirmBtnClass} rounded-pill px-4`;

                    customConfirm(message, () => {
                        fetch('responder_oferta.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=${action}&postulacion_id=${postulacionId}`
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
