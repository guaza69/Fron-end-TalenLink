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

<div class="company-info-card mx-auto" style="max-width: 900px;">
    <div class="text-center mb-4">
        <h3 class="fw-bold text-dark mb-1">Información Corporativa</h3>
        <p class="text-muted">Administra los detalles base de la empresa para procesos y vacantes.</p>
    </div>

    <?php if ($mensaje): ?>
        <div class="alert alert-success border-0 bg-success bg-opacity-10 text-success fw-bold rounded-3 mb-4"><i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($mensaje) ?></div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger border-0 bg-danger bg-opacity-10 text-danger fw-bold rounded-3 mb-4"><i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($empresa): ?>
        <form method="POST" enctype="multipart/form-data">
            
            <div class="company-logo-wrapper position-relative" <?= $esAdmin ? 'onclick="document.getElementById(\'logo_input\').click()" title="Haz clic para cambiar logo"' : '' ?>>
                <?php if (!empty($empresa['logo_ruta'])): ?>
                    <img src="<?= BASE_URL . 'uploads/logos_empresa/' . htmlspecialchars($empresa['logo_ruta']) ?>" alt="Logo de la empresa" id="logo_preview">
                <?php else: ?>
                    <i class="fas fa-building company-logo-icon" id="logo_icon_placeholder"></i>
                    <img src="" alt="Previsualización" id="logo_preview" style="display:none;">
                <?php endif; ?>
                
                <?php if ($esAdmin): ?>
                <div class="position-absolute w-100 h-100 top-0 start-0 d-flex flex-column align-items-center justify-content-center bg-dark bg-opacity-50 text-white rounded-3 opacity-0 hover-overlay transition" style="opacity: 0; transition: opacity 0.2s;" onmouseover="this.style.opacity=1" onmouseout="this.style.opacity=0">
                    <i class="fas fa-camera fs-4 mb-1"></i>
                    <span style="font-size:0.8rem; font-weight:600;">Cambiar Logo</span>
                </div>
                <input type="file" name="logo_empresa" id="logo_input" class="d-none" accept="image/*" onchange="previewLogo(this)">
                <?php endif; ?>
            </div>

            <div class="row g-4 mt-2">
                <div class="col-md-12">
                    <label class="form-label form-label">Nombre de la Empresa</label>
                    <input type="text" name="nombre_empresa" class="form-control" value="<?= htmlspecialchars($empresa['nombre_empresa']) ?>" <?= !$esAdmin ? 'readonly' : '' ?> required>
                </div>
                
                <div class="col-md-12">
                    <label class="form-label form-label">Descripción o Presentación</label>
                    <textarea name="descripcion" class="form-control" rows="4" style="resize:none;" <?= !$esAdmin ? 'readonly' : '' ?>><?= htmlspecialchars($empresa['descripcion']) ?></textarea>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label form-label"><i class="fas fa-envelope text-muted me-2"></i>Correo de Contacto</label>
                    <input type="email" name="email_contacto" class="form-control" value="<?= htmlspecialchars($empresa['email_contacto']) ?>" <?= !$esAdmin ? 'readonly' : '' ?> required>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label form-label"><i class="fas fa-phone text-muted me-2"></i>Teléfono / Celular</label>
                    <input type="text" name="telefono_contacto" class="form-control" value="<?= htmlspecialchars($empresa['telefono_contacto']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label form-label"><i class="fas fa-globe-americas text-muted me-2"></i>País</label>
                    <input type="text" name="pais" class="form-control" value="<?= htmlspecialchars($empresa['pais']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label form-label"><i class="fas fa-map-marker-alt text-muted me-2"></i>Estado / Depto</label>
                    <input type="text" name="departamento" class="form-control" value="<?= htmlspecialchars($empresa['departamento']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label form-label"><i class="fas fa-city text-muted me-2"></i>Ciudad</label>
                    <input type="text" name="ciudad" class="form-control" value="<?= htmlspecialchars($empresa['ciudad']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>

                <div class="col-md-12">
                    <label class="form-label form-label"><i class="fas fa-link text-muted me-2"></i>Sitio Web</label>
                    <input type="url" name="url_sitio_web" class="form-control" placeholder="https://..." value="<?= htmlspecialchars($empresa['url_sitio_web']) ?>" <?= !$esAdmin ? 'readonly' : '' ?>>
                </div>
            </div>

            <?php if ($esAdmin): ?>
                <div class="text-center mt-5">
                    <button type="submit" class="btn btn-premium w-100 justify-content-center">
                        <i class="fas fa-save"></i> Guardar Cambios
                    </button>
                </div>
            <?php endif; ?>
        </form>
    <?php else: ?>
        <div class="alert alert-warning border-0 bg-warning bg-opacity-10 text-warning-emphasis fw-bold rounded-3">
            <i class="fas fa-info-circle me-2"></i> No se pudo cargar la información de la empresa.
        </div>
    <?php endif; ?>
</div>

<script>
// Script para previsualizar el logo de la empresa antes de guardarlo
function previewLogo(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();
        
        reader.onload = function(e) {
            const preview = document.getElementById('logo_preview');
            const placeholder = document.getElementById('logo_icon_placeholder');
            
            preview.src = e.target.result;
            preview.style.display = 'block';
            
            if (placeholder) {
                placeholder.style.display = 'none';
            }
        }
        
        reader.readAsDataURL(input.files[0]); // convertir a base64 string
    }
}
</script>
