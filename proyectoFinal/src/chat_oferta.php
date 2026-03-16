<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Verificar autenticación
if (!isset($_SESSION['user_id']) || $_SESSION['loggedin'] !== true) {
    header("Location: bienvenida.php");
    exit();
}

$link = getDbConnection();
$userId = $_SESSION['user_id'];
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$esAdminEmpresa = in_array($rolEmpresa, [1, 2]);

// Inicializar todas las variables necesarias
$ofertaId = $_GET['id_oferta'] ?? $_GET['oferta'] ?? null;
$tipoChatParam = $_GET['tipo_chat'] ?? null; // Nuevo parámetro para identificar el tipo de chat
$idUsuarioPrivadoParam = $_GET['id_usuario_privado'] ?? null; // Nuevo parámetro para el otro usuario en chat privado

// Determinar si es un chat privado basándose en el parámetro explícito 'tipo_chat=privado'
$esChatPrivado = ($tipoChatParam === 'privado' && !empty($idUsuarioPrivadoParam));
$esChatGrupal = !$esChatPrivado; // Si no es explícitamente privado, asume que es grupal

// Para chat privado, el ID del otro usuario viene de id_usuario_privado.
// Para chat grupal, no hay 'idOtroUsuario' en el contexto de la URL, por lo que es nulo.
$idOtroUsuario = $esChatPrivado ? (int)$idUsuarioPrivadoParam : null;

$nombreOtroUsuario = ''; // Se poblará si es un chat privado
$avatarOtroUsuario = BASE_URL . 'images/default-profile.jpg';
$participantesChat = []; // Para la barra lateral del chat grupal
$mensajes = [];

// Validar que se haya especificado una oferta
if (!$ofertaId) {
    die("<div class='alert alert-danger'>Oferta no especificada.</div>");
}

// Obtener información de la oferta
$stmt = $link->prepare("SELECT titulo_oferta, id_empresa, id_creador_oferta FROM OFERTA_TRABAJO WHERE id_oferta = ?");
$stmt->execute([$ofertaId]);
$oferta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$oferta) {
    die("<div class='alert alert-danger'>La oferta especificada no existe.</div>");
}

