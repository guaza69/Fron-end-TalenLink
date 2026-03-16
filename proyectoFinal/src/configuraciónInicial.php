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

// 3. DEFINICIÓN DE URL BASE DINÁMICA
if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'];
    $requestUri = $_SERVER['REQUEST_URI'];
    
    // Detectar automáticamente la ruta correcta extrayendo hasta la carpeta '/src/'
    $srcPos = strpos($requestUri, '/src/');
    if ($srcPos !== false) {
        define('BASE_URL', $protocol . $host . substr($requestUri, 0, $srcPos) . '/src/');
    } elseif (strpos($requestUri, 'proyectoFinal') !== false) {
        define('BASE_URL', $protocol . $host . '/proyectoFinal/src/');
    } else {
        define('BASE_URL', $protocol . $host . '/');
    }
}

// 4. RUTA RAÍZ DEL SISTEMA DE ARCHIVOS
if (!defined('ROOT_PATH')) {
    // En Render: __DIR__ = /var/www/html, necesitamos /var/www/html/
    // En local: __DIR__ = C:\xampp\htdocs\proyectoFinal\src, necesitamos C:\xampp\htdocs\proyectoFinal\
    if (strpos(__DIR__, '/var/www/html') === 0) {
        // Estamos en Render
        define('ROOT_PATH', '/var/www/html/');
    } else {
        // Estamos en local
        define('ROOT_PATH', realpath(__DIR__ . '/..') . '/');
    }
}

// 5. CONFIGURACIÓN DE BASE DE DATOS (Variables de Render)
if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('DB_PORT') ?: '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'hrms_db');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASSWORD') ?: '');
}

// 6. CONEXIÓN PDO CON SOPORTE SSL (PARA AIVEN)
if (!function_exists('getDbConnection')) {
    function getDbConnection() {
        static $pdo = null;
        if ($pdo === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            try {
                // Opciones necesarias para la conexión segura con Aiven
                $options = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ];

                // Si no estamos en local, activamos SSL para Aiven
                if (getenv('DB_HOST')) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = true;
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }

                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // Logueamos el error real en Render pero no lo mostramos al usuario
                error_log('Fallo de conexión: ' . $e->getMessage());
                header('Content-Type: application/json');
                die(json_encode([
                    "status" => "error",
                    "message" => "Error de conexión a la base de datos. Verifique logs."
                ]));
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

// 8. FUNCIÓN PARA NORMALIZAR URL DE FOTO DE PERFIL
if (!function_exists('getProfileImageUrl')) {
    function getProfileImageUrl($fotoPerfilPath) {
        $defaultImage = BASE_URL . 'images/default-profile.jpg';
        
        if (empty($fotoPerfilPath)) {
            return $defaultImage;
        }
        
        // Si es un data URI en base64, devolver tal cual (para imagen directa de BD)
        if (strpos($fotoPerfilPath, 'data:') === 0) {
            return htmlspecialchars($fotoPerfilPath);
        }
        
        // Si es una ruta antigua de archivo, intentar convertirla a URL
        if (strpos($fotoPerfilPath, 'src/') === 0) {
            return BASE_URL . htmlspecialchars(str_replace('src/', '', $fotoPerfilPath));
        }
        
        // Si es una ruta relativa, construir la URL
        if (file_exists(ROOT_PATH . 'src/uploads/profile_pictures/' . basename($fotoPerfilPath))) {
            return BASE_URL . 'uploads/profile_pictures/' . basename(htmlspecialchars($fotoPerfilPath));
        }
        
        return $defaultImage;
    }
}
?>