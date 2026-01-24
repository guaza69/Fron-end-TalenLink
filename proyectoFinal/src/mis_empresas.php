<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userId = $_SESSION["user_id"];
$link = getDbConnection();

// Obtener empresas donde es Admin o Contratador
$stmt = $link->prepare("
    SELECT E.id_empresa, E.nombre_empresa 
    FROM EMPRESA E
    JOIN USUARIO_EMPRESA UE ON E.id_empresa = UE.id_empresa
    WHERE UE.id_usuario = ? AND UE.id_rol_empresa IN (1,2)
");
$stmt->execute([$userId]);
$empresas = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['empresa_id'])) {
    $empresaId = (int)$_POST['empresa_id'];
    $_SESSION['id_empresa'] = $empresaId;

    // También cargar rol actual en esa empresa
    $stmt2 = $link->prepare("SELECT id_rol_empresa FROM USUARIO_EMPRESA WHERE id_usuario = ? AND id_empresa = ?");
    $stmt2->execute([$userId, $empresaId]);
    $_SESSION['id_rol_empresa'] = (int)$stmt2->fetchColumn();

    header("Location: mi_empresa.php");
    exit();
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mis Empresas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h3>Mis Empresas</h3>

    <?php if (empty($empresas)): ?>
        <div class="alert alert-info">No estás vinculado a ninguna empresa como Administrador o Contratador.</div>
    <?php else: ?>
        <form method="POST" class="mb-3">
            <div class="input-group">
                <label class="input-group-text" for="empresaSelect">Seleccionar Empresa</label>
                <select name="empresa_id" id="empresaSelect" class="form-select">
                    <?php foreach ($empresas as $e): ?>
                        <option value="<?= $e['id_empresa'] ?>"><?= htmlspecialchars($e['nombre_empresa']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary">Cargar Empresa</button>
            </div>
        </form>

        <div>
            <p>Selecciona una empresa para gestionarla (usuarios, información, logo, etc.).</p>
        </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>