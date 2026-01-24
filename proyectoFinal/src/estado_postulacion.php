<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION["user_id"]) || $_SESSION["loggedin"] !== true) {
    header("Location: bienvenida.php");
    exit();
}

$link = getDbConnection();
$userId = $_SESSION["user_id"];
$rolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$empresaId = $_SESSION['id_empresa'] ?? null;

$ofertaId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$ofertaId) {
    echo "<div class='alert alert-danger'>Oferta no especificada.</div>";
    exit();
}

// Obtener datos de la oferta
$sql = "SELECT O.*, E.nombre_empresa, O.id_creador_oferta
        FROM OFERTA_TRABAJO O
        JOIN EMPRESA E USING (id_empresa)
        WHERE O.id_oferta = ?";
$stmt = $link->prepare($sql);
$stmt->execute([$ofertaId]);
$oferta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$oferta) {
    echo "<div class='alert alert-danger'>Oferta no encontrada.</div>";
    exit();
}

// Permisos: Solo creador o admin/contratador de empresa
$esAdmin = in_array($rolEmpresa, [1, 2]);
if (!$esAdmin || ($oferta['id_creador_oferta'] != $userId && $rolEmpresa != 1)) {
    echo "<div class='alert alert-danger'>No tienes permisos para ver esta oferta.</div>";
    exit();
}

// Procesar acciones contratar/rechazar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'], $_POST['id_usuario'])) {
    $idUsuario = (int)$_POST['id_usuario'];
    $accion = $_POST['accion'];
    $nuevoEstado = '';

    if ($accion === 'contratar') {
        $nuevoEstado = 'Contratado';
    } elseif ($accion === 'rechazar') {
        $nuevoEstado = 'Rechazado';
    }

    if ($nuevoEstado) {
        $update = $link->prepare("UPDATE POSTULACION SET estado_postulacion = ? WHERE id_usuario = ? AND id_oferta = ?");
        $update->execute([$nuevoEstado, $idUsuario, $ofertaId]);
    }
}

// Obtener postulantes
$sql = "SELECT U.id, U.nombre, U.email, U.foto_perfil, U.DNI, U.cargo, U.fecha_ingreso, U.ruta_hdv,
               P.estado_postulacion,
               GROUP_CONCAT(DISTINCT H.nombre_habilidad ORDER BY H.nombre_habilidad SEPARATOR ', ') AS habilidades,
               GROUP_CONCAT(DISTINCT CONCAT(EL.titulo_puesto, ' en ', EL.empresa_nombre, ' (',
                   DATE_FORMAT(EL.fecha_inicio,'%Y-%m'), '–',
                   IF(EL.fecha_fin IS NULL,'Presente',DATE_FORMAT(EL.fecha_fin,'%Y-%m')), ')') SEPARATOR '||') AS experiencias,
               GROUP_CONCAT(DISTINCT CONCAT(ES.titulo_grado, ' en ', ES.institucion, ' (',
                   DATE_FORMAT(ES.fecha_inicio,'%Y-%m'), '–',
                   IF(ES.fecha_fin IS NULL,'Presente',DATE_FORMAT(ES.fecha_fin,'%Y-%m')), ')') SEPARATOR '||') AS estudios
        FROM POSTULACION P
        JOIN USUARIO U ON P.id_usuario = U.id
        LEFT JOIN USUARIO_HABILIDAD UH ON U.id = UH.id_usuario
        LEFT JOIN HABILIDAD H ON UH.id_habilidad = H.id_habilidad
        LEFT JOIN EXPERIENCIA_LABORAL EL ON U.id = EL.id_usuario
        LEFT JOIN ESTUDIO ES ON U.id = ES.id_usuario
        WHERE P.id_oferta = ?
        GROUP BY U.id";
