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
    <title>Crear Empresa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/crear_empresa.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <style>
        .logo-preview {
            max-width: 200px;
            max-height: 200px;
            margin-bottom: 15px;
            display: none;
        }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>

<div class="container mt-5">
    <div class="form-container bg-light p-4 rounded shadow">
        <h2 class="mb-4 text-center">Registrar Nueva Empresa</h2>

        <?php if (!empty($_SESSION['mensaje_empresa'])): ?>
            <div class="alert alert-success"><?= htmlspecialchars($_SESSION['mensaje_empresa']) ?></div>
            <?php unset($_SESSION['mensaje_empresa']); ?>
        <?php elseif (!empty($_SESSION['error_empresa'])): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error_empresa']) ?></div>
            <?php unset($_SESSION['error_empresa']); ?>
        <?php endif; ?>

        <form method="POST" action="" enctype="multipart/form-data">
            <div class="mb-3">
                <label class="form-label">Nombre de la Empresa *</label>
                <input type="text" name="nombre_empresa" class="form-control" maxlength="255" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Logo de la Empresa</label>
                <input type="file" name="logo" id="logoInput" class="form-control" accept="image/jpeg, image/png, image/gif">
                <img id="logoPreview" class="logo-preview img-thumbnail mt-2" src="#" alt="Vista previa del logo">
            </div>
            
            <div class="mb-3">
                <label class="form-label">Descripción</label>
                <textarea name="descripcion" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Correo de Contacto *</label>
                <input type="email" name="email_contacto" class="form-control" maxlength="255" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Teléfono</label>
                <input type="text" name="telefono_contacto" class="form-control">
            </div>
            
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label class="form-label">País</label>
                    <input type="text" name="pais" class="form-control">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Departamento</label>
                    <input type="text" name="departamento" class="form-control">
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Ciudad</label>
                    <input type="text" name="ciudad" class="form-control">
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Sitio Web</label>
                <input type="url" name="url_sitio_web" class="form-control">
            </div>
            
            <div class="text-center">
                <button type="submit" class="btn btn-primary">Registrar Empresa</button>
                <a href="<?= BASE_URL ?>dashboard.php" class="btn btn-secondary ms-2">Cancelar</a>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Vista previa del logo
    document.getElementById('logoInput').addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(event) {
                const preview = document.getElementById('logoPreview');
                preview.src = event.target.result;
                preview.style.display = 'block';
            }
            reader.readAsDataURL(file);
        }
    });
</script>
</body>
</html>