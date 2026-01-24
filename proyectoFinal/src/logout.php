<?php
// logout.php - Cierra sesión y redirige

session_start();

// Elimina todas las variables de sesión
$_SESSION = [];

// Destruye la sesión
session_destroy();

// Redirige a la página principal
header("Location: bienvenida.php");
exit;