$stmt = $link->prepare($sql);
$stmt->execute([$ofertaId]);
$postulantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Detalle Oferta – <?= htmlspecialchars($oferta['titulo_oferta']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="container mt-4">
    <h2><?= htmlspecialchars($oferta['titulo_oferta']) ?></h2>
    <p><strong>Empresa:</strong> <?= htmlspecialchars($oferta['nombre_empresa']) ?></p>
    <p><strong>Salario:</strong> $<?= number_format($oferta['presupuesto_min'], 2) ?> – $<?= number_format($oferta['presupuesto_max'], 2) ?></p>
    <p><strong>Ubicación:</strong> <?= htmlspecialchars($oferta['ubicacion']) ?> / <?= htmlspecialchars($oferta['modalidad']) ?></p>
    <p><strong>Descripción:</strong> <?= nl2br(htmlspecialchars($oferta['descripcion_oferta'])) ?></p>
    <p><strong>Requisitos:</strong> <?= nl2br(htmlspecialchars($oferta['requisitos'])) ?></p>

    <hr>
    <h3>Postulantes (<?= count($postulantes) ?>)</h3>

    <?php if (empty($postulantes)): ?>
        <p>No hay candidatos aún.</p>
    <?php else: ?>
        <?php foreach ($postulantes as $u): ?>
            <div class="card mb-3">
                <div class="row g-0">
                    <div class="col-md-2">
                        <?php
                        $img = BASE_URL . 'images/default-profile.jpg';
                        if (!empty($u['foto_perfil'])) {
                            $fp = ROOT_PATH . 'uploads/profile_pictures/' . basename($u['foto_perfil']);
                            if (file_exists($fp)) $img = BASE_URL . 'uploads/profile_pictures/' . basename($u['foto_perfil']);
                        }
                        ?>
                        <img src="<?= htmlspecialchars($img) ?>" class="img-fluid rounded-start" alt="Foto">
                    </div>
                    <div class="col-md-10">
                        <div class="card-body">
                            <h5 class="card-title"><?= htmlspecialchars($u['nombre']) ?> – <?= htmlspecialchars($u['cargo']) ?></h5>
                            <p><strong>Email:</strong> <?= htmlspecialchars($u['email']) ?> | <strong>DNI:</strong> <?= htmlspecialchars($u['DNI']) ?></p>
                            <p><strong>Ingreso:</strong> <?= date("Y-m", strtotime($u['fecha_ingreso'])) ?></p>

                            <?php if ($u['habilidades']): ?>
                                <p><strong>Habilidades:</strong> <?= htmlspecialchars($u['habilidades']) ?></p>
                            <?php endif; ?>

                            <?php if ($u['experiencias']):
                                $exps = explode('||', $u['experiencias']); ?>
                                <p><strong>Experiencia:</strong>
                                <?php foreach ($exps as $exp): ?>
                                    <br>– <?= htmlspecialchars($exp) ?>
                                <?php endforeach; ?>
                                </p>
                            <?php endif; ?>

                            <?php if ($u['estudios']):
                                $ests = explode('||', $u['estudios']); ?>
                                <p><strong>Estudios:</strong>
                                <?php foreach ($ests as $est): ?>
                                    <br>– <?= htmlspecialchars($est) ?>
                                <?php endforeach; ?>
                                </p>
                            <?php endif; ?>

                            <?php if (!empty($u['ruta_hdv'])): ?>
                                <p><strong>CV:</strong>
                                    <a href="<?= BASE_URL . 'uploads/cvs/' . basename($u['ruta_hdv']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                        Ver / Descargar
                                    </a>
                                </p>
                            <?php endif; ?>

                            <div class="mt-3 d-flex gap-2">
                                <a href="chat_oferta.php?oferta=<?= $ofertaId ?>&usuario=<?= $u['id'] ?>" class="btn btn-primary btn-sm">Chat</a>

                                <?php if ($u['estado_postulacion'] === 'Contratado'): ?>
                                    <span class="badge bg-success">Contratado</span>
                                <?php elseif ($u['estado_postulacion'] === 'Rechazado'): ?>
                                    <span class="badge bg-danger">Rechazado</span>
                                <?php else: ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="id_usuario" value="<?= $u['id'] ?>">
                                        <button name="accion" value="contratar" class="btn btn-success btn-sm" onclick="return confirm('¿Deseas contratar a este usuario?')">Contratar</button>
                                        <button name="accion" value="rechazar" class="btn btn-danger btn-sm" onclick="return confirm('¿Deseas rechazar a este usuario?')">Rechazar</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
