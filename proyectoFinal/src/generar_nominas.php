<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// VALIDACIÓN DE SESIÓN Y PERMISOS
$rolGlobal = $_SESSION['id_rol'] ?? null;
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$idEmpresaActual = $_SESSION['id_empresa'] ?? null;

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true || !($rolGlobal == 1 || in_array($rolEmpresa, [1, 2]))) {
    $_SESSION['mensaje'] = "Acceso no autorizado para generar nóminas.";
    $_SESSION['tipo_mensaje'] = "danger";
    header("Location: dashboard.php");
    exit();
}

$link = getDbConnection();
$mensaje = '';
$tipoMensaje = 'info';
$empleados = [];
$nominaGeneradaId = null;

// Cargar empleados de la empresa actual
if ($idEmpresaActual) {
    try {
        $stmt_empleados = $link->prepare("
            SELECT U.id, U.nombre, U.DNI, U.email, U.salario_base, UE.horas_semanales_estandar
            FROM USUARIO U
            JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario
            WHERE UE.id_empresa = ? AND UE.id_rol_empresa IN (2, 3)
            ORDER BY U.nombre
        ");
        $stmt_empleados->execute([$idEmpresaActual]);
        $empleados = $stmt_empleados->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Error al cargar empleados para nómina: " . $e->getMessage());
        $mensaje = "Error al cargar la lista de empleados.";
        $tipoMensaje = "danger";
    }
} else {
    $mensaje = "Debes seleccionar una empresa para gestionar sus nóminas en 'Mis Empresas'.";
    $tipoMensaje = "warning";
}

// Lógica para generar la nómina
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['generar_nomina'])) {
    $empleadoId = (int)$_POST['id_empleado'];
    $mes = (int)$_POST['mes'];
    $anio = (int)$_POST['anio'];
    $horasTrabajadasPeriodo = (float)($_POST['horas_trabajadas_periodo'] ?? 0);
    $horasExtras = (float)($_POST['horas_extras'] ?? 0); // Nuevo campo para horas extras
    $deduccionesAdicionales = (float)($_POST['deducciones_adicionales'] ?? 0);
    $bonificaciones = (float)($_POST['bonificaciones'] ?? 0);

    // Obtener datos del empleado
    $stmt_empleado = $link->prepare("
        SELECT U.id, U.nombre, U.DNI, U.email, U.salario_base, UE.horas_semanales_estandar, E.nombre_empresa
        FROM USUARIO U
        JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario
        JOIN EMPRESA E ON UE.id_empresa = E.id_empresa
        WHERE U.id = ? AND UE.id_empresa = ?
    ");
    $stmt_empleado->execute([$empleadoId, $idEmpresaActual]);
    $dataEmpleado = $stmt_empleado->fetch(PDO::FETCH_ASSOC);

    if ($dataEmpleado) {
        $salarioBaseMensual = $dataEmpleado['salario_base'];
        $horasSemanalesEstandar = $dataEmpleado['horas_semanales_estandar'];

        // Calcular valor por hora base
        // Suponemos 4 semanas al mes para calcular las horas mensuales estándar
        $horasMensualesEstandar = $horasSemanalesEstandar * 4;
        $valorHoraBase = ($horasMensualesEstandar > 0) ? ($salarioBaseMensual / $horasMensualesEstandar) : 0;

        // Calcular salario base pro-rata si las horas trabajadas son menos que las estándar
        $salarioBaseCalculado = $salarioBaseMensual; // Por defecto, salario base completo
        if ($horasTrabajadasPeriodo < $horasMensualesEstandar) {
            $salarioBaseCalculado = $horasTrabajadasPeriodo * $valorHoraBase;
        }

        // Suponemos que las horas extras se pagan a un 50% más (1.5 veces la tarifa base), esto es un ejemplo, se puede ajustar
        $valorHorasExtras = $horasExtras * $valorHoraBase * 1.5;

        // Cálculos
        // El salario bruto ahora incluye el salario base calculado (pro-rata si aplica), bonificaciones y el valor de las horas extras.
        $salarioBruto = $salarioBaseCalculado + $bonificaciones + $valorHorasExtras;
        $deduccionesTotales = $deduccionesAdicionales;
        $salarioNeto = $salarioBruto - $deduccionesTotales;

        $fechaInicioPeriodo = date("$anio-$mes-01");
        $fechaFinPeriodo = date("Y-m-t", strtotime($fechaInicioPeriodo));

        try {
            $link->beginTransaction();

            // Insertar nómina en la tabla (se añade horas_extras)
            $stmt_insert_nomina = $link->prepare("
                INSERT INTO NOMINA (id_usuario, horas_trabajadas, horas_extras, salario_bruto, deducciones,
                                    salario_neto, fecha_generacion, fecha_inicio_periodo, fecha_fin_periodo, ruta_pdf_nomina, bonificaciones)
                VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)
            ");

            $rutaPdf = null; // Siempre null ya que no se genera PDF

            $stmt_insert_nomina->execute([
                $empleadoId,
                $horasTrabajadasPeriodo,
                $horasExtras,
                $salarioBruto,
                $deduccionesTotales,
                $salarioNeto,
                $fechaInicioPeriodo,
                $fechaFinPeriodo,
                $rutaPdf,
                $bonificaciones
            ]);
            $nominaGeneradaId = $link->lastInsertId();

            $link->commit();

            $_SESSION['mensaje'] = "Nómina generada exitosamente para el período " . date('F Y', strtotime($fechaInicioPeriodo)) . ". No se generó un PDF.";
            $_SESSION['tipo_mensaje'] = "success";
            header("Location: generar_nominas.php?nomina_id=" . $nominaGeneradaId);
            exit();

        } catch (PDOException $e) {
            $link->rollBack();
            error_log("Error PDO al insertar nómina: " . $e->getMessage());
            $mensaje = "Error al guardar la nómina: " . $e->getMessage();
            $tipoMensaje = "danger";
        }
    } else {
        $mensaje = "Datos del empleado no encontrados para el cálculo de nómina.";
        $tipoMensaje = "danger";
    }
}

// Si hay un ID de nómina en la URL, cargarla para mostrar la vista previa
$vistaNomina = null;
if (isset($_GET['nomina_id'])) {
    $nominaIdParaVista = (int)$_GET['nomina_id'];
    try {
        $stmt_nomina_vista = $link->prepare("
            SELECT N.*, U.nombre AS nombre_empleado, U.DNI, U.email, E.nombre_empresa, U.salario_base, UE.horas_semanales_estandar
            FROM NOMINA N
            JOIN USUARIO U ON N.id_usuario = U.id
            JOIN USUARIO_EMPRESA UE ON U.id = UE.id_usuario
            JOIN EMPRESA E ON UE.id_empresa = E.id_empresa
            WHERE N.id = ? AND UE.id_empresa = ?
        ");
        $stmt_nomina_vista->execute([$nominaIdParaVista, $idEmpresaActual]);
        $vistaNomina = $stmt_nomina_vista->fetch(PDO::FETCH_ASSOC);

        if ($vistaNomina) {
            // Recalcular valor de horas extras para la vista
            $salarioBaseEmpleadoVista = $vistaNomina['salario_base'];
            $horasSemanalesEstandarVista = $vistaNomina['horas_semanales_estandar'];
            $horasMensualesEstandarVista = $horasSemanalesEstandarVista * 4;
            $valorHoraBaseVista = ($horasMensualesEstandarVista > 0) ? ($salarioBaseEmpleadoVista / $horasMensualesEstandarVista) : 0;
            $valorHorasExtrasVista = $vistaNomina['horas_extras'] * $valorHoraBaseVista * 1.5;
            $vistaNomina['valor_horas_extras'] = $valorHorasExtrasVista;

            // Recalcular el salario base pro-rata para la vista
            $salarioBaseCalculadoVista = $salarioBaseEmpleadoVista;
            if ($vistaNomina['horas_trabajadas'] < $horasMensualesEstandarVista) {
                $salarioBaseCalculadoVista = $vistaNomina['horas_trabajadas'] * $valorHoraBaseVista;
            }
            $vistaNomina['salario_base_calculado'] = $salarioBaseCalculadoVista;

        } else {
            $mensaje = "Nómina no encontrada o no tienes permisos para verla.";
            $tipoMensaje = "danger";
        }
    } catch (PDOException $e) {
        error_log("Error al cargar nómina para vista: " . $e->getMessage());
        $mensaje = "Error al cargar la nómina para visualización.";
        $tipoMensaje = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Generar Nóminas - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .nomina-preview-section {
            display: none;
        }
        @media print {
            body * {
                visibility: hidden;
            }
            .nomina-preview-section, .nomina-preview-section * {
                visibility: visible;
            }
            .nomina-preview-section {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                margin: 0;
                padding: 20px;
                box-shadow: none;
                border: none;
            }
            .btn-print {
                display: none;
            }
        </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h2 class="mb-4">Generar Nóminas</h2>

    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-<?= htmlspecialchars($tipoMensaje) ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
    <?php endif; ?>

    <?php if ($idEmpresaActual): ?>
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                Formulario de Generación de Nómina
            </div>
            <div class="card-body">
                <form method="POST" id="formGenerarNomina">
                    <input type="hidden" name="generar_nomina" value="1">
                    <div class="mb-3">
                        <label for="id_empleado" class="form-label">Seleccionar Empleado:</label>
                        <select name="id_empleado" id="id_empleado" class="form-select" required>
                            <option value="">-- Seleccione un empleado --</option>
                            <?php foreach ($empleados as $empleado): ?>
                                <option value="<?= htmlspecialchars($empleado['id']) ?>"
                                    data-salario-base="<?= htmlspecialchars($empleado['salario_base']) ?>"
                                    data-horas-semanales="<?= htmlspecialchars($empleado['horas_semanales_estandar']) ?>">
                                    <?= htmlspecialchars($empleado['nombre']) ?> (<?= htmlspecialchars($empleado['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label for="mes" class="form-label">Mes:</label>
                            <select name="mes" id="mes" class="form-select" required>
                                <?php
                                $nombresMeses = [
                                    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                                    5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                                    9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
                                ];
                                $currentMonth = date('n');
                                foreach ($nombresMeses as $num => $nombre): ?>
                                    <option value="<?= $num ?>" <?= ($num == $currentMonth) ? 'selected' : '' ?>>
                                        <?= $nombre ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="anio" class="form-label">Año:</label>
                            <input type="number" name="anio" id="anio" class="form-control" required min="2020" max="<?= date('Y') + 5 ?>" value="<?= date('Y') ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="salario_base_display" class="form-label">Salario Base Mensual (del empleado):</label>
                        <input type="text" id="salario_base_display" class="form-control" readonly disabled>
                    </div>
                    <div class="mb-3">
                        <label for="horas_estandar_display" class="form-label">Horas Semanales Estándar (del empleado):</label>
                        <input type="text" id="horas_estandar_display" class="form-control" readonly disabled>
                    </div>

                    <div class="mb-3">
                        <label for="horas_trabajadas_periodo" class="form-label">Horas Trabajadas en el Período (aproximado):</label>
                        <input type="number" name="horas_trabajadas_periodo" id="horas_trabajadas_periodo" class="form-control" step="0.1" value="160" required>
                        <div class="form-text">Usualmente 160 horas para un mes de 40 horas/semana. Ajusta si aplica.</div>
                    </div>

                    <div class="mb-3">
                        <label for="horas_extras" class="form-label">Horas Extras:</label>
                        <input type="number" name="horas_extras" id="horas_extras" class="form-control" step="0.1" value="0">
                        <div class="form-text">Horas trabajadas fuera del horario estándar.</div>
                    </div>

                    <div class="mb-3">
                        <label for="bonificaciones" class="form-label">Bonificaciones:</label>
                        <input type="number" name="bonificaciones" id="bonificaciones" class="form-control" step="0.01" value="0">
                    </div>

                    <div class="mb-3">
                        <label for="deducciones_adicionales" class="form-label">Deducciones Adicionales:</label>
                        <input type="number" name="deducciones_adicionales" id="deducciones_adicionales" class="form-control" step="0.01" value="0">
                    </div>

                    <button type="submit" class="btn btn-primary">Generar Nómina</button>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($vistaNomina): ?>
        <div class="card mt-5 nomina-preview-section" style="display: block;">
            <div class="card-header bg-success text-white">
                Vista Previa de Nómina Generada
                <button class="btn btn-light btn-sm float-end btn-print" onclick="window.print()">
                    <i class="fas fa-print"></i> Imprimir / Guardar PDF (Local)
                </button>
            </div>
            <div class="card-body">
                <h4>Detalle de Nómina</h4>
                <div class="row mb-3">
                    <div class="col-md-6">
                        <p><strong>Empleado:</strong> <?= htmlspecialchars($vistaNomina['nombre_empleado']) ?></p>
                        <p><strong>DNI:</strong> <?= htmlspecialchars($vistaNomina['DNI']) ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($vistaNomina['email']) ?></p>
                    </div>
                    <div class="col-md-6 text-md-end">
                        <p><strong>Empresa:</strong> <?= htmlspecialchars($vistaNomina['nombre_empresa']) ?></p>
                        <p><strong>Período:</strong> <?= (new DateTime($vistaNomina['fecha_inicio_periodo']))->format('d/m/Y') ?> - <?= (new DateTime($vistaNomina['fecha_fin_periodo']))->format('d/m/Y') ?></p>
                        <p><strong>Fecha de Generación:</strong> <?= (new DateTime($vistaNomina['fecha_generacion']))->format('d/m/Y H:i') ?></p>
                    </div>
                </div>

                <hr>

                <div class="row">
                    <div class="col-md-6">
                        <h5>Ingresos</h5>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Salario Base Mensual Estándar
                                <span>$<?= number_format($vistaNomina['salario_base'], 2) ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Horas Trabajadas en el Período
                                <span><?= htmlspecialchars($vistaNomina['horas_trabajadas']) ?></span>
                            </li>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Salario Base Calculado (Pro-rata)
                                <span>$<?= number_format($vistaNomina['salario_base_calculado'], 2) ?></span>
                            </li>
                            <?php if (($vistaNomina['horas_extras'] ?? 0) > 0): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Horas Extras
                                <span>$<?= number_format($vistaNomina['valor_horas_extras'], 2) ?> (<?= htmlspecialchars($vistaNomina['horas_extras']) ?> hrs)</span>
                            </li>
                            <?php endif; ?>
                            <?php if (($vistaNomina['bonificaciones'] ?? 0) > 0): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Bonificaciones
                                <span>$<?= number_format($vistaNomina['bonificaciones'], 2) ?></span>
                            </li>
                            <?php endif; ?>
                            <li class="list-group-item list-group-item-success d-flex justify-content-between align-items-center">
                                <strong>Salario Bruto</strong>
                                <strong>$<?= number_format($vistaNomina['salario_bruto'], 2) ?></strong>
                            </li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h5>Deducciones</h5>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                Deducciones Adicionales
                                <span>$<?= number_format($vistaNomina['deducciones'], 2) ?></span>
                            </li>
                            <li class="list-group-item list-group-item-danger d-flex justify-content-between align-items-center">
                                <strong>Total Deducciones</strong>
                                <strong>$<?= number_format($vistaNomina['deducciones'], 2) ?></strong>
                            </li>
                        </ul>
                    </div>
                </div>

                <hr>

                <div class="text-end">
                    <h3><strong>Salario Neto: $<?= number_format($vistaNomina['salario_neto'], 2) ?></strong></h3>
                </div>
                <p class="text-center mt-4">¡Gracias por tu trabajo duro!</p>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const empleadoSelect = document.getElementById('id_empleado');
    const salarioBaseDisplay = document.getElementById('salario_base_display');
    const horasEstandarDisplay = document.getElementById('horas_estandar_display');
    const formGenerarNomina = document.getElementById('formGenerarNomina');

    function updateEmployeeInfo() {
        const selectedOption = empleadoSelect.options[empleadoSelect.selectedIndex];
        if (selectedOption && selectedOption.value) {
            const salarioBase = selectedOption.dataset.salarioBase;
            const horasSemanales = selectedOption.dataset.horasSemanales;
            salarioBaseDisplay.value = `$${parseFloat(salarioBase).toFixed(2)}`;
            horasEstandarDisplay.value = `${parseFloat(horasSemanales).toFixed(2)} horas/semana`;
        } else {
            salarioBaseDisplay.value = '';
            horasEstandarDisplay.value = '';
        }
    }

    updateEmployeeInfo(); // Cargar al iniciar por si ya hay un empleado seleccionado (aunque no debería)

    empleadoSelect.addEventListener('change', updateEmployeeInfo);

    formGenerarNomina.addEventListener('submit', function(e) {
        if (!empleadoSelect.value) {
            alert('Por favor, selecciona un empleado.');
            e.preventDefault();
            return false;
        }

        const horasTrabajadas = parseFloat(document.getElementById('horas_trabajadas_periodo').value);
        if (isNaN(horasTrabajadas) || horasTrabajadas < 0) { // Permite 0 o más
            alert('Las horas trabajadas en el período deben ser un número no negativo.');
            e.preventDefault();
            return false;
        }

        const horasExtras = parseFloat(document.getElementById('horas_extras').value);
        if (isNaN(horasExtras) || horasExtras < 0) { // Permite 0 o más
            alert('Las horas extras deben ser un número no negativo.');
            e.preventDefault();
            return false;
        }

        const mes = parseInt(document.getElementById('mes').value);
        const anio = parseInt(document.getElementById('anio').value);
        const hoy = new Date();
        const fechaNomina = new Date(anio, mes - 1, 1);

        if (fechaNomina > hoy) {
            alert('No puedes generar una nómina para un mes futuro.');
            e.preventDefault();
            return false;
        }

        return true;
    });

    <?php if ($vistaNomina): ?>
        const nominaPreviewSection = document.querySelector('.nomina-preview-section');
        if (nominaPreviewSection) {
            nominaPreviewSection.style.display = 'block';
        }
    <?php endif; ?>
});
</script>
</body>
</html>