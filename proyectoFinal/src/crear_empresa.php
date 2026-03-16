<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'configuraciónInicial.php';

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: " . BASE_URL . "bienvenida.php");
    exit();
}

$userName = $_SESSION["user_name"] ?? 'Usuario';
$userRoleGlobal = $_SESSION["id_rol"] ?? 2;

$link = getDbConnection();
$_SESSION['error_empresa'] = '';
$_SESSION['mensaje_empresa'] = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre       = trim($_POST['nombre_empresa'] ?? '');
    $descripcion  = trim($_POST['descripcion'] ?? '');
    $email        = trim($_POST['email_contacto'] ?? '');
    $telefono     = trim($_POST['telefono_contacto'] ?? '');
    $pais         = trim($_POST['pais'] ?? '');
    $departamento = trim($_POST['departamento'] ?? '');
    $ciudad       = trim($_POST['ciudad'] ?? '');
    $web          = trim($_POST['url_sitio_web'] ?? '');
    $logo_ruta    = '';

    // Validación del formulario
    if (empty($nombre) || empty($email)) {
        $_SESSION['error_empresa'] = 'El nombre de la empresa y el correo de contacto son obligatorios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['error_empresa'] = 'El correo de contacto no es válido.';
    } elseif (strlen($nombre) > 255 || strlen($email) > 255) {
        $_SESSION['error_empresa'] = 'El nombre o correo exceden el límite de caracteres permitido.';
    } else {
        try {
            // Verificar que no exista otra empresa con el mismo nombre
            $check = $link->prepare("SELECT COUNT(*) FROM EMPRESA WHERE nombre_empresa = ?");
            $check->execute([$nombre]);

            if ($check->fetchColumn() > 0) {
                $_SESSION['error_empresa'] = 'Ya existe una empresa registrada con ese nombre.';
            } else {
                // Procesar la imagen del logo si se subió
                if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
                    $uploadDir = ROOT_PATH . 'uploads/logos_empresa/';
                    if (!file_exists($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }

                    $fileExt = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
                    $fileName = uniqid('logo_') . '.' . strtolower($fileExt);
                    $allowedTypes = ['jpg', 'jpeg', 'png', 'gif'];

                    if (in_array(strtolower($fileExt), $allowedTypes)) {
                        if (move_uploaded_file($_FILES['logo']['tmp_name'], $uploadDir . $fileName)) {
                            $logo_ruta = $fileName;
                        } else {
                            $_SESSION['error_empresa'] = 'Error al subir el archivo del logo.';
                        }
                    } else {
                        $_SESSION['error_empresa'] = 'Formato de archivo no permitido. Use JPG, PNG o GIF.';
                    }
                }

                if (empty($_SESSION['error_empresa'])) {
                    // Insertar empresa
                    $stmt = $link->prepare("INSERT INTO EMPRESA (
                        nombre_empresa, descripcion, email_contacto, telefono_contacto, 
                        pais, departamento, ciudad, url_sitio_web, logo_ruta
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([
                        $nombre, $descripcion, $email, $telefono, 
                        $pais, $departamento, $ciudad, $web, $logo_ruta
                    ]);

                    $empresaId = $link->lastInsertId();

                    // Actualizar rol del usuario a TRABAJADOR (id=3)
                    $stmtUpdate = $link->prepare("UPDATE USUARIO SET id_rol = 3 WHERE id = ?");
                    $stmtUpdate->execute([$_SESSION['user_id']]);

                    // Insertar en tabla USUARIO_EMPRESA (relación usuario-empresa-rol)
                    $stmt2 = $link->prepare("INSERT INTO USUARIO_EMPRESA (id_usuario, id_empresa, id_rol_empresa) VALUES (?, ?, ?)");
                    $stmt2->execute([$_SESSION['user_id'], $empresaId, 1]); // 1 = Administrador Empresa

                    // Actualizar datos de sesión
                    $_SESSION['id_empresa'] = $empresaId;
                    $_SESSION['id_rol_empresa'] = 1;
                    $_SESSION['id_rol'] = 3; // Actualizar a TRABAJADOR
                    $_SESSION['mensaje_empresa'] = 'Empresa registrada exitosamente.';

                    header("Location: " . BASE_URL . "dashboard.php?empresa_creada=1");
                    exit();
                }
            }
        } catch (PDOException $e) {
            $_SESSION['error_empresa'] = 'Error al registrar empresa: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Empresa - TalentLink</title>
    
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
        /* Ajustes específicos de "Crear Empresa" respetando el estilo Dashboard Premium */
        
        .form-grid-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .cover-photo-area {
            height: 140px;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border-radius: 12px 12px 0 0;
            position: relative;
        }

        .upload-logo-wrapper {
            position: relative;
            width: 120px;
            height: 120px;
            margin: -60px auto 20px auto;
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            border: 4px solid white;
            z-index: 10;
        }

        .upload-logo-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 12px;
            display: none;
        }

        .upload-logo-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .upload-logo-wrapper:hover .upload-logo-placeholder {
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

        /* Ocultar input file original */
        input[type="file"] {
            display: none;
        }
        
        .upload-btn-overlay {
            position: absolute;
            bottom: -10px;
            right: -10px;
            background: var(--primary-color);
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 10px rgba(0, 166, 128, 0.3);
            border: 3px solid white;
            transition: transform 0.2s ease;
        }
        
        .upload-btn-overlay:hover {
            transform: scale(1.1);
        }
    </style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container mt-5 mb-5 form-grid-container">
    
    <div class="d-flex justify-content-between align-items-center mb-4 text-center d-block">
        <h1 class="dash-title">Registra tu Empresa</h1>
        <p class="dash-subtitle mb-0">Comienza a publicar empleos y crear un excelente equipo de trabajo.</p>
    </div>

    <?php if (!empty($_SESSION['mensaje_empresa'])): ?>
        <div class="alert alert-success alert-custom alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-check-circle me-2"></i> <?= htmlspecialchars($_SESSION['mensaje_empresa']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
        <?php unset($_SESSION['mensaje_empresa']); ?>
    <?php elseif (!empty($_SESSION['error_empresa'])): ?>
        <div class="alert alert-danger alert-custom alert-dismissible fade show shadow-sm" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i> <?= htmlspecialchars($_SESSION['error_empresa']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
        </div>
        <?php unset($_SESSION['error_empresa']); ?>
    <?php endif; ?>

    <div class="dash-card p-0 overflow-hidden">
        <!-- Portada Oscura -->
        <div class="cover-photo-area"></div>
        
        <form method="POST" action="" enctype="multipart/form-data" class="p-4 p-md-5 pt-0">
            
            <!-- Zona de Subida de Logo -->
            <div class="upload-logo-wrapper" onclick="document.getElementById('logoInput').click()">
                <div class="upload-logo-placeholder" id="logoPlaceholder" style="text-align: center;">
                    <i class="fas fa-building fa-2x mb-1"></i>
                    <span style="font-size: 0.75rem; font-weight: 600;">Subir Logo</span>
                </div>
                <img id="logoPreview" src="#" alt="Vista previa">
                <div class="upload-btn-overlay">
                    <i class="fas fa-camera"></i>
                </div>
            </div>
            
            <input type="file" name="logo" id="logoInput" accept="image/jpeg, image/png, image/gif">
            
            <div class="text-center mb-5">
                <span class="text-muted" style="font-size: 0.85rem;"><i class="fas fa-info-circle me-1"></i> Format: JPG, PNG o GIF. Recomendado: 200x200px.</span>
            </div>

            <!-- Información General -->
            <h5 class="dash-card-title mb-4" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <i class="fas fa-info-circle text-muted"></i> Información General
            </h5>
            
            <div class="row g-4 mb-4">
                <div class="col-md-12">
                    <label class="form-label">Nombre de la Empresa <span class="text-danger">*</span></label>
                    <input type="text" name="nombre_empresa" class="form-control" placeholder="Ej. TechCorp LATAM" maxlength="255" required>
                </div>
                
                <div class="col-md-12">
                    <label class="form-label">Descripción de la Empresa</label>
                    <textarea name="descripcion" class="form-control" rows="4" placeholder="¿A qué se dedica tu empresa? Breve resumen..."></textarea>
                </div>
            </div>

            <!-- Contacto & Ubicación -->
            <h5 class="dash-card-title mb-4 mt-5" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <i class="fas fa-map-marker-alt text-muted"></i> Contacto y Ubicación
            </h5>
            
            <div class="row g-4 mb-4">
                <div class="col-md-6">
                    <label class="form-label">Correo de Contacto <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-envelope text-muted"></i></span>
                        <input type="email" name="email_contacto" class="form-control border-start-0" placeholder="contacto@empresa.com" maxlength="255" required style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
                
                <div class="col-md-6">
                    <label class="form-label">Teléfono</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-phone text-muted"></i></span>
                        <input type="text" name="telefono_contacto" class="form-control border-start-0" placeholder="+57 300 000 0000" style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">País</label>
                    <input type="text" name="pais" class="form-control" placeholder="Ej. Colombia">
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Departamento</label>
                    <input type="text" name="departamento" class="form-control" placeholder="Ej. Valle del Cauca">
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Ciudad</label>
                    <input type="text" name="ciudad" class="form-control" placeholder="Ej. Cali">
                </div>
                
                <div class="col-md-12">
                    <label class="form-label">Sitio Web Oficial</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0" style="border-radius: 8px 0 0 8px;"><i class="fas fa-globe text-muted"></i></span>
                        <input type="url" name="url_sitio_web" class="form-control border-start-0" placeholder="https://www.tuempresa.com" style="border-radius: 0 8px 8px 0;">
                    </div>
                </div>
            </div>

            <!-- Acciones -->
            <div class="d-flex justify-content-end gap-3 mt-5 pt-3" style="border-top: 1px solid var(--border-color);">
                <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-outline-dash" style="color: var(--text-muted);">Cancelar</a>
                <button type="submit" class="btn-dash-primary px-5"><i class="fas fa-rocket me-2"></i> Crear Empresa</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Lógica para previsualización dinámica del logo
    document.getElementById('logoInput').addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(event) {
                const preview = document.getElementById('logoPreview');
                const placeholder = document.getElementById('logoPlaceholder');
                
                preview.src = event.target.result;
                preview.style.display = 'block';
                placeholder.style.display = 'none';
            }
            reader.readAsDataURL(file);
        }
    });
</script>
</body>
</html>