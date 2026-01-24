<?php
session_start();

$form_to_show_on_load = "welcome"; 

if (isset($_GET['status']) && isset($_GET['form'])) {
    $status = $_GET['status'];
    $form = $_GET['form'];

    if ($status === 'success') {
        if ($form === 'register') {
            $form_to_show_on_load = 'login';
        }
    } elseif ($status === 'error') {
        if ($form === 'login') {
            $form_to_show_on_load = 'login';
        } elseif ($form === 'register') {
            $form_to_show_on_load = 'register';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TalentLink - ¡Encuentra tu próximo empleo!</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>styles/estilos.css">
</head>
<body data-form-load="<?php echo $form_to_show_on_load; ?>">
    <div class="video-background">
        <video id="video1" class="video-layer active-video" autoplay loop muted playsinline>
            <source src="<?= BASE_URL ?>video/Fondo.mp4" type="video/mp4">
            Tu navegador no soporta la etiqueta de video.
        </video>
        <video id="video2" class="video-layer" loop muted playsinline>
            <source src="<?= BASE_URL ?>video/Fondo1.mp4" type="video/mp4">
            Tu navegador no soporta la etiqueta de video.
        </video>
    </div>
    <div class="video-overlay"></div>

    <div class="main-content">
        <div id="alertMessageContainer" class="position-absolute top-0 start-50 translate-middle-x mt-3" style="z-index: 1000; width: 80%; max-width: 500px;">
        </div>

        <div id="welcomeSection" class="section-container">
            <h1>¡Bienvenido a TalentLink!</h1>
            <p class="lead">Conecta con tu futuro laboral ideal.</p>
            <button id="showLoginFormBtn" class="btn btn-primary btn-lg mt-3">Comenzar</button>
        </div>

        <div id="loginFormSection" class="section-container" style="display:none;">
            <h2>Iniciar Sesión</h2>
            <form id="loginForm" class="form-container mt-4">
                <div class="mb-3">
                    <label for="loginEmail" class="form-label">Correo Electrónico</label>
                    <input type="email" class="form-control" id="loginEmail" name="email" required>
                </div>
                <div class="mb-3">
                    <label for="loginPassword" class="form-label">Contraseña</label>
                    <input type="password" class="form-control" id="loginPassword" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-lg btn-block mt-4">Ingresar</button>
                <p class="mt-3 text-center">
                    ¿No tienes cuenta? <a href="#" id="showRegisterLink" class="btn-link">Regístrate aquí</a>
                </p>
            </form>
        </div>

        <div id="registerFormSection" class="section-container" style="display:none;">
            <h2>Crear una Cuenta</h2>
            <form id="registrationForm" class="form-container mt-4">
                <div class="mb-3">
                    <label for="registerName" class="form-label">Nombre</label>
                    <input type="text" class="form-control" id="registerName" name="nombre" required>
                </div>
                <div class="mb-3">
                    <label for="registerEmail" class="form-label">Correo Electrónico</label>
                    <input type="email" class="form-control" id="registerEmail" name="email" required>
                </div>
                <div class="mb-3">
                    <label for="registerPassword" class="form-label">Contraseña</label>
                    <input type="password" class="form-control" id="registerPassword" name="password" required>
                </div>
                <div class="mb-3">
                    <label for="confirmPassword" class="form-label">Confirmar Contraseña</label>
                    <input type="password" class="form-control" id="confirmPassword" name="confirm_password" required>
                </div>
                <button type="submit" class="btn btn-success btn-lg btn-block mt-4">Registrarse</button>
                <p class="mt-3 text-center">
                    ¿Ya tienes cuenta? <a href="#" id="showLoginLink" class="btn-link">Inicia sesión</a>
                </p>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?= BASE_URL ?>js/video-crossfade.js"></script>
    <script src="<?= BASE_URL ?>js/form-logic.js"></script>

    <script>
        // Lógica de visibilidad inicial sincronizada con el estado de PHP
        document.addEventListener('DOMContentLoaded', () => {
            const formToShowOnLoad = document.body.getAttribute('data-form-load');
            const welcomeSection = document.getElementById('welcomeSection');
            const loginFormSection = document.getElementById('loginFormSection');
            const registerFormSection = document.getElementById('registerFormSection');

            // Limpiar la URL de parámetros de estado después de leerlos
            if (window.location.search) {
                window.history.replaceState({}, document.title, window.location.pathname);
            }

            // Ocultar todas primero
            [welcomeSection, loginFormSection, registerFormSection].forEach(section => {
                if(section) section.style.display = 'none';
            });

            // Mostrar la sección determinada por PHP
            if (formToShowOnLoad === 'login' && loginFormSection) {
                loginFormSection.style.display = 'block';
                loginFormSection.style.opacity = '1';
            } else if (formToShowOnLoad === 'register' && registerFormSection) {
                registerFormSection.style.display = 'block';
                registerFormSection.style.opacity = '1';
            } else if (welcomeSection) {
                welcomeSection.style.display = 'block';
                welcomeSection.style.opacity = '1';
            }
        });
    </script>
</body>
</html>