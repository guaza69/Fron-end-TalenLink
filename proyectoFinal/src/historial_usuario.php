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
    // Eliminar LIMIT y OFFSET de la consulta de conteo para que cuente el total sin paginar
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

    // Recalcular valores para la vista (horas extras y salario base pro-rata)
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
    unset($nomina); // Romper la referencia del último elemento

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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .card-header-custom {
            background-color: #007bff;
            color: white;
            font-weight: bold;
        }
        .list-group-item strong {
            color: #343a40;
        }
        .salary-info {
            background-color: #e9ecef;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
        }
        .salary-info span {
            font-weight: bold;
            color: #007bff;
        }
        /* Estilos para impresión de nómina */
        .printable-nomina {
            display: none; /* Oculto por defecto */
            width: 100%;
            padding: 20px;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
            font-size: 12px;
        }
        .printable-nomina h4, .printable-nomina h5 {
            text-align: center;
            margin-bottom: 15px;
        }
        .printable-nomina .header-info, .printable-nomina .salary-details {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        .printable-nomina .header-info div, .printable-nomina .salary-details div {
            width: 48%;
        }
        .printable-nomina hr {
            border-top: 1px solid #ccc;
            margin: 20px 0;
        }
        .printable-nomina .total-neto {
            font-size: 18px;
            font-weight: bold;
            text-align: right;
            margin-top: 20px;
        }
        /* Media query para impresión */
        @media print {
            body > *:not(.printable-nomina) {
                display: none !important;
            }
            .printable-nomina {
                display: block !important;
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                height: auto;
                margin: 0;
                padding: 20px;
                box-shadow: none;
                border: none;
            }
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h2 class="mb-4">Mi Historial</h2>

    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-4" id="myTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= ($activeTab == 'desempeno') ? 'active' : '' ?>" id="desempeno-tab" data-bs-toggle="tab" data-bs-target="#desempeno" type="button" role="tab" aria-controls="desempeno" aria-selected="<?= ($activeTab == 'desempeno') ? 'true' : 'false' ?>">Historial de Desempeño</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link <?= ($activeTab == 'nominas') ? 'active' : '' ?>" id="nominas-tab" data-bs-toggle="tab" data-bs-target="#nominas" type="button" role="tab" aria-controls="nominas" aria-selected="<?= ($activeTab == 'nominas') ? 'true' : 'false' ?>">Mis Nóminas</button>
        </li>
    </ul>

    <div class="tab-content" id="myTabContent">
        <div class="tab-pane fade <?= ($activeTab == 'desempeno') ? 'show active' : '' ?>" id="desempeno" role="tabpanel" aria-labelledby="desempeno-tab">
            <div class="card h-100">
                <div class="card-header card-header-custom">
                    Historial de Desempeño
                </div>
                <div class="card-body">
                    <?php if (empty($historialDesempeno)): ?>
                        <div class="alert alert-info">No se ha registrado historial de desempeño.</div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($historialDesempeno as $desempeno): ?>
                                <li class="list-group-item">
                                    <strong>Tipo de Evaluación:</strong> <?= htmlspecialchars($desempeno['tipo_evaluacion'] ?? 'N/A') ?><br>
                                    <strong>Fecha:</strong> <?= (new DateTime($desempeno['fecha_evaluacion']))->format('d/m/Y') ?><br>
                                    <strong>Puntuación:</strong> <?= htmlspecialchars($desempeno['puntuacion'] ?? 'N/A') ?> / 5.0<br>
                                    <?php if (!empty($desempeno['nombre_evaluador'])): ?>
                                        <small class="text-muted">Evaluado por: <?= htmlspecialchars($desempeno['nombre_evaluador']) ?></small><br>
                                    <?php endif; ?>
                                    <?php if (!empty($desempeno['comentarios'])): ?>
                                        <p class="mb-0 mt-2 text-dark"><strong>Comentarios:</strong> <?= nl2br(htmlspecialchars($desempeno['comentarios'])) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($desempeno['objetivos_logrados'])): ?>
                                        <p class="mb-0 text-dark"><strong>Objetivos/Mejoras:</strong> <?= nl2br(htmlspecialchars($desempeno['objetivos_logrados'])) ?></p>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <nav aria-label="Paginación de Desempeño" class="mt-4">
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
        </div>

        <div class="tab-pane fade <?= ($activeTab == 'nominas') ? 'show active' : '' ?>" id="nominas" role="tabpanel" aria-labelledby="nominas-tab">
            <div class="card h-100">
                <div class="card-header card-header-custom">
                    Mis Nóminas
                </div>
                <div class="card-body">
                    <form method="GET" class="mb-4">
                        <input type="hidden" name="tab" value="nominas">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label for="fecha_inicio_filtro" class="form-label">Fecha de Inicio:</label>
                                <input type="date" class="form-control" id="fecha_inicio_filtro" name="fecha_inicio_filtro" value="<?= htmlspecialchars($fechaInicioFiltro) ?>">
                            </div>
                            <div class="col-md-4">
                                <label for="fecha_fin_filtro" class="form-label">Fecha de Fin:</label>
                                <input type="date" class="form-control" id="fecha_fin_filtro" name="fecha_fin_filtro" value="<?= htmlspecialchars($fechaFinFiltro) ?>">
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary">Filtrar Nóminas</button>
                                <a href="?tab=nominas" class="btn btn-secondary">Limpiar Filtros</a>
                            </div>
                        </div>
                    </form>

                    <?php if (empty($nominas)): ?>
                        <div class="alert alert-info">No hay nóminas registradas para ti con los filtros aplicados.</div>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($nominas as $nomina): ?>
                                <li class="list-group-item">
                                    <strong>Nómina del periodo:</strong>
                                    <?= (new DateTime($nomina['fecha_inicio_periodo']))->format('d/m/Y') ?> -
                                    <?= (new DateTime($nomina['fecha_fin_periodo']))->format('d/m/Y') ?><br>
                                    <small class="text-muted">Generada: <?= (new DateTime($nomina['fecha_generacion']))->format('d/m/Y H:i') ?></small>
                                    <div class="salary-info">
                                        <span>Salario Base Estándar:</span> $<?= number_format($nomina['salario_base'], 2) ?><br>
                                        <span>Horas Semanales Estándar:</span> <?= htmlspecialchars($nomina['horas_semanales_estandar']) ?><br>
                                        <span>Horas Trabajadas:</span> <?= htmlspecialchars($nomina['horas_trabajadas']) ?><br>
                                        <span>Salario Base Calculado:</span> $<?= number_format($nomina['salario_base_calculado'], 2) ?><br>
                                        <?php if (($nomina['horas_extras'] ?? 0) > 0): ?>
                                            <span>Horas Extras:</span> $<?= number_format($nomina['valor_horas_extras'], 2) ?> (<?= htmlspecialchars($nomina['horas_extras']) ?> hrs)<br>
                                        <?php endif; ?>
                                        <?php if (($nomina['bonificaciones'] ?? 0) > 0): ?>
                                            <span>Bonificaciones:</span> $<?= number_format($nomina['bonificaciones'], 2) ?><br>
                                        <?php endif; ?>
                                        <span>Salario Bruto:</span> $<?= number_format($nomina['salario_bruto'], 2) ?><br>
                                        <span>Deducciones:</span> $<?= number_format($nomina['deducciones'], 2) ?><br>
                                        <span>Salario Neto:</span> $<?= number_format($nomina['salario_neto'], 2) ?>
                                    </div>
                                    <button class="btn btn-info btn-sm mt-2 btn-print-nomina"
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
                                            data-salario-neto="<?= number_format($nomina['salario_neto'], 2) ?>">
                                        <i class="fas fa-file-pdf"></i> Generar PDF
                                    </button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <nav aria-label="Paginación de Nóminas" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <?php
                                $paginationBaseUrlNominas = '?tab=nominas';
                                if (!empty($fechaInicioFiltro)) {
                                    $paginationBaseUrlNominas .= '&fecha_inicio_filtro=' . urlencode($fechaInicioFiltro);
                                }
                                if (!empty($fechaFinFiltro)) {
                                    $paginationBaseUrlNominas .= '&fecha_fin_filtro=' . urlencode($fechaFinFiltro);
                                }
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
</div>

<div id="printableNominaContent" class="printable-nomina">
    </div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Lógica para mantener la pestaña activa al recargar la página
    var tabButtons = document.querySelectorAll('#myTab button');
    tabButtons.forEach(function(button) {
        button.addEventListener('shown.bs.tab', function (event) {
            const activeTabId = event.target.id.replace('-tab', ''); // e.g., 'nominas' or 'desempeno'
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

    // Activar la pestaña correcta al cargar la página (basado en la URL)
    const urlParams = new URLSearchParams(window.location.search);
    const activeTabFromUrl = urlParams.get('tab');
    if (activeTabFromUrl) {
        const tabButton = document.getElementById(activeTabFromUrl + '-tab');
        if (tabButton) {
            var bsTab = new bootstrap.Tab(tabButton);
            bsTab.show();
        }
    }


    // Manejo de la impresión de nómina
    document.querySelectorAll('.btn-print-nomina').forEach(button => {
        button.addEventListener('click', function() {
            const nominaData = this.dataset;
            const printableContentDiv = document.getElementById('printableNominaContent');

            let horasExtrasHtml = '';
            if (parseFloat(nominaData.horasExtras) > 0) {
                horasExtrasHtml = `
                    <div class="d-flex justify-content-between">
                        <span>Horas Extras:</span>
                        <span>$${nominaData.valorHorasExtras} (${nominaData.horasExtras} hrs)</span>
                    </div>
                `;
            }

            let bonificacionesHtml = '';
            if (parseFloat(nominaData.bonificaciones) > 0) {
                bonificacionesHtml = `
                    <div class="d-flex justify-content-between">
                        <span>Bonificaciones:</span>
                        <span>$${nominaData.bonificaciones}</span>
                    </div>
                `;
            }

            printableContentDiv.innerHTML = `
                <div style="border: 1px solid #ccc; padding: 20px; margin: 0 auto; max-width: 800px;">
                    <h4 style="text-align: center; margin-bottom: 20px;">Recibo de Nómina</h4>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 15px;">
                        <div style="width: 48%;">
                            <p><strong>Empleado:</strong> ${nominaData.nombreEmpleado}</p>
                            <p><strong>DNI:</strong> ${nominaData.dniEmpleado}</p>
                            <p><strong>Email:</strong> ${nominaData.emailEmpleado}</p>
                        </div>
                        <div style="width: 48%; text-align: right;">
                            <p><strong>Empresa:</strong> ${nominaData.nombreEmpresa}</p>
                            <p><strong>Período:</strong> ${nominaData.fechaInicioPeriodo} - ${nominaData.fechaFinPeriodo}</p>
                            <p><strong>Fecha de Generación:</strong> ${nominaData.fechaGeneracion}</p>
                        </div>
                    </div>

                    <hr style="border-top: 1px solid #eee; margin: 20px 0;">

                    <div style="display: flex; justify-content: space-between;">
                        <div style="width: 48%;">
                            <h5 style="margin-bottom: 15px;">Ingresos</h5>
                            <div style="margin-bottom: 10px;">
                                <div class="d-flex justify-content-between">
                                    <span>Salario Base Mensual Estándar:</span>
                                    <span>$${nominaData.salarioBaseEstandar}</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Horas Semanales Estándar:</span>
                                    <span>${nominaData.horasSemanalesEstandar}</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Horas Trabajadas en el Período:</span>
                                    <span>${nominaData.horasTrabajadas}</span>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span>Salario Base Calculado (Pro-rata):</span>
                                    <span>$${nominaData.salarioBaseCalculado}</span>
                                </div>
                                ${horasExtrasHtml}
                                ${bonificacionesHtml}
                            </div>
                            <div style="border-top: 1px dashed #ccc; padding-top: 10px; margin-top: 10px; font-weight: bold;">
                                <div class="d-flex justify-content-between">
                                    <span>Salario Bruto:</span>
                                    <span>$${nominaData.salarioBruto}</span>
                                </div>
                            </div>
                        </div>
                        <div style="width: 48%;">
                            <h5 style="margin-bottom: 15px;">Deducciones</h5>
                            <div style="margin-bottom: 10px;">
                                <div class="d-flex justify-content-between">
                                    <span>Deducciones Adicionales:</span>
                                    <span>$${nominaData.deducciones}</span>
                                </div>
                            </div>
                            <div style="border-top: 1px dashed #ccc; padding-top: 10px; margin-top: 10px; font-weight: bold;">
                                <div class="d-flex justify-content-between">
                                    <span>Total Deducciones:</span>
                                    <span>$${nominaData.deducciones}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr style="border-top: 2px solid #000; margin: 20px 0;">

                    <div style="text-align: right; font-size: 20px; font-weight: bold;">
                        <span>Salario Neto:</span>
                        <span>$${nominaData.salarioNeto}</span>
                    </div>
                    <p style="text-align: center; margin-top: 30px;">¡Gracias por tu trabajo duro!</p>
                </div>
            `;
            window.print();
        });
    });
});
</script>
</body>
</html>