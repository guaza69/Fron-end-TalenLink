<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'configuraciónInicial.php';

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true || !isset($_SESSION['id_empresa'])) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userRolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$empresaId = $_SESSION['id_empresa'] ?? null;
$esAdmin = ($userRolEmpresa == 1);

$link = getDbConnection();
$mensaje = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $esAdmin) {
    $nombre = trim($_POST['nombre_empresa'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $email = trim($_POST['email_contacto'] ?? '');
    $telefono = trim($_POST['telefono_contacto'] ?? '');
    $pais = trim($_POST['pais'] ?? '');
    $departamento = trim($_POST['departamento'] ?? '');
    $ciudad = trim($_POST['ciudad'] ?? '');
    $web = trim($_POST['url_sitio_web'] ?? '');

    try {
        // Actualizar campos básicos
        $stmt = $link->prepare("UPDATE EMPRESA SET nombre_empresa = ?, descripcion = ?, email_contacto = ?, telefono_contacto = ?, pais = ?, departamento = ?, ciudad = ?, url_sitio_web = ? WHERE id_empresa = ?");
        $stmt->execute([$nombre, $descripcion, $email, $telefono, $pais, $departamento, $ciudad, $web, $empresaId]);

        // Subir logo si se envió
        if (!empty($_FILES['logo_empresa']['name'])) {
            $nombreArchivo = basename($_FILES['logo_empresa']['name']);
            $directorioDestino = ROOT_PATH . 'uploads/logos_empresa/';
            $rutaDestino = $directorioDestino . $nombreArchivo;

            // Crear carpeta si no existe
            if (!is_dir($directorioDestino)) {
                mkdir($directorioDestino, 0755, true);
            }

            if (move_uploaded_file($_FILES['logo_empresa']['tmp_name'], $rutaDestino)) {
                // Guardar ruta del logo en la base de datos
                $stmt = $link->prepare("UPDATE EMPRESA SET logo_ruta = ? WHERE id_empresa = ?");
                $stmt->execute([$nombreArchivo, $empresaId]);
            } else {
                $error = "Error al subir el logo.";
            }
        }

        if (!$error) {
            $mensaje = "Datos de la empresa actualizados correctamente.";
        }

    } catch (PDOException $e) {
        $error = "Error al actualizar empresa: " . $e->getMessage();
    }
}

// Cargar datos actuales
$empresa = null;
try {
    $stmt = $link->prepare("SELECT * FROM EMPRESA WHERE id_empresa = ?");
    $stmt->execute([$empresaId]);
    $empresa = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error al cargar datos de la empresa: " . $e->getMessage();
}
?>

<div class="container mt-4">
    <h3 class="mb-3">Información de la Empresa</h3>

    <?php if ($mensaje): ?>
        <div class="alert alert-success"><?= htmlspecialchars($mensaje) ?></div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($empresa): ?>
        <form method="POST" enctype="multipart/form-data">
            <?php if (!empty($empresa['logo_ruta'])): ?>
                <div class="mb-3 text-center">
                    <img src="<?= BASE_URL . 'uploads/logos_empresa/' . htmlspecialchars($empresa['logo_ruta']) ?>" alt="Logo de la empresa" style="max-height: 150px;">
                </div>
            <?php endif; ?>

            <div class="mb-3">
                <label class="form-label">Nombre de la Empresa</label>
                <input type="text" name="nombre_empresa" class="form-control" value="<?= htmlspecialchars($empresa['nombre_empresa']) ?>" <?= !$esAdmin ? 'readonly' : '' ?> required>
            </div>
            <div class="mb-3">
                <label class="form-label">Descripción</label>
                <textarea name="descripcion" class="form-control" <?= !$esAdmin ? 'readonly' : '' ?>><?= htmlspecialchars($empresa['descripcion']) ?></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label">Correo de Contacto</label>
                <input type="email" name="email_contacto" class="form-control" value="<?= htmlspecialchars($empresa['email_contacto']) ?>" <?= !$esAdmin ? 'readonly' : '' ?> required>
            </div>
            <div class="mb-3">
                <label class="form-label">Teléfono</label>
                <input type="text" name="telefono_contacto" class="form-control" value="<?= htmlspecialchars($empresa['telefono_contacto']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">País</label>
                    <input type="text" name="pais" class="form-control" value="<?= htmlspecialchars($empresa['pais']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Departamento</label>
                    <input type="text" name="departamento" class="form-control" value="<?= htmlspecialchars($empresa['departamento']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Ciudad</label>
                    <input type="text" name="ciudad" class="form-control" value="<?= htmlspecialchars($empresa['ciudad']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Sitio Web</label>
                <input type="url" name="url_sitio_web" class="form-control" value="<?= htmlspecialchars($empresa['url_sitio_web']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
            </div>

            <!-- Mostrar logo actual si existe -->


            <!-- Subir nuevo logo si es admin -->
            <?php if ($esAdmin): ?>
                <div class="mb-3">
                    <label class="form-label">Subir nuevo logo</label>
                    <input type="file" name="logo_empresa" class="form-control" accept="image/*">
                </div>
                <div class="text-end">
                    <button type="submit" class="btn btn-primary">Actualizar Información</button>
                </div>
            <?php endif; ?>
        </form>
    <?php else: ?>
        <div class="alert alert-warning">No se pudo cargar la información de la empresa.</div>
    <?php endif; ?>
</div>
