<?php
// Usar las variables de entorno que configuraste en Render
$serverName = getenv('DB_HOST'); 
$database = getenv('DB_NAME');
$uid = getenv('DB_USER');
$pwd = getenv('DB_PASSWORD');

try {
    // Azure SQL requiere obligatoriamente estos parámetros de encriptación
    $conn = new PDO("sqlsrv:server=$serverName;Database=$database", $uid, $pwd);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // echo "Conexión exitosa a Azure SQL"; 
} catch (PDOException $e) {
    error_log("Fallo de conexión: " . $e->getMessage());
    die("Error conectando a la base de datos.");
}
?>