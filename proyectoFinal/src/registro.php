<?php
// registro.php - Versión funcional para Aiven/Render
require_once 'configuraciónInicial.php'; // Cambiado para usar la config con SSL
header('Content-Type: application/json');

$response = [
    'success' => false,
    'message' => 'Ocurrió un error desconocido.'
];

if($_SERVER["REQUEST_METHOD"] == "POST"){
    // Inicializar variables
    $nombre = $email = $password = $confirm_password = '';
    $errors = [];

    // --- Validación del campo 'nombre' ---
    if(empty(trim($_POST["nombre"]))){
        $errors[] = "Por favor ingresa tu nombre.";
    } else {
        $nombre = trim($_POST["nombre"]);
        error_log("Nombre recibido: " . $nombre);
    }

    // --- Validación del campo 'email' ---
    if(empty(trim($_POST["email"]))){
        $errors[] = "Por favor ingresa un email.";
    } else {
        $email = trim($_POST["email"]);
        if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
            $errors[] = "El email ingresado no es válido.";
        }
        error_log("Email recibido: " . $email);
    }

    // --- Validación de contraseña ---
    if(empty(trim($_POST["password"]))){
        $errors[] = "Por favor ingresa una contraseña.";
    } elseif(strlen(trim($_POST["password"])) < 6){
        $errors[] = "La contraseña debe tener al menos 6 caracteres.";
    } else {
        $password = trim($_POST["password"]);
    }

    // --- Validación de confirmar contraseña ---
    if(empty(trim($_POST["confirm_password"]))){
        $errors[] = "Por favor confirma la contraseña.";
    } else {
        $confirm_password = trim($_POST["confirm_password"]);
        if($password != $confirm_password){
            $errors[] = "Las contraseñas no coinciden.";
        }
    }

    error_log("Datos a registrar - Nombre: $nombre, Email: $email");

    if(empty($errors)){
        try {
            $pdo = getDbConnection();

            // Verificar si el email ya existe (Tabla en Mayúsculas para Aiven)
            $sql_check_email = "SELECT id FROM USUARIO WHERE email = :email";
            $stmt_check = $pdo->prepare($sql_check_email);
            $stmt_check->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt_check->execute();
            
            if($stmt_check->rowCount() > 0){
                $errors[] = "Este email ya está registrado.";
            }
        } catch (PDOException $e) {
            error_log('Error al verificar email: ' . $e->getMessage());
            $errors[] = "Error al verificar el email en la base de datos.";
        }

        // Si no hay errores después de la verificación, proceder con el registro
        if(empty($errors)){
            // SQL con nombres de tabla USUARIO en mayúsculas
            $sql_insert = "INSERT INTO USUARIO (
                            nombre, 
                            email, 
                            contrasena_hash, 
                            cargo, 
                            salario_base, 
                            id_rol, 
                            fecha_ingreso
                            ) VALUES (
                            :nombre, 
                            :email, 
                            :password_hash, 
                            :cargo, 
                            :salario_base, 
                            :id_rol, 
                            CURRENT_DATE
                            )";

            try {
                $stmt_insert = $pdo->prepare($sql_insert);
                
                $param_password_hash = password_hash($password, PASSWORD_DEFAULT);
                $param_cargo = 'Nuevo Ingreso';
                $param_salario_base = 0.0;
                $param_id_rol = 2; // Rol estándar de USUARIO

                $stmt_insert->bindParam(':nombre', $nombre, PDO::PARAM_STR);
                $stmt_insert->bindParam(':email', $email, PDO::PARAM_STR);
                $stmt_insert->bindParam(':password_hash', $param_password_hash, PDO::PARAM_STR);
                $stmt_insert->bindParam(':cargo', $param_cargo, PDO::PARAM_STR);
                $stmt_insert->bindParam(':salario_base', $param_salario_base);
                $stmt_insert->bindParam(':id_rol', $param_id_rol, PDO::PARAM_INT);

                if($stmt_insert->execute()){
                    $response['success'] = true;
                    $response['message'] = "¡Registro exitoso! Ya puedes iniciar sesión.";
                    $response['user_data'] = [
                        'nombre' => $nombre,
                        'email' => $email
                    ];
                } else {
                    $errorInfo = $stmt_insert->errorInfo();
                    error_log("Error al ejecutar inserción: " . print_r($errorInfo, true));
                    $response['message'] = "No se pudo completar el registro. Inténtalo de nuevo.";
                }
            } catch (PDOException $e) {
                error_log('Error en inserción: ' . $e->getMessage());
                $response['message'] = "Error interno del servidor al procesar el registro.";
            }
        }
    }
    
    // Si hay errores acumulados (validación o BD), sobrescribir respuesta
    if(!empty($errors)){
        $response['success'] = false;
        $response['message'] = implode(" ", $errors);
        $response['errors'] = $errors;
    }
} else {
    $response['message'] = "Método no permitido.";
}

echo json_encode($response);
exit();
?>