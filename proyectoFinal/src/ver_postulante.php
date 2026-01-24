<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo "<div class='alert alert-danger'>ID no válido.</div>";
    exit;
}

$id_usuario = (int)$_GET['id'];

$link = getDbConnection();

$stmt = $link->prepare("SELECT * FROM USUARIO WHERE id = ?");
$stmt->execute([$id_usuario]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    echo "<div class='alert alert-danger'>Usuario no encontrado.</div>";
    exit;
}

// Cargar relaciones
$experiencias = $link->prepare("SELECT * FROM EXPERIENCIA_LABORAL WHERE id_usuario = ?");
$experiencias->execute([$id_usuario]);
$experiencias = $experiencias->fetchAll(PDO::FETCH_ASSOC);

$estudios = $link->prepare("SELECT * FROM ESTUDIO WHERE id_usuario = ?");
$estudios->execute([$id_usuario]);
$estudios = $estudios->fetchAll(PDO::FETCH_ASSOC);

$habilidades = $link->prepare("
    SELECT H.nombre_habilidad, UH.nivel_dominio 
    FROM USUARIO_HABILIDAD UH 
    JOIN HABILIDAD H ON UH.id_habilidad = H.id_habilidad 
    WHERE UH.id_usuario = ?");
$habilidades->execute([$id_usuario]);
$habilidades = $habilidades->fetchAll(PDO::FETCH_ASSOC);

// Mostrar
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Perfil del Postulante</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/dashboard_styles.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/navbar_styles.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container mt-4">
    <h3 class="mb-4">Perfil de <?= htmlspecialchars($usuario['nombre']) ?></h3>

    <div class="row">
        <div class="col-md-4 text-center">
            <?php
            $foto = BASE_URL . 'images/default-profile.jpg';
            if (!empty($usuario['foto_perfil']) && file_exists(ROOT_PATH . 'uploads/profile_pictures/' . basename($usuario['foto_perfil']))) {
                $foto = BASE_URL . 'uploads/profile_pictures/' . basename($usuario['foto_perfil']);
            }
            ?>
            <img src="<?= $foto ?>" class="img-fluid rounded" style="max-height: 250px;">
            <p class="mt-2">
                <strong>Correo:</strong> <?= htmlspecialchars($usuario['email']) ?><br>
                <strong>Teléfono:</strong> <?= htmlspecialchars($usuario['telefono']) ?><br>
                <strong>Ciudad:</strong> <?= htmlspecialchars($usuario['ciudad']) ?>
            </p>
            <?php if ($usuario['ruta_hdv']): ?>
                <a href="<?= BASE_URL ?>uploads/cv/<?= htmlspecialchars($usuario['ruta_hdv']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">Ver Hoja de Vida</a>
            <?php endif; ?>
        </div>

        <div class="col-md-8">
            <h5>Experiencia Laboral</h5>
            <?php if ($experiencias): ?>
                <ul class="list-group mb-3">
                    <?php foreach ($experiencias as $exp): ?>
                        <li class="list-group-item">
                            <strong><?= $exp['titulo_puesto'] ?> en <?= $exp['empresa_nombre'] ?></strong><br>
                            <?= $exp['fecha_inicio'] ?> a <?= $exp['fecha_fin'] ?? 'Actualidad' ?><br>
                            <?= $exp['descripcion'] ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>No hay experiencia registrada.</p>
            <?php endif; ?>

            <h5>Estudios</h5>
            <?php if ($estudios): ?>
                <ul class="list-group mb-3">
                    <?php foreach ($estudios as $est): ?>
                        <li class="list-group-item">
                            <strong><?= $est['titulo_grado'] ?> en <?= $est['institucion'] ?></strong><br>
                            <?= $est['fecha_inicio'] ?> a <?= $est['fecha_fin'] ?? 'Actualidad' ?><br>
                            <?= $est['descripcion'] ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>No hay estudios registrados.</p>
            <?php endif; ?>

            <h5>Habilidades</h5>
            <?php if ($habilidades): ?>
                <ul class="list-group">
                    <?php foreach ($habilidades as $hab): ?>
                        <li class="list-group-item"><?= $hab['nombre_habilidad'] ?> (<?= $hab['nivel_dominio'] ?>)</li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>No hay habilidades registradas.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>
