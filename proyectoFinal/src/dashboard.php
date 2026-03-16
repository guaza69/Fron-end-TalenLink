<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'configuraciónInicial.php'; 

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$userName = $_SESSION["user_name"] ?? 'Usuario';
$userRoleGlobal = $_SESSION["id_rol"] ?? 2; // 1 = ADMINISTRADOR, 2 = USUARIO
$userEmpresaId = $_SESSION["id_empresa"] ?? null;
$userRolEmpresa = $_SESSION["id_rol_empresa"] ?? null;

$profileIsComplete = isProfileComplete($userId);
$_SESSION['profile_completed'] = $profileIsComplete;
$showProfileIncompleteBanner = !$profileIsComplete;

$notificaciones = [];
$unread_notifications_count = 0;
$link = getDbConnection(); 

if ($link instanceof PDO) {
    try {
        $stmt_notif = $link->prepare("SELECT id, mensaje, tipo, icono, fecha_creacion, leida FROM NOTIFICACIONES WHERE user_id = ? ORDER BY fecha_creacion DESC LIMIT 10");
        $stmt_notif->execute([$userId]);

        while ($row = $stmt_notif->fetch(PDO::FETCH_ASSOC)) {
            $row['tiempo'] = (new DateTime($row['fecha_creacion']))->format('d M H:i');

            if (empty($row['icono'])) {
                switch ($row['tipo']) {
                    case 'success': $row['icono'] = 'fas fa-check-circle text-success'; break;
                    case 'warning': $row['icono'] = 'fas fa-exclamation-triangle text-warning'; break;
                    case 'error': $row['icono'] = 'fas fa-times-circle text-danger'; break;
                    default: $row['icono'] = 'fas fa-info-circle text-info'; break;
                }
            } elseif (strpos($row['icono'], 'text-') === false) {
                $row['icono'] .= ' text-primary';
            }

            $notificaciones[] = $row;
            if (!$row['leida']) {
                $unread_notifications_count++;
            }
        }
    } catch (PDOException $e) {
        error_log("Error al obtener notificaciones: " . $e->getMessage());
    }
}

