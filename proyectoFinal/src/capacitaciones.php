<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Validación de sesión
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: bienvenida.php");
    exit();
}

try {
    $link = getDbConnection();
    
    if (!$link) {
        throw new Exception("No se pudo establecer conexión con la base de datos");
    }

    $userId = $_SESSION["user_id"];
    $rolGlobal = $_SESSION['id_rol'] ?? null;
    $rolEmpresa = $_SESSION['id_rol_empresa'] ?? null; // Rol en la empresa actual, si aplica

    // Determinar si el usuario tiene permiso para crear capacitaciones
    // (ADMINISTRADOR global, o Administrador/Contratador de empresa)
    $puedeCrearCapacitacion = ($rolGlobal == 1 || in_array($rolEmpresa, [1, 2]));

    $mensaje = '';
    $tipoMensaje = 'info';

    // Cargar mensajes de sesión
    if (isset($_SESSION['mensaje_capacitacion'])) {
        $mensaje = $_SESSION['mensaje_capacitacion'];
        $tipoMensaje = $_SESSION['tipo_mensaje_capacitacion'] ?? 'success';
        unset($_SESSION['mensaje_capacitacion']);
        unset($_SESSION['tipo_mensaje_capacitacion']);
    }

    $capacitaciones = [];

    // Consulta para obtener todas las capacitaciones disponibles
    // Se añade la condición para mostrar solo capacitaciones cuya fecha de fin no ha pasado
    try {
        $sql = "SELECT id, nombre_capacitacion, descripcion, fecha_inicio, fecha_fin, costo, creador_id 
                FROM CAPACITACION 
                WHERE fecha_fin >= CURDATE() -- Solo capacitaciones que no han terminado
                ORDER BY fecha_inicio DESC";
        $stmt = $link->query($sql);
        
        if (!$stmt) {
            throw new Exception("Error en la consulta de capacitaciones: " . implode(" - ", $link->errorInfo()));
        }

        $capacitaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Formatear fechas y asegurar datos
        foreach ($capacitaciones as &$cap) {
            $cap['nombre_capacitacion'] = htmlspecialchars($cap['nombre_capacitacion'] ?? 'Sin nombre');
            $cap['descripcion'] = htmlspecialchars($cap['descripcion'] ?? 'Descripción no disponible');
            $cap['fecha_inicio_fmt'] = (new DateTime($cap['fecha_inicio']))->format('d/m/Y');
            $cap['fecha_fin_fmt'] = (new DateTime($cap['fecha_fin']))->format('d/m/Y');
            $cap['costo_fmt'] = number_format($cap['costo'], 2) . ' USD'; // Asumiendo USD
        }
        unset($cap); // Romper la referencia

    } catch (PDOException $e) {
        error_log("Error PDO al cargar capacitaciones: " . $e->getMessage());
        $mensaje = "Error al cargar las capacitaciones. Por favor intenta más tarde.";
        $tipoMensaje = 'danger';
    } catch (Exception $e) {
        error_log("Error general al cargar capacitaciones: " . $e->getMessage());
        $mensaje = "Ocurrió un problema al cargar la información de capacitaciones.";
        $tipoMensaje = 'danger';
    }

} catch (Exception $e) {
    error_log("Error crítico en capacitaciones.php: " . $e->getMessage());
    $mensaje = "Error del sistema. Contacta al administrador.";
    $tipoMensaje = 'danger';
    $capacitaciones = [];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Capacitaciones - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL) ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h2 class="mb-4">Capacitaciones Disponibles</h2>

    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <?php if ($puedeCrearCapacitacion): ?>
        <div class="mb-4 text-end">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrearCapacitacion">+ Nueva Capacitación</button>
        </div>
    <?php endif; ?>

    <div class="row">
        <?php if (empty($capacitaciones)): ?>
            <div class="col-12">
                <div class="alert alert-warning">No hay capacitaciones disponibles en este momento.</div>
            </div>
        <?php else: ?>
            <?php foreach ($capacitaciones as $capacitacion): ?>
                <?php
                // Verificar si el usuario ya está inscrito en esta capacitación
                $yaInscrito = false;
                $estadoInscripcion = '';
                try {
                    $stmt_inscripcion = $link->prepare("SELECT estado_inscripcion FROM INSCRIPCION WHERE id_usuario = ? AND id_capacitacion = ?");
                    $stmt_inscripcion->execute([$userId, $capacitacion['id']]);
                    $estadoInscripcion = $stmt_inscripcion->fetchColumn();
                    $yaInscrito = !empty($estadoInscripcion);
                } catch (PDOException $e) {
                    error_log("Error al verificar inscripción: " . $e->getMessage());
                }

                // Determinar si el usuario actual puede ver los inscritos o eliminar la capacitación
                // Creador de la capacitación, o ADMINISTRADOR global, o Administrador de Empresa
                $puedeGestionarCapacitacion = ($capacitacion['creador_id'] == $userId || $rolGlobal == 1 || $rolEmpresa == 1);
                ?>
                <div class="col-md-6 mb-4">
                    <div class="card h-100">
                        <div class="card-body">
                            <h5 class="card-title"><?= $capacitacion['nombre_capacitacion'] ?></h5>
                            <p class="card-text"><?= $capacitacion['descripcion'] ?></p>
                            <p><strong>Fechas:</strong> <?= $capacitacion['fecha_inicio_fmt'] ?> - <?= $capacitacion['fecha_fin_fmt'] ?></p>
                            <p><strong>Costo:</strong> <?= $capacitacion['costo_fmt'] ?></p>

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <?php if ($yaInscrito): ?>
                                    <span class="badge bg-success">Inscrito</span>
                                    <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#modalCancelarInscripcion<?= $capacitacion['id'] ?>">
                                        Cancelar Inscripción
                                    </button>

                                    <!-- Modal Confirmación Cancelar Inscripción -->
                                    <div class="modal fade" id="modalCancelarInscripcion<?= $capacitacion['id'] ?>" tabindex="-1" aria-labelledby="modalCancelarInscripcionLabel<?= $capacitacion['id'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <form action="inscribir_capacitacion.php" method="POST">
                                                    <input type="hidden" name="id_capacitacion" value="<?= $capacitacion['id'] ?>">
                                                    <input type="hidden" name="accion" value="cancelar">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="modalCancelarInscripcionLabel<?= $capacitacion['id'] ?>">Cancelar Inscripción</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        ¿Estás seguro de que deseas cancelar tu inscripción a <strong><?= htmlspecialchars($capacitacion['nombre_capacitacion']) ?></strong>?
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-warning">Sí, cancelar</button>
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Volver</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>

                                <?php else: ?>
                                    <form action="inscribir_capacitacion.php" method="POST" class="d-inline">
                                        <input type="hidden" name="id_capacitacion" value="<?= $capacitacion['id'] ?>">
                                        <input type="hidden" name="accion" value="inscribir">
                                        <button type="submit" class="btn btn-outline-success">Inscribirme</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($puedeGestionarCapacitacion): ?>
                                    <button class="btn btn-info ver-inscritos-btn" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#modalVerInscritos" 
                                            data-id-capacitacion="<?= $capacitacion['id'] ?>"
                                            data-nombre-capacitacion="<?= $capacitacion['nombre_capacitacion'] ?>">
                                        Ver Inscritos
                                    </button>

                                    <button class="btn btn-danger" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#modalEliminarCapacitacion<?= $capacitacion['id'] ?>">
                                        Eliminar
                                    </button>

                                    <!-- Modal Confirmación Eliminar Capacitación -->
                                    <div class="modal fade" id="modalEliminarCapacitacion<?= $capacitacion['id'] ?>" tabindex="-1" aria-labelledby="modalEliminarCapacitacionLabel<?= $capacitacion['id'] ?>" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content">
                                                <form action="eliminar_capacitacion.php" method="POST">
                                                    <input type="hidden" name="id_capacitacion" value="<?= $capacitacion['id'] ?>">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="modalEliminarCapacitacionLabel<?= $capacitacion['id'] ?>">Eliminar Capacitación</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        ¿Estás seguro de que deseas eliminar la capacitación <strong><?= htmlspecialchars($capacitacion['nombre_capacitacion']) ?></strong>? Esta acción es irreversible.
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-danger">Sí, eliminar</button>
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Crear Capacitación (solo para usuarios con permiso) -->
<?php if ($puedeCrearCapacitacion): ?>
<div class="modal fade" id="modalCrearCapacitacion" tabindex="-1" aria-labelledby="modalCrearCapacitacionLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" action="crear_capacitacion.php" id="formCrearCapacitacion">
                <input type="hidden" name="crear_capacitacion" value="1">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCrearCapacitacionLabel">Crear Nueva Capacitación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                    <div class="mb-3">
                        <label class="form-label">Nombre de la Capacitación:</label>
                        <input type="text" name="nombre_capacitacion" class="form-control" required minlength="5" maxlength="100">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Descripción:</label>
                        <textarea name="descripcion" class="form-control" required minlength="20" style="min-height: 100px;"></textarea>
                    </div>
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Fecha de Inicio:</label>
                            <input type="date" name="fecha_inicio" class="form-control" required min="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Fecha de Fin:</label>
                            <input type="date" name="fecha_fin" class="form-control" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Costo (USD):</label>
                        <input type="number" name="costo" class="form-control" required min="0" step="0.01">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">Publicar Capacitación</button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Modal para ver inscritos en una capacitación -->
