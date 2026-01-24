<?php
// configuraciónInicial.php

// 1. GESTIÓN DE SESIONES
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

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

// 2. CONFIGURACIÓN DE ERRORES (Modo inteligente)
// En local muestra errores, en Render los oculta por seguridad
$is_local = ($_SERVER['REMOTE_ADDR'] == '127.0.0.1' || $_SERVER['REMOTE_ADDR'] == '::1');
ini_set('display_errors', $is_local ? 1 : 0);
ini_set('display_startup_errors', $is_local ? 1 : 0);
error_reporting($is_local ? E_ALL : 0);

// 3. DEFINICIÓN DE URL BASE DINÁMICA
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    
    // Si detecta 'proyectoFinal' en la URL, asume entorno local (XAMPP)
    if (strpos($_SERVER['REQUEST_URI'], 'proyectoFinal') !== false) {
        define('BASE_URL', $protocol . $host . '/proyectoFinal/src/');
    } else {
        // En Render, el Dockerfile coloca los archivos en la raíz
        define('BASE_URL', $protocol . $host . '/');
    }
}

// 4. RUTA RAÍZ DEL SISTEMA DE ARCHIVOS
if (!defined('ROOT_PATH')) {
    // realpath(__DIR__) garantiza compatibilidad entre Windows (local) y Linux (Render)
    define('ROOT_PATH', realpath(__DIR__ . '/..') . '/');
}

// 5. CONFIGURACIÓN DE BASE DE DATOS (Variables de Entorno)
// Se obtienen del panel de Render. Si no existen, usa los valores por defecto locales.
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('DB_PORT') ?: '3306');
}
if (!defined('DB_NAME')) {
    // Aiven usa 'defaultdb' por defecto
    define('DB_NAME', getenv('DB_NAME') ?: 'hrms_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    // 'DB_PASSWORD' debe ser el nombre exacto de la variable en el panel de Render
    define('DB_PASS', getenv('DB_PASSWORD') ?: 'caragors1');
}

// 6. CONEXIÓN PDO (Singleton)
if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        static $pdo = null;
        if ($pdo === null) {
            // DSN corregido incluyendo el puerto
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            try {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                error_log('Error de conexión a la base de datos: ' . $e->getMessage());
                die('Error crítico: No se pudo conectar a la base de datos. Verifique la configuración.');
            }
        }
        return $pdo;
    }
}

// 7. FUNCIONES DE LÓGICA DE NEGOCIO (isProfileComplete)
if (!function_exists('isProfileComplete')) {
    function isProfileComplete($userId) {
        $pdo = getDbConnection();
        try {
            // 1. Verificar campos básicos en la tabla USUARIO
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM USUARIO
                WHERE id = :id_usuario
                    AND nombre IS NOT NULL AND nombre != ''
                    AND email IS NOT NULL AND email != ''
                    AND genero IS NOT NULL
                    AND pais IS NOT NULL AND pais != ''
                    AND ciudad IS NOT NULL AND ciudad != ''
                    AND ruta_hdv IS NOT NULL AND ruta_hdv != ''
            ");
            $stmt->execute([':id_usuario' => $userId]);
            if ($stmt->fetchColumn() == 0) return false;

            // 2. Verificar si tiene al menos un estudio registrado
            $stmtEstudios = $pdo->prepare("SELECT COUNT(*) FROM ESTUDIO WHERE id_usuario = :id");
            $stmtEstudios->execute([':id' => $userId]);
            if ($stmtEstudios->fetchColumn() == 0) return false;

            // 3. Verificar si tiene al menos una experiencia laboral
            $stmtExperiencia = $pdo->prepare("SELECT COUNT(*) FROM EXPERIENCIA_LABORAL WHERE id_usuario = :id");
            $stmtExperiencia->execute([':id' => $userId]);
            
            return $stmtExperiencia->fetchColumn() > 0;

        } catch (PDOException $e) {
            error_log('Error en isProfileComplete para usuario ' . $userId . ': ' . $e->getMessage());
            return false;
        }
    }
}
?>