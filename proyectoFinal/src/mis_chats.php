<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

$conversations = [];
$currentChatId = $_GET['chat_id'] ?? null; // ID del chat seleccionado para mostrar mensajes
$currentChatData = null; // Datos del chat seleccionado
$searchQuery = $_GET['search_query'] ?? ''; // Nuevo: Parámetro de búsqueda

// --- INICIO: Lógica para manejar la creación/selección de chat privado desde candidate_id ---
if (isset($_GET['candidate_id']) && is_numeric($_GET['candidate_id'])) {
    $candidateId = (int)$_GET['candidate_id'];

    if ($candidateId == $userId) {
        // No se puede chatear consigo mismo, redirigir al dashboard o mostrar un mensaje
        $_SESSION['mensaje'] = "No puedes iniciar un chat privado contigo mismo.";
        $_SESSION['tipo'] = "warning";
        header("Location: " . BASE_URL . "dashboard.php");
        exit();
    }

    try {
        // Buscar si ya existe una conversación privada entre estos dos usuarios
        // Una conversación privada se define por tener exactamente dos participantes.
        $stmtFindChat = $link->prepare("
            SELECT CP1.id_conversacion
            FROM CONVERSACION_PARTICIPANTE CP1
            JOIN CONVERSACION_PARTICIPANTE CP2 ON CP1.id_conversacion = CP2.id_conversacion
            JOIN CONVERSACION C ON CP1.id_conversacion = C.id_conversacion
            WHERE CP1.id_usuario = ? AND CP2.id_usuario = ?
            AND C.tipo_conversacion = 'perfil_publico' -- Asumiendo este tipo para chats privados 1-a-1
            GROUP BY CP1.id_conversacion
            HAVING COUNT(DISTINCT CP1.id_usuario) = 2 -- Asegura que solo haya 2 participantes
        ");
        $stmtFindChat->execute([$userId, $candidateId]);
        $foundChatId = $stmtFindChat->fetchColumn();

        if ($foundChatId) {
            // Si el chat existe, establecerlo como el chat actual
            $currentChatId = $foundChatId;
        } else {
            // Si el chat no existe, crearlo
            $link->beginTransaction();

            // Obtener nombres para el título de la conversación
            $stmtUserNames = $link->prepare("SELECT nombre FROM USUARIO WHERE id IN (?, ?)");
            $stmtUserNames->execute([$userId, $candidateId]);
            $names = $stmtUserNames->fetchAll(PDO::FETCH_COLUMN);
            $chatTitle = implode(" y ", $names);

            // Insertar nueva conversación de tipo 'perfil_publico'
            $stmtInsertConv = $link->prepare("
                INSERT INTO CONVERSACION (tipo_conversacion, titulo_conversacion, fecha_creacion)
                VALUES ('perfil_publico', ?, NOW())
            ");
            $stmtInsertConv->execute([$chatTitle]);
            $newChatId = $link->lastInsertId();

            // Añadir participantes a la conversación
            $stmtInsertParticipant = $link->prepare("
                INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario)
                VALUES (?, ?), (?, ?)
            ");
            $stmtInsertParticipant->execute([$newChatId, $userId, $newChatId, $candidateId]);

            $link->commit();
            $currentChatId = $newChatId; // Establecer el nuevo chat como el actual
            $_SESSION['mensaje'] = "Chat privado iniciado con éxito.";
            $_SESSION['tipo'] = "success";

        }
        // Redirigir para limpiar el parámetro candidate_id de la URL y usar chat_id
        header("Location: " . BASE_URL . "mis_chats.php?chat_id=" . $currentChatId);
        exit();

    } catch (PDOException $e) {
        if ($link->inTransaction()) {
            $link->rollBack();
        }
        error_log("Error al iniciar/buscar chat privado: " . $e->getMessage());
        $_SESSION['mensaje'] = "Error al iniciar el chat privado. Inténtalo de nuevo.";
        $_SESSION['tipo'] = "danger";
        header("Location: " . BASE_URL . "mis_chats.php"); // Redirigir a la lista de chats
        exit();
    }
}
// --- FIN: Lógica para manejar la creación/selección de chat privado ---


// Manejo de acciones AJAX (eliminar chat)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_chat') {
    header('Content-Type: application/json'); // Indicar que la respuesta será JSON
    $chatIdToDelete = $_POST['chat_id'] ?? null;

    if ($chatIdToDelete && is_numeric($chatIdToDelete)) {
        $link->beginTransaction();
        try {
            // Verificar que el usuario es participante del chat antes de eliminar
            $stmtCheckParticipant = $link->prepare("SELECT COUNT(*) FROM CONVERSACION_PARTICIPANTE WHERE id_conversacion = ? AND id_usuario = ?");
            $stmtCheckParticipant->execute([$chatIdToDelete, $userId]);
            if ($stmtCheckParticipant->fetchColumn() > 0) {
                // Eliminar la conversación (ON DELETE CASCADE se encargará de mensajes y participantes)
                $stmtDeleteConv = $link->prepare("DELETE FROM CONVERSACION WHERE id_conversacion = ?");
                $stmtDeleteConv->execute([$chatIdToDelete]);

                $link->commit();
                echo json_encode(['success' => true, 'message' => 'Chat eliminado correctamente.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No autorizado para eliminar este chat o el chat no existe.']);
            }
        } catch (PDOException $e) {
            $link->rollBack();
            error_log("Error al eliminar chat: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Error al eliminar el chat: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'ID de chat inválido.']);
    }
    exit(); // Terminar el script después de la respuesta AJAX
}

// Manejo de acciones AJAX (toggle favorito)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_favorite') {
    header('Content-Type: application/json');
    $chatIdToToggle = $_POST['chat_id'] ?? null;
    // Convierte '1'/'0' de JS a booleano para la base de datos
    // Se ha añadido un casting explícito a (int) para asegurar que el valor sea 0 o 1
    $isFavorite = (int)filter_var($_POST['is_favorite'] ?? false, FILTER_VALIDATE_BOOLEAN); 

    if ($chatIdToToggle && is_numeric($chatIdToToggle)) {
        try {
            // Verificar que el usuario es participante del chat antes de modificar
            $stmtCheckParticipant = $link->prepare("SELECT COUNT(*) FROM CONVERSACION_PARTICIPANTE WHERE id_conversacion = ? AND id_usuario = ?");
            $stmtCheckParticipant->execute([$chatIdToToggle, $userId]);
            if ($stmtCheckParticipant->fetchColumn() > 0) {
                $stmtUpdateFavorite = $link->prepare("
                    UPDATE CONVERSACION_PARTICIPANTE
                    SET es_favorito = ?
                    WHERE id_conversacion = ? AND id_usuario = ?
                ");
                $stmtUpdateFavorite->execute([$isFavorite, $chatIdToToggle, $userId]);
                echo json_encode(['success' => true, 'message' => 'Estado de favorito actualizado.', 'is_favorite' => $isFavorite]);
            } else {
                echo json_encode(['success' => false, 'message' => 'No autorizado para modificar este chat.']);
            }
        } catch (PDOException $e) {
            error_log("Error al actualizar favorito: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Error al actualizar el estado de favorito: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'ID de chat inválido.']);
    }
    exit();
}


try {
    // 1. Obtener todas las conversaciones en las que participa el usuario actual
    $sql = "
        SELECT
            CP.id_conversacion,
            C.tipo_conversacion,
            C.id_proyecto,
            C.titulo_conversacion,
            C.fecha_creacion,
            C.ultimo_mensaje,
            M.contenido AS ultimo_mensaje_contenido,
            M.fecha_envio AS ultimo_mensaje_fecha_envio,
            U_REM.nombre AS ultimo_mensaje_remitente_nombre,
            U_REM.foto_perfil AS ultimo_mensaje_remitente_foto,
            CP.es_favorito  -- Añadir la columna es_favorito
        FROM CONVERSACION_PARTICIPANTE CP
        JOIN CONVERSACION C ON CP.id_conversacion = C.id_conversacion
        LEFT JOIN MENSAJE M ON C.id_conversacion = M.id_conversacion AND C.ultimo_mensaje = M.fecha_envio
        LEFT JOIN USUARIO U_REM ON M.id_remitente = U_REM.id
        WHERE CP.id_usuario = ?
    ";
    $params = [$userId];

    // Nuevo: Añadir filtro por nombre si hay una búsqueda
    if (!empty($searchQuery)) {
        // La búsqueda se aplica al título de la conversación o al nombre del otro participante
        // Esto es una simplificación; idealmente, se buscaría en los títulos ya procesados.
        // Para una búsqueda más precisa, se podría pre-procesar los títulos de los chats
        // y almacenarlos en una columna indexable o buscar en las tablas de origen (OFERTA_TRABAJO, USUARIO).
        // Por ahora, se buscará en el titulo_conversacion de la tabla CONVERSACION
        // y se asumirá que los títulos procesados en PHP serán similares.
        $sql .= " AND (C.titulo_conversacion LIKE ? OR EXISTS (SELECT 1 FROM CONVERSACION_PARTICIPANTE CP_OTHER JOIN USUARIO U_OTHER ON CP_OTHER.id_usuario = U_OTHER.id WHERE CP_OTHER.id_conversacion = C.id_conversacion AND CP_OTHER.id_usuario != ? AND U_OTHER.nombre LIKE ?))";
        $params[] = '%' . $searchQuery . '%';
        $params[] = $userId; // Necesario para la subconsulta EXISTS
        $params[] = '%' . $searchQuery . '%';
    }

    $sql .= " ORDER BY CP.es_favorito DESC, C.ultimo_mensaje DESC, C.fecha_creacion DESC"; // Ordenar por favorito primero

    $stmt = $link->prepare($sql);
    $stmt->execute($params);
    $rawConversations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Procesar las conversaciones para obtener el título y la foto de perfil adecuados
    foreach ($rawConversations as $conv) {
        $chatTitle = $conv['titulo_conversacion']; // Start with the title from the DB
        $chatAvatar = BASE_URL . 'images/default-profile.jpg'; // Default avatar

        if ($conv['tipo_conversacion'] === 'oferta_grupal' || $conv['tipo_conversacion'] === 'oferta_privada') {
            // Para chats de oferta, obtener el título de la oferta
            $stmtOferta = $link->prepare("SELECT titulo_oferta FROM OFERTA_TRABAJO WHERE id_oferta = ?");
            $stmtOferta->execute([$conv['id_proyecto']]);
            $oferta = $stmtOferta->fetch(PDO::FETCH_ASSOC);
            if ($oferta) {
                $chatTitle = "Oferta: " . htmlspecialchars($oferta['titulo_oferta']);
                $chatAvatar = BASE_URL . 'images/icon_job_offer.png'; // Asume que tienes un ícono
            }
        } elseif ($conv['tipo_conversacion'] === 'perfil_publico') { // Solo para chats privados 1-a-1
            // Para chats privados, encontrar al "otro" participante
            $stmtOtherParticipant = $link->prepare("
                SELECT U.nombre, U.foto_perfil
                FROM CONVERSACION_PARTICIPANTE CP2
                JOIN USUARIO U ON CP2.id_usuario = U.id
                WHERE CP2.id_conversacion = ? AND CP2.id_usuario != ?
                LIMIT 1
            ");
            $stmtOtherParticipant->execute([$conv['id_conversacion'], $userId]);
            $otherParticipant = $stmtOtherParticipant->fetch(PDO::FETCH_ASSOC);

            if ($otherParticipant) {
                $chatTitle = htmlspecialchars($otherParticipant['nombre']);
                if (!empty($otherParticipant['foto_perfil'])) {
                    $rutaAbsoluta = ROOT_PATH . 'uploads/profile_pictures/' . basename($otherParticipant['foto_perfil']);
                    $rutaPublica = BASE_URL . 'uploads/profile_pictures/' . basename($otherParticipant['foto_perfil']);
                    if (file_exists($rutaAbsoluta)) {
                        $chatAvatar = $rutaPublica;
                    }
                }
            } else {
                $chatTitle = "Chat Privado (Usuario Desconocido)";
            }
        } elseif ($conv['tipo_conversacion'] === 'empresa_interna') { // Para chats de equipo internos
            // Usar el título de la tabla CONVERSACION directamente
            $chatTitle = htmlspecialchars($conv['titulo_conversacion']);
            $chatAvatar = BASE_URL . 'images/icon_group_chat.png'; // Asumiendo un icono de chat grupal
        }

        $conversations[] = [
            'id_conversacion' => $conv['id_conversacion'],
            'title' => $chatTitle,
            'avatar' => $chatAvatar,
            'last_message_content' => htmlspecialchars($conv['ultimo_mensaje_contenido'] ?? 'No hay mensajes.'),
            'last_message_time' => $conv['ultimo_mensaje_fecha_envio'] ? (new DateTime($conv['ultimo_mensaje_fecha_envio']))->format('H:i') : '',
            'last_message_sender' => htmlspecialchars($conv['ultimo_mensaje_remitente_nombre'] ?? ''),
            'type' => $conv['tipo_conversacion'],
            'is_favorite' => (bool)$conv['es_favorito'] // Convertir a booleano
        ];
    }

    // 2. Cargar mensajes del chat seleccionado
    $messages = [];
    $currentUserPhoto = ''; // Para mostrar la foto del usuario actual en sus mensajes
    $currentUserName = ''; // Para mostrar el nombre del usuario actual en sus mensajes

    // Obtener la foto y nombre del usuario actual
    $stmtUser = $link->prepare("SELECT nombre, foto_perfil FROM USUARIO WHERE id = ?");
    $stmtUser->execute([$userId]);
    $userData = $stmtUser->fetch(PDO::FETCH_ASSOC);
    if ($userData) {
        $currentUserName = htmlspecialchars($userData['nombre']);
        if (!empty($userData['foto_perfil'])) {
            $rutaAbsoluta = ROOT_PATH . 'uploads/profile_pictures/' . basename($userData['foto_perfil']);
            $rutaPublica = BASE_URL . 'uploads/profile_pictures/' . basename($userData['foto_perfil']);
            if (file_exists($rutaAbsoluta)) {
                $currentUserPhoto = $rutaPublica;
            } else {
                $currentUserPhoto = BASE_URL . 'images/default-profile.jpg';
            }
        } else {
            $currentUserPhoto = BASE_URL . 'images/default-profile.jpg';
        }
    }


    if ($currentChatId) {
        // Verificar que el usuario sea participante del chat seleccionado
        $stmtCheckParticipant = $link->prepare("SELECT COUNT(*) FROM CONVERSACION_PARTICIPANTE WHERE id_conversacion = ? AND id_usuario = ?");
        $stmtCheckParticipant->execute([$currentChatId, $userId]);
        if ($stmtCheckParticipant->fetchColumn() > 0) {
            // Obtener los datos del chat seleccionado para el encabezado
            $stmtChatData = $link->prepare("
                SELECT C.id_conversacion, C.tipo_conversacion, C.id_proyecto, C.titulo_conversacion
                FROM CONVERSACION C
                WHERE C.id_conversacion = ?
            ");
            $stmtChatData->execute([$currentChatId]);
            $currentChatData = $stmtChatData->fetch(PDO::FETCH_ASSOC);

            if ($currentChatData) {
                // Determinar el título del chat para la cabecera
                if ($currentChatData['tipo_conversacion'] === 'oferta_grupal' || $currentChatData['tipo_conversacion'] === 'oferta_privada') {
                    $stmtOfertaTitle = $link->prepare("SELECT titulo_oferta FROM OFERTA_TRABAJO WHERE id_oferta = ?");
                    $stmtOfertaTitle->execute([$currentChatData['id_proyecto']]);
                    $ofertaTitle = $stmtOfertaTitle->fetch(PDO::FETCH_ASSOC);
                    $currentChatData['display_title'] = "Oferta: " . htmlspecialchars($ofertaTitle['titulo_oferta'] ?? 'Oferta Desconocida');
                } elseif ($currentChatData['tipo_conversacion'] === 'perfil_publico') { // Solo para chats privados 1-a-1
                     $stmtOtherParticipantName = $link->prepare("
                        SELECT U.nombre
                        FROM CONVERSACION_PARTICIPANTE CP2
                        JOIN USUARIO U ON CP2.id_usuario = U.id
                        WHERE CP2.id_conversacion = ? AND CP2.id_usuario != ?
                        LIMIT 1
                    ");
                    $stmtOtherParticipantName->execute([$currentChatId, $userId]);
                    $otherName = $stmtOtherParticipantName->fetch(PDO::FETCH_ASSOC);
                    $currentChatData['display_title'] = htmlspecialchars($otherName['nombre'] ?? 'Chat Privado');
                } elseif ($currentChatData['tipo_conversacion'] === 'empresa_interna') { // Para chats de equipo internos
                    $currentChatData['display_title'] = htmlspecialchars($currentChatData['titulo_conversacion']);
                } else {
                    $currentChatData['display_title'] = htmlspecialchars($currentChatData['titulo_conversacion'] ?? 'Chat');
                }

                // Obtener los mensajes del chat seleccionado
                $stmtMessages = $link->prepare("
                    SELECT M.contenido, M.fecha_envio, M.id_remitente, U.nombre AS remitente_nombre, U.foto_perfil AS remitente_foto
                    FROM MENSAJE M
                    JOIN USUARIO U ON M.id_remitente = U.id
                    WHERE M.id_conversacion = ?
                    ORDER BY M.fecha_envio ASC
                ");
                $stmtMessages->execute([$currentChatId]);
                $messages = $stmtMessages->fetchAll(PDO::FETCH_ASSOC);
            }
        } else {
            $mensaje = "No tienes acceso a esta conversación.";
            $tipoMensaje = "danger";
            $currentChatId = null; // Resetear para no mostrar mensajes
        }
    }

    // Lógica para enviar un nuevo mensaje (solo si no es una solicitud AJAX de eliminación o favorito)
    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['send_message']) && $currentChatId) {
        $messageContent = trim($_POST['message_content']);
        if (!empty($messageContent)) {
            $link->beginTransaction();
            try {
                $stmtInsertMessage = $link->prepare("
                    INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido, fecha_envio)
                    VALUES (?, ?, ?, NOW())
                ");
                $stmtInsertMessage->execute([$currentChatId, $userId, $messageContent]);

                // Actualizar ultimo_mensaje en la tabla CONVERSACION
                $stmtUpdateLastMessage = $link->prepare("
                    UPDATE CONVERSACION SET ultimo_mensaje = NOW() WHERE id_conversacion = ?
                ");
                $stmtUpdateLastMessage->execute([$currentChatId]);

                // --- INICIO: Lógica para insertar notificación para otros participantes ---
                $stmtParticipants = $link->prepare("
                    SELECT id_usuario FROM CONVERSACION_PARTICIPANTE
                    WHERE id_conversacion = ? AND id_usuario != ?
                ");
                $stmtParticipants->execute([$currentChatId, $userId]);
                $otherParticipants = $stmtParticipants->fetchAll(PDO::FETCH_COLUMN);

                $notificationMessage = "Nuevo mensaje de " . $currentUserName;
                $notificationUrl = BASE_URL . "mis_chats.php?chat_id=" . $currentChatId;

                foreach ($otherParticipants as $participantId) {
                    $stmtInsertNotification = $link->prepare("
                        INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, fecha_creacion, leida, url_redireccion)
                        VALUES (?, ?, ?, ?, NOW(), 0, ?)
                    ");
                    $stmtInsertNotification->execute([
                        $participantId,
                        $notificationMessage,
                        'info', // Tipo de notificación
                        'fas fa-comment-dots', // Icono para mensajes
                        $notificationUrl
                    ]);
                }
                // --- FIN: Lógica para insertar notificación ---

                $link->commit();
                // Redirigir para evitar reenvío del formulario y recargar mensajes
                header("Location: mis_chats.php?chat_id=" . $currentChatId);
                exit();
            } catch (PDOException $e) {
                $link->rollBack();
                error_log("Error al enviar mensaje o crear notificación: " . $e->getMessage());
                $mensaje = "Error al enviar el mensaje. Inténtalo de nuevo.";
                $tipoMensaje = "danger";
            }
        }
    }

} catch (PDOException $e) {
    error_log("Error general en mis_chats.php: " . $e->getMessage());
    $mensaje = "Error al cargar los chats. Inténtalo de nuevo más tarde.";
    $tipoMensaje = 'danger';
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mis Chats - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/mis_chats.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Importante: Asegúrate de que solo haya UNA línea como esta para cargar Bootstrap JS -->
    <!-- Si ya se carga en dashboard.php, no es necesario aquí. Pero para que este archivo funcione solo, lo incluyo. -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container chat-container">
    <div class="conversations-sidebar">
        <h4>Chats Activos</h4>
        <!-- Nuevo: Campo de búsqueda -->
        <div class="input-group mb-3">
            <input type="text" id="search-input" class="form-control" placeholder="Buscar chat por nombre..." value="<?= htmlspecialchars($searchQuery) ?>">
            <button class="btn btn-outline-secondary" type="button" id="clear-search-btn">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div id="conversations-list">
            <?php if (empty($conversations)): ?>
                <div class="alert alert-info text-center mt-3">No tienes conversaciones activas.</div>
            <?php else: ?>
                <?php foreach ($conversations as $conv): ?>
                    <!-- Contenedor para cada elemento de conversación, ahora es un div para permitir anidación válida -->
                    <div class="conversation-item-wrapper <?= ($currentChatId == $conv['id_conversacion']) ? 'active' : '' ?>" data-favorite="<?= $conv['is_favorite'] ? 'true' : 'false' ?>">
                        <!-- El enlace ahora solo envuelve el contenido principal del chat, excluyendo el dropdown -->
                        <a href="?chat_id=<?= htmlspecialchars($conv['id_conversacion']) ?>" class="conversation-content-link">
                            <img src="<?= htmlspecialchars($conv['avatar']) ?>" alt="Avatar" onerror="this.onerror=null;this.src='<?= BASE_URL ?>images/default-profile.jpg';">
                            <div class="conversation-info">
                                <strong><?= htmlspecialchars($conv['title']) ?></strong>
                                <div class="last-message">
                                    <span>
                                        <?= htmlspecialchars($conv['last_message_sender']) ? htmlspecialchars($conv['last_message_sender']) . ': ' : '' ?>
                                        <?= htmlspecialchars($conv['last_message_content']) ?>
                                    </span>
                                    <?php if (!empty($conv['last_message_time'])): ?>
                                        <small><?= htmlspecialchars($conv['last_message_time']) ?></small>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                        <!-- El dropdown ahora es un hermano del enlace, dentro del div contenedor -->
                        <div class="dropdown">
                            <button class="btn dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-three-dots"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="#" data-action="delete-chat" data-chat-id="<?= $conv['id_conversacion'] ?>" data-chat-title="<?= htmlspecialchars(addslashes($conv['title'])) ?>">Eliminar Chat</a></li>
                                <li><a class="dropdown-item" href="#" data-action="favorite-chat" data-chat-id="<?= $conv['id_conversacion'] ?>" data-chat-title="<?= htmlspecialchars(addslashes($conv['title'])) ?>" data-is-favorite="<?= $conv['is_favorite'] ? 'true' : 'false' ?>">
                                    <span class="favorite-text"><?= $conv['is_favorite'] ? 'Desmarcar Favorito' : 'Marcar como Favorito' ?></span>
                                    <i class="bi <?= $conv['is_favorite'] ? 'bi-star-fill' : 'bi-star' ?> ms-2"></i>
                                </a></li>
                            </ul>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="chat-main-content">
        <div class="chat-header" id="chat-header-title">
            <?php if ($currentChatData): ?>
                <?= htmlspecialchars($currentChatData['display_title']) ?>
            <?php else: ?>
                Selecciona un chat para empezar a conversar
            <?php endif; ?>
        </div>
        <div class="messages-display" id="messages-container">
            <?php if ($currentChatId && $currentChatData): ?>
                <?php if (empty($messages)): ?>
                    <div class="alert alert-info text-center mt-3">No hay mensajes en esta conversación.</div>
                <?php else: ?>
                    <?php foreach ($messages as $message):
                        $isSent = ($message['id_remitente'] == $userId);
                        $messageClass = $isSent ? 'sent' : 'received';
                        $senderName = $isSent ? 'Tú' : htmlspecialchars($message['remitente_nombre']);
                        $senderPhoto = $isSent ? $currentUserPhoto : (empty($message['remitente_foto']) ? BASE_URL . 'images/default-profile.jpg' : BASE_URL . 'uploads/profile_pictures/' . basename($message['remitente_foto']));
                    ?>
                        <div class="message-wrapper <?= $messageClass ?>">
                            <?php if (!$isSent): // Avatar solo para mensajes recibidos ?>
                                <img src="<?= htmlspecialchars($senderPhoto) ?>" alt="Avatar" class="message-avatar" onerror="this.onerror=null;this.src='<?= BASE_URL ?>images/default-profile.jpg';">
                            <?php endif; ?>
                            <div class="message-container">
                                <?php if (!$isSent): // Nombre del remitente solo para mensajes recibidos ?>
                                    <div class="message-sender-name"><?= $senderName ?></div>
                                <?php endif; ?>
                                <div class="message-bubble <?= $messageClass ?>">
                                    <?= htmlspecialchars($message['contenido']) ?>
                                </div>
                                <div class="message-info <?= $messageClass ?>">
                                    <?= (new DateTime($message['fecha_envio']))->format('H:i') ?>
                                </div>
                            </div>
                            <?php if ($isSent): // Avatar solo para mensajes enviados ?>
                                <img src="<?= htmlspecialchars($senderPhoto) ?>" alt="Avatar" class="message-avatar" onerror="this.onerror=null;this.src='<?= BASE_URL ?>images/default-profile.jpg';">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php else: ?>
                <div class="no-chat-selected">
                    No hay chat seleccionado.
                </div>
            <?php endif; ?>
        </div>
        <?php if ($currentChatId && $currentChatData): ?>
            <form method="POST" class="message-input-area" id="message-form">
                <input type="hidden" name="send_message" value="1">
                <textarea name="message_content" class="form-control" placeholder="Escribe un mensaje..." rows="1" style="resize: none;" required></textarea>
                <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Enviar</button>
            </form>
        <?php else: ?>
            <div class="message-input-area">
                <textarea class="form-control" placeholder="Selecciona un chat para escribir..." rows="1" style="resize: none;" disabled></textarea>
                <button class="btn btn-primary" disabled><i class="fas fa-paper-plane"></i> Enviar</button>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal de Confirmación Personalizado -->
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

<!-- Modal de Alerta Personalizado -->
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
document.addEventListener('DOMContentLoaded', function() {
    const messagesContainer = document.getElementById('messages-container');
    const textarea = document.querySelector('.message-input-area textarea');
    const searchInput = document.getElementById('search-input'); // Nuevo: Referencia al campo de búsqueda
    const clearSearchBtn = document.getElementById('clear-search-btn'); // Nuevo: Botón para limpiar búsqueda

    // Scroll al final de los mensajes al cargar
    if (messagesContainer) {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }

    // Autoajuste del textarea
    if (textarea) {
        textarea.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight) + 'px';
        });
        // Enfoque automático en el textarea al cargar si hay un chat seleccionado
        <?php if ($currentChatId): ?>
            textarea.focus();
        <?php endif; ?>
    }

    // Función para actualizar mensajes periódicamente (AJAX)
    function fetchMessages() {
        if (!messagesContainer || !<?php echo json_encode((bool)$currentChatId); ?>) {
            return; // No hay contenedor de mensajes o chat seleccionado
        }

        const currentChatId = <?php echo json_encode($currentChatId); ?>;
        // Evita recargar la página completa cuando es una solicitud AJAX de mensajes
        const url = new URL(window.location.href);
        if (!url.searchParams.has('ajax')) {
            url.searchParams.append('ajax', '1');
        }

        fetch(url.toString())
            .then(response => response.text())
            .then(html => {
                const tempDiv = document.createElement('div');
                tempDiv.innerHTML = html;
                const newMessagesContainer = tempDiv.querySelector('#messages-container');

                if (newMessagesContainer) {
                    const newMessagesHtml = newMessagesContainer.innerHTML;
                    if (messagesContainer.innerHTML !== newMessagesHtml) {
                        const scrollPosition = messagesContainer.scrollTop;
                        const wasAtBottom = messagesContainer.scrollHeight - messagesContainer.clientHeight <= scrollPosition + 10; // +10px de tolerancia

                        messagesContainer.innerHTML = newMessagesHtml;

                        if (wasAtBottom) {
                            messagesContainer.scrollTop = messagesContainer.scrollHeight;
                        }
                    }
                }
            })
            .catch(error => console.error('Error al actualizar mensajes:', error));
    }

    // Solo iniciar la actualización periódica si hay un chat seleccionado
    <?php if ($currentChatId): ?>
        setInterval(fetchMessages, 5000); // Actualizar cada 5 segundos
    <?php endif; ?>

    // --- Funciones de Modales Personalizados ---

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

    // --- Inicialización explícita de Dropdowns de Bootstrap ---
    // Selecciona todos los elementos con el atributo data-bs-toggle="dropdown"
    const dropdownToggleElements = document.querySelectorAll('[data-bs-toggle="dropdown"]');
    dropdownToggleElements.forEach(function(dropdownToggle) {
        // Crea una nueva instancia de Dropdown para cada elemento
        new bootstrap.Dropdown(dropdownToggle);
    });

    // --- Manejadores de eventos para el filtro de búsqueda ---
    if (searchInput) {
        let searchTimeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                const currentUrl = new URL(window.location.href);
                const query = this.value.trim();
                if (query) {
                    currentUrl.searchParams.set('search_query', query);
                } else {
                    currentUrl.searchParams.delete('search_query');
                }
                // Elimina el chat_id si hay una búsqueda para que no se seleccione un chat específico
                currentUrl.searchParams.delete('chat_id'); 
                window.location.href = currentUrl.toString();
            }, 500); // Pequeño retraso para evitar recargas excesivas
        });

        // Botón para limpiar la búsqueda
        clearSearchBtn.addEventListener('click', function() {
            searchInput.value = '';
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.delete('search_query');
            currentUrl.searchParams.delete('chat_id'); // Asegúrate de deseleccionar el chat
            window.location.href = currentUrl.toString();
        });
    }


    // --- Manejadores de eventos para los items del dropdown ---
    document.querySelectorAll('[data-action="delete-chat"]').forEach(item => {
        item.addEventListener('click', function(event) {
            event.preventDefault(); // Prevenir el comportamiento por defecto del enlace
            const chatId = this.dataset.chatId;
            const chatTitle = this.dataset.chatTitle;

            customConfirm(`¿Estás seguro de que quieres eliminar el chat con "${chatTitle}"? Esta acción no se puede deshacer.`, () => {
                // Lógica de eliminación del chat (la misma que tenías en confirmDeleteChat)
                fetch('mis_chats.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=delete_chat&chat_id=${chatId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        customAlert(data.message);
                        // Recarga la página para actualizar la lista de chats
                        window.location.href = 'mis_chats.php';
                    } else {
                        customAlert(`Error: ${data.message}`);
                    }
                })
                .catch(error => {
                    console.error('Error al enviar la solicitud de eliminación:', error);
                    customAlert('Hubo un error al intentar eliminar el chat. Inténtalo de nuevo.');
                });
            });
        });
    });

    document.querySelectorAll('[data-action="favorite-chat"]').forEach(item => {
        item.addEventListener('click', function(event) {
            event.preventDefault(); // Prevenir el comportamiento por defecto del enlace
            const chatId = this.dataset.chatId;
            const currentIsFavorite = this.dataset.isFavorite === 'true'; // Obtener el estado actual
            const newIsFavorite = !currentIsFavorite; // Invertir el estado
            const chatTitle = this.dataset.chatTitle;
            const actionMessage = newIsFavorite ? `¿Estás seguro de que quieres marcar el chat con "${chatTitle}" como favorito?` : `¿Estás seguro de que quieres desmarcar el chat con "${chatTitle}" de favoritos?`;

            customConfirm(actionMessage, () => {
                fetch('mis_chats.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `action=toggle_favorite&chat_id=${chatId}&is_favorite=${newIsFavorite ? '1' : '0'}` // Enviar 1 o 0
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        customAlert(data.message);
                        // Recarga la página para actualizar la lista de chats con el nuevo orden
                        window.location.href = 'mis_chats.php';
                    } else {
                        customAlert(`Error: ${data.message}`);
                    }
                })
                .catch(error => {
                    console.error('Error al enviar la solicitud de favorito:', error);
                    customAlert('Hubo un error al intentar actualizar el estado de favorito. Inténtalo de nuevo.');
                });
            });
        });
    });
});
</script>
</body>
</html>
