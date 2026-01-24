<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirigir si el usuario no está logueado
if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$userRoleGlobal = $_SESSION["id_rol"] ?? null;
$userEmpresaId = $_SESSION["id_empresa"] ?? null; // ID de la empresa asociada en sesión
$userRolEmpresa = $_SESSION["id_rol_empresa"] ?? null; // Rol dentro de la empresa asociada

$link = getDbConnection();

$companies = []; // Lista de empresas disponibles para seleccionar
$mensaje = '';
$tipoMensaje = '';

try {
    // Roles de empresa que pueden acceder a la sección de equipo
    $allowedCompanyRoles = [1, 2, 3]; // 1: Admin Empresa, 2: Contratador, 3: Empleado Interno

    // Obtener el ID del rol 'ADMINISTRADOR' global
    $stmtGlobalAdminRole = $link->prepare("SELECT id FROM ROL WHERE nombre_rol = 'ADMINISTRADOR'");
    $stmtGlobalAdminRole->execute();
    $globalAdminRoleId = $stmtGlobalAdminRole->fetchColumn();

    $isGlobalAdmin = ($userRoleGlobal == $globalAdminRoleId);

    // Si el usuario es Contratador o Empleado Interno, o si es Admin de Empresa con solo una empresa
    // Redirigir automáticamente a mi_equipo.php
    if (in_array($userRolEmpresa, [2, 3])) { // Contratador o Empleado Interno
        if ($userEmpresaId) {
            header("Location: " . BASE_URL . "mi_equipo.php?id_empresa=" . $userEmpresaId);
            exit();
        } else {
            $mensaje = "No estás asociado a ninguna empresa. Contacta a un administrador.";
            $tipoMensaje = "warning";
        }
    } elseif ($userRolEmpresa == 1) { // Administrador de Empresa
        // Contar cuántas empresas administra este usuario
        $stmtCountAdminCompanies = $link->prepare("
            SELECT COUNT(*) FROM USUARIO_EMPRESA
            WHERE id_usuario = ? AND id_rol_empresa = 1
        ");
        $stmtCountAdminCompanies->execute([$userId]);
        $numAdminCompanies = $stmtCountAdminCompanies->fetchColumn();

        if ($numAdminCompanies == 1) {
            // Si solo administra una empresa, redirigir automáticamente
            $stmtGetAdminCompany = $link->prepare("
                SELECT id_empresa FROM USUARIO_EMPRESA
                WHERE id_usuario = ? AND id_rol_empresa = 1
            ");
            $stmtGetAdminCompany->execute([$userId]);
            $singleCompanyId = $stmtGetAdminCompany->fetchColumn();
            header("Location: " . BASE_URL . "mi_equipo.php?id_empresa=" . $singleCompanyId);
            exit();
        } else {
            // Si administra múltiples empresas, mostrar el selector
            $stmtCompanies = $link->prepare("
                SELECT E.id_empresa, E.nombre_empresa
                FROM EMPRESA E
                JOIN USUARIO_EMPRESA UE ON E.id_empresa = UE.id_empresa
                WHERE UE.id_usuario = ? AND UE.id_rol_empresa = 1
                ORDER BY E.nombre_empresa ASC
            ");
            $stmtCompanies->execute([$userId]);
            $companies = $stmtCompanies->fetchAll(PDO::FETCH_ASSOC);
        }
    } elseif ($isGlobalAdmin) { // Administrador Global
        // Mostrar todas las empresas para que el administrador global las seleccione
        $stmtAllCompanies = $link->prepare("SELECT id_empresa, nombre_empresa FROM EMPRESA ORDER BY nombre_empresa ASC");
        $stmtAllCompanies->execute();
        $companies = $stmtAllCompanies->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // Si el rol no es ninguno de los anteriores, no tiene acceso a esta sección
        $_SESSION['error'] = "Acceso no autorizado a la sección de equipo de empresa.";
        header("Location: " . BASE_URL . "dashboard.php");
        exit();
    }

} catch (PDOException $e) {
    error_log("Error PDO en seleccionar_empresa.php: " . $e->getMessage());
    $mensaje = "Error de base de datos al cargar las empresas.";
    $tipoMensaje = "danger";
} catch (Exception $e) {
    error_log("Error general en seleccionar_empresa.php: " . $e->getMessage());
    $mensaje = "Ocurrió un error inesperado.";
    $tipoMensaje = "danger";
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seleccionar Empresa - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f4f7f6;
            color: #333;
        }
        .card {
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        .card-header-custom {
            background-color: #007bff;
            color: white;
            border-bottom: 0;
            border-radius: 0.75rem 0.75rem 0 0;
            padding: 1.25rem;
            font-size: 1.5rem;
            font-weight: bold;
            text-align: center;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container my-5">
    <?php if (!empty($mensaje)): ?>
        <div class="alert alert-<?= $tipoMensaje ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($mensaje) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-header card-header-custom">
                    Seleccionar Empresa
                </div>
                <div class="card-body p-4">
                    <?php if (empty($companies)): ?>
                        <div class="alert alert-info text-center">
                            No tienes empresas asociadas para gestionar o no hay empresas disponibles.
                        </div>
                    <?php else: ?>
                        <p class="text-center mb-4">Por favor, selecciona la empresa cuyo equipo deseas visualizar:</p>
                        <form action="<?= BASE_URL ?>mi_equipo.php" method="GET">
                            <div class="mb-3">
                                <label for="companySelect" class="form-label visually-hidden">Seleccionar Empresa</label>
                                <select class="form-select form-select-lg" id="companySelect" name="id_empresa" required>
                                    <option value="">-- Selecciona una empresa --</option>
                                    <?php foreach ($companies as $company): ?>
                                        <option value="<?= htmlspecialchars($company['id_empresa']) ?>">
                                            <?= htmlspecialchars($company['nombre_empresa']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary btn-lg">Ver Equipo</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
