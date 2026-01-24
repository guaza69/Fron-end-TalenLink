// js/form-logic.js

document.addEventListener('DOMContentLoaded', () => {
    const showLoginFormBtn = document.getElementById('showLoginFormBtn');
    const showRegisterLink = document.getElementById('showRegisterLink');
    const showLoginLink = document.getElementById('showLoginLink');

    const welcomeSection = document.getElementById('welcomeSection');
    const loginFormSection = document.getElementById('loginFormSection');
    const registerFormSection = document.getElementById('registerFormSection');

    const loginForm = document.getElementById('loginForm');
    const registrationForm = document.getElementById('registrationForm');

    const messageContainer = document.getElementById('alertMessageContainer');

    const transitionDuration = 600; 

    // Función para mostrar un mensaje (compatible con Bootstrap 5)
    const displayMessage = (message, type) => {
        if (!messageContainer) return;
        messageContainer.innerHTML = `
            <div class="alert alert-${type} alert-dismissible fade show" role="alert">
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `;
    };

    // Función principal para cambiar de sección con animación
    const changeSection = (sectionToShow) => {
        if (!sectionToShow) return;
        const sections = [welcomeSection, loginFormSection, registerFormSection];
        let currentActiveSection = null;

        for (const section of sections) {
            if (section && (section.style.display === 'block' || getComputedStyle(section).display === 'block')) {
                currentActiveSection = section;
                break;
            }
        }

        if (currentActiveSection && currentActiveSection !== sectionToShow) {
            currentActiveSection.style.opacity = '0';
            currentActiveSection.style.transform = 'translateY(20px)';

            setTimeout(() => {
                currentActiveSection.style.display = 'none';
                sectionToShow.style.display = 'block';
                void sectionToShow.offsetWidth; 
                sectionToShow.style.opacity = '1';
                sectionToShow.style.transform = 'translateY(0)';
            }, transitionDuration);
        } else if (!currentActiveSection) {
            sectionToShow.style.display = 'block';
            sectionToShow.style.opacity = '1';
            sectionToShow.style.transform = 'translateY(0)';
        }
    };

    // --- CORRECCIÓN CRÍTICA: PHP NO FUNCIONA EN JS EXTERNO ---
    // Leemos el valor desde el body (debes ponerlo en bienvenida.php como se indica abajo)
    const formToShowOnLoad = document.body.getAttribute('data-form-load') || 'welcome';
    
    let initialSection;
    if (formToShowOnLoad === 'login') {
        initialSection = loginFormSection;
    } else if (formToShowOnLoad === 'register') {
        initialSection = registerFormSection;
    } else {
        initialSection = welcomeSection;
    }

    // Ocultar todas las secciones al inicio
    if (welcomeSection) welcomeSection.style.display = 'none';
    if (loginFormSection) loginFormSection.style.display = 'none';
    if (registerFormSection) registerFormSection.style.display = 'none';

    if (initialSection) {
        initialSection.style.display = 'block';
        initialSection.style.opacity = '1';
        initialSection.style.transform = 'translateY(0)';
    }

    if (window.location.search) {
        window.history.replaceState({}, document.title, window.location.pathname);
    }

    // Manejador del formulario de Registro
    if (registrationForm) {
        registrationForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(registrationForm);

            if (formData.get('password') !== formData.get('confirm_password')) {
                displayMessage('Las contraseñas no coinciden.', 'danger');
                return;
            }

            try {
                const response = await fetch('registro.php', {
                    method: 'POST',
                    body: formData
                });
                
                // Si la respuesta no es OK (ej. error 500 de base de datos), capturamos el texto
                if (!response.ok) {
                    const textContent = await response.text();
                    throw new Error(textContent);
                }

                const result = await response.json();

                if (result.success) {
                    displayMessage(result.message, 'success');
                    registrationForm.reset();
                    changeSection(loginFormSection);
                } else {
                    displayMessage(result.message, 'danger');
                }
            } catch (error) {
                console.error('Error en el registro:', error);
                displayMessage('Error de conexión o base de datos. Verifique su configuración.', 'danger');
            }
        });
    }

    // Manejador del formulario de Login
    if (loginForm) {
        loginForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(loginForm);

            try {
                const response = await fetch('login.php', {
                    method: 'POST',
                    body: formData
                });

                if (!response.ok) {
                    const textContent = await response.text();
                    throw new Error(textContent);
                }

                const result = await response.json();

                if (result.success) {
                    displayMessage(result.message, 'success');
                    loginForm.reset();
                    window.location.href = result.redirect || 'dashboard.php';
                } else {
                    displayMessage(result.message, 'danger');
                }
            } catch (error) {
                console.error('Error en el inicio de sesión:', error);
                displayMessage('Error al conectar con el servidor. Inténtalo de nuevo.', 'danger');
            }
        });
    }

    // Manejadores de eventos para botones y enlaces
    if (showLoginFormBtn) {
        showLoginFormBtn.addEventListener('click', () => {
            changeSection(loginFormSection);
            if (messageContainer) messageContainer.innerHTML = '';
        });
    }

    if (showRegisterLink) {
        showRegisterLink.addEventListener('click', (e) => {
            e.preventDefault();
            changeSection(registerFormSection);
            if (messageContainer) messageContainer.innerHTML = '';
        });
    }

    if (showLoginLink) {
        showLoginLink.addEventListener('click', (e) => {
            e.preventDefault();
            changeSection(loginFormSection);
            if (messageContainer) messageContainer.innerHTML = '';
        });
    }

    // Confirmación para eliminar experiencias
    const setupExperienceDeleteButtons = () => {
        document.querySelectorAll('.delete-experience').forEach(button => {
            button.addEventListener('click', function(e) {
                if (!confirm('¿Estás seguro de eliminar esta experiencia laboral?')) {
                    e.preventDefault();
                }
            });
        });
    }
    
    setupExperienceDeleteButtons();

    if (!showLoginFormBtn || !welcomeSection || !loginFormSection || !registerFormSection || !showRegisterLink || !showLoginLink || !messageContainer) {
        console.warn("Advertencia: Algunos elementos HTML necesarios no se encontraron en bienvenida.php.");
    }
});