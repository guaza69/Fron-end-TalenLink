<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db.php';
header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'Ocurrió un error desconocido.'];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? '');
    $password = trim($_POST["password"] ?? '');
    $errors = [];

    if (empty($email)) $errors[] = "Por favor ingresa tu email.";
    if (empty($password)) $errors[] = "Por favor ingresa tu contraseña.";

    if (empty($errors)) {
        $pdo = getDbConnection();

        if (!$pdo) {
            $response['message'] = "No se pudo conectar a la base de datos.";
            echo json_encode($response);
            exit;
        }

        $sql = "SELECT id, nombre, contrasena_hash, id_rol, foto_perfil 
                FROM usuario 
                WHERE email = :email";

        try {
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt->execute();

            if ($stmt->rowCount() === 1) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (password_verify($password, $row['contrasena_hash'])) {
                    $_SESSION["loggedin"] = true;
                    $_SESSION["user_id"] = $row['id'];
                    $_SESSION["user_name"] = $row['nombre'];
                    $_SESSION["id_rol"] = $row['id_rol'];
                    $_SESSION["foto_perfil"] = $row['foto_perfil'];
                    $_SESSION["profile_completed"] = false;

                    $response['success'] = true;
                    $response['message'] = "¡Bienvenido, " . htmlspecialchars($row['nombre']) . "!";
                    $response['redirect'] = BASE_URL . "dashboard.php";
                } else {
                    $errors[] = "La contraseña es incorrecta.";
                }
            } else {
                $errors[] = "No se encontró ninguna cuenta con ese email.";
            }
        } catch (PDOException $e) {
            error_log("Error en login: " . $e->getMessage());
            $response['message'] = "Error al intentar iniciar sesión: " . $e->getMessage();
        }
    }

    if (!empty($errors)) {
        $response['message'] = implode(" ", $errors);
    }
} else {
    $response['message'] = "Acceso no permitido. Este script solo acepta solicitudes POST.";
}

echo json_encode($response);
exit;
