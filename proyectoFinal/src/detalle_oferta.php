<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: bienvenida.php");
    exit();
}

$link = getDbConnection();
$userId = $_SESSION["user_id"];
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$empresaId = $_SESSION['id_empresa'] ?? null;

$ofertaId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$ofertaId) {
    echo "<div class='alert alert-danger'>Oferta no especificada.</div>";
    exit();
}

// Obtener oferta
$sql = "SELECT O.*, E.nombre_empresa, O.id_creador_oferta
        FROM OFERTA_TRABAJO O
        JOIN EMPRESA E USING (id_empresa)
        WHERE O.id_oferta = ?";
$stmt = $link->prepare($sql);
$stmt->execute([$ofertaId]);
$oferta = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$oferta) {
    echo "<div class='alert alert-danger'>Oferta no encontrada.</div>";
    exit();
}

// Validar acceso
$esCreador = $userId == $oferta['id_creador_oferta'];
$esAdminEmpresa = in_array($rolEmpresa, [1, 2]);
if (!$esCreador && !$esAdminEmpresa) {
    echo "<div class='alert alert-danger'>No tienes permisos para ver esta oferta.</div>";
    exit();
}

// Obtener el ID del rol global para "TRABAJADOR"
$stmtRolTrabajador = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'TRABAJADOR'");
$stmtRolTrabajador->execute();
$ROL_GLOBAL_TRABAJADOR_ID = $stmtRolTrabajador->fetchColumn();

