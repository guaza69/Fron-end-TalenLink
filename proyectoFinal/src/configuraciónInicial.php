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

// 2. CONFIGURACIÓN DE ERRORES
// En Render (producción) los errores se ocultan por seguridad; en local se muestran.
$is_local = ($_SERVER['REMOTE_ADDR'] == '127.0.0.1' || $_SERVER['REMOTE_ADDR'] == '::1');
ini_set('display_errors', $is_local ? 1 : 0);
ini_set('display_startup_errors', $is_local ? 1 : 0);
error_reporting($is_local ? E_ALL : 0);

// 3. DEFINICIÓN DE RUTAS DINÁMICAS
// Detecta automáticamente si estás en la nube o en localhost
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    
    // Si estás en local y usas una subcarpeta como /proyectoFinal/src/
    if ($is_local && strpos($_SERVER['REQUEST_URI'], 'proyectoFinal') !== false) {
        define('BASE_URL', $protocol . $host . '/proyectoFinal/src/');
    } else {
        // En Render, el código suele estar en la raíz (/)
        define('BASE_URL', $protocol . $host . '/');
    }
}

if (!defined('ROOT_PATH')) {
    // __DIR__ obtiene la ruta física de la carpeta donde está este archivo actual
    define('ROOT_PATH', realpath(__DIR__ . '/..') . '/');
}

// 4. CONFIGURACIÓN DE BASE DE DATOS (Variables de Entorno)
// getenv() busca las variables que configurarás en el panel de Render.
// Si no existen (en local), usa los valores por defecto que pusiste.
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'hrms_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASSWORD') ?: 'caragors1');
}

// 5. CONEXIÓN PDO (Patrón Singleton)
if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        static $pdo = null;

        if ($pdo === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            try {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('Error de conexión: ' . $e->getMessage());
                // En producción no mostramos detalles del error al usuario
                die('Error crítico: No se pudo conectar a la base de datos.');
            }
        }
        return $pdo;
    }
}

// 6. FUNCIONES DE LÓGICA DE NEGOCIO
if (!function_exists('isProfileComplete')) {
    function isProfileComplete($userId) {
        $pdo = getDbConnection();
        try {
            // Verificación de campos básicos del usuario
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM USUARIO 
                WHERE id = :id_usuario 
                AND nombre > '' AND email > '' AND genero IS NOT NULL 
                AND pais > '' AND ciudad > '' AND ruta_hdv > ''
            ");
            $stmt->execute([':id_usuario' => $userId]);
            if ($stmt->fetchColumn() == 0) return false;

            // Verificación de estudios
            $stmtEstudios = $pdo->prepare("SELECT COUNT(*) FROM ESTUDIO WHERE id_usuario = :id_usuario");
            $stmtEstudios->execute([':id_usuario' => $userId]);
            if ($stmtEstudios->fetchColumn() == 0) return false;

            // Verificación de experiencia
            $stmtExp = $pdo->prepare("SELECT COUNT(*) FROM EXPERIENCIA_LABORAL WHERE id_usuario = :id_usuario");
            $stmtExp->execute([':id_usuario' => $userId]);
            
            return $stmtExp->fetchColumn() > 0;

        } catch (PDOException $e) {
            error_log('Error en isProfileComplete: ' . $e->getMessage());
            return false;
        }
    }
}
?>