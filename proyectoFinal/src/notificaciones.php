<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirigir si el usuario no está logueado
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

$notifications = [];
$notificationsPerPage = 10; // Número de notificaciones por página
$currentPage = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $notificationsPerPage;

$totalNotifications = 0;
$totalPages = 1;

try {
    // Contar el total de notificaciones para el usuario actual
    $stmtCount = $link->prepare("SELECT COUNT(*) FROM NOTIFICACIONES WHERE user_id = ?");
    $stmtCount->execute([$userId]);
    $totalNotifications = $stmtCount->fetchColumn();
    $totalPages = ceil($totalNotifications / $notificationsPerPage);

    // Asegurarse de que la página actual no exceda el total de páginas
    if ($currentPage > $totalPages && $totalPages > 0) {
        $currentPage = $totalPages;
        $offset = ($currentPage - 1) * $notificationsPerPage;
    } elseif ($currentPage < 1) {
        $currentPage = 1;
        $offset = 0;
    }

    // Obtener las notificaciones para la página actual
    $stmtNotifications = $link->prepare("
        SELECT id, mensaje, tipo, icono, fecha_creacion, leida, url_redireccion, postulacion_id, solicitud_contratacion_id
        FROM NOTIFICACIONES
        WHERE user_id = ?
        ORDER BY fecha_creacion DESC
        LIMIT ? OFFSET ?
    ");
    $stmtNotifications->bindValue(1, $userId, PDO::PARAM_INT);
    $stmtNotifications->bindValue(2, $notificationsPerPage, PDO::PARAM_INT);
    $stmtNotifications->bindValue(3, $offset, PDO::PARAM_INT);
    $stmtNotifications->execute();
    $notifications = $stmtNotifications->fetchAll(PDO::FETCH_ASSOC);

    // Procesar las notificaciones para añadir iconos por defecto si no están definidos
    foreach ($notifications as &$notification) {
        if (empty($notification['icono'])) {
            switch ($notification['tipo']) {
                case 'success': $notification['icono'] = 'fas fa-check-circle text-success'; break;
                case 'warning': $notification['icono'] = 'fas fa-exclamation-triangle text-warning'; break;
                case 'error': $notification['icono'] = 'fas fa-times-circle text-danger'; break;
                case 'contratacion': $notification['icono'] = 'fas fa-handshake text-info'; break; // Nuevo tipo
                case 'danger': $notification['icono'] = 'fas fa-exclamation-circle text-danger'; break; // Añadido para el tipo 'danger'
                default: $notification['icono'] = 'fas fa-info-circle text-info'; break;
            }
        } elseif (strpos($notification['icono'], 'text-') === false) {
            // Si tiene icono pero no color, añadir color primario por defecto
            $notification['icono'] .= ' text-primary';
        }
    }
    unset($notification); // Romper la referencia del último elemento

    // Manejo de acciones AJAX para marcar notificación como leída
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        header('Content-Type: application/json');
        
        if ($_POST['action'] === 'mark_notification_read') {
            $notificationId = $_POST['notification_id'] ?? null;
            // DEBUG: Log the received notification ID and user ID
            error_log("DEBUG: mark_notification_read - Received notificationId: " . var_export($notificationId, true) . ", userId: " . var_export($userId, true));

            if ($notificationId && is_numeric($notificationId)) {
                $stmtUpdate = $link->prepare("
                    UPDATE NOTIFICACIONES
                    SET leida = 1
                    WHERE id = ? AND user_id = ?
                ");
                $stmtUpdate->execute([$notificationId, $userId]);

                $rowsAffected = $stmtUpdate->rowCount(); // Get the number of affected rows
                error_log("DEBUG: mark_notification_read - Rows affected by update: " . $rowsAffected); // Log rows affected

                if ($rowsAffected > 0) {
                    echo json_encode(['success' => true, 'message' => 'Notificación marcada como leída.']);
                } else {
                    // Provide more details if the update didn't affect any rows
                    echo json_encode([
                        'success' => false, 
                        'message' => 'No se pudo marcar la notificación como leída. Puede que ya esté leída o no te pertenezca.',
                        'notificationId_sent' => $notificationId,
                        'userId_session' => $userId,
                        'rows_affected' => $rowsAffected
                    ]);
                }
            } else {
                echo json_encode([
                    'success' => false, 
                    'message' => 'ID de notificación inválido.',
                    'notificationId_sent' => $notificationId,
                    'userId_session' => $userId
                ]);
            }
            exit();
        } elseif ($_POST['action'] === 'mark_all_notifications_read') {
            // Nueva acción para marcar todas las notificaciones como leídas
            $stmtUpdateAll = $link->prepare("
                UPDATE NOTIFICACIONES
                SET leida = 1
                WHERE user_id = ? AND leida = 0
            ");
            $stmtUpdateAll->execute([$userId]);

            if ($stmtUpdateAll->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Todas las notificaciones han sido marcadas como leídas.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No hay notificaciones sin leer para marcar.']);
            }
            exit();
        }
    }

} catch (PDOException $e) {
    error_log("Error al cargar notificaciones en notificaciones.php: " . $e->getMessage());
    // Puedes establecer un mensaje de error para mostrar al usuario si lo deseas
    $notifications = [];
    $totalNotifications = 0;
    $totalPages = 1;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis Notificaciones - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css"> -->
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f4f7f6;
            color: #333;
        }
        .container {
            max-width: 900px; /* Ajustado para mejor visualización */
        }
        .notification-item {
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            transition: background-color 0.2s ease;
        }
        .notification-item.unread {
            background-color: #e9f5ff; /* Azul claro para no leídas */
            font-weight: bold;
            border-left: 5px solid #007bff;
        }
        .notification-item.read {
            background-color: #ffffff; /* Blanco para leídas */
            border-left: 5px solid #6c757d; /* Gris para leídas */
        }
        .notification-item:hover {
            background-color: #f0f2f5;
        }
        .notification-item i {
            font-size: 1.5rem;
            margin-right: 15px;
            flex-shrink: 0;
        }
        .notification-content {
            flex-grow: 1;
        }
        .notification-content small {
            display: block;
            color: #6c757d;
            font-size: 0.8em;
            margin-top: 5px;
        }
        .notification-actions {
            display: flex;
            gap: 5px;
            margin-top: 5px;
            justify-content: flex-end; /* Alinea los botones a la derecha */
            flex-shrink: 0;
            margin-left: 20px;
        }
        .pagination-container {
            display: flex;
            justify-content: center;
            margin-top: 30px;
        }
        .page-item.active .page-link {
            background-color: #007bff;
            border-color: #007bff;
            color: white;
        }
        .page-link {
            color: #007bff;
        }
    </style>
</head>
<body>
<!-- <?php // include 'navbar.php'; ?> -->

<div class="container mt-4">
    <div class="d-flex justify-content-start mb-3">
        <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-primary rounded-pill px-4">
            <i class="fas fa-arrow-left me-2"></i> Volver al Dashboard
        </a>
    </div>
    <h1 class="mb-4 text-center">Mis Notificaciones</h1>

    <?php if ($totalNotifications > 0): // Mostrar el botón solo si hay notificaciones ?>
        <div class="d-flex justify-content-end mb-3">
            <button id="mark-all-read-btn" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-check-double me-2"></i>Marcar Todas como Leídas
            </button>
        </div>
    <?php endif; ?>

    <?php if (empty($notifications) && $totalNotifications == 0): ?>
        <div class="alert alert-info text-center">
            No tienes notificaciones en este momento.
        </div>
    <?php elseif (empty($notifications) && $totalNotifications > 0): ?>
        <div class="alert alert-warning text-center">
            No se encontraron notificaciones para la página actual.
        </div>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($notifications as $notification): ?>
                <div class="notification-item <?= $notification['leida'] ? 'read' : 'unread' ?>" data-notification-id="<?= htmlspecialchars($notification['id']) ?>" id="notification-item-<?= htmlspecialchars($notification['id']) ?>">
                    <i class="<?= htmlspecialchars($notification['icono']) ?>"></i>
                    <div class="notification-content">
                        <p class="mb-0"><?= htmlspecialchars($notification['mensaje']) ?></p>
                        <small>Recibido el <?= (new DateTime($notification['fecha_creacion']))->format('d/m/Y H:i') ?></small>
                    </div>
                    <div class="notification-actions">
                        <?php if (!$notification['leida']): ?>
                            <?php if ($notification['tipo'] === 'oferta' && !empty($notification['postulacion_id'])): ?>
                                <button class="btn btn-success btn-sm accept-offer-btn" 
                                        data-notification-id="<?= htmlspecialchars($notification['id']) ?>"
                                        data-postulacion-id="<?= htmlspecialchars($notification['postulacion_id']) ?>"
                                        data-action="accept_offer"> <!-- Added data-action -->
                                    Aceptar Oferta
                                </button>
                                <button class="btn btn-danger btn-sm decline-offer-btn"
                                        data-notification-id="<?= htmlspecialchars($notification['id']) ?>"
                                        data-postulacion-id="<?= htmlspecialchars($notification['postulacion_id']) ?>"
                                        data-action="decline_offer"> <!-- Added data-action -->
                                    Rechazar Oferta
                                </button>
                            <?php elseif ($notification['tipo'] === 'contratacion' && !empty($notification['solicitud_contratacion_id'])): ?>
                                <button class="btn btn-success btn-sm accept-hiring-request-btn" 
                                        data-notification-id="<?= htmlspecialchars($notification['id']) ?>"
                                        data-solicitud-id="<?= htmlspecialchars($notification['solicitud_contratacion_id']) ?>"
                                        data-action="accept_hiring_request"> <!-- Added data-action -->
                                    Aceptar Solicitud
                                </button>
                                <button class="btn btn-danger btn-sm decline-hiring-request-btn"
                                        data-notification-id="<?= htmlspecialchars($notification['id']) ?>"
                                        data-solicitud-id="<?= htmlspecialchars($notification['solicitud_contratacion_id']) ?>"
                                        data-action="decline_hiring_request"> <!-- Added data-action -->
                                    Rechazar Solicitud
                                </button>
                            <?php else: ?>
                                <button class="btn btn-sm btn-outline-primary mark-as-read-btn" data-notification-id="<?= htmlspecialchars($notification['id']) ?>">Marcar como Leída</button>
                            <?php endif; ?>
                        <?php else: ?>
                            <button class="btn btn-sm btn-outline-secondary" disabled>Leída</button>
                        <?php endif; ?>
                        <a href="<?= htmlspecialchars($notification['url_redireccion'] ?? '#') ?>" class="btn btn-sm btn-info ms-2 view-detail-btn" data-notification-id="<?= htmlspecialchars($notification['id']) ?>">Ver Detalle</a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Paginación -->
        <nav aria-label="Page navigation" class="pagination-container">
            <ul class="pagination">
                <li class="page-item <?= ($currentPage <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $currentPage - 1 ?>" aria-label="Previous">
                        <span aria-hidden="true">&laquo;</span>
                    </a>
                </li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= ($i == $currentPage) ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($currentPage >= $totalPages) ? 'disabled' : '' ?>">
                    <a class="page-link" href="?page=<?= $currentPage + 1 ?>" aria-label="Next">
                        <span aria-hidden="true">&raquo;</span>
                    </a>
                </li>
            </ul>
        </nav>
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
    // Global variables to hold Bootstrap Modal instances
    let alertDialogInstance = null;
    let confirmModalInstance = null;
    let confirmCallback = null;

    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Bootstrap Modal instances once the DOM is ready
        // Check if bootstrap is defined before creating instances
        if (typeof bootstrap === 'undefined' || !bootstrap.Modal) {
            console.error('ERROR: La librería JavaScript de Bootstrap o el componente Modal no están cargados. Asegúrate de que el CDN de Bootstrap se cargue correctamente.');
            // Optionally, disable buttons that rely on modals or show a fallback message
            document.querySelectorAll('.action-btn, .mark-as-read-btn, .view-detail-btn, #mark-all-read-btn').forEach(btn => btn.disabled = true);
            // Attempt to show a basic alert if customAlert fails
            alert('Hubo un error al cargar los componentes de la interfaz de usuario. Por favor, recarga la página.');
            return; // Exit if Bootstrap is not ready
        }

        console.log('DEBUG: Bootstrap is defined:', typeof bootstrap !== 'undefined');
        console.log('DEBUG: bootstrap.Modal is defined:', typeof bootstrap.Modal !== 'undefined' && typeof bootstrap.Modal === 'function');

        const alertDialogElement = document.getElementById('alertDialog');
        const confirmModalElement = document.getElementById('confirmModal');

        console.log('DEBUG: alertDialogElement found:', !!alertDialogElement);
        console.log('DEBUG: confirmModalElement found:', !!confirmModalElement);

        try {
            if (alertDialogElement) {
                alertDialogInstance = new bootstrap.Modal(alertDialogElement);
                console.log('DEBUG: alertDialogInstance created successfully.');
            } else {
                console.error('Element #alertDialog not found, cannot create instance.');
            }
        } catch (e) {
            console.error('ERROR: Failed to create alertDialogInstance:', e);
        }

        try {
            if (confirmModalElement) {
                confirmModalInstance = new bootstrap.Modal(confirmModalElement);
                console.log('DEBUG: confirmModalInstance created successfully.');
            } else {
                console.error('Element #confirmModal not found, cannot create instance.');
            }
        } catch (e) {
            console.error('ERROR: Failed to create confirmModalInstance:', e);
        }

        // Funciones de modales personalizados - DEFINIDAS DENTRO DE DOMContentLoaded
        function customAlert(message) {
            const alertDialogBody = document.getElementById('alertDialogBody');
            if (alertDialogBody) {
                alertDialogBody.textContent = message;
                if (alertDialogInstance) { // Check if instance exists
                    try {
                        alertDialogInstance.show();
                    } catch (e) {
                        console.error('ERROR: Failed to show alertDialogInstance:', e);
                        alert(message); // Fallback to native alert
                    }
                } else {
                    console.error('alertDialogInstance is not initialized. Falling back to native alert.');
                    alert(message);
                }
            } else {
                console.error('Cannot show alert: modal body not found. Falling back to native alert.');
                alert(message);
            }
        }

        function customConfirm(message, callback) {
            const confirmModalBody = document.getElementById('confirmModalBody');
            const confirmActionButton = document.getElementById('confirmActionButton');
            if (confirmModalBody && confirmActionButton) {
                confirmModalBody.textContent = message;
                confirmCallback = callback;
                if (confirmModalInstance) { // Check if instance exists
                    try {
                        confirmModalInstance.show();
                        confirmActionButton.onclick = () => {
                            if (confirmCallback) {
                                confirmCallback();
                            }
                            confirmModalInstance.hide();
                        };
                    } catch (e) {
                        console.error('ERROR: Failed to show confirmModalInstance:', e);
                        if (confirm(message)) {
                            if (callback) {
                                callback();
                            }
                        }
                    }
                } else {
                    console.error('confirmModalInstance is not initialized. Falling back to native confirm.');
                    if (confirm(message)) {
                        if (callback) {
                            callback();
                        }
                    }
                }
            } else {
                console.error('Cannot show confirm: modal body or button not found. Falling back to native confirm.');
                if (confirm(message)) {
                    if (callback) {
                        callback();
                    }
                }
            }
        }

        // Function to mark a notification as read via AJAX
        // Now returns a Promise to allow awaiting its completion
        function markNotificationAsRead(notificationId) {
            console.log('Attempting to mark notification as read:', notificationId); // DEBUG LOG
            return fetch('<?= BASE_URL ?>notificaciones.php', { // Send POST to the same file
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=mark_notification_read&notification_id=${notificationId}`
            })
            .then(response => response.json())
            .then(data => {
                console.log('Mark notification as read AJAX response for ID', notificationId, ':', data); // DEBUG LOG
                if (data.success) {
                    console.log('Notification marked as read:', notificationId);
                    // Update the visual state immediately
                    const notificationItem = document.getElementById(`notification-item-${notificationId}`);
                    if (notificationItem) {
                        notificationItem.classList.remove('unread');
                        notificationItem.classList.add('read');
                        const markAsReadBtn = notificationItem.querySelector('.mark-as-read-btn');
                        if (markAsReadBtn) {
                            markAsReadBtn.disabled = true;
                            markAsReadBtn.textContent = 'Leída';
                            markAsReadBtn.classList.remove('btn-outline-primary');
                            markAsReadBtn.classList.add('btn-outline-secondary');
                        }
                        // Remove action buttons if present, keep "Ver Detalle"
                        const actionButtons = notificationItem.querySelector('.notification-actions');
                        if (actionButtons) {
                            const viewDetailButton = actionButtons.querySelector('.view-detail-btn');
                            actionButtons.innerHTML = ''; // Clear all
                            if (viewDetailButton) {
                                actionButtons.appendChild(viewDetailButton); // Add back "Ver Detalle"
                            }
                        }
                    }
                } else {
                    console.error('Failed to mark notification as read:', data.message);
                }
                return data; // Return data for chaining
            })
            .catch(error => {
                console.error('Error marking notification as read:', error);
                return { success: false, message: 'Network error marking notification as read.' }; // Return a consistent structure
            });
        }

        // Function to handle offer response (accept/decline) - now async
        document.querySelectorAll('.accept-offer-btn, .decline-offer-btn').forEach(button => {
            button.addEventListener('click', async function() { // Make it async
                const notificationId = this.dataset.notificationId;
                const postulacionId = this.dataset.postulacionId;
                const action = this.dataset.action; // 'accept_offer' or 'decline_offer'
                
                let message = '';
                let confirmBtnClass = '';
                if (action === 'accept_offer') {
                    message = '¿Estás seguro de que quieres ACEPTAR esta oferta de empleo? Al aceptar, tu perfil de búsqueda se ocultará y tu rol se actualizará a Trabajador.';
                    confirmBtnClass = 'btn-success';
                } else { // decline_offer
                    message = '¿Estás seguro de que quieres RECHAZAR esta oferta de empleo?';
                    confirmBtnClass = 'btn-danger';
                }

                document.getElementById('confirmActionButton').className = `btn ${confirmBtnClass} rounded-pill px-4`;

                customConfirm(message, async () => { // Make callback async
                    console.log('Sending request to responder_oferta.php for notificationId:', notificationId); // DEBUG LOG
                    try {
                        const response = await fetch('<?= BASE_URL ?>responder_oferta.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=${action}&postulacion_id=${postulacionId}`
                        });
                        const data = await response.json();
                        console.log('Response from responder_oferta.php:', data); // DEBUG LOG

                        if (data.success) {
                            customAlert(data.message);
                            console.log('Calling markNotificationAsRead for notificationId:', notificationId, 'after successful offer response.'); // DEBUG LOG
                            const markReadResult = await markNotificationAsRead(notificationId); // Store the result
                            console.log('Result of markNotificationAsRead for offer:', markReadResult); // DEBUG LOG the result
                            if (markReadResult.success) { // Only reload if marking as read was successful
                                window.location.reload(); 
                            } else {
                                customAlert('La oferta fue procesada, pero hubo un error al marcar la notificación como leída. Por favor, recarga la página manualmente si es necesario.');
                            }
                        } else {
                            customAlert(`Error: ${data.message}`);
                        }
                    } catch (error) {
                        console.error('Error al responder la oferta:', error);
                        customAlert('Hubo un error al procesar tu respuesta. Inténtalo de nuevo.');
                    }
                });
            });
        });

        // Function to handle hiring request response (accept/decline) - now async
        document.querySelectorAll('.accept-hiring-request-btn, .decline-hiring-request-btn').forEach(button => {
            button.addEventListener('click', async function() { // Make it async
                const notificationId = this.dataset.notificationId;
                const solicitudId = this.dataset.solicitudId;
                const action = this.dataset.action; // 'accept_hiring_request' or 'decline_hiring_request'

                let message = '';
                let confirmBtnClass = '';
                if (action === 'accept_hiring_request') {
                    message = '¿Estás seguro de que quieres ACEPTAR esta solicitud de contratación? Al aceptar, tu perfil de búsqueda se ocultará y serás vinculado a la empresa con el rol ofrecido. Cualquier otra solicitud pendiente para ti será rechazada automáticamente.';
                    confirmBtnClass = 'btn-success';
                } else { // decline_hiring_request
                    message = '¿Estás seguro de que quieres RECHAZAR esta solicitud de contratación?';
                    confirmBtnClass = 'btn-danger';
                }

                document.getElementById('confirmActionButton').className = `btn ${confirmBtnClass} rounded-pill px-4`;

                customConfirm(message, async () => { // Make callback async
                    console.log('Sending request to responder_solicitud_contratacion.php for notificationId:', notificationId); // DEBUG LOG
                    try {
                        const response = await fetch('<?= BASE_URL ?>responder_solicitud_contratacion.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=${action}&solicitud_id=${solicitudId}`
                        });
                        const data = await response.json();
                        console.log('Response from responder_solicitud_contratacion.php:', data); // DEBUG LOG

                        if (data.success) {
                            customAlert(data.message);
                            console.log('Calling markNotificationAsRead for notificationId:', notificationId, 'after successful hiring request response.'); // DEBUG LOG
                            const markReadResult = await markNotificationAsRead(notificationId); // Store the result
                            console.log('Result of markNotificationAsRead for hiring request:', markReadResult); // DEBUG LOG the result
                            if (markReadResult.success) { // Only reload if marking as read was successful
                                window.location.reload(); 
                            } else {
                                customAlert('La solicitud fue procesada, pero hubo un error al marcar la notificación como leída. Por favor, recarga la página manualmente si es necesario.');
                            }
                        } else {
                            customAlert(`Error: ${data.message}`);
                        }
                    } catch (error) {
                        console.error('Error al responder la solicitud de contratación:', error);
                        customAlert('Hubo un error al procesar tu respuesta. Inténtalo de nuevo.');
                    }
                });
            });
        });

        // Manejador para el botón "Marcar como Leída" (para notificaciones sin acciones directas)
        document.querySelectorAll('.mark-as-read-btn').forEach(button => {
            button.addEventListener('click', async function() { // Make it async
                const notificationId = this.dataset.notificationId;
                console.log('Mark as read button clicked for notificationId:', notificationId); // DEBUG LOG
                const markReadResult = await markNotificationAsRead(notificationId); // Store the result
                console.log('Result of markNotificationAsRead for generic:', markReadResult); // DEBUG LOG the result
                // No reload here, as it's just marking as read on the current page
            });
        });

        // NUEVO: Manejador para el botón "Ver Detalle" - ahora async y await
        document.querySelectorAll('.view-detail-btn').forEach(button => {
            button.addEventListener('click', async function(event) { // Make it async
                event.preventDefault(); // Prevenir la navegación inmediata

                const notificationId = this.dataset.notificationId;
                const redirectUrl = this.href; // Obtener la URL de redirección del atributo href
                console.log('View detail button clicked for notificationId:', notificationId, 'Redirect URL:', redirectUrl); // DEBUG LOG

                // Marcar la notificación como leída primero y esperar a que se complete
                const markReadResult = await markNotificationAsRead(notificationId);
                console.log('Mark read result before redirect:', markReadResult); // DEBUG LOG

                // Redirigir siempre después de intentar marcar como leído, independientemente del resultado
                window.location.href = redirectUrl;
            });
        });

        // NUEVO: Manejador para el botón "Marcar Todas como Leídas"
        const markAllReadBtn = document.getElementById('mark-all-read-btn');
        if (markAllReadBtn) {
            markAllReadBtn.addEventListener('click', async function() {
                console.log('Mark all as read button clicked.'); // DEBUG LOG
                customConfirm('¿Estás seguro de que quieres marcar TODAS tus notificaciones como leídas?', async () => {
                    try {
                        const response = await fetch('<?= BASE_URL ?>notificaciones.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: `action=mark_all_notifications_read`
                        });
                        const data = await response.json();
                        console.log('Response from mark_all_notifications_read:', data); // DEBUG LOG

                        if (data.success) {
                            customAlert(data.message);
                            window.location.reload(); // Recargar para actualizar el estado de todas las notificaciones
                        } else {
                            customAlert(`Error: ${data.message}`);
                        }
                    } catch (error) {
                        console.error('Error al marcar todas las notificaciones como leídas:', error);
                        customAlert('Hubo un error al procesar la solicitud. Inténtalo de nuevo.');
                    }
                });
            });
        }
    });
</script>
</body>
</html>
