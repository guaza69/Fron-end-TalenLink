<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Validación de sesión
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: bienvenida.php");
    exit();
}

// Conexión a la base de datos con manejo de errores
try {
    $link = getDbConnection();
    
    // Validar que la conexión sea válida
    if (!$link) {
        throw new Exception("No se pudo establecer conexión con la base de datos");
    }

    $userId = $_SESSION["user_id"];
    $idEmpresaActual = $_SESSION['id_empresa'] ?? null;
    $rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
    $rolGlobal = $_SESSION['id_rol'] ?? null;
    $esContratador = in_array($rolEmpresa, [1, 2]);
    $esUsuario = ($rolGlobal == 2);

    $mensaje = '';
    $ofertas = [];

    // Consulta de ofertas con manejo de errores
    try {
        $sql = "
            SELECT 
                O.id_oferta, O.titulo_oferta, O.descripcion_oferta, 
                O.presupuesto_min, O.presupuesto_max, O.ubicacion, 
                O.modalidad, O.fecha_cierre, O.limite_participantes,
                O.id_empresa, O.id_creador_oferta,
                E.nombre_empresa, E.logo_ruta
            FROM OFERTA_TRABAJO O
            LEFT JOIN EMPRESA E ON O.id_empresa = E.id_empresa
            WHERE O.estado_oferta = 'Abierta'
            ORDER BY O.fecha_publicacion DESC
        ";

        $stmt = $link->query($sql);
        
        // Verificar si la consulta fue exitosa
        if (!$stmt) {
            throw new Exception("Error en la consulta: " . implode(" - ", $link->errorInfo()));
        }

        $ofertas = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Validación de datos básica
        foreach ($ofertas as &$oferta) {
            $oferta['titulo_oferta'] = htmlspecialchars($oferta['titulo_oferta'] ?? 'Sin título');
            $oferta['descripcion_oferta'] = htmlspecialchars($oferta['descripcion_oferta'] ?? 'Descripción no disponible');
            $oferta['nombre_empresa'] = htmlspecialchars($oferta['nombre_empresa'] ?? 'Empresa no especificada');
            
            // Validación de fechas
            if (!empty($oferta['fecha_cierre'])) {
                try {
                    new DateTime($oferta['fecha_cierre']);
                } catch (Exception $e) {
                    $oferta['fecha_cierre'] = 'Fecha inválida';
                }
            }
        }
        unset($oferta); // Romper la referencia

    } catch (PDOException $e) {
        error_log("Error PDO al cargar ofertas: " . $e->getMessage());
        $mensaje = "Error al cargar las ofertas. Por favor intenta más tarde.";
    } catch (Exception $e) {
        error_log("Error general al cargar ofertas: " . $e->getMessage());
        $mensaje = "Ocurrió un problema al cargar la información.";
    }

} catch (Exception $e) {
    error_log("Error crítico: " . $e->getMessage());
    $mensaje = "Error del sistema. Contacta al administrador.";
    $ofertas = []; // Asegurar que $ofertas esté definido
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ofertas de Empleo - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL) ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .oferta-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .oferta-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0,0,0,0.1);
        }
        
        .btn-premium, .btn-premium-danger, .btn-premium-info, .btn-premium-warning {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border: none;
            color: #fff;
        }
        .btn-premium { background: linear-gradient(135deg, var(--primary-color, #0ea5e9), var(--hover-color, #0284c7)); }
        .btn-premium:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(14,165,233,0.2); color: #fff; }
        
        .btn-premium-danger { background: linear-gradient(135deg, #ef4444, #b91c1c); }
        .btn-premium-danger:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(239,68,68,0.2); color: #fff; }
        
        .btn-premium-info { background: linear-gradient(135deg, #10b981, #059669); }
        .btn-premium-info:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(16,185,129,0.2); color: #fff; }

        .btn-premium-warning { background: linear-gradient(135deg, #f59e0b, #d97706); }
        .btn-premium-warning:hover { transform: translateY(-2px); box-shadow: 0 6px 12px rgba(245,158,11,0.2); color: #fff; }

        .btn-outline-premium {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            border: 2px solid var(--primary-color, #0ea5e9);
            color: var(--primary-color, #0ea5e9);
            background-color: transparent;
            transition: all 0.3s ease;
        }
        .btn-outline-premium:hover {
            background-color: var(--primary-color, #0ea5e9);
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(14,165,233,0.2);
        }
        
        .btn-outline-premium-danger {
            padding: 0.5rem 1rem;
            border-radius: 8px;
            font-weight: 600;
            border: 2px solid #ef4444;
            color: #ef4444;
            background-color: transparent;
            transition: all 0.3s ease;
        }
        .btn-outline-premium-danger:hover {
            background-color: #ef4444;
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(239,68,68,0.2);
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h2 class="mb-4">Ofertas de Empleo</h2>

    <?php if (!empty($_SESSION['mensaje'])): ?>
        <div class="alert alert-info"><?= htmlspecialchars($_SESSION['mensaje']) ?></div>
        <?php unset($_SESSION['mensaje']); ?>
    <?php endif; ?>

    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($mensaje) ?></div>
    <?php endif; ?>

    <?php if ($esContratador): ?>
        <div class="mb-4 text-end">
            <a href="crear_oferta.php" class="btn btn-premium m-0 text-white shadow-sm" style="border-radius:12px; font-weight:600; padding: 0.6rem 1.5rem;">
                <i class="fas fa-plus me-1"></i> Nueva Oferta
            </a>
        </div>
    <?php endif; ?>

    <div class="row">
        <?php if (empty($ofertas)): ?>
            <div class="col-12">
                <div class="alert alert-warning">No hay ofertas disponibles en este momento.</div>
            </div>
        <?php else: ?>
            <?php foreach ($ofertas as $oferta): ?>
                <?php
                // Validación adicional para cada oferta
                $esCreador = ($userId == ($oferta['id_creador_oferta'] ?? null));
                $logoEmpresa = !empty($oferta['logo_ruta']) 
                    ? BASE_URL . 'uploads/logos_empresa/' . htmlspecialchars($oferta['logo_ruta']) 
                    : BASE_URL . 'uploads/logos_empresa/default_logo.png';

                // Estado de postulación con manejo de errores
                $yaPostulado = false;
                $estadoPostulacion = '';
                try {
                    $stmt = $link->prepare("SELECT estado_postulacion FROM POSTULACION WHERE id_usuario = ? AND id_oferta = ?");
                    $stmt->execute([$userId, $oferta['id_oferta']]);
                    $estadoPostulacion = $stmt->fetchColumn();
                    $yaPostulado = !empty($estadoPostulacion);
                } catch (PDOException $e) {
                    error_log("Error al verificar postulación: " . $e->getMessage());
                }

                // Total de participantes con manejo de errores
                $numParticipantes = 0;
                try {
                    $stmtParticipantes = $link->prepare("SELECT COUNT(*) FROM POSTULACION WHERE id_oferta = ?");
                    $stmtParticipantes->execute([$oferta['id_oferta']]);
                    $numParticipantes = $stmtParticipantes->fetchColumn();
                } catch (PDOException $e) {
                    error_log("Error al contar participantes: " . $e->getMessage());
                }
                ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100 oferta-card">
                        <div class="card-body">
                            <?php if ($logoEmpresa): ?>
                                <div class="mb-3 d-flex justify-content-center">
                                    <div style="width: 100px; height: 100px; border-radius: 50%; overflow: hidden; background-color: #f0f0f0;">
                                        <img src="<?= $logoEmpresa ?>" alt="Logo Empresa"
                                             class="w-100 h-100 object-fit-contain" style="object-fit: contain;">
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            <h5 class="card-title"><?= $oferta['titulo_oferta'] ?></h5>
                            <p class="card-text"><?= $oferta['descripcion_oferta'] ?></p>
                            <p><strong>Empresa:</strong> <?= $oferta['nombre_empresa'] ?></p>
                            <p><strong>Salario:</strong> 
                                <?= isset($oferta['presupuesto_min']) ? number_format($oferta['presupuesto_min'], 2) : 'No especificado' ?> - 
                                <?= isset($oferta['presupuesto_max']) ? number_format($oferta['presupuesto_max'], 2) : 'No especificado' ?>
                            </p>
                            <p><strong>Ubicación:</strong> <?= $oferta['ubicacion'] ?? 'No especificada' ?> | 
                               <strong>Modalidad:</strong> <?= $oferta['modalidad'] ?? 'No especificada' ?></p>
                            <p><strong>Fecha de cierre:</strong> <?= $oferta['fecha_cierre'] ?? 'No especificada' ?></p>
                            <p><strong>Postulantes:</strong> <?= $numParticipantes ?>
                                <?php if (!empty($oferta['limite_participantes']) && $oferta['limite_participantes'] > 0): ?>
                                    / <?= $oferta['limite_participantes'] ?>
                                <?php endif; ?>
                            </p>
                            
                            <?php if ($yaPostulado): ?>
                                <p><strong>Tu estado:</strong>
                                    <?php
                                    switch ($estadoPostulacion) {
                                        case 'Contratado':
                                            echo '<span class="badge bg-success">Contratado</span>';
                                            break;
                                        case 'Rechazado':
                                            echo '<span class="badge bg-danger">Rechazado</span>';
                                            break;
                                        default:
                                            echo '<span class="badge bg-warning text-dark">Postulado</span>';
                                    }
                                    ?>
                                </p>
                            <?php endif; ?>

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <?php if ($yaPostulado): // If the user has already applied ?>
                                    <?php if ($esUsuario): // Only a regular user (applicant) can see this chat button here ?>
                                        <a href="chat_oferta.php?id_oferta=<?= $oferta['id_oferta'] ?>" class="btn btn-premium-info"><i class="fas fa-comments me-1"></i>Chat Grupal</a>
                                        <?php if ($userId != $oferta['id_creador_oferta']): // Un postulante puede chatear en privado con el creador de la oferta ?>
                                            <a href="chat_oferta.php?id_oferta=<?= $oferta['id_oferta'] ?>&id_usuario_privado=<?= $oferta['id_creador_oferta'] ?>&tipo_chat=privado" class="btn btn-premium"><i class="fas fa-lock me-1"></i>Chat Privado</a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <button class="btn btn-premium-warning" data-bs-toggle="modal" data-bs-target="#modalSalirOferta<?= $oferta['id_oferta'] ?>">
                                        <i class="fas fa-sign-out-alt me-1"></i>Salir de la oferta
                                    </button>
                                    
                                    <div class="modal fade" id="modalSalirOferta<?= $oferta['id_oferta'] ?>" tabindex="-1" aria-labelledby="modalSalirLabel<?= $oferta['id_oferta'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content" style="border-radius: 16px;">
                                                <form action="salir_oferta.php" method="POST">
                                                    <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                                    <div class="modal-header border-0">
                                                        <h5 class="modal-title fw-bold" id="modalSalirLabel<?= $oferta['id_oferta'] ?>">¿Salir de esta oferta?</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        ¿Estás seguro de que deseas salir de esta oferta? Tu postulación será eliminada.
                                                    </div>
                                                    <div class="modal-footer border-0">
                                                        <button type="button" class="btn btn-light" style="border-radius: 8px;" data-bs-dismiss="modal">Cancelar</button>
                                                        <button type="submit" class="btn btn-premium-warning">Sí, salir</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                <?php elseif ($esUsuario): // If the user is a regular user and has NOT applied yet ?>
                                    <form action="postular_oferta.php" method="POST" class="d-inline">
                                        <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                        <input type="hidden" name="mensaje_postulacion" value="Estoy interesado en esta oferta.">
                                        <button type="submit" class="btn btn-outline-premium"><i class="fas fa-paper-plane me-1"></i>Postularme</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($esCreador && $esContratador): // If the logged-in user created this offer and is a contractor ?>
                                    <a href="detalle_oferta.php?id=<?= $oferta['id_oferta'] ?>" class="btn btn-outline-premium"><i class="fas fa-users me-1"></i>Ver Postulados</a>
                                    <button class="btn btn-outline-premium-danger" data-bs-toggle="modal" data-bs-target="#modalEliminarOferta<?= $oferta['id_oferta'] ?>"><i class="fas fa-trash me-1"></i>Eliminar</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal fade" id="modalEliminarOferta<?= $oferta['id_oferta'] ?>" tabindex="-1" aria-labelledby="modalEliminarOfertaLabel<?= $oferta['id_oferta'] ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content" style="border-radius: 16px;">
                            <form method="POST" action="eliminar_oferta.php">
                                <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                <div class="modal-header border-0">
                                    <h5 class="modal-title fw-bold" id="modalEliminarOfertaLabel<?= $oferta['id_oferta'] ?>">¿Eliminar esta oferta?</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <div class="modal-body">
                                    ¿Estás seguro de que deseas eliminar esta oferta? Esta acción no se puede deshacer.
                                </div>
                                <div class="modal-footer border-0">
                                    <button type="button" class="btn btn-light" style="border-radius: 8px;" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="submit" class="btn btn-premium-danger">Sí, eliminar</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>