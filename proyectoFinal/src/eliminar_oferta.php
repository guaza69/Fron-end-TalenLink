<?php
require_once 'configuraciónInicial.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['loggedin'] !== true) {
    header("Location: bienvenida.php");
    exit();
}

$userId = $_SESSION['user_id'];
$idRolEmpresa = $_SESSION['id_rol_empresa'] ?? null;
$idEmpresa = $_SESSION['id_empresa'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_oferta'])) {
    $idOferta = intval($_POST['id_oferta']);

    try {
        $pdo = getDbConnection();

        // Verificar que el usuario sea el creador y tenga rol válido
        $stmt = $pdo->prepare("SELECT id_creador_oferta FROM OFERTA_TRABAJO WHERE id_oferta = ?");
        $stmt->execute([$idOferta]);
        $oferta = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($oferta && $oferta['id_creador_oferta'] == $userId && in_array($idRolEmpresa, [1, 2])) {
            // Eliminar la oferta y sus postulaciones
            $pdo->beginTransaction();

            $pdo->prepare("DELETE FROM POSTULACION WHERE id_oferta = ?")->execute([$idOferta]);
            $pdo->prepare("DELETE FROM OFERTA_TRABAJO WHERE id_oferta = ?")->execute([$idOferta]);

            $pdo->commit();

            $_SESSION['mensaje'] = "La oferta fue eliminada correctamente.";
        } else {
            $_SESSION['mensaje'] = "No tienes permisos para eliminar esta oferta.";
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['mensaje'] = "Error al eliminar la oferta: " . $e->getMessage();
    }
}

header("Location: ofertas_empleo.php");
exit();