// Validaciones específicas para chats privados
if ($esChatPrivado) {
    if ($idOtroUsuario === $userId) {
        die("<div class='alert alert-danger'>No se puede iniciar un chat privado consigo mismo.</div>");
    }
    if (empty($idOtroUsuario)) { // Asegurar que se proporciona un ID de otro usuario para chat privado
        header("Location: detalle_oferta.php?id=" . urlencode($ofertaId)); // Redirigir si falta
        exit();
    }

    // Obtener información del otro participante para la cabecera
    $stmt = $link->prepare("SELECT nombre, foto_perfil FROM USUARIO WHERE id = ?");
    $stmt->execute([$idOtroUsuario]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($usuario) {
        $nombreOtroUsuario = $usuario['nombre'];
        $avatarOtroUsuario = getProfileImageUrl($usuario['foto_perfil'] ?? null);
    } else {
        die("<div class='alert alert-danger'>El usuario con el que intentas chatear no existe.</div>");
    }

    // Obtener ID del creador de la oferta
    $idCreadorOferta = $oferta['id_creador_oferta'];

    // Verificar si el usuario actual es el creador de la oferta
    $isCurrentUserCreator = ($userId == $idCreadorOferta);
    
    // Verificar si el otro usuario es un postulante de la oferta
    $isOtherUserApplicant = false;
    $stmt = $link->prepare("SELECT COUNT(*) FROM POSTULACION WHERE id_oferta = ? AND id_usuario = ?");
    $stmt->execute([$ofertaId, $idOtroUsuario]);
    if ($stmt->fetchColumn() > 0) {
        $isOtherUserApplicant = true;
    }

    // Verificar si el usuario actual es un postulante de la oferta
    $isCurrentUserApplicant = false;
    $stmt = $link->prepare("SELECT COUNT(*) FROM POSTULACION WHERE id_oferta = ? AND id_usuario = ?");
    $stmt->execute([$ofertaId, $userId]);
    if ($stmt->fetchColumn() > 0) {
        $isCurrentUserApplicant = true;
    }

    // Lógica para validar quién puede chatear con quién en un chat privado de oferta:
    // 1. El creador de la oferta ($userId es el creador) puede chatear en privado con un postulante ($idOtroUsuario es un postulante).
    // 2. Un postulante ($userId es un postulante) puede chatear en privado con el creador de la oferta ($idOtroUsuario es el creador).
    // Cualquier otra combinación es inválida para 'oferta_privada'.
    $isValidPrivateChat = false;
    if ( ($isCurrentUserCreator && $isOtherUserApplicant) ||
         ($isCurrentUserApplicant && ($idOtroUsuario == $idCreadorOferta))
       ) {
        $isValidPrivateChat = true;
    }

    if (!$isValidPrivateChat) {
        die("<div class='alert alert-danger'>No tienes permiso para iniciar/ver este chat privado para esta oferta.</div>");
    }
}


// Determinar el tipo de conversación para la base de datos
$dbTipoConversacion = $esChatGrupal ? 'oferta_grupal' : 'oferta_privada';

$idConversacion = null;

if ($esChatPrivado) {
    // Para chat privado, buscar la conversación que involucre a ambos usuarios para esta oferta
    $stmt = $link->prepare("
        SELECT C.id_conversacion
        FROM CONVERSACION C
        JOIN CONVERSACION_PARTICIPANTE CP1 ON C.id_conversacion = CP1.id_conversacion
        JOIN CONVERSACION_PARTICIPANTE CP2 ON C.id_conversacion = CP2.id_conversacion
        WHERE C.tipo_conversacion = ?
        AND C.id_proyecto = ?
        AND CP1.id_usuario IN (?, ?)
        AND CP2.id_usuario IN (?, ?)
        GROUP BY C.id_conversacion
        HAVING COUNT(DISTINCT CP1.id_usuario) = 2
        LIMIT 1
    ");
    // Pasamos los IDs de los dos usuarios en ambos IN para asegurar que ambos estén presentes
    $stmt->execute([$dbTipoConversacion, $ofertaId, $userId, $idOtroUsuario, $userId, $idOtroUsuario]);
    $idConversacion = $stmt->fetchColumn();
} else {
    // Para chat grupal, buscar la conversación ligada a la oferta (debería ser única por oferta)
    $stmt = $link->prepare("
        SELECT id_conversacion FROM CONVERSACION
        WHERE tipo_conversacion = ? AND id_proyecto = ?
    ");
    $stmt->execute([$dbTipoConversacion, $ofertaId]);
    $idConversacion = $stmt->fetchColumn();
}

if (!$idConversacion) {
    // La conversación no existe, crearla
    $tituloChat = $esChatGrupal
        ? "Chat grupal: " . htmlspecialchars($oferta['titulo_oferta'])
        : "Chat privado sobre " . htmlspecialchars($oferta['titulo_oferta']) . " con " . htmlspecialchars($nombreOtroUsuario);

    $stmt = $link->prepare("
        INSERT INTO CONVERSACION (tipo_conversacion, id_proyecto, titulo_conversacion)
        VALUES (?, ?, ?)
    ");
    $stmt->execute([$dbTipoConversacion, $ofertaId, $tituloChat]);
    $idConversacion = $link->lastInsertId();

    // Añadir participantes iniciales
    $participantesToAdd = [];
    if ($esChatPrivado) {
        $participantesToAdd = [$userId, $idOtroUsuario];
    } else { // Chat grupal
        // Para chat grupal, añadir a todos los postulantes existentes y al creador de la oferta
        $stmt = $link->prepare("
            SELECT DISTINCT id_usuario FROM POSTULACION
            WHERE id_oferta = ?
            UNION
            SELECT ? as id_usuario -- Añadir al creador de la oferta
        ");
        $stmt->execute([$ofertaId, $oferta['id_creador_oferta']]);
        $postulantesAndCreator = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $participantesToAdd = array_unique(array_merge([$userId], $postulantesAndCreator)); // Asegurar que el usuario actual también se añada
    }

    foreach ($participantesToAdd as $participantId) {
        // Usar INSERT IGNORE para evitar errores si un participante ya existe por alguna razón
        $stmt = $link->prepare("
            INSERT IGNORE INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario)
            VALUES (?, ?)
        ");
        $stmt->execute([$idConversacion, $participantId]);
    }

} else {
    // La conversación existe, asegurar que el usuario actual es participante
    $stmt = $link->prepare("
        SELECT COUNT(*) FROM CONVERSACION_PARTICIPANTE
        WHERE id_conversacion = ? AND id_usuario = ?
    ");
    $stmt->execute([$idConversacion, $userId]);
    
    if ($stmt->fetchColumn() == 0) {
        // Añadir al usuario actual si aún no es participante
        $stmt = $link->prepare("
            INSERT INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario)
            VALUES (?, ?)
        ");
        $stmt->execute([$idConversacion, $userId]);
    }
    
    // Para chats privados, asegurar que ambos participantes previstos estén añadidos si por alguna razón faltaba uno
    if ($esChatPrivado) {
        $stmt = $link->prepare("
            INSERT IGNORE INTO CONVERSACION_PARTICIPANTE (id_conversacion, id_usuario)
            VALUES (?, ?), (?, ?)
        ");
        $stmt->execute([$idConversacion, $userId, $idConversacion, $idOtroUsuario]);
    }
}

// Procesar envío de mensaje
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["contenido"])) {
    $contenido = trim($_POST["contenido"]);
    
    if (!empty($contenido)) {
        $stmt = $link->prepare("
            INSERT INTO MENSAJE (id_conversacion, id_remitente, contenido) 
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$idConversacion, $userId, $contenido]);
        
        // Actualizar última actividad de la conversación
        $stmt = $link->prepare("
            UPDATE CONVERSACION 
            SET ultimo_mensaje = NOW() 
            WHERE id_conversacion = ?
        ");
        $stmt->execute([$idConversacion]);
    }
    
    // Redirigir para evitar reenvío al refrescar
    $redirectUrl = "chat_oferta.php?id_oferta=$ofertaId";
    if ($esChatPrivado) {
        $redirectUrl .= "&tipo_chat=privado&id_usuario_privado=$idOtroUsuario";
    }
    header("Location: " . $redirectUrl);
    exit();
}

// Obtener información de participantes (para chat grupal)
if ($esChatGrupal) {
    $stmt = $link->prepare("
        SELECT U.id, U.nombre, U.foto_perfil 
        FROM CONVERSACION_PARTICIPANTE CP
        JOIN USUARIO U ON CP.id_usuario = U.id
        WHERE CP.id_conversacion = ?
        ORDER BY U.nombre ASC
    ");
    $stmt->execute([$idConversacion]);
    $participantesChat = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Obtener mensajes
// Si es una solicitud AJAX, solo se enviarán los mensajes (parte del HTML)
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    $stmt = $link->prepare("
        SELECT M.*, U.nombre, U.foto_perfil, U.id as id_usuario
        FROM MENSAJE M
        JOIN USUARIO U ON M.id_remitente = U.id
        WHERE M.id_conversacion = ?
        ORDER BY M.fecha_envio ASC
    ");
    $stmt->execute([$idConversacion]);
    $mensajes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Generar solo la parte de los mensajes para la actualización AJAX
    if (empty($mensajes)): ?>
        <div class="text-center text-muted py-5">
            <i class="fas fa-comments fa-3x mb-3 opacity-50"></i>
            <p class="mb-0">No hay mensajes aún</p>
            <small>Envía el primer mensaje para iniciar la conversación</small>
        </div>
    <?php else: ?>
        <?php foreach ($mensajes as $msg): ?>
            <div class="message <?= $msg['id_remitente'] == $userId ? 'sent' : 'received' ?>">
                <?php if ($msg['id_remitente'] != $userId && $esChatGrupal): ?>
                    <div class="message-sender">
                        <img src="<?= getProfileImageUrl($msg['foto_perfil'] ?? null) ?>" 
                            class="sender-avatar" alt="Avatar">
                        <?= htmlspecialchars($msg['nombre']) ?>
                    </div>
                <?php elseif ($msg['id_remitente'] != $userId && $esChatPrivado): ?>
                    <div class="message-sender">
                        <img src="<?= getProfileImageUrl($msg['foto_perfil'] ?? null) ?>" 
                            class="sender-avatar" alt="Avatar">
                        <?= htmlspecialchars($msg['nombre']) ?>
                    </div>
                <?php endif; ?>
                <div class="message-content">
                    <?= nl2br(htmlspecialchars($msg['contenido'])) ?>
                </div>
                <div class="message-time">
                    <i class="far fa-clock me-1"></i>
                    <?= date('d/m/Y H:i', strtotime($msg['fecha_envio'])) ?>
                    <?php if ($msg['id_remitente'] == $userId): ?>
                        <i class="fas fa-check-double ms-2 text-muted"></i>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif;
    exit(); // Terminar ejecución para la solicitud AJAX
}

// Si no es una solicitud AJAX, cargar la página completa
$stmt = $link->prepare("
    SELECT M.*, U.nombre, U.foto_perfil, U.id as id_usuario
    FROM MENSAJE M
    JOIN USUARIO U ON M.id_remitente = U.id
    WHERE M.id_conversacion = ?
    ORDER BY M.fecha_envio ASC
");
$stmt->execute([$idConversacion]);
$mensajes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat - <?= htmlspecialchars($oferta['titulo_oferta'] ?? 'Oferta') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/chat_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            background-color: #f8fafc;
        }
        .participantes-sidebar {
            width: 280px;
            border-right: 1px solid #e2e8f0;
            background-color: #ffffff;
        }
        .chat-container {
            display: flex;
            height: calc(100vh - 120px);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            border: 1px solid #e2e8f0;
            background: white;
            margin-top: 1rem;
        }
        .chat-main {
            flex: 1;
            display: flex;
            flex-direction: column;
            background-color: #ffffff;
        }
        .chat-header {
            background-color: #ffffff;
            color: #0f172a;
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
        }
        .chat-header h4 {
            font-weight: 600;
        }
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 2rem;
            background-color: #f8fafc;
            display: flex;
            flex-direction: column;
        }
        .chat-input {
            background-color: white;
            padding: 1.5rem;
            border-top: 1px solid #e2e8f0;
        }
        .message {
            max-width: 65%;
            margin-bottom: 1rem;
            padding: 12px 16px;
            border-radius: 18px;
            position: relative;
            font-size: 0.95rem;
            line-height: 1.5;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            animation: fadeIn 0.3s ease-out;
        }
        .message.sent {
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%);
            color: white;
            margin-left: auto;
            border-bottom-right-radius: 4px;
        }
        .message.received {
            background-color: white;
            color: #334155;
            margin-right: auto;
            border-bottom-left-radius: 4px;
            border: 1px solid #e2e8f0;
        }
        .message-sender {
            font-weight: 500;
            font-size: 0.8rem;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            color: #64748b;
        }
        .message.sent .message-sender {
            color: #e0f2fe;
            justify-content: flex-end;
        }
        .sender-avatar {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            margin-right: 8px;
            object-fit: cover;
        }
        .message-time {
            font-size: 0.7rem;
            text-align: right;
            margin-top: 6px;
        }
        .message.received .message-time {
            color: #94a3b8;
        }
        .message.sent .message-time {
            color: rgba(255,255,255,0.8);
        }
        .message-form textarea {
            resize: none;
            border-radius: 24px;
            padding: 12px 20px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            transition: all 0.2s;
        }
        .message-form textarea:focus {
            background: white;
            border-color: #0ea5e9;
            box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.1);
            outline: none;
        }
        .message-form .btn-primary {
            background: #0ea5e9;
            border: none;
            border-radius: 24px;
            padding: 0 24px;
            font-weight: 600;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            margin-left: 10px;
        }
        .message-form .btn-primary:hover {
            background: #0284c7;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(14, 165, 233, 0.25);
        }
        .participant-item {
            transition: background-color 0.2s;
            padding: 10px 12px;
            border-radius: 12px;
            cursor: pointer;
            color: #334155;
            font-weight: 500;
        }
        .participant-item:hover {
            background-color: #f1f5f9;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="container py-4">
    <div class="chat-container shadow-sm">
        <?php if ($esChatGrupal): ?>
        <div class="participantes-sidebar p-3">
            <h5><i class="fas fa-users me-2"></i>Participantes</h5>
            <ul class="list-unstyled mt-3">
                <?php foreach ($participantesChat as $participante): ?>
                <li class="participant-item d-flex align-items-center mb-1">
                    <img src="<?= getProfileImageUrl($participante['foto_perfil'] ?? null) ?>" 
                        class="rounded-circle me-2" width="30" height="30" alt="Avatar">
                    <span><?= htmlspecialchars($participante['nombre']) ?></span>
                    <?php if ($participante['id'] == $userId): ?>
                        <span class="badge bg-primary ms-auto">Tú</span>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        
        <div class="chat-main">
            <div class="chat-header d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center">
                    <?php if ($esChatPrivado): // Mostrar avatar y nombre del otro usuario solo en chat privado ?>
                        <img src="<?= htmlspecialchars($avatarOtroUsuario) ?>" 
                            class="rounded-circle me-2" width="36" height="36" alt="Avatar">
                    <?php endif; ?>
                    <div>
                        <h4 class="mb-0 fs-5 fw-normal">
                            <?php if ($esChatGrupal): ?>
                                <i class="fas fa-users me-2"></i><?= htmlspecialchars($oferta['titulo_oferta'] ?? 'Chat Grupal') ?>
                            <?php else: // Chat privado ?>
                                <?php if ($userId == $oferta['id_creador_oferta']): // Si eres el creador, muestra al postulante ?>
                                    <i class="fas fa-user-tie me-2"></i>Chat con <?= htmlspecialchars($nombreOtroUsuario) ?> (Postulante)
                                <?php else: // Si eres el postulante, muestra al creador/empresa ?>
                                    <i class="fas fa-briefcase me-2"></i>Chat con <?= htmlspecialchars($oferta['nombre_empresa'] ?? 'Empresa') ?> (Creador de Oferta)
                                <?php endif; ?>
                            <?php endif; ?>
                        </h4>
                        <small class="text-muted">
                            <?php if ($esChatGrupal): ?>
                                <?= count($participantesChat) ?> participantes
                            <?php else: // Chat privado ?>
                                Chat privado sobre la oferta: <?= htmlspecialchars($oferta['titulo_oferta']) ?>
                            <?php endif; ?>
                        </small>
                    </div>
                </div>
                <a href="<?= $esAdminEmpresa ? 'detalle_oferta.php?id='.$ofertaId : 'ofertas_empleo.php' ?>" 
                   class="btn btn-sm btn-outline-secondary" style="border-radius:8px; font-weight:500;">
                    <i class="fas fa-arrow-left me-1"></i> Volver a Detalles
                </a>
            </div>
            
            <div class="chat-messages" id="messages-container">
                <?php if (empty($mensajes)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="fas fa-comments fa-3x mb-3 opacity-50"></i>
                        <p class="mb-0">No hay mensajes aún</p>
                        <small>Envía el primer mensaje para iniciar la conversación</small>
                    </div>
                <?php else: ?>
                    <?php foreach ($mensajes as $msg): ?>
                        <div class="message <?= $msg['id_remitente'] == $userId ? 'sent' : 'received' ?>">
                            <?php if ($msg['id_remitente'] != $userId && $esChatGrupal): // Mostrar remitente solo en chat grupal si no eres tú ?>
                                <div class="message-sender">
                                    <img src="<?= getProfileImageUrl($msg['foto_perfil'] ?? null) ?>" 
                                        class="sender-avatar" alt="Avatar">
                                    <?= htmlspecialchars($msg['nombre']) ?>
                                </div>
                            <?php elseif ($msg['id_remitente'] != $userId && $esChatPrivado): // Mostrar remitente en chat privado si no eres tú ?>
                                <div class="message-sender">
                                    <img src="<?= getProfileImageUrl($msg['foto_perfil'] ?? null) ?>" 
                                        class="sender-avatar" alt="Avatar">
                                    <?= htmlspecialchars($msg['nombre']) ?>
                                </div>
                            <?php endif; ?>
                            <div class="message-content">
                                <?= nl2br(htmlspecialchars($msg['contenido'])) ?>
                            </div>
                            <div class="message-time">
                                <i class="far fa-clock me-1"></i>
                                <?= date('d/m/Y H:i', strtotime($msg['fecha_envio'])) ?>
                                <?php if ($msg['id_remitente'] == $userId): ?>
                                    <i class="fas fa-check-double ms-2 text-muted"></i>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="chat-input">
                <form method="POST" class="message-form">
                    <div class="input-group">
                        <textarea name="contenido" class="form-control" 
                                placeholder="Escribe tu mensaje..." rows="1" required></textarea>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto-scroll al final de los mensajes
const messagesContainer = document.getElementById('messages-container');
messagesContainer.scrollTop = messagesContainer.scrollHeight;

// Autoajuste del textarea
const textarea = document.querySelector('textarea[name="contenido"]');
textarea.addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = (this.scrollHeight) + 'px';
});

// Enfoque automático en el textarea al cargar
textarea.focus();

// Actualización periódica de mensajes (cada 15 segundos)
function actualizarMensajes() {
    fetch(window.location.href + '&ajax=1')
        .then(response => response.text())
        .then(html => {
            const newMessages = html.trim();
            if (messagesContainer.innerHTML.trim() !== newMessages) {
                const scrollPosition = messagesContainer.scrollTop;
                const wasAtBottom = messagesContainer.scrollHeight - messagesContainer.clientHeight <= scrollPosition + 10;
                
                messagesContainer.innerHTML = newMessages;
                
                if (wasAtBottom) {
                    messagesContainer.scrollTop = messagesContainer.scrollHeight;
                }
            }
        })
        .catch(error => console.error('Error al actualizar mensajes:', error));
}

setInterval(actualizarMensajes, 15000);
</script>
</body>
</html>