// Cambiar estado (Contratar/Rechazar)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['accion'], $_POST['id_postulante'])) {
    $accion = $_POST['accion'];
    $idPostulante = (int)$_POST['id_postulante'];
    
    if ($accion === 'Contratado' && isset($_POST['salario_contratado'], $_POST['horas_semanales_estandar'])) {
        $salario = (float)$_POST['salario_contratado'];
        $horasSemanales = (float)$_POST['horas_semanales_estandar'];

        // Validar que el salario esté dentro del rango de la oferta
        if ($salario < $oferta['presupuesto_min'] || $salario > $oferta['presupuesto_max']) {
            $_SESSION['error'] = "El salario debe estar entre $" . number_format($oferta['presupuesto_min'], 2) . 
                                " y $" . number_format($oferta['presupuesto_max'], 2);
            header("Location: detalle_oferta.php?id=$ofertaId");
            exit();
        }
        
        // Validar horas semanales
        if ($horasSemanales <= 0 || $horasSemanales > 168) { // 168 horas en una semana
            $_SESSION['error'] = "Las horas semanales deben ser un valor positivo y razonable.";
            header("Location: detalle_oferta.php?id=$ofertaId");
            exit();
        }

        // Actualizar estado en POSTULACION, salario en USUARIO y vincular a empresa
        $link->beginTransaction();
        try {
            // 1. Actualizar estado de postulación
            $stmt = $link->prepare("UPDATE POSTULACION SET estado_postulacion = ?, fecha_actualizacion = NOW() 
                                    WHERE id_oferta = ? AND id_usuario = ?");
            $stmt->execute([$accion, $ofertaId, $idPostulante]);
            
            // 2. Actualizar salario base del usuario
            $stmt = $link->prepare("UPDATE USUARIO SET salario_base = ? WHERE id = ?");
            $stmt->execute([$salario, $idPostulante]);
            
            // 3. Vincular usuario a la empresa (si no está ya vinculado) o actualizar horas semanales
            $stmt = $link->prepare("SELECT 1 FROM USUARIO_EMPRESA WHERE id_usuario = ? AND id_empresa = ?");
            $stmt->execute([$idPostulante, $oferta['id_empresa']]);
            if ($stmt->fetch()) {
                // Si ya está vinculado, actualizar solo las horas semanales estándar
                $stmt = $link->prepare("UPDATE USUARIO_EMPRESA SET horas_semanales_estandar = ? WHERE id_usuario = ? AND id_empresa = ?");
                $stmt->execute([$horasSemanales, $idPostulante, $oferta['id_empresa']]);
            } else {
                // Rol 3 = Empleado Interno (puedes ajustar según necesidades)
                $stmt = $link->prepare("INSERT INTO USUARIO_EMPRESA (id_usuario, id_empresa, id_rol_empresa, horas_semanales_estandar) 
                                        VALUES (?, ?, 3, ?)");
                $stmt->execute([$idPostulante, $oferta['id_empresa'], $horasSemanales]);
            }

            // 4. Actualizar el rol global del usuario a 'TRABAJADOR' (id_rol = 3)
            $stmtUpdateUserGlobalRole = $link->prepare("
                UPDATE USUARIO
                SET id_rol = ?
                WHERE id = ?
            ");
            $stmtUpdateUserGlobalRole->execute([$ROL_GLOBAL_TRABAJADOR_ID, $idPostulante]);

            // 5. Marcar el perfil de búsqueda de empleo como no disponible
            $stmtUpdateProfileAvailability = $link->prepare("
                UPDATE PERFIL_BUSQUEDA_EMPLEO
                SET esta_disponible = FALSE
                WHERE id_usuario = ?
            ");
            $stmtUpdateProfileAvailability->execute([$idPostulante]);
            
            $link->commit();
            $_SESSION['mensaje'] = "Usuario contratado con éxito. Salario actualizado, horas definidas, vinculado a la empresa y perfil de búsqueda oculto.";
        } catch (PDOException $e) {
            $link->rollBack();
            $_SESSION['error'] = "Error al actualizar: " . $e->getMessage();
        }
    } elseif ($accion === 'Rechazado') {
        // Para rechazo permanente, actualizamos el estado y marcamos el rechazo permanente
        $stmt = $link->prepare("UPDATE POSTULACION SET estado_postulacion = ?, rechazo_permanente = 1, fecha_actualizacion = NOW() 
                                WHERE id_oferta = ? AND id_usuario = ?");
        $stmt->execute([$accion, $ofertaId, $idPostulante]);
        
        // Opcional: Si quieres desvincular al usuario de la empresa (solo si estaba vinculado solo por esta oferta)
        // Esto sería más complejo y dependería de tu lógica de negocio
        
        $_SESSION['mensaje'] = "Usuario rechazado permanentemente.";
    }
    
    header("Location: detalle_oferta.php?id=$ofertaId");
    exit();
}

// Obtener postulantes
$sql = "SELECT U.id, U.nombre, U.email, U.foto_perfil, U.DNI, U.cargo, U.fecha_ingreso, U.ruta_hdv, U.salario_base,
                P.estado_postulacion, P.rechazo_permanente,
                UE.horas_semanales_estandar, -- Obtener las horas semanales estándar si ya está vinculado
                GROUP_CONCAT(DISTINCT H.nombre_habilidad ORDER BY H.nombre_habilidad SEPARATOR ', ') AS habilidades,
                GROUP_CONCAT(DISTINCT CONCAT(EL.titulo_puesto, ' en ', EL.empresa_nombre, ' (',
                                DATE_FORMAT(EL.fecha_inicio,'%Y-%m'), '–',
                                IF(EL.fecha_fin IS NULL,'Presente',DATE_FORMAT(EL.fecha_fin,'%Y-%m')), ')') SEPARATOR '||') AS experiencias,
                GROUP_CONCAT(DISTINCT CONCAT(ES.titulo_grado, ' en ', ES.institucion, ' (',
                                DATE_FORMAT(ES.fecha_inicio,'%Y-%m'), '–',
                                IF(ES.fecha_fin IS NULL,'Presente',DATE_FORMAT(ES.fecha_fin,'%Y-%m')), ')') SEPARATOR '||') AS estudios
        FROM POSTULACION P
        JOIN USUARIO U ON P.id_usuario = U.id
        LEFT JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario AND UE.id_empresa = ? -- Unir para obtener horas semanales de esta empresa
        LEFT JOIN USUARIO_HABILIDAD UH ON U.id = UH.id_usuario
        LEFT JOIN HABILIDAD H ON UH.id_habilidad = H.id_habilidad
        LEFT JOIN EXPERIENCIA_LABORAL EL ON U.id = EL.id_usuario
        LEFT JOIN ESTUDIO ES ON U.id = ES.id_usuario
        WHERE P.id_oferta = ?
        GROUP BY U.id, U.nombre, U.email, U.foto_perfil, U.DNI, U.cargo, U.fecha_ingreso, U.ruta_hdv, U.salario_base, 
                    P.estado_postulacion, P.rechazo_permanente, UE.horas_semanales_estandar";
$stmt = $link->prepare($sql);
$stmt->execute([$oferta['id_empresa'], $ofertaId]); // Pasar id_empresa para la unión
$postulantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Detalle Oferta – <?= htmlspecialchars($oferta['titulo_oferta'] ?? '') ?> - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>styles/dashboard_styles.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>styles/navbar_styles.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .salario-actual {
            background-color: #e7f5ff;
            padding: 5px 10px;
            border-radius: 4px;
            font-weight: bold;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <?php if (isset($_SESSION['mensaje'])): ?>
        <div class="alert alert-success"><?= $_SESSION['mensaje'] ?></div>
        <?php unset($_SESSION['mensaje']); ?>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><?= $_SESSION['error'] ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <h2><?= htmlspecialchars($oferta['titulo_oferta'] ?? '') ?></h2>
    <p><strong>Empresa:</strong> <?= htmlspecialchars($oferta['nombre_empresa'] ?? '') ?></p>
    <p><strong>Rango salarial:</strong> 
        <?php if (isset($oferta['presupuesto_min']) && isset($oferta['presupuesto_max'])): ?>
            $<?= number_format($oferta['presupuesto_min'], 2) ?> – $<?= number_format($oferta['presupuesto_max'], 2) ?>
        <?php else: ?>
            No especificado
        <?php endif; ?>
    </p>
    <p><strong>Ubicación/Modalidad:</strong> 
        <?= htmlspecialchars($oferta['ubicacion'] ?? 'No especificada') ?> / <?= htmlspecialchars($oferta['modalidad'] ?? 'No especificada') ?>
    </p>
    <p><strong>Descripción:</strong> <?= nl2br(htmlspecialchars($oferta['descripcion_oferta'] ?? '')) ?></p>
    <p><strong>Requisitos:</strong> <?= nl2br(htmlspecialchars($oferta['requisitos'] ?? '')) ?></p>

    <hr>
    <h3>Postulantes (<?= count($postulantes) ?>)</h3>

    <?php if (empty($postulantes)): ?>
        <div class="alert alert-info">No hay candidatos aún.</div>
    <?php else: ?>
        <?php foreach ($postulantes as $u): ?>
            <div class="card mb-3">
                <div class="row g-0">
                    <div class="col-md-2">
                        <?php
                        $img = BASE_URL . 'images/default-profile.jpg';
                        if (!empty($u['foto_perfil']) && file_exists(ROOT_PATH . 'uploads/profile_pictures/' . basename($u['foto_perfil']))) {
                            $img = BASE_URL . 'uploads/profile_pictures/' . basename($u['foto_perfil']);
                        }
                        ?>
                        <img src="<?= htmlspecialchars($img) ?>" class="img-fluid rounded-start" alt="Foto de perfil" style="height: 100%; object-fit: cover;">
                    </div>
                    <div class="col-md-10">
                        <div class="card-body">
                            <h5 class="card-title"><?= htmlspecialchars($u['nombre'] ?? '') ?> – <?= htmlspecialchars($u['cargo'] ?? 'Sin cargo especificado') ?></h5>
                            <p><strong>Email:</strong> <?= htmlspecialchars($u['email'] ?? '') ?> | <strong>DNI:</strong> <?= htmlspecialchars($u['DNI'] ?? '') ?></p>
                            
                            <?php if (!empty($u['salario_base'])): ?>
                                <p><strong>Salario actual:</strong> <span class="salario-actual">$<?= number_format($u['salario_base'], 2) ?></span></p>
                            <?php endif; ?>
                            
                            <?php if (!empty($u['horas_semanales_estandar'])): ?>
                                <p><strong>Horas Semanales Estándar:</strong> <?= htmlspecialchars($u['horas_semanales_estandar']) ?></p>
                            <?php endif; ?>

                            <?php if (!empty($u['fecha_ingreso'])): ?>
                                <p><strong>Ingreso:</strong> <?= date("Y-m", strtotime($u['fecha_ingreso'])) ?></p>
                            <?php endif; ?>

                            <?php if (!empty($u['habilidades'])): ?>
                                <p><strong>Habilidades:</strong> <?= htmlspecialchars($u['habilidades']) ?></p>
                            <?php endif; ?>

                            <?php if (!empty($u['experiencias'])):
                                $exps = explode('||', $u['experiencias']); ?>
                                <p><strong>Experiencia laboral:</strong>
                                <?php foreach ($exps as $exp): ?>
                                    <br>– <?= htmlspecialchars($exp) ?>
                                <?php endforeach; ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($u['estudios'])):
                                $ests = explode('||', $u['estudios']); ?>
                                <p><strong>Estudios:</strong>
                                <?php foreach ($ests as $est): ?>
                                    <br>– <?= htmlspecialchars($est) ?>
                                <?php endforeach; ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($u['ruta_hdv'])): ?>
                                <p><strong>CV:</strong>
                                    <a href="<?= BASE_URL . 'uploads/cvs/' . basename($u['ruta_hdv']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                        <i class="fas fa-file-pdf"></i> Ver / Descargar
                                    </a>
                                </p>
                            <?php endif; ?>

                            <div class="d-flex gap-2 mt-3">
                                <a href="chat_oferta.php?id_oferta=<?= $ofertaId ?>" class="btn btn-primary btn-sm">
                                    <i class="fas fa-comments"></i> Chat de la Oferta
                                </a>

                                <?php if ($esCreador): ?>
                                    <a href="chat_oferta.php?id_oferta=<?= $ofertaId ?>&id_usuario_privado=<?= $u['id'] ?>&tipo_chat=privado" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-comment-dots"></i> Chat Privado con Postulante
                                    </a>
                                <?php endif; ?>

                                <?php if (($u['estado_postulacion'] ?? '') != 'Contratado'): ?>
                                    <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalContratar<?= $u['id'] ?>">
                                        <i class="fas fa-user-check"></i> Contratar
                                    </button>

                                    <div class="modal fade" id="modalContratar<?= $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <form method="POST">
                                                <input type="hidden" name="id_postulante" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="accion" value="Contratado">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Contratar postulante</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p>¿Confirmas que deseas contratar a <strong><?= htmlspecialchars($u['nombre'] ?? '') ?></strong>?</p>
                                                        
                                                        <div class="mb-3">
                                                            <label for="salario<?= $u['id'] ?>" class="form-label">Salario acordado:</label>
                                                            <div class="input-group">
                                                                <span class="input-group-text">$</span>
                                                                <input type="number" step="0.01" class="form-control" id="salario<?= $u['id'] ?>" 
                                                                        name="salario_contratado" required
                                                                        min="<?= $oferta['presupuesto_min'] ?>" 
                                                                        max="<?= $oferta['presupuesto_max'] ?>"
                                                                        placeholder="Ej: <?= number_format($oferta['presupuesto_min'], 2) ?>"
                                                                        value="<?= !empty($u['salario_base']) ? number_format($u['salario_base'], 2, '.', '') : '' ?>">
                                                            </div>
                                                            <div class="form-text">
                                                                Rango permitido: $<?= number_format($oferta['presupuesto_min'], 2) ?> 
                                                                - $<?= number_format($oferta['presupuesto_max'], 2) ?>
                                                            </div>
                                                        </div>

                                                        <div class="mb-3">
                                                            <label for="horas_semanales<?= $u['id'] ?>" class="form-label">Horas Semanales Estándar:</label>
                                                            <input type="number" step="0.01" class="form-control" id="horas_semanales<?= $u['id'] ?>"
                                                                    name="horas_semanales_estandar" required min="1" max="168"
                                                                    value="<?= !empty($u['horas_semanales_estandar']) ? htmlspecialchars($u['horas_semanales_estandar']) : 40 ?>">
                                                            <div class="form-text">
                                                                Define las horas que el empleado trabajará semanalmente (ej. 40).
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-success">Confirmar Contrato</button>
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                <?php endif; ?>

                                <?php if (($u['estado_postulacion'] ?? '') != 'Rechazado'): ?>
                                    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalRechazar<?= $u['id'] ?>">
                                        <i class="fas fa-user-times"></i> Rechazar
                                    </button>

                                    <div class="modal fade" id="modalRechazar<?= $u['id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <form method="POST">
                                                <input type="hidden" name="id_postulante" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="accion" value="Rechazado">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Rechazar postulante</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p>¿Confirmas que deseas rechazar permanentemente a <strong><?= htmlspecialchars($u['nombre'] ?? '') ?></strong>?</p>
                                                        <div class="alert alert-warning">
                                                            <i class="fas fa-exclamation-triangle"></i> El usuario no podrá volver a postularse a esta oferta.
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="submit" class="btn btn-danger">Rechazar Permanentemente</button>
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Validación adicional del salario en el cliente
    document.addEventListener('DOMContentLoaded', function() {
        const forms = document.querySelectorAll('form');
        forms.forEach(form => {
            form.addEventListener('submit', function(e) {
                if (form.querySelector('input[name="accion"]')?.value === 'Contratado') {
                    const salarioInput = form.querySelector('input[name="salario_contratado"]');
                    const min = parseFloat(salarioInput.min);
                    const max = parseFloat(salarioInput.max);
                    const value = parseFloat(salarioInput.value);
                    
                    if (isNaN(value) || value < min || value > max) {
                        alert(`El salario debe estar entre $${min.toFixed(2)} y $${max.toFixed(2)}`);
                        e.preventDefault();
                        return false;
                    }

                    const horasSemanalesInput = form.querySelector('input[name="horas_semanales_estandar"]');
                    const horasValue = parseFloat(horasSemanalesInput.value);
                    if (isNaN(horasValue) || horasValue <= 0 || horasValue > 168) {
                        alert('Las horas semanales deben ser un valor positivo y razonable.');
                        e.preventDefault();
                        return false;
                    }
                }
                return true;
            });
        });
    });
</script>
</body>
</html>
