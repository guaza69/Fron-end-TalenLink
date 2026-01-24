<?php
// configuraciónInicial.php
if (!function_exists('setTempSessionData')) {
    function setTempSessionData($key, $data) {
        $_SESSION['temp_data'][$key] = $data;
    }
}

if (!function_exists('getTempSessionData')) {
    function getTempSessionData($key, $clear = true) {
        $data = $_SESSION['temp_data'][$key] ?? null;
        if ($clear) {
            unset($_SESSION['temp_data'][$key]);
        }
        return $data;
    }
}
// Iniciar sesión si no está iniciada.
// Es crucial que esto esté al principio de cualquier script que use sesiones,
// antes de que se envíe cualquier salida al navegador (HTML, espacios en blanco, etc.).
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// --- Configuración de errores para depuración (¡QUITAR O DESHABILITAR EN PRODUCCIÓN!) ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// --------------------------------------------------------------------------------------

// Definir la URL base de tu aplicación
// Usamos if (!defined()) para evitar advertencias si la constante ya fue definida.
if (!defined('BASE_URL')) {
    // ¡IMPORTANTE! Cambia esta ruta a la URL real donde está tu carpeta 'src'.
    // Basado en tu URL: http://localhost/proyectoFinal/src/configurar_perfil.php
    define('BASE_URL', 'http://localhost/proyectoFinal/src/');
}

// Definir la ruta raíz física del proyecto para incluir archivos de forma segura.
if (!defined('ROOT_PATH')) {
    // Hemos eliminado la doble definición y hemos optado por la que incluye 'src/'
    // ya que tu BASE_URL también incluye 'src/'. Esto asegura consistencia.
    // $_SERVER['DOCUMENT_ROOT'] suele apuntar a 'C:/xampp/htdocs/' o '/var/www/html/'.
    // Asegúrate de que la ruta completa refleje la ubicación real de tu carpeta 'src'.
    define('ROOT_PATH', $_SERVER['DOCUMENT_ROOT'] . '/proyectoFinal/src/');
    // Si la línea anterior no funciona para ti, puedes usar una ruta absoluta manual como esta:
    // define('ROOT_PATH', 'C:/Users/Angel/Documents/Visual Studio/PHP/proyectoFinal/src/');
    // O si tu ROOT_PATH anterior (dirname(__DIR__) . '/') era para la raíz del proyecto 'proyectoFinal/'
    // y tus archivos importantes están dentro de 'src/', entonces la configuración
    // anterior de ROOT_PATH era diferente. Nos mantenemos consistentes con BASE_URL.
}

// --- Configuración de la base de datos (PDO) ---
// Es una buena práctica envolver estas definiciones también.
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}
if (!defined('DB_NAME')) {
    // Atención: En interacciones anteriores tu base de datos se llamaba 'talentlink'.
    // Si 'hrms_db' no es el nombre correcto, por favor cámbialo a 'talentlink' o el nombre real.
    define('DB_NAME', 'hrms_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', 'caragors1');
}

/**
 * Función para obtener una conexión PDO a la base de datos.
 * Utiliza un patrón Singleton para evitar múltiples conexiones en la misma solicitud.
 * @return PDO La conexión PDO.
 * @throws PDOException Si la conexión a la base de datos falla.
 */
if (!function_exists('getDbConnection')) { // Evita "function already defined"
    function getDbConnection() {
        static $pdo = null; // Mantener la instancia PDO estática para el Singleton

        if ($pdo === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // Lanzar excepciones en errores SQL
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // Devolver filas como arrays asociativos por defecto
                PDO::ATTR_EMULATE_PREPARES   => false,                    // Deshabilitar emulación de preparaciones para mayor seguridad y rendimiento
            ];
            try {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('Error de conexión a la base de datos: ' . $e->getMessage());
                die('Error de conexión a la base de datos. Por favor, inténtalo más tarde. (Detalles en el log del servidor)');
            }
        }
        return $pdo;
    }
}

/**
 * Función para verificar si el perfil del usuario está considerado "completo".
 * Puedes expandir o modificar esta lógica según qué campos consideres obligatorios para un perfil completo.
 * @param int $userId El ID del usuario.
 * @return bool True si el perfil está completo, false en caso contrario.
 */
if (!function_exists('isProfileComplete')) { // Evita "function already defined"
    function isProfileComplete($userId) {
        $pdo = getDbConnection();
        try {
            // 1. Verificar que los campos básicos del perfil estén completos
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM USUARIO
                WHERE id = :id_usuario
                    AND nombre IS NOT NULL AND nombre != ''
                    AND email IS NOT NULL AND email != ''
                    AND genero IS NOT NULL
                    AND pais IS NOT NULL AND pais != ''
                    AND ciudad IS NOT NULL AND ciudad != ''
                    AND ruta_hdv IS NOT NULL AND ruta_hdv != ''
            ");
            $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
            $stmt->execute();
            $perfilCompleto = $stmt->fetchColumn() > 0;

            if (!$perfilCompleto) {
                return false;
            }

            // 2. Verificar si tiene al menos un estudio registrado
            $stmtEstudios = $pdo->prepare("
                SELECT COUNT(*) FROM ESTUDIO WHERE id_usuario = :id_usuario
            ");
            $stmtEstudios->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
            $stmtEstudios->execute();
            $tieneEstudios = $stmtEstudios->fetchColumn() > 0;

            if (!$tieneEstudios) {
                return false;
            }

            // 3. Verificar si tiene al menos una experiencia laboral registrada
            $stmtExperiencia = $pdo->prepare("
                SELECT COUNT(*) FROM EXPERIENCIA_LABORAL WHERE id_usuario = :id_usuario
            ");
            $stmtExperiencia->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
            $stmtExperiencia->execute();
            $tieneExperiencia = $stmtExperiencia->fetchColumn() > 0;

            if (!$tieneExperiencia) {
                return false;
            }

            // Si pasa todas las validaciones
            return true;

        } catch (PDOException $e) {
            error_log('Error al verificar perfil completo para usuario ' . $userId . ': ' . $e->getMessage());
            return false;
        }
    }
}

// Puedes añadir aquí otras funciones, constantes o configuraciones globales si las necesitas
?>