// Determinar si el usuario es un "TRABAJADOR" (rol global 3) o tiene un rol de empresa (Contratador o Empleado Interno)
$esTrabajadorActivo = ($userRoleGlobal == 3 || in_array($userRolEmpresa, [2, 3]));
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - TalentLink</title>
    
    <!-- Fuentes modernas Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <!-- Estilos Personalizados -->
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/dashboard_styles.css"> 
    
    <!-- Chart.js para gráficas -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container mt-4 mb-5">
    
    <!-- Alerta de Perfil Incompleto (Rediseñada) -->
    <?php if ($showProfileIncompleteBanner): ?>
        <div class="alert-profile">
            <div class="text-content">
                <i class="fas fa-id-badge fa-2x text-warning"></i>
                <div>
                    <h4>¡Completa tu perfil profesional!</h4>
                    <p>Necesitas un perfil completo para poder postularte a las ofertas de empleo.</p>
                </div>
            </div>
            <div>
                <a href="<?= BASE_URL ?>configurar_perfil.php" class="btn-dash-primary" style="background-color: #f59e0b;">Configurar Perfil</a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Título Principal -->
    <h1 class="dash-title">¡Buenas tardes, <?= htmlspecialchars($userName) ?>!</h1>
    <p class="dash-subtitle">Aquí puedes ver el resumen de tus actividades, postulaciones y métricas.</p>

    <!-- Fila de Resumen de Métricas (Inspirado en la imagen de referencia) -->
    <div class="metrics-container row g-0">
        <div class="col-md-3 metric-box">
            <div class="metric-icon"><i class="fas fa-briefcase"></i></div>
            <div class="metric-data">
                <h5>Postulaciones Activas</h5>
                <p>0</p>
            </div>
        </div>
        
        <div class="col-md-3 metric-box">
            <div class="metric-icon"><i class="fas fa-users"></i></div>
            <div class="metric-data">
                <h5>Entrevistas Prog.</h5>
                <p>0</p>
            </div>
        </div>
        
        <div class="col-md-3 metric-box">
            <div class="metric-icon"><i class="fas fa-chart-line"></i></div>
            <div class="metric-data">
                <h5>Visibilidad del Perfil</h5>
                <p>Baja <span class="badge-status">Mejorar</span></p>
            </div>
        </div>

        <div class="col-md-3 d-flex align-items-center justify-content-end">
            <a href="<?= BASE_URL ?>ofertas_empleo.php" class="btn-dash-primary">Buscar Empleos <i class="fas fa-arrow-right ms-2"></i></a>
        </div>
    </div>

    <!-- Primera Fila del Grid Principal -->
    <div class="row g-4 mt-1">
        
        <!-- Bloque Principal Izquierdo (Tarjetas Grandes) -->
        <div class="col-lg-8">
            
            <!-- Ofertas Sugeridas / Aplicaciones vacías -->
            <div class="dash-card mb-4">
                <div class="dash-card-header">
                    <h5 class="dash-card-title"><i class="fas fa-paper-plane text-muted"></i> Emisiones de Postulación</h5>
                </div>
                <!-- Empty State al igual que la referencia -->
                <div class="empty-state">
                    <div class="circle-icon d-flex align-items-center justify-content-center">
                        <i class="fas fa-layer-group fa-lg text-muted"></i>
                    </div>
                    <p>Aún no te has postulado a ninguna oferta laboral este mes.</p>
                    <a href="<?= BASE_URL ?>ofertas_empleo.php" class="btn-dash-primary"><i class="fas fa-plus"></i> Nueva postulación</a>
                </div>
            </div>

            <!-- Gráfico de Actividad -->
            <div class="dash-card">
                <div class="dash-card-header">
                    <h5 class="dash-card-title"><i class="fas fa-chart-area text-muted"></i> Actividad de perfil por mes</h5>
                </div>
                <div class="chart-container">
                    <canvas id="actividadChart"></canvas>
                </div>
            </div>

        </div>

        <!-- Bloque Lateral Derecho (Eventos y Cursos) -->
        <div class="col-lg-4">
            
            <!-- Eventos Próximos -->
            <div class="dash-card mb-4">
                <div class="dash-card-header">
                    <h5 class="dash-card-title text-primary" style="color: var(--primary-color) !important;">Eventos</h5>
                </div>
                
                <div class="event-item">
                    <div class="event-icon-circle">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                    <div class="event-details w-100">
                        <h6>No tienes entrevistas próximas</h6>
                        <p>Completa cursos para destacar.</p>
                    </div>
                    <div class="event-action">
                        <i class="fas fa-arrow-up-right-from-square"></i>
                    </div>
                </div>
                
                <!-- Más eventos podrían generarse aquí desde la BD -->
                <p class="text-center text-muted" style="font-size: 0.8rem; margin-top: 20px;">No tienes más eventos próximos.</p>
            </div>

            <!-- Cursos y Capacitaciones (Tarjeta Estilo Promocional) -->
            <div class="course-card">
                <span class="course-badge">Recomendado</span>
                <div class="course-image">
                    <i class="fas fa-laptop-code fa-4x text-primary" style="opacity: 0.4;"></i>
                </div>
                <div class="course-content">
                    <div class="course-meta">GRATIS | 10 MIN</div>
                    <h5>Curso Construcción de CV Exitoso</h5>
                    <p>Con este curso aprenderás paso a paso a habilitar tu perfil como candidato estrella para conseguir mejores oportunidades laborales en tiempo récord.</p>
                    <a href="<?= BASE_URL ?>capacitaciones.php" class="btn-dash-primary btn-course">IR AL CURSO</a>
                </div>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// --- INICIALIZACIÓN DE CHART.JS ---
document.addEventListener("DOMContentLoaded", function() {
    const ctx = document.getElementById('actividadChart').getContext('2d');
    
    // Gradiente sutil para la linea
    const gradient = ctx.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(0, 166, 128, 0.2)'); // Color primario transparente
    gradient.addColorStop(1, 'rgba(255, 255, 255, 0)');

    const chart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: ['Septiembre', 'Octubre', 'Noviembre', 'Diciembre', 'Enero', 'Febrero'],
            datasets: [{
                label: 'Interacciones',
                data: [0, 0, 0, 0, 0, 1], // Simulando datos (ej. 1 interaccion reciente)
                borderColor: '#00a680', // Color primario esmeralda/teal
                backgroundColor: gradient,
                borderWidth: 2,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#00a680',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                fill: true,
                tension: 0.3 // Suaviza la curva
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false // Oculta la leyenda superior para verse más limpio
                },
                tooltip: {
                    backgroundColor: '#1e293b',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                        color: '#94a3b8'
                    },
                    border: {
                        display: false
                    },
                    grid: {
                        color: '#f1f5f9',
                        drawTicks: false,
                    }
                },
                x: {
                    ticks: {
                        color: '#94a3b8'
                    },
                    border: {
                        display: false
                    },
                    grid: {
                        display: false, // Quita las lineas verticales del fondo
                    }
                }
            }
        }
    });
});
</script>

</body>
</html>
