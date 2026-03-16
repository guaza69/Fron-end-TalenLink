<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Validación de sesión
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$userRoleGlobal = $_SESSION["id_rol"] ?? 2;
$userRolEmpresa = $_SESSION["id_rol_empresa"] ?? null;

$link = getDbConnection();
$historialDesempeno = [];
$nominas = [];
$mensaje = '';
$tipoMensaje = 'info';

// Cargar mensajes de sesión
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    $tipoMensaje = $_SESSION['tipo_mensaje'] ?? 'success';
    unset($_SESSION['mensaje']);
    unset($_SESSION['tipo_mensaje']);
}

// Determinar la pestaña activa desde la URL
$activeTab = $_GET['tab'] ?? 'desempeno'; // Default to 'desempeno'

// Configuración de paginación para historial de desempeño
$limitDesempeno = 5; // Número de elementos por página
$pageDesempeno = isset($_GET['page_desempeno']) ? (int)$_GET['page_desempeno'] : 1;
if ($pageDesempeno < 1) $pageDesempeno = 1;
$offsetDesempeno = ($pageDesempeno - 1) * $limitDesempeno;

// Configuración de paginación para nóminas
$limitNominas = 5; // Número de nóminas por página
$pageNominas = isset($_GET['page_nominas']) ? (int)$_GET['page_nominas'] : 1;
if ($pageNominas < 1) $pageNominas = 1;
$offsetNominas = ($pageNominas - 1) * $limitNominas;

// Filtros de fecha para nóminas
$fechaInicioFiltro = $_GET['fecha_inicio_filtro'] ?? '';
$fechaFinFiltro = $_GET['fecha_fin_filtro'] ?? '';

