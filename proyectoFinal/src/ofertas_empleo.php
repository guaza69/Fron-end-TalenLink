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
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrearOferta">+ Nueva Oferta</button>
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
                    <div class="card h-100">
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
                                        <a href="chat_oferta.php?id_oferta=<?= $oferta['id_oferta'] ?>" class="btn btn-success">Ir al Chat Grupal</a>
                                        <?php if ($userId != $oferta['id_creador_oferta']): // Un postulante puede chatear en privado con el creador de la oferta ?>
                                            <a href="chat_oferta.php?id_oferta=<?= $oferta['id_oferta'] ?>&id_usuario_privado=<?= $oferta['id_creador_oferta'] ?>&tipo_chat=privado" class="btn btn-info">Chat Privado con la Empresa</a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#modalSalirOferta<?= $oferta['id_oferta'] ?>">
                                        Salir de la oferta
                                    </button>
                                    
                                    <div class="modal fade" id="modalSalirOferta<?= $oferta['id_oferta'] ?>" tabindex="-1" aria-labelledby="modalSalirLabel<?= $oferta['id_oferta'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <form action="salir_oferta.php" method="POST">
                                                    <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="modalSalirLabel<?= $oferta['id_oferta'] ?>">¿Salir de esta oferta?</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        ¿Estás seguro de que deseas salir de esta oferta? Tu postulación será eliminada.
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-warning">Sí, salir</button>
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                <?php elseif ($esUsuario): // If the user is a regular user and has NOT applied yet ?>
                                    <form action="postular_oferta.php" method="POST" class="d-inline">
                                        <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                        <input type="hidden" name="mensaje_postulacion" value="Estoy interesado en esta oferta.">
                                        <button type="submit" class="btn btn-outline-success">Postularme</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($esCreador && $esContratador): // If the logged-in user created this offer and is a contractor ?>
                                    <a href="detalle_oferta.php?id=<?= $oferta['id_oferta'] ?>" class="btn btn-outline-primary">Ver Postulados</a>
                                    <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#modalEliminarOferta<?= $oferta['id_oferta'] ?>">Eliminar</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal fade" id="modalEliminarOferta<?= $oferta['id_oferta'] ?>" tabindex="-1" aria-labelledby="modalEliminarOfertaLabel<?= $oferta['id_oferta'] ?>" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <form method="POST" action="eliminar_oferta.php">
                                <input type="hidden" name="id_oferta" value="<?= $oferta['id_oferta'] ?>">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="modalEliminarOfertaLabel<?= $oferta['id_oferta'] ?>">¿Eliminar esta oferta?</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                </div>
                                <div class="modal-body">
                                    ¿Estás seguro de que deseas eliminar esta oferta? Esta acción no se puede deshacer.
                                </div>
                                <div class="modal-footer">
                                    <button type="submit" class="btn btn-danger">Sí, eliminar</button>
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="modalCrearOferta" tabindex="-1" aria-labelledby="modalCrearOfertaLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"> <div class="modal-content">
            <form method="POST" action="crear_oferta.php" id="formCrearOferta">
                <input type="hidden" name="crear_oferta" value="1">
                <div class="modal-header">
                    <h5 class="modal-title">Crear Nueva Oferta de Empleo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" style="max-height: 70vh; overflow-y: auto;"> <div class="mb-3">
                        <label class="form-label">Título:</label>
                        <input type="text" name="titulo" class="form-control" required minlength="5" maxlength="255">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción:</label>
                        <textarea name="descripcion" class="form-control" required minlength="20" style="min-height: 100px;"></textarea>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Presupuesto Mínimo:</label>
                            <input type="number" name="presupuesto_min" class="form-control" required min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Presupuesto Máximo:</label>
                            <input type="number" name="presupuesto_max" class="form-control" required min="0">
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Ubicación:</label>
                            <input type="text" name="ubicacion" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Modalidad:</label>
                            <select name="modalidad" class="form-control" required>
                                <option value="Presencial">Presencial</option>
                                <option value="Remoto">Remoto</option>
                                <option value="Híbrido">Híbrido</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Fecha de Cierre:</label>
                        <input type="date" name="fecha_cierre" class="form-control" required min="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Requisitos:</label>
                        <textarea name="requisitos" class="form-control" required style="min-height: 100px;"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Límite de Postulantes (0 para ilimitado):</label>
                        <input type="number" name="limite_postulantes" class="form-control" min="0" value="0">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Publicar Oferta</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Validación adicional del formulario de creación
document.getElementById('formCrearOferta')?.addEventListener('submit', function(e) {
    const presupuestoMin = parseFloat(this.elements['presupuesto_min'].value);
    const presupuestoMax = parseFloat(this.elements['presupuesto_max'].value);
    
    if (presupuestoMin > presupuestoMax) {
        alert('El presupuesto mínimo no puede ser mayor que el máximo');
        e.preventDefault();
    }
    
    const fechaCierre = new Date(this.elements['fecha_cierre'].value);
    const hoy = new Date();
    hoy.setHours(0, 0, 0, 0);
    
    if (fechaCierre < hoy) {
        alert('La fecha de cierre no puede ser anterior a hoy');
        e.preventDefault();
    }
});
</script>
</body>
</html>