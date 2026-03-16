<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

$id_oferta = $_GET['id_oferta'] ?? null;
$offerData = null;
$postulaciones = [];
$errorMessage = '';
$successMessage = '';

// Verificar si el usuario es el creador de la oferta o un administrador de empresa
$isAuthorized = false;
try {
    if ($id_oferta) {
        $stmtOffer = $link->prepare("SELECT id_empresa, id_creador_oferta, titulo_oferta FROM OFERTA_TRABAJO WHERE id_oferta = ?");
        $stmtOffer->execute([$id_oferta]);
        $offerData = $stmtOffer->fetch(PDO::FETCH_ASSOC);

        if ($offerData) {
            // Verificar si el usuario es el creador de la oferta
            if ($offerData['id_creador_oferta'] == $userId) {
                $isAuthorized = true;
            } else {
                // Verificar si el usuario es un Administrador de Empresa o Contratador de la empresa de la oferta
                $stmtCompanyRole = $link->prepare("
                    SELECT id_rol_empresa FROM USUARIO_EMPRESA
                    WHERE id_usuario = ? AND id_empresa = ? AND id_rol_empresa IN (
                        SELECT id_rol_empresa FROM ROL_EMPRESA WHERE nombre_rol_empresa IN ('Administrador de Empresa', 'Contratador')
                    )
                ");
                $stmtCompanyRole->execute([$userId, $offerData['id_empresa']]);
                if ($stmtCompanyRole->fetchColumn()) {
                    $isAuthorized = true;
                }
            }
        }
    }

    if (!$isAuthorized) {
        $_SESSION['mensaje'] = "No tienes permiso para gestionar esta oferta.";
        header("Location: dashboard.php"); // Redirigir a una página segura
        exit();
    }

    // Obtener los IDs de los roles 'USUARIO' y 'TRABAJADOR'
    $stmtRolUsuario = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'USUARIO'");
    $stmtRolUsuario->execute();
    $rolUsuarioId = $stmtRolUsuario->fetchColumn();

    $stmtRolTrabajador = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'TRABAJADOR'");
    $stmtRolTrabajador->execute();
    $rolTrabajadorId = $stmtRolTrabajador->fetchColumn();

    $stmtRolEmpleadoInterno = $link->prepare("SELECT id_rol_empresa FROM ROL_EMPRESA WHERE nombre_rol_empresa = 'Empleado Interno'");
    $stmtRolEmpleadoInterno->execute();
    $rolEmpleadoInternoId = $stmtRolEmpleadoInterno->fetchColumn();


    // --- Manejo de acciones AJAX (POST requests) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');

        $postulacionId = $_POST['postulacion_id'] ?? null;
        $applicantId = $_POST['applicant_id'] ?? null;
        $offerId = $_POST['offer_id'] ?? null; // Asegurarse de que el ID de la oferta también se pase

        // Verificar que los IDs son válidos y que la postulación existe y pertenece a la oferta
        $stmtCheckPostulacion = $link->prepare("SELECT id_oferta, id_usuario, estado_postulacion FROM POSTULACION WHERE id_postulacion = ?");
        $stmtCheckPostulacion->execute([$postulacionId]);
        $postulacionData = $stmtCheckPostulacion->fetch(PDO::FETCH_ASSOC);

        if (!$postulacionData || $postulacionData['id_oferta'] != $offerId || $postulacionData['id_usuario'] != $applicantId) {
            echo json_encode(['success' => false, 'message' => 'Postulación inválida o no encontrada.']);
            exit();
        }

        switch ($_POST['action']) {
            case 'send_offer': // Contratar
                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la postulación
                    $stmtUpdatePostulacion = $link->prepare("UPDATE POSTULACION SET estado_postulacion = 'Oferta Enviada' WHERE id_postulacion = ?");
                    $stmtUpdatePostulacion->execute([$postulacionId]);

                    // 2. Crear notificación para el postulante
                    $notificationMessage = "¡Felicidades! Has recibido una oferta de empleo para la posición de " . htmlspecialchars($offerData['titulo_oferta']) . ". Haz clic para ver y responder.";
                    $notificationUrl = BASE_URL . "responder_oferta.php?postulacion_id=" . $postulacionId;
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, postulacion_id)
                        VALUES (?, ?, 'oferta', 'fas fa-briefcase', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$applicantId, $notificationMessage, $notificationUrl, $postulacionId]);

                    // 3. Insertar mensaje de sistema en el chat privado (si existe o se crea)
                    // Primero, encontrar o crear la conversación privada
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'oferta_privada'
                          AND C.id_proyecto = ?
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$offerId, $userId, $applicantId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if (!$conversationId) {
                        // Crear nueva conversación privada
                        $chatTitle = "Oferta: " . htmlspecialchars($offerData['titulo_oferta']) . " - " . htmlspecialchars($postulacionData['id_usuario']); // Título genérico
                        $stmtCreateConv = $link->prepare("
                            INSERT INTO CONVERSACION (tipo_conversacion, id_proyecto, titulo_conversacion, fecha_creacion)
                            VALUES ('oferta_privada', ?, ?, NOW())
                        ");
                        $stmtCreateConv->execute([$offerId, $chatTitle]);
                        $conversationId = $link->lastInsertId();

                        // Añadir participantes
                        $stmtAddParticipant1 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant1->execute([$conversationId, $userId]); // Contratador
                        $stmtAddParticipant2 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant2->execute([$conversationId, $applicantId]); // Postulante
                    }

                    $messageContent = "Se ha enviado una oferta de empleo para la posición de " . htmlspecialchars($offerData['titulo_oferta']) . ".";
                    $stmtInsertMessage = $link->prepare("
                        INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                        VALUES (?, ?, ?, 'oferta_enviada', NOW())
                    ");
                    $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => 'Oferta de empleo enviada correctamente al postulante.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al enviar oferta: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al enviar la oferta: ' . $e->getMessage()]);
                }
                break;

            case 'reject_applicant': // Rechazar
                $link->beginTransaction();
                try {
                    // 1. Actualizar estado de la postulación
                    $stmtUpdatePostulacion = $link->prepare("UPDATE POSTULACION SET estado_postulacion = 'Rechazado' WHERE id_postulacion = ?");
                    $stmtUpdatePostulacion->execute([$postulacionId]);

                    // 2. Crear notificación para el postulante
                    $notificationMessage = "Tu postulación para la oferta '" . htmlspecialchars($offerData['titulo_oferta']) . "' ha sido rechazada. Gracias por tu interés.";
                    $notificationUrl = BASE_URL . "historial_usuario.php"; // O una página de historial de postulaciones
                    $stmtInsertNotif = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, url_redireccion, postulacion_id)
                        VALUES (?, ?, 'info', 'fas fa-info-circle', ?, ?)
                    ");
                    $stmtInsertNotif->execute([$applicantId, $notificationMessage, $notificationUrl, $postulacionId]);

                    // 3. Insertar mensaje de sistema en el chat privado (si existe o se crea)
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'oferta_privada'
                          AND C.id_proyecto = ?
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$offerId, $userId, $applicantId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if (!$conversationId) {
                        $chatTitle = "Oferta: " . htmlspecialchars($offerData['titulo_oferta']) . " - " . htmlspecialchars($postulacionData['id_usuario']);
                        $stmtCreateConv = $link->prepare("
                            INSERT INTO CONVERSACION (tipo_conversacion, id_proyecto, titulo_conversacion, fecha_creacion)
                            VALUES ('oferta_privada', ?, ?, NOW())
                        ");
                        $stmtCreateConv->execute([$offerId, $chatTitle]);
                        $conversationId = $link->lastInsertId();

                        $stmtAddParticipant1 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant1->execute([$conversationId, $userId]);
                        $stmtAddParticipant2 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant2->execute([$conversationId, $applicantId]);
                    }

                    $messageContent = "Tu postulación para la oferta '" . htmlspecialchars($offerData['titulo_oferta']) . "' ha sido rechazada.";
                    $stmtInsertMessage = $link->prepare("
                        INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, tipo_mensaje, fecha_envio)
                        VALUES (?, ?, ?, 'rechazo', NOW())
                    ");
                    $stmtInsertMessage->execute([$conversationId, $userId, $messageContent]);

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => 'Postulación rechazada correctamente.']);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al rechazar postulación: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al rechazar la postulación: ' . $e->getMessage()]);
                }
                break;

            case 'start_private_chat':
                $link->beginTransaction();
                try {
                    // Buscar si ya existe una conversación privada entre el contratador y el postulante para esta oferta
                    $stmtFindConv = $link->prepare("
                        SELECT C.id_conversacion
                        FROM CONVERSACION C
                        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
                        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
                        WHERE C.tipo_conversacion = 'oferta_privada'
                          AND C.id_proyecto = ? -- Vinculado a la oferta específica
                          AND CP1.id_usuario = ? AND CP2.id_usuario = ?
                    ");
                    $stmtFindConv->execute([$offerId, $userId, $applicantId]);
                    $conversationId = $stmtFindConv->fetchColumn();

                    if (!$conversationId) {
                        // Si no existe, crear una nueva conversación privada
                        $applicantName = '';
                        $stmtApplicantName = $link->prepare("SELECT nombre FROM USUARIO WHERE id = ?");
                        $stmtApplicantName->execute([$applicantId]);
                        $applicantName = $stmtApplicantName->fetchColumn() ?? 'Candidato';

                        $chatTitle = "Chat sobre oferta '" . htmlspecialchars($offerData['titulo_oferta']) . "' con " . htmlspecialchars($applicantName);
                        
                        $stmtCreateConv = $link->prepare("
                            INSERT INTO CONVERSACION (tipo_conversacion, id_proyecto, titulo_conversacion, fecha_creacion)
                            VALUES ('oferta_privada', ?, ?, NOW())
                        ");
                        $stmtCreateConv->execute([$offerId, $chatTitle]);
                        $conversationId = $link->lastInsertId();

                        // Añadir a ambos usuarios como participantes
                        $stmtAddParticipant1 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant1->execute([$conversationId, $userId]); // Contratador
                        $stmtAddParticipant2 = $link->prepare("INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario) VALUES (?, ?)");
                        $stmtAddParticipant2->execute([$conversationId, $applicantId]); // Postulante
                    }

                    $link->commit();
                    echo json_encode(['success' => true, 'message' => 'Chat iniciado.', 'chat_id' => $conversationId]);
                } catch (PDOException $e) {
                    $link->rollBack();
                    error_log("Error al iniciar chat privado: " . $e->getMessage());
                    echo json_encode(['success' => false, 'message' => 'Error al iniciar el chat: ' . $e->getMessage()]);
                }
                break;

            default:
                echo json_encode(['success' => false, 'message' => 'Acción no reconocida.']);
                break;
        }
        exit();
    }
    // --- Fin Manejo de acciones AJAX ---


    // Cargar postulaciones si la oferta es válida
    if ($offerData) {
        $stmtPostulaciones = $link->prepare("
            SELECT
                P.id_postulacion,
                P.id_usuario,
                P.fecha_postulacion,
                P.estado_postulacion,
                P.mensaje_postulacion,
                U.nombre AS usuario_nombre,
                U.email AS usuario_email,
                U.foto_perfil AS usuario_foto_perfil,
                PBE.titulo_buscado,
                PBE.esta_disponible AS perfil_disponible
            FROM POSTULACION P
            JOIN USUARIO U ON P.id_usuario = U.id
            LEFT JOIN PERFIL_BUSQUEDA_EMPLEO PBE ON U.id = PBE.id_usuario
            WHERE P.id_oferta = ?
            ORDER BY P.fecha_postulacion DESC
        ");
        $stmtPostulaciones->execute([$id_oferta]);
        $postulaciones = $stmtPostulaciones->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $errorMessage = "Oferta de trabajo no encontrada o ID inválido.";
    }

} catch (PDOException $e) {
    error_log("Error general en gestionar_postulaciones.php: " . $e->getMessage());
    $errorMessage = "Error al cargar la página. Inténtalo de nuevo más tarde.";
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestionar Postulaciones - TalentLink</title>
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
            max-width: 1200px;
        }
        .applicant-card {
            border: none;
            border-radius: 1rem;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08);
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
        }
        .applicant-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        .applicant-avatar {
            width: 70px;
            height: 70px;
            object-fit: cover;
            border: 3px solid #dee2e6;
            box-shadow: 0 0 0.5rem rgba(0, 0, 0, 0.1);
        }
        .status-badge {
            font-size: 0.8em;
            padding: 0.4em 0.7em;
            border-radius: 0.5rem;
        }
        .status-Postulado { background-color: #0d6efd; color: white; } /* Bootstrap primary */
        .status-Oferta-Enviada { background-color: #ffc107; color: #212529; } /* Bootstrap warning */
        .status-Oferta-Aceptada { background-color: #198754; color: white; } /* Bootstrap success */
        .status-Oferta-Rechazada { background-color: #dc3545; color: white; } /* Bootstrap danger */
        .status-Contratado { background-color: #6c757d; color: white; } /* Bootstrap secondary, should be handled by 'Oferta Aceptada' */
        .status-Rechazado { background-color: #6c757d; color: white; } /* Bootstrap secondary */

        /* Estilos Premium Mínimos Adicionales para Consistencia */
        .btn-premium, .btn-premium-danger, .btn-premium-info {
            padding: 0.6rem 1.2rem;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border: none;
            color: #fff;
        }
        .btn-premium { background: linear-gradient(135deg, var(--primary-color), var(--hover-color)); }
        .btn-premium:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(0,166,128,0.2); color: #fff; }
        .btn-premium-danger { background: linear-gradient(135deg, #ef4444, #b91c1c); }
        .btn-premium-danger:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(239,68,68,0.2); }
        .btn-premium-info { background: linear-gradient(135deg, #0ea5e9, #0369a1); }
        .btn-premium-info:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(14,165,233,0.2); }

        /* Estilos para los modales personalizados */
        .modal-content.rounded-3 {
            border-radius: 1rem !important;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>

    <div class="container my-4">
        <h1 class="text-center my-4 fw-bold text-dark">
            <?php if ($offerData): ?>
                Gestionar Postulaciones para: <br> "<?= htmlspecialchars($offerData['titulo_oferta']) ?>"
            <?php else: ?>
                Gestionar Postulaciones
            <?php endif; ?>
        </h1>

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

        <?php if ($offerData && empty($postulaciones)): ?>
            <div class="alert alert-info text-center" role="alert">
                No hay postulaciones para esta oferta aún.
            </div>
        <?php elseif ($offerData): ?>
            <div class="row row-cols-1 g-3">
                <?php foreach ($postulaciones as $postulacion): ?>
                    <div class="col">
                        <div class="card applicant-card">
                            <div class="card-body d-flex align-items-center">
                                <img src="<?= getProfileImageUrl($postulacion['usuario_foto_perfil'] ?? null) ?>"
                                    alt="Foto de perfil" class="applicant-avatar rounded-circle me-3">
                                <div class="flex-grow-1">
                                    <h5 class="card-title mb-1"><?= htmlspecialchars($postulacion['usuario_nombre']) ?>
                                        <span class="badge status-badge status-<?= str_replace(' ', '-', $postulacion['estado_postulacion']) ?>">
                                            <?= htmlspecialchars($postulacion['estado_postulacion']) ?>
                                        </span>
                                    </h5>
                                    <p class="card-text text-muted mb-1 small">
                                        Postulado: <?= (new DateTime($postulacion['fecha_postulacion']))->format('d/m/Y H:i') ?>
                                    </p>
                                    <p class="card-text mb-1">
                                        <small class="text-primary fw-medium"><?= htmlspecialchars($postulacion['titulo_buscado'] ?? 'Sin título de búsqueda') ?></small>
                                    </p>
                                    <p class="card-text small"><?= htmlspecialchars($postulacion['mensaje_postulacion'] ?? 'Sin mensaje de postulación.') ?></p>
                                </div>
                                <div class="d-flex flex-column flex-md-row gap-2 ms-auto">
                                    <?php if ($postulacion['estado_postulacion'] == 'Postulado'): ?>
                                        <button type="button" class="btn btn-premium btn-sm action-btn"
                                                data-action="send_offer"
                                                data-postulacion-id="<?= $postulacion['id_postulacion'] ?>"
                                                data-applicant-id="<?= $postulacion['id_usuario'] ?>"
                                                data-offer-id="<?= $id_oferta ?>">
                                            <i class="bi bi-person-check-fill me-1"></i>Contratar
                                        </button>
                                        <button type="button" class="btn btn-premium-danger btn-sm action-btn"
                                                data-action="reject_applicant"
                                                data-postulacion-id="<?= $postulacion['id_postulacion'] ?>"
                                                data-applicant-id="<?= $postulacion['id_usuario'] ?>"
                                                data-offer-id="<?= $id_oferta ?>">
                                            <i class="bi bi-x-circle-fill me-1"></i>Rechazar
                                        </button>
                                    <?php elseif ($postulacion['estado_postulacion'] == 'Oferta Enviada'): ?>
                                        <span class="badge bg-warning text-dark py-2 px-3 rounded-pill shadow-sm">Oferta Enviada</span>
                                    <?php elseif ($postulacion['estado_postulacion'] == 'Oferta Aceptada'): ?>
                                        <span class="badge bg-success py-2 px-3 rounded-pill shadow-sm">Oferta Aceptada</span>
                                    <?php elseif ($postulacion['estado_postulacion'] == 'Oferta Rechazada'): ?>
                                        <span class="badge bg-danger py-2 px-3 rounded-pill shadow-sm">Oferta Rechazada</span>
                                    <?php elseif ($postulacion['estado_postulacion'] == 'Contratado'): ?>
                                        <span class="badge bg-secondary py-2 px-3 rounded-pill shadow-sm">Contratado</span>
                                    <?php elseif ($postulacion['estado_postulacion'] == 'Rechazado'): ?>
                                        <span class="badge bg-secondary py-2 px-3 rounded-pill shadow-sm">Rechazado</span>
                                    <?php endif; ?>
                                    
                                    <button type="button" class="btn btn-premium-info btn-sm action-btn"
                                            data-action="start_private_chat"
                                            data-postulacion-id="<?= $postulacion['id_postulacion'] ?>"
                                            data-applicant-id="<?= $postulacion['id_usuario'] ?>"
                                            data-offer-id="<?= $id_oferta ?>">
                                        <i class="bi bi-chat-dots-fill me-1"></i>Chat
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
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
                    const applicantId = this.dataset.applicantId;
                    const offerId = this.dataset.offerId;
                    let message = '';
                    let confirmBtnClass = 'btn-primary'; // Default

                    switch (action) {
                        case 'send_offer':
                            message = '¿Estás seguro de que quieres enviar una oferta de empleo a este postulante?';
                            confirmBtnClass = 'btn-success';
                            break;
                        case 'reject_applicant':
                            message = '¿Estás seguro de que quieres rechazar esta postulación?';
                            confirmBtnClass = 'btn-danger';
                            break;
                        case 'start_private_chat':
                            message = '¿Estás seguro de que quieres iniciar un chat privado con este postulante?';
                            confirmBtnClass = 'btn-info';
                            break;
                    }

                    // Set the button class dynamically
                    document.getElementById('confirmActionButton').className = `btn ${confirmBtnClass} rounded-pill px-4`;

                    customConfirm(message, () => {
                        fetch('gestionar_postulaciones.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=${action}&postulacion_id=${postulacionId}&applicant_id=${applicantId}&offer_id=${offerId}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                customAlert(data.message);
                                if (action === 'start_private_chat' && data.chat_id) {
                                    window.location.href = `<?= BASE_URL ?>mis_chats.php?chat_id=${data.chat_id}`;
                                } else {
                                    window.location.reload(); // Recargar para actualizar el estado
                                }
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