try {
    // Obtener el total de evaluaciones de desempeño para paginación
    $stmt_count_desempeno = $link->prepare("SELECT COUNT(*) AS total FROM SEGUIMIENTO_DESEMPEÑO WHERE id_usuario = ?");
    $stmt_count_desempeno->execute([$userId]);
    $totalDesempeno = $stmt_count_desempeno->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPagesDesempeno = ceil($totalDesempeno / $limitDesempeno);

    // Obtener historial de desempeño con paginación
    $stmt_desempeno = $link->prepare("
        SELECT
            SD.fecha_evaluacion, SD.tipo_evaluacion, SD.puntuacion, SD.comentarios, SD.objetivos_logrados,
            U_EVAL.nombre AS nombre_evaluador
        FROM SEGUIMIENTO_DESEMPEÑO SD
        LEFT JOIN USUARIO U_EVAL ON SD.evaluador_id = U_EVAL.id
        WHERE SD.id_usuario = ?
        ORDER BY SD.fecha_evaluacion DESC
        LIMIT ? OFFSET ?
    ");
    $stmt_desempeno->bindValue(1, $userId, PDO::PARAM_INT);
    $stmt_desempeno->bindValue(2, $limitDesempeno, PDO::PARAM_INT);
    $stmt_desempeno->bindValue(3, $offsetDesempeno, PDO::PARAM_INT);
    $stmt_desempeno->execute();
    $historialDesempeno = $stmt_desempeno->fetchAll(PDO::FETCH_ASSOC);

    // Construir la consulta de nóminas con filtros de fecha
    $sqlNominas = "
        SELECT
            N.id, N.horas_trabajadas, N.horas_extras, N.salario_bruto, N.deducciones, N.bonificaciones, N.salario_neto,
            N.fecha_generacion, N.fecha_inicio_periodo, N.fecha_fin_periodo,
            U.salario_base, UE.horas_semanales_estandar, E.nombre_empresa, U.nombre AS nombre_empleado, U.DNI, U.email
        FROM NOMINA N
        JOIN USUARIO U ON N.id_usuario = U.id
        JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario
        JOIN EMPRESA E ON UE.id_empresa = E.id_empresa
        WHERE N.id_usuario = ?
    ";
    $paramsNominas = [$userId];

    if (!empty($fechaInicioFiltro) && !empty($fechaFinFiltro)) {
        $sqlNominas .= " AND N.fecha_generacion BETWEEN ? AND ?";
        $paramsNominas[] = $fechaInicioFiltro;
        $paramsNominas[] = $fechaFinFiltro;
    } elseif (!empty($fechaInicioFiltro)) {
        $sqlNominas .= " AND N.fecha_generacion >= ?";
        $paramsNominas[] = $fechaInicioFiltro;
    } elseif (!empty($fechaFinFiltro)) {
        $sqlNominas .= " AND N.fecha_generacion <= ?";
        $paramsNominas[] = $fechaFinFiltro;
    }

    $sqlNominas .= " ORDER BY N.fecha_generacion DESC";

    // Obtener el total de nóminas para paginación con filtros
    $stmt_count_nominas = $link->prepare("SELECT COUNT(*) AS total FROM (" . $sqlNominas . ") AS subquery");
    $sqlCountParams = $paramsNominas;
    $stmt_count_nominas->execute($sqlCountParams);
    $totalNominas = $stmt_count_nominas->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPagesNominas = ceil($totalNominas / $limitNominas);

    // Obtener nóminas con paginación y filtros
    $sqlNominas .= " LIMIT ? OFFSET ?";
    $paramsNominas[] = $limitNominas;
    $paramsNominas[] = $offsetNominas;

    $stmt_nominas = $link->prepare($sqlNominas);
    $stmt_nominas->execute($paramsNominas);
    $nominas = $stmt_nominas->fetchAll(PDO::FETCH_ASSOC);

    // Recalcular valores para la vista
    foreach ($nominas as &$nomina) {
        $salarioBaseEmpleadoVista = $nomina['salario_base'];
        $horasSemanalesEstandarVista = $nomina['horas_semanales_estandar'];
        $horasMensualesEstandarVista = $horasSemanalesEstandarVista * 4;
        $valorHoraBaseVista = ($horasMensualesEstandarVista > 0) ? ($salarioBaseEmpleadoVista / $horasMensualesEstandarVista) : 0;

        $valorHorasExtrasVista = $nomina['horas_extras'] * $valorHoraBaseVista * 1.5;
        $nomina['valor_horas_extras'] = $valorHorasExtrasVista;

        $salarioBaseCalculadoVista = $salarioBaseEmpleadoVista;
        if ($nomina['horas_trabajadas'] < $horasMensualesEstandarVista) {
            $salarioBaseCalculadoVista = $nomina['horas_trabajadas'] * $valorHoraBaseVista;
        }
        $nomina['salario_base_calculado'] = $salarioBaseCalculadoVista;
    }
    unset($nomina);

} catch (PDOException $e) {
    error_log("Error al cargar historial o nóminas: " . $e->getMessage());
    $mensaje = "Error al cargar tu historial y nóminas. Inténtalo de nuevo más tarde.";
    $tipoMensaje = 'danger';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mi Historial - TalentLink</title>
    
    <!-- Fuentes modernas Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <!-- Estilos Personalizados del Dashboard -->
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/dashboard_styles.css"> 

    <style>
        /* Ajustes específicos de "Historial" respetando el estilo Dashboard Premium */
        
        /* Pestañas (Tabs) Estilo Moderno */
        .nav-tabs.custom-tabs {
            border-bottom: 2px solid var(--border-color);
            margin-bottom: 2rem;
            gap: 15px;
        }
        .nav-tabs.custom-tabs .nav-link {
            border: none;
            color: var(--text-muted);
            font-weight: 600;
            padding: 12px 20px;
            background: transparent;
            border-bottom: 3px solid transparent;
            transition: all 0.3s ease;
        }
        .nav-tabs.custom-tabs .nav-link:hover {
            color: var(--primary-color);
            background-color: var(--secondary-color);
            border-radius: 8px 8px 0 0;
        }
        .nav-tabs.custom-tabs .nav-link.active {
            color: var(--primary-color);
            border-bottom: 3px solid var(--primary-color);
        }

        /* Estilos de Elementos de Lista (Desempeño & Nóminas) */
        .modern-list-item {
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 20px;
            background: #ffffff;
            margin-bottom: 15px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .modern-list-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.04);
        }
        
        .score-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 45px; height: 45px;
            border-radius: 50%;
            background-color: var(--accent-blue-light);
            color: var(--accent-blue-text);
            font-weight: 700;
            font-size: 1.1rem;
        }

        .score-badge.high { background-color: #dcfce7; color: #166534; }
        .score-badge.medium { background-color: var(--accent-yellow-light); color: var(--accent-yellow-text); }
        .score-badge.low { background-color: #fee2e2; color: #991b1b; }

        .salary-info-box {
            background-color: var(--secondary-color);
            padding: 15px;
            border-radius: 8px;
            margin-top: 15px;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
        }
        .salary-info-box div {
            font-size: 0.85rem;
            color: var(--text-muted);
        }
        .salary-info-box div span {
            display: block;
            font-weight: 600;
            color: var(--text-main);
            font-size: 0.95rem;
        }
        .salary-total {
            grid-column: 1 / -1;
            border-top: 1px dashed #cbd5e1;
            padding-top: 10px;
            margin-top: 5px;
            text-align: right;
        }
        .salary-total span {
            color: var(--primary-color) !important;
            font-size: 1.25rem !important;
            font-weight: 700 !important;
        }

        /* Filtros Modernos */
        .filter-container {
            background-color: #ffffff;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid var(--border-color);
            margin-bottom: 1.5rem;
        }
        .form-control {
            border-radius: 8px;
            border: 1px solid var(--border-color);
            padding: 10px 15px;
            font-size: 0.95rem;
        }
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 166, 128, 0.15);
        }

        /* Botón secundario outline moderno */
        .btn-outline-dash {
            border: 1px solid var(--border-color);
            color: var(--text-main);
            background: white;
            padding: 10px 24px;
            border-radius: 6px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .btn-outline-dash:hover {
            background: var(--secondary-color);
            border-color: #cbd5e1;
        }

        /* Paginación */
        .pagination .page-link {
            color: var(--text-main);
            border-color: var(--border-color);
            margin: 0 3px;
            border-radius: 6px;
        }
        .pagination .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }

        /* Impresión (No tocar estilos genéricos) */
        .printable-nomina { display: none; }
        @media print {
            body > *:not(.printable-nomina) { display: none !important; }
            .printable-nomina {
                display: block !important;
                position: absolute; left: 0; top: 0;
                width: 100%; height: auto;
                background: white; padding: 20px;
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            }
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container mt-5 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="dash-title">Mi Historial</h1>
            <p class="dash-subtitle mb-0">Revisa tu desempeño y gestiona tus nóminas emitidas.</p>
        </div>
    </div>

    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?> alert-dismissible fade show" role="alert" style="border-radius: 12px;">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <!-- Pestañas (Tabs) -->
    <ul class="nav nav-tabs custom-tabs" id="myTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= ($activeTab == 'desempeno') ? 'active' : '' ?>" id="desempeno-tab" data-bs-toggle="tab" data-bs-target="#desempeno" type="button" role="tab" aria-controls="desempeno" aria-selected="<?= ($activeTab == 'desempeno') ? 'true' : 'false' ?>">
                <i class="fas fa-star me-2"></i>Historial de Desempeño
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= ($activeTab == 'nominas') ? 'active' : '' ?>" id="nominas-tab" data-bs-toggle="tab" data-bs-target="#nominas" type="button" role="tab" aria-controls="nominas" aria-selected="<?= ($activeTab == 'nominas') ? 'true' : 'false' ?>">
                <i class="fas fa-file-invoice-dollar me-2"></i>Mis Nóminas
            </button>
        </li>
    </ul>

    <!-- Contenido Pestañas -->
    <div class="tab-content" id="myTabContent">
        
        <!-- PESTAÑA: DESEMPEÑO -->
        <div class="tab-pane fade <?= ($activeTab == 'desempeno') ? 'show active' : '' ?>" id="desempeno" role="tabpanel" aria-labelledby="desempeno-tab">
            <div class="dash-card">
                <div class="dash-card-header">
                    <h5 class="dash-card-title"><i class="fas fa-chart-bar text-muted"></i> Evaluaciones Recientes</h5>
                </div>
                
                <?php if (empty($historialDesempeno)): ?>
                    <div class="empty-state">
                        <div class="circle-icon d-flex align-items-center justify-content-center">
                            <i class="fas fa-clipboard-list fa-lg text-muted"></i>
                        </div>
                        <p>No se ha registrado ningún historial de desempeño aún.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($historialDesempeno as $desempeno): 
                            $pts = (float)$desempeno['puntuacion'];
                            $scoreClass = 'medium';
                            if ($pts >= 4.0) $scoreClass = 'high';
                            elseif ($pts < 3.0) $scoreClass = 'low';
                        ?>
                            <div class="modern-list-item d-flex gap-4 align-items-start">
                                <!-- Badge de puntuación izquierdo -->
                                <div class="score-badge <?= $scoreClass ?>">
                                    <?= number_format($pts, 1) ?>
                                </div>
                                
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h5 class="mb-0 text-dark fw-bold"><?= htmlspecialchars($desempeno['tipo_evaluacion'] ?? 'Evaluación') ?></h5>
                                        <span class="badge bg-light text-dark border"><i class="far fa-calendar-alt me-1"></i> <?= (new DateTime($desempeno['fecha_evaluacion']))->format('d/m/Y') ?></span>
                                    </div>
                                    
                                    <?php if (!empty($desempeno['nombre_evaluador'])): ?>
                                        <p class="text-muted mb-2" style="font-size: 0.85rem;">
                                            <i class="fas fa-user-check me-1"></i> Evaluado por: <?= htmlspecialchars($desempeno['nombre_evaluador']) ?>
                                        </p>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($desempeno['comentarios'])): ?>
                                        <div class="mt-3 p-3 rounded" style="background-color: #f8fafc; border-left: 3px solid var(--border-color);">
                                            <strong class="text-dark d-block mb-1" style="font-size: 0.85rem;">Comentarios:</strong>
                                            <p class="mb-0 text-muted" style="font-size: 0.9rem;"><?= nl2br(htmlspecialchars($desempeno['comentarios'])) ?></p>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php if (!empty($desempeno['objetivos_logrados'])): ?>
                                        <div class="mt-2 p-3 rounded" style="background-color: #f0fdf4; border-left: 3px solid #22c55e;">
                                            <strong class="text-dark d-block mb-1" style="font-size: 0.85rem;">Objetivos / Mejoras:</strong>
                                            <p class="mb-0 text-muted" style="font-size: 0.9rem;"><?= nl2br(htmlspecialchars($desempeno['objetivos_logrados'])) ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Paginación Desempeño -->
                    <nav class="mt-4">
                        <ul class="pagination justify-content-center">
                            <?php if ($pageDesempeno > 1): ?>
                                <li class="page-item"><a class="page-link" href="?page_desempeno=<?= $pageDesempeno - 1 ?>&tab=desempeno">Anterior</a></li>
                            <?php endif; ?>
                            <?php for ($i = 1; $i <= $totalPagesDesempeno; $i++): ?>
                                <li class="page-item <?= ($i == $pageDesempeno) ? 'active' : '' ?>">
                                    <a class="page-link" href="?page_desempeno=<?= $i ?>&tab=desempeno"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($pageDesempeno < $totalPagesDesempeno): ?>
                                <li class="page-item"><a class="page-link" href="?page_desempeno=<?= $pageDesempeno + 1 ?>&tab=desempeno">Siguiente</a></li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>

        <!-- PESTAÑA: NÓMINAS -->
        <div class="tab-pane fade <?= ($activeTab == 'nominas') ? 'show active' : '' ?>" id="nominas" role="tabpanel" aria-labelledby="nominas-tab">
            
            <!-- Filtros Superiores -->
            <div class="filter-container d-flex flex-wrap gap-3 align-items-end">
                <form method="GET" class="w-100 row g-3 align-items-end">
                    <input type="hidden" name="tab" value="nominas">
                    <div class="col-md-4">
                        <label for="fecha_inicio_filtro" class="form-label text-muted fw-bold">Desde:</label>
                        <input type="date" class="form-control" id="fecha_inicio_filtro" name="fecha_inicio_filtro" value="<?= htmlspecialchars($fechaInicioFiltro) ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="fecha_fin_filtro" class="form-label text-muted fw-bold">Hasta:</label>
                        <input type="date" class="form-control" id="fecha_fin_filtro" name="fecha_fin_filtro" value="<?= htmlspecialchars($fechaFinFiltro) ?>">
                    </div>
                    <div class="col-md-4 d-flex gap-2">
                        <button type="submit" class="btn-dash-primary flex-grow-1"><i class="fas fa-filter"></i> Filtrar</button>
                        <a href="?tab=nominas" class="btn-outline-dash"><i class="fas fa-undo"></i></a>
                    </div>
                </form>
            </div>

            <div class="dash-card">
                <div class="dash-card-header">
                    <h5 class="dash-card-title"><i class="fas fa-file-invoice text-muted"></i> Emisiones de Nómina</h5>
                </div>
                
                <?php if (empty($nominas)): ?>
                    <div class="empty-state">
                        <div class="circle-icon d-flex align-items-center justify-content-center">
                            <i class="fas fa-file-excel fa-lg text-muted"></i>
                        </div>
                        <p>No se encontraron comprobantes de pago en el rango de fechas actual.</p>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($nominas as $nomina): ?>
                            <div class="modern-list-item position-relative">
                                
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h5 class="mb-1 text-dark fw-bold">Período: <?= (new DateTime($nomina['fecha_inicio_periodo']))->format('d/m/Y') ?> al <?= (new DateTime($nomina['fecha_fin_periodo']))->format('d/m/Y') ?></h5>
                                        <div class="text-muted" style="font-size: 0.85rem;">
                                            <i class="fas fa-building me-1"></i> Empresa: <?= htmlspecialchars($nomina['nombre_empresa'] ?? 'N/A') ?>
                                        </div>
                                    </div>
                                    
                                    <!-- Botón Generar PDF alineado arriba a la derecha -->
                                    <button class="btn-dash-primary btn-sm mt-0 btn-print-nomina"
                                            data-nomina-id="<?= $nomina['id'] ?>"
                                            data-nombre-empleado="<?= htmlspecialchars($nomina['nombre_empleado']) ?>"
                                            data-dni-empleado="<?= htmlspecialchars($nomina['DNI']) ?>"
                                            data-email-empleado="<?= htmlspecialchars($nomina['email']) ?>"
                                            data-nombre-empresa="<?= htmlspecialchars($nomina['nombre_empresa']) ?>"
                                            data-fecha-inicio-periodo="<?= (new DateTime($nomina['fecha_inicio_periodo']))->format('d/m/Y') ?>"
                                            data-fecha-fin-periodo="<?= (new DateTime($nomina['fecha_fin_periodo']))->format('d/m/Y') ?>"
                                            data-fecha-generacion="<?= (new DateTime($nomina['fecha_generacion']))->format('d/m/Y H:i') ?>"
                                            data-salario-base-estandar="<?= number_format($nomina['salario_base'], 2) ?>"
                                            data-horas-semanales-estandar="<?= htmlspecialchars($nomina['horas_semanales_estandar']) ?>"
                                            data-horas-trabajadas="<?= htmlspecialchars($nomina['horas_trabajadas']) ?>"
                                            data-salario-base-calculado="<?= number_format($nomina['salario_base_calculado'], 2) ?>"
                                            data-horas-extras="<?= htmlspecialchars($nomina['horas_extras']) ?>"
                                            data-valor-horas-extras="<?= number_format($nomina['valor_horas_extras'], 2) ?>"
                                            data-bonificaciones="<?= number_format($nomina['bonificaciones'], 2) ?>"
                                            data-salario-bruto="<?= number_format($nomina['salario_bruto'], 2) ?>"
                                            data-deducciones="<?= number_format($nomina['deducciones'], 2) ?>"
                                            data-salario-neto="<?= number_format($nomina['salario_neto'], 2) ?>"
                                            style="border-radius: 4px; padding: 6px 15px;">
                                        <i class="fas fa-print me-1"></i> Imprimir
                                    </button>
                                </div>
                                <span class="badge bg-light text-dark border d-inline-block mb-3"><i class="far fa-clock me-1"></i> Generada el <?= (new DateTime($nomina['fecha_generacion']))->format('d/m/Y') ?></span>

                                <!-- Caja con detalles financieros (Grid) -->
                                <div class="salary-info-box">
                                    <div>Salario Base <span>$<?= number_format($nomina['salario_base'], 2) ?></span></div>
                                    <div>Horas (Trab./Estándar) <span><?= htmlspecialchars($nomina['horas_trabajadas']) ?> / <?= htmlspecialchars($nomina['horas_semanales_estandar']) ?> hrs</span></div>
                                    
                                    <?php if (($nomina['horas_extras'] ?? 0) > 0): ?>
                                        <div>Horas Extras (<?= htmlspecialchars($nomina['horas_extras']) ?>h) <span class="text-success">+$<?= number_format($nomina['valor_horas_extras'], 2) ?></span></div>
                                    <?php endif; ?>
                                    
                                    <?php if (($nomina['bonificaciones'] ?? 0) > 0): ?>
                                        <div>Bonificaciones <span class="text-success">+$<?= number_format($nomina['bonificaciones'], 2) ?></span></div>
                                    <?php endif; ?>
                                    
                                    <div>Salario Bruto Calculado <span>$<?= number_format($nomina['salario_bruto'], 2) ?></span></div>
                                    <div>Deducciones <span class="text-danger">-$<?= number_format($nomina['deducciones'], 2) ?></span></div>
                                    
                                    <div class="salary-total">
                                        Total Neto Pagado <span>$<?= number_format($nomina['salario_neto'], 2) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Paginación Nóminas -->
                    <nav class="mt-4">
                        <ul class="pagination justify-content-center">
                            <?php
                            $paginationBaseUrlNominas = '?tab=nominas';
                            if (!empty($fechaInicioFiltro)) $paginationBaseUrlNominas .= '&fecha_inicio_filtro=' . urlencode($fechaInicioFiltro);
                            if (!empty($fechaFinFiltro)) $paginationBaseUrlNominas .= '&fecha_fin_filtro=' . urlencode($fechaFinFiltro);
                            ?>
                            <?php if ($pageNominas > 1): ?>
                                <li class="page-item"><a class="page-link" href="<?= $paginationBaseUrlNominas ?>&page_nominas=<?= $pageNominas - 1 ?>">Anterior</a></li>
                            <?php endif; ?>
                            <?php for ($i = 1; $i <= $totalPagesNominas; $i++): ?>
                                <li class="page-item <?= ($i == $pageNominas) ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= $paginationBaseUrlNominas ?>&page_nominas=<?= $i ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($pageNominas < $totalPagesNominas): ?>
                                <li class="page-item"><a class="page-link" href="<?= $paginationBaseUrlNominas ?>&page_nominas=<?= $pageNominas + 1 ?>">Siguiente</a></li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<div id="printableNominaContent" class="printable-nomina"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Lógica para mantener la pestaña activa al recargar la página
    var tabButtons = document.querySelectorAll('#myTab button');
    tabButtons.forEach(function(button) {
        button.addEventListener('shown.bs.tab', function (event) {
            const activeTabId = event.target.id.replace('-tab', '');
            const url = new URL(window.location);
            url.searchParams.set('tab', activeTabId);

            // Eliminar parámetros de paginación de la otra pestaña al cambiar
            if (activeTabId === 'desempeno') {
                url.searchParams.delete('page_nominas');
                url.searchParams.delete('fecha_inicio_filtro');
                url.searchParams.delete('fecha_fin_filtro');
            } else if (activeTabId === 'nominas') {
                url.searchParams.delete('page_desempeno');
            }
            window.history.pushState({}, '', url.toString());
        });
    });

    // Activar pestaña al inicio
    const urlParams = new URLSearchParams(window.location.search);
    const activeTabFromUrl = urlParams.get('tab');
    if (activeTabFromUrl) {
        const tabButton = document.getElementById(activeTabFromUrl + '-tab');
        if (tabButton) {
            var bsTab = new bootstrap.Tab(tabButton);
            bsTab.show();
        }
    }

    // Manejo de Impresión
    document.querySelectorAll('.btn-print-nomina').forEach(button => {
        button.addEventListener('click', function() {
            const data = this.dataset;
            const printable = document.getElementById('printableNominaContent');

            let extrasHtml = '';
            if (parseFloat(data.horasExtras) > 0) {
                extrasHtml = `<div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>Horas Extras:</span> <span>$${data.valorHorasExtras}</span></div>`;
            }
            let bonusHtml = '';
            if (parseFloat(data.bonificaciones) > 0) {
                bonusHtml = `<div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>Bonificaciones:</span> <span>$${data.bonificaciones}</span></div>`;
            }

            printable.innerHTML = `
                <div style="border: 1px solid #ddd; border-radius: 8px; padding: 30px; margin: 0 auto; max-width: 700px; color: #1e293b;">
                    <div style="text-align: center; margin-bottom: 30px;">
                        <h2 style="color: #00a680; margin: 0;">Volante de Pago</h2>
                        <h4 style="margin-top: 5px; color: #64748b; font-weight: normal;">${data.nombreEmpresa}</h4>
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 1px solid #e2e8f0;">
                        <div style="width: 48%;">
                            <p style="margin: 3px 0;"><strong>Empleado:</strong> ${data.nombreEmpleado}</p>
                            <p style="margin: 3px 0;"><strong>DNI:</strong> ${data.dniEmpleado}</p>
                            <p style="margin: 3px 0; color: #64748b;">${data.emailEmpleado}</p>
                        </div>
                        <div style="width: 48%; text-align: right;">
                            <p style="margin: 3px 0;"><strong>Pago N°:</strong> #${data.nominaId}</p>
                            <p style="margin: 3px 0;"><strong>Período:</strong> ${data.fechaInicioPeriodo} - ${data.fechaFinPeriodo}</p>
                            <p style="margin: 3px 0; color: #64748b;">Emitido: ${data.fechaGeneracion}</p>
                        </div>
                    </div>

                    <div style="display: flex; justify-content: space-between;">
                        <!-- Columna Ingresos -->
                        <div style="width: 48%;">
                            <h4 style="margin-top: 0; color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px;">Ingresos Devengados</h4>
                            <div style="font-size: 14px; margin-top: 15px;">
                                <div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>Salario Base:</span> <span>$${data.salarioBaseEstandar}</span></div>
                                <div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>Salario Pro-rata Calculado:</span> <span>$${data.salarioBaseCalculado}</span></div>
                                ${extrasHtml}
                                ${bonusHtml}
                                <div style="text-align: right; border-top: 1px solid #ddd; margin-top: 15px; padding-top: 10px;">
                                    <strong>Total Bruto: $${data.salarioBruto}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Columna Deducciones -->
                        <div style="width: 48%;">
                            <h4 style="margin-top: 0; color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px;">Deducciones y Retenciones</h4>
                            <div style="font-size: 14px; margin-top: 15px;">
                                <div style="display:flex; justify-content:space-between; margin-bottom:5px;"><span>Deducciones Adicionales:</span> <span style="color:#dc2626;">-$${data.deducciones}</span></div>
                                <div style="text-align: right; border-top: 1px solid #ddd; margin-top: 15px; padding-top: 10px;">
                                    <strong>Total Deducido: $${data.deducciones}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="background-color: #f1f5f9; border-radius: 8px; padding: 20px; text-align: right; margin-top: 30px;">
                        <span style="font-size: 16px; color: #64748b;">Monto Neto a Pagar: </span>
                        <span style="font-size: 26px; font-weight: bold; color: #00a680; margin-left:15px;">$${data.salarioNeto}</span>
                    </div>
                </div>
            `;
            setTimeout(() => window.print(), 100);
        });
    });
});
</script>
</body>
</html>