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
$is_local = ($_SERVER['REMOTE_ADDR'] == '127.0.0.1' || $_SERVER['REMOTE_ADDR'] == '::1');
ini_set('display_errors', $is_local ? 1 : 0);
error_reporting($is_local ? E_ALL : 0);

// 3. DEFINICIÓN DE URL BASE
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    // Si detecta 'proyectoFinal' en la URL, asume que es local (XAMPP), si no, es Render
    if (strpos($_SERVER['REQUEST_URI'], 'proyectoFinal') !== false) {
        define('BASE_URL', $protocol . $host . '/proyectoFinal/src/');
    } else {
        define('BASE_URL', $protocol . $host . '/');
    }
}

// 4. RUTA RAÍZ DEL SISTEMA DE ARCHIVOS
if (!defined('ROOT_PATH')) {
    // __DIR__ garantiza que funcione en Windows y Linux (Render) sin cambios manuales
    define('ROOT_PATH', realpath(__DIR__ . '/..') . '/');
}

// 5. CONFIGURACIÓN DE BASE DE DATOS (Variables de Entorno)
// Estos valores los leerá del panel de Render que configuraste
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
    // Usamos DB_PASSWORD para que coincida con el nombre en el panel de Render
    define('DB_PASS', getenv('DB_PASSWORD') ?: 'caragors1');
}

// 6. CONEXIÓN PDO (Singleton)
if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        static $pdo = null;
        if ($pdo === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            try {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            } catch (PDOException $e) {
                error_log('Error de conexión: ' . $e->getMessage());
                die('Error crítico de conexión. Intente más tarde.');
            }
        }
        return $pdo;
    }
}

// 7. FUNCIONES DE VALIDACIÓN
if (!function_exists('isProfileComplete')) {
    function isProfileComplete($userId) {
        $pdo = getDbConnection();
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM USUARIO WHERE id = :id AND nombre > '' AND email > '' AND ruta_hdv > ''");
            $stmt->execute([':id' => $userId]);
            return $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            return false;
        }
    }
}
?>