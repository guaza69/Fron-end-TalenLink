<?php
require_once 'configuraciónInicial.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Validación de sesión y permisos
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true || !in_array($_SESSION['id_rol_empresa'] ?? null, [1, 2])) {
    $_SESSION['error'] = "Acceso no autorizado. Necesitas permisos de empresa para publicar una oferta.";
    header("Location: bienvenida.php");
    exit();
}

$link = getDbConnection();
$error = '';
$mensaje = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        // Obtener y validar datos
        $titulo = trim($_POST['titulo_oferta'] ?? '');
        $descripcion = trim($_POST['descripcion_oferta'] ?? '');
        $min = floatval($_POST['presupuesto_min'] ?? 0);
        $max = floatval($_POST['presupuesto_max'] ?? 0);
        $ubicacion = trim($_POST['ubicacion'] ?? '');
        $modalidad = trim($_POST['modalidad'] ?? '');
        $fechaCierre = $_POST['fecha_cierre'] ?? '';
        $requisitos = trim($_POST['requisitos'] ?? '');
        $limite = intval($_POST['limite_participantes'] ?? 0);

        // Validaciones
        if (empty($titulo)) {
            throw new Exception("El título de la oferta es obligatorio.");
        }
        if (empty($descripcion)) {
            throw new Exception("La descripción es obligatoria.");
        }
        if ($min < 0 || $max < 0) {
            throw new Exception("Los salarios no pueden ser negativos.");
        }
        if ($min > $max) {
            throw new Exception("El salario mínimo no puede ser mayor al máximo.");
        }

        // Validar fecha
        $fechaObj = DateTime::createFromFormat('Y-m-d', $fechaCierre);
        if (!$fechaObj || $fechaObj->format('Y-m-d') !== $fechaCierre) {
            throw new Exception("Formato de fecha inválido.");
        }

        // Iniciar transacción
        $link->beginTransaction();

        // Insertar en la base de datos
        $stmt = $link->prepare("INSERT INTO OFERTA_TRABAJO 
            (id_empresa, id_creador_oferta, titulo_oferta, descripcion_oferta, 
             presupuesto_min, presupuesto_max, ubicacion, modalidad, 
             fecha_cierre, requisitos, estado_oferta, limite_participantes) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Abierta', ?)");
        
        $stmt->execute([
            $_SESSION['id_empresa'],
            $_SESSION['user_id'],
            $titulo,
            $descripcion,
            $min,
            $max,
            $ubicacion,
            $modalidad,
            $fechaCierre,
            $requisitos,
            $limite
        ]);

        if ($stmt->rowCount() > 0) { 
            // --- INICIO: Lógica para insertar notificación de nueva oferta ---
            $stmtUsers = $link->prepare("SELECT id FROM USUARIO WHERE id_rol = 2"); 
            $stmtUsers->execute();
            $allUsers = $stmtUsers->fetchAll(PDO::FETCH_COLUMN);

            $notificationMessage = "¡Nueva oferta de empleo: " . htmlspecialchars($titulo) . "!";
            $notificationUrl = BASE_URL . "ofertas_empleo.php"; 

            foreach ($allUsers as $userIdToNotify) {
                $stmtInsertNotification = $link->prepare("
                    INSERT INTO NOTIFICACIONES (user_id, mensaje, tipo, icono, fecha_creacion, leida, url_redireccion)
                    VALUES (?, ?, ?, ?, NOW(), 0, ?)
                ");
                $stmtInsertNotification->execute([
                    $userIdToNotify,
                    $notificationMessage,
                    'success', 
                    'fas fa-briefcase', 
                    $notificationUrl
                ]);
            }
            // --- FIN: Lógica ---

            $link->commit(); // Confirmar la transacción
            $_SESSION['mensaje'] = "Oferta '$titulo' publicada correctamente.";
            header("Location: " . BASE_URL . "ofertas_empleo.php");
            exit();

        } else {
            $link->rollBack(); 
            throw new Exception("No se pudo publicar la oferta debido a un error del servidor.");
        }
    } catch (PDOException $e) {
        if ($link->inTransaction()) {
            $link->rollBack(); 
        }
        error_log("Error BD crear oferta: " . $e->getMessage());
        $error = "Falla de red o de base de datos. Por favor intenta más tarde.";
    } catch (Exception $e) {
        if ($link->inTransaction()) {
            $link->rollBack(); 
        }
        $error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Publicar Oferta - TalentLink</title>
    
    <!-- Fuentes modernas Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <!-- Estilos Premium -->
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/dashboard_styles.css">
    
    <style>
        .form-grid-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .cover-photo-area {
            height: 120px;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border-radius: 12px 12px 0 0;
            position: relative;
        }

        .job-icon-wrapper {
            position: relative;
            width: 90px;
            height: 90px;
            margin: -45px auto 20px auto;
            background: white;
            border-radius: 50%;
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid white;
            z-index: 10;
            color: var(--primary-color);
        }

        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid var(--border-color);
            padding: 12px 16px;
            font-size: 0.95rem;
            color: var(--text-main);
            background-color: #f8fafc;
            transition: all 0.3s ease;
        }

        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 4px rgba(0, 166, 128, 0.1);
        }

        .form-label {
            font-weight: 600;
            color: var(--text-main);
            font-size: 0.9rem;
            margin-bottom: 8px;
        }

        .alert-custom {
            border-radius: 12px;
            border: none;
        }

        .sidebar-tips {
            background-color: var(--secondary-color);
            border-left: 4px solid var(--primary-color);
            padding: 15px 20px;
            border-radius: 0 8px 8px 0;
            font-size: 0.85rem;
            color: var(--text-muted);
            margin-bottom: 2rem;
        }
        .sidebar-tips h6 {
            color: var(--text-main);
            font-weight: 700;
            margin-bottom: 5px;
        }
        .sidebar-tips ul {
            padding-left: 15px;
            margin-bottom: 0;
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container mt-5 mb-5 form-grid-container">
    
    <div class="d-flex justify-content-between align-items-center mb-4 text-center d-block">
        <h1 class="dash-title">Publicar Oferta de Empleo</h1>
        <p class="dash-subtitle mb-0">Encuentra al candidato perfecto para tu equipo.</p>
    </div>

    <!-- Alertas -->
    <?php if (!empty($_SESSION['mensaje'])): ?>
        <div class="alert alert-success alert-custom alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($_SESSION['mensaje']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
        <?php unset($_SESSION['mensaje']); ?>
    <?php endif; ?>
    
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-custom alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <div class="dash-card p-0 overflow-hidden">
        <!-- Portada Oscura -->
        <div class="cover-photo-area"></div>
        
        <form method="POST" action="" class="p-4 p-md-5 pt-0">
            
            <!-- Zona del Ícono Centrado -->
            <div class="job-icon-wrapper text-center">
                <i class="fas fa-briefcase fa-2x"></i>
            </div>

            <!-- Tips para reclutadores -->
            <div class="sidebar-tips">
                <h6><i class="fas fa-lightbulb text-warning me-1"></i> Mejores prácticas</h6>
                <ul>
                    <li>Sé claro con los requisitos fundamentales.</li>
                    <li>Incluye el presupuesto o al menos un rango competitivo.</li>
                    <li>Ofrece modalidades atractivas (Remoto/Híbrido) si tu empresa lo permite.</li>
                </ul>
            </div>

            <!-- Información General -->
            <h5 class="dash-card-title mb-4" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <i class="fas fa-file-alt text-muted"></i> Detalles Principales
            </h5>
            
            <div class="row g-4 mb-4">
                <div class="col-md-12">
                    <label class="form-label">Título de la Oferta <span class="text-danger">*</span></label>
                    <input type="text" name="titulo_oferta" class="form-control" placeholder="Ej. Desarrollador Frontend Senior (React)" required>
                </div>
                
                <div class="col-md-12">
                    <label class="form-label">Descripción Detallada <span class="text-danger">*</span></label>
                    <textarea name="descripcion_oferta" class="form-control" rows="5" placeholder="¿Cuáles serán las responsabilidades del puesto? ¿Qué ofrece la empresa?" required></textarea>
                </div>
                
                <div class="col-md-12">
                    <label class="form-label">Requisitos del Puesto <span class="text-danger">*</span></label>
                    <textarea name="requisitos" class="form-control" rows="4" placeholder="- Licenciatura en...&#10;- Mínimo 3 años de experiencia en...&#10;- Conocimientos sólidos con..." required></textarea>
                </div>
            </div>

            <!-- Compensación y Condiciones -->
            <h5 class="dash-card-title mb-4 mt-5" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <i class="fas fa-hand-holding-usd text-muted"></i> Compensación y Logística
            </h5>
            
            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <label class="form-label">Salario Mínimo ($)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-dollar-sign text-muted"></i></span>
                        <input type="number" name="presupuesto_min" step="0.01" min="0" class="form-control border-start-0" placeholder="Ej. 1500" required style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Salario Máximo ($)</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-dollar-sign text-muted"></i></span>
                        <input type="number" name="presupuesto_max" step="0.01" min="0" class="form-control border-start-0" placeholder="Ej. 2500" required style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Modalidad de Trabajo <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-laptop-house text-muted"></i></span>
                        <select name="modalidad" class="form-select border-start-0" required style="border-radius: 0 8px 8px 0;">
                            <option value="" disabled selected>Seleccione modalidad...</option>
                            <option value="Presencial">Presencial (Oficina pura)</option>
                            <option value="Remoto">100% Remoto</option>
                            <option value="Híbrido">Híbrido (Algunos días en oficina)</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Ubicación Física</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-map-marker-alt text-muted"></i></span>
                        <input type="text" name="ubicacion" class="form-control border-start-0" placeholder="Ej. Bogotá, Colombia" required style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Fecha Límite de Postulación <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-calendar-alt text-muted"></i></span>
                        <input type="date" name="fecha_cierre" class="form-control border-start-0" required style="border-radius: 0 8px 8px 0;" min="<?= date('Y-m-d') ?>">
                    </div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Cupo Límite de Postulantes</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-users text-muted"></i></span>
                        <input type="number" name="limite_participantes" min="1" class="form-control border-start-0" placeholder="Ej. 50" required style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
            </div>

            <!-- Acciones -->
            <div class="d-flex justify-content-end gap-3 mt-5 pt-3" style="border-top: 1px solid var(--border-color);">
                <a href="<?= BASE_URL ?>ofertas_empleo.php" class="btn btn-outline-dash" style="color: var(--text-muted);">Cancelar</a>
                <button type="submit" class="btn-dash-primary px-5"><i class="fas fa-paper-plane me-2"></i> Publicar Oferta</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