<div class="modal fade" id="modalVerInscritos" tabindex="-1" aria-labelledby="modalVerInscritosLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalVerInscritosLabel">Inscritos en <span id="nombreCapacitacionInscritos"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div id="listaInscritos">
                    <p class="text-center text-muted" id="loadingInscritos">Cargando inscritos...</p>
                    <ul class="list-group" id="ulInscritos">
                        <!-- Inscritos se añadirán aquí por JavaScript -->
                    </ul>
                    <p class="text-center text-muted" id="noInscritos" style="display: none;">No hay inscritos aún para esta capacitación.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Función para mostrar mensajes de error/éxito en la interfaz
function showMessage(message, type) {
    const alertContainer = document.querySelector('.container.mt-4');
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
    alertDiv.setAttribute('role', 'alert');
    alertDiv.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    `;
    alertContainer.prepend(alertDiv); // Añadir al principio del contenedor
}

// Validación adicional del formulario de creación de capacitación
document.getElementById('formCrearCapacitacion')?.addEventListener('submit', function(e) {
    const fechaInicio = new Date(this.elements['fecha_inicio'].value);
    const fechaFin = new Date(this.elements['fecha_fin'].value);
    const hoy = new Date();
    hoy.setHours(0, 0, 0, 0); // Establecer la hora a 0 para comparar solo la fecha

    if (fechaInicio < hoy) {
        showMessage('La fecha de inicio de la capacitación no puede ser anterior a hoy.', 'danger');
        e.preventDefault();
        return;
    }
    
    if (fechaFin < fechaInicio) {
        showMessage('La fecha de fin de la capacitación no puede ser anterior a la fecha de inicio.', 'danger');
        e.preventDefault();
        return;
    }
});

// Lógica para el modal de "Ver Inscritos"
document.addEventListener('DOMContentLoaded', function() {
    const modalVerInscritos = document.getElementById('modalVerInscritos');
    const nombreCapacitacionInscritos = document.getElementById('nombreCapacitacionInscritos');
    const ulInscritos = document.getElementById('ulInscritos');
    const loadingInscritos = document.getElementById('loadingInscritos');
    const noInscritos = document.getElementById('noInscritos');

    modalVerInscritos.addEventListener('show.bs.modal', function (event) {
        // Botón que activó el modal
        const button = event.relatedTarget; 
        const idCapacitacion = button.getAttribute('data-id-capacitacion');
        const nombreCapacitacion = button.getAttribute('data-nombre-capacitacion');

        nombreCapacitacionInscritos.textContent = nombreCapacitacion;
        ulInscritos.innerHTML = ''; // Limpiar lista anterior
        loadingInscritos.style.display = 'block'; // Mostrar cargando
        noInscritos.style.display = 'none'; // Ocultar mensaje de no inscritos

        // Realizar la llamada AJAX para obtener los inscritos
        fetch('obtener_inscritos_capacitacion.php?id_capacitacion=' + idCapacitacion)
            .then(response => {
                if (!response.ok) {
                    throw new Error('Error en la respuesta del servidor: ' + response.statusText);
                }
                return response.json();
            })
            .then(data => {
                loadingInscritos.style.display = 'none'; // Ocultar cargando
                if (data.success) {
                    if (data.inscritos.length > 0) {
                        data.inscritos.forEach(inscrito => {
                            const li = document.createElement('li');
                            li.className = 'list-group-item d-flex justify-content-between align-items-center';
                            li.innerHTML = `
                                <div>
                                    <strong>${inscrito.nombre}</strong> (${inscrito.email})
                                </div>
                                <span class="badge bg-primary rounded-pill">Inscrito desde: ${inscrito.fecha_inscripcion_fmt}</span>
                            `;
                            ulInscritos.appendChild(li);
                        });
                        ulInscritos.style.display = 'block';
                    } else {
                        noInscritos.style.display = 'block'; // Mostrar mensaje de no inscritos
                        ulInscritos.style.display = 'none';
                    }
                } else {
                    // Manejar el caso de error o falta de permiso desde el servidor
                    ulInscritos.innerHTML = `<li class="list-group-item text-danger">${data.message || 'No se pudo cargar la lista de inscritos.'}</li>`;
                    ulInscritos.style.display = 'block';
                }
            })
            .catch(error => {
                console.error('Error al obtener inscritos:', error);
                loadingInscritos.style.display = 'none';
                ulInscritos.innerHTML = `<li class="list-group-item text-danger">Error al cargar los inscritos: ${error.message}.</li>`;
                ulInscritos.style.display = 'block';
            });
    });
});
</script>
</body>
</html>
