<?php
$conn = mysqli_init();

// Estas variables las toma de Render
$host = getenv('DB_HOST');
$user = getenv('DB_USER');
$pass = getenv('DB_PASSWORD');
$db   = getenv('DB_NAME');

// Forzar conexión segura SSL (necesario para Azure MySQL)
mysqli_ssl_set($conn, NULL, NULL, NULL, NULL, NULL);

if (!mysqli_real_connect($conn, $host, $user, $pass, $db, 3306, NULL, MYSQLI_CLIENT_SSL)) {
    error_log("Fallo de conexión: " . mysqli_connect_error());
    die("Error conectando a la base de datos.");
}
?>