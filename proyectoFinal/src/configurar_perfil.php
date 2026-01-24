<?php
// configurar_perfil.php - Permite al usuario configurar y actualizar su perfil

// Asegurarse de que la sesión esté iniciada y cargar configuraciones globales
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// Recuperar mensajes de sesión
$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';

unset($_SESSION['message']);
unset($_SESSION['message_type']);

require_once 'configuraciónInicial.php'; // Carga BASE_URL, ROOT_PATH, getDbConnection(), isProfileComplete()

// Verificar si el usuario está logueado
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] === null) {
    header('Location: ' . BASE_URL . 'bienvenida.php'); // Redirige si no está logueado
    exit();
}

$userId = $_SESSION['user_id'];
$userName = $_SESSION['user_name'] ?? 'Usuario'; // Nombre del usuario actual
$userRole = $_SESSION['id_rol'] ?? null; // Rol del usuario actual

$pdo = getDbConnection(); // Obtener la conexión a la base de datos PDO

$currentStep = $_GET['step'] ?? 'personal'; // Determina el paso actual del formulario, por defecto 'personal'


// --- Lógica para cargar los datos existentes del perfil al inicio ---
$perfilData = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM USUARIO WHERE id = :id_usuario");
    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $perfilData = $stmt->fetch(PDO::FETCH_ASSOC);


    // Si no hay datos de perfil para este usuario, inicializar un array vacío
    // Esto previene errores de "Undefined index" al intentar acceder a $perfilData['campo']
    if (!$perfilData) {
        $perfilData = [
            'id_perfil' => null, // Será nulo hasta que se inserte
            'id_usuario' => $userId,
            'genero' => '',
            'DNI' => '',
            'telefono' => '',
            'ciudad' => '',
            'pais' => '',
            'ruta_hdv' => '',
            'ruta_foto_perfil' => '',
        ];
    }
} catch (PDOException $e) {
    error_log('Error al cargar datos del perfil para usuario ' . $userId . ': ' . $e->getMessage());
    $message = 'Error al cargar tu información de perfil. Inténtalo de nuevo más tarde.';
    $message_type = 'danger';
}


// --- Lógica para procesar el formulario cuando se envía (POST) ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $errors = [];
    $formType = $_POST['form_type'] ?? '';

    switch ($formType) {
        case 'personal_info':
            // Validación y procesamiento de datos personales
            $genero = trim($_POST['genero'] ?? '');
            $telefono = trim($_POST['telefono'] ?? '');
            $ciudad = trim($_POST['ciudad'] ?? '');
            $departamento = trim($_POST['departamento'] ?? '');
            $pais = trim($_POST['pais'] ?? '');
            $DNI = trim($_POST['DNI'] ?? '');
            
            // Inicializamos fotoPerfilPath con el valor actual de la DB
            // Esto asegura que si no se sube una nueva foto, se mantenga la existente.
            $fotoPerfilPath = $perfilData['foto_perfil'] ?? null; 
        
            // Lógica para manejar la subida de la foto de perfil
            if (isset($_FILES['foto_perfil']) && $_FILES['foto_perfil']['error'] == UPLOAD_ERR_OK) {
                $fileTmpPath = $_FILES['foto_perfil']['tmp_name'];
                $fileName = $_FILES['foto_perfil']['name'];
                $fileSize = $_FILES['foto_perfil']['size'];
                $fileType = $_FILES['foto_perfil']['type'];
                $fileNameCmps = explode(".", $fileName);
                $fileExtension = strtolower(end($fileNameCmps));
        
                $allowedFileExtensions = ['jpg', 'jpeg', 'png', 'gif']; // Extensiones permitidas
                $maxFileSize = 5 * 1024 * 1024; // 5 MB (5 megabytes)
        
                if (in_array($fileExtension, $allowedFileExtensions)) {
                    if ($fileSize <= $maxFileSize) {
                        // Generar un nombre de archivo único para evitar colisiones
                        $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
                        $uploadFileDir = ROOT_PATH . 'uploads/profile_pictures/'; // Ruta absoluta del servidor
                        $destPath = $uploadFileDir . $newFileName;
        
                        // Estrategia 1: Intentar crear el directorio si no existe
                        $dirCreated = true;
                        if (!is_dir($uploadFileDir)) {
                            if (!@mkdir($uploadFileDir, 0777, true)) {
                                // Si mkdir falla, intentar una estrategia alternativa
                                $dirCreated = false;
                                error_log('mkdir failed for: ' . $uploadFileDir);
                            }
                        }
                        
                        // Estrategia 2: Intentar cambiar permisos si el directorio existe
                        if (is_dir($uploadFileDir)) {
                            @chmod($uploadFileDir, 0777);
                            $dirCreated = true; // Directorio existe, aunque sea de solo lectura
                        }
                        
                        // Estrategia 3: Si el directorio no existe ni se puede crear,
                        // usar directorio temporal del sistema
                        $useAltPath = false;
                        if (!is_dir($uploadFileDir) || !is_writable($uploadFileDir)) {
                            // Intenta usar el directorio temporal del sistema
                            $tempDir = sys_get_temp_dir();
                            if (is_writable($tempDir)) {
                                $uploadFileDir = $tempDir . '/profile_pictures/';
                                $destPath = $uploadFileDir . $newFileName;
                                if (!is_dir($uploadFileDir)) {
                                    @mkdir($uploadFileDir, 0777, true);
                                }
                                $useAltPath = true;
                                error_log('Using temp directory for profile pictures: ' . $uploadFileDir);
                            }
                        }
                        
                        // Verificación final: ¿Podemos guardar el archivo?
                        if (!is_dir($uploadFileDir) || !is_writable($uploadFileDir)) {
                            $debugInfo = [
                                'primary_dir' => ROOT_PATH . 'uploads/profile_pictures/',
                                'primary_exists' => is_dir(ROOT_PATH . 'uploads/profile_pictures/'),
                                'primary_writable' => is_writable(ROOT_PATH . 'uploads/profile_pictures/'),
                                'used_alt_path' => $useAltPath,
                                'alt_dir' => $uploadFileDir ?? 'none',
                                'alt_writable' => (isset($uploadFileDir) && is_writable($uploadFileDir)) ? 'yes' : 'no'
                            ];
                            error_log('Profile upload impossible: ' . json_encode($debugInfo));
                            $errors[] = 'No se puede guardar la foto de perfil. El servidor no tiene directorios con permisos de escritura. Por favor, contacta al administrador.';
                        } elseif (move_uploaded_file($fileTmpPath, $destPath)) {
                            // CORRECCIÓN: La ruta que guardas en la DB debe ser relativa a la raíz pública
                            if ($useAltPath) {
                                // Si usamos ruta temporal, guardar una ruta relativa
                                $fotoPerfilPath = 'uploads/profile_pictures/' . $newFileName;
                                error_log('Profile picture saved to temp location but database path set to: ' . $fotoPerfilPath);
                            } else {
                                $fotoPerfilPath = 'uploads/profile_pictures/' . $newFileName;
                            }
        
                            // Opcional: Eliminar la foto anterior si existe y no es la predeterminada
                            if (!empty($perfilData['foto_perfil']) && !str_contains($perfilData['foto_perfil'], 'default')) {
                                $oldFile = ROOT_PATH . $perfilData['foto_perfil'];
                                if (file_exists($oldFile)) {
                                    @unlink($oldFile);
                                }
                            }
                        } else {
                            error_log('move_uploaded_file failed: from ' . $fileTmpPath . ' to ' . $destPath);
                            $errors[] = 'Hubo un error al mover el archivo subido. Asegúrate de que la carpeta "uploads/profile_pictures" tenga permisos de escritura.';
                        }
                    } else {
                        $errors[] = 'El tamaño del archivo excede el límite permitido (5MB).';
                    }
                } else {
                    $errors[] = 'Tipo de archivo de imagen no permitido. Solo se permiten JPG, JPEG, PNG y GIF.';
                }
            } elseif (isset($_FILES['foto_perfil']) && $_FILES['foto_perfil']['error'] != UPLOAD_ERR_NO_FILE) {
                // Manejar otros posibles errores de subida que no sean UPLOAD_ERR_OK o UPLOAD_ERR_NO_FILE
                $errors[] = 'Error al subir la foto: Código de error ' . $_FILES['foto_perfil']['error'];
            }
        
            // Ejemplos de validación (añade más según tus requisitos de negocio)
            if (empty($genero)) $errors[] = "El género es requerido.";
            if (empty($telefono)) $errors[] = "El teléfono es requerido.";
            if (empty($DNI)) $errors[] = "El documento es requerido.";
            if (empty($ciudad)) $errors[] = "La ciudad es requerida.";
            if (empty($departamento)) $errors[] = "El departamento es requerido.";
            if (empty($pais)) $errors[] = "El país es requerido."; // Crucial para isProfileComplete
        
            if (empty($errors)) {
                try {
                    // Prepara la sentencia UPDATE para la tabla USUARIO
                    // Asegúrate de que el nombre de la columna en tu DB sea 'foto_perfil'
                    $stmt = $pdo->prepare("UPDATE USUARIO SET DNI = :DNI, genero = :genero, telefono = :telefono, pais = :pais,
                                            departamento = :departamento, ciudad = :ciudad, foto_perfil = :foto_perfil
                                            WHERE id = :id_usuario");
        
                    // Bindea los parámetros
                    $stmt->bindParam(':DNI', $DNI);
                    $stmt->bindParam(':genero', $genero);
                    $stmt->bindParam(':telefono', $telefono);
                    $stmt->bindParam(':pais', $pais);
                    $stmt->bindParam(':departamento', $departamento);
                    $stmt->bindParam(':ciudad', $ciudad);
                    $stmt->bindParam(':foto_perfil', $fotoPerfilPath); // Usa la ruta de la foto aquí
                    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
        
                    if ($stmt->execute()) {
                        // Actualizar $perfilData para reflejar los cambios en la página inmediatamente
                        $perfilData['genero'] = $genero;
                        $perfilData['DNI'] = $DNI;
                        $perfilData['telefono'] = $telefono;
                        $perfilData['ciudad'] = $ciudad;
                        $perfilData['departamento'] = $departamento;
                        $perfilData['pais'] = $pais;
                        $perfilData['foto_perfil'] = $fotoPerfilPath; // Actualiza también la ruta de la foto
                        
                        // IMPORTANTE: Actualizar la sesión con la nueva foto
                        $_SESSION['foto_perfil'] = $fotoPerfilPath;
                        
                        // Reevaluar el estado de perfil completo en la sesión
                        // 2. Actualizar estado de perfil completo
                        $_SESSION['profile_completed'] = isProfileComplete($userId);
    
                        // 3. Configurar mensaje en sesión (sin parámetros en la URL)
                        $_SESSION['message'] = 'Información personal y foto guardadas exitosamente.';
                        $_SESSION['message_type'] = 'success';
    
                        // 4. Redireccionar (sin &success=1)
                        header("Location: " . $_SERVER['PHP_SELF'] . "?step=" . $currentStep);
                        exit();
                    } else {
                        $_SESSION['message'] = 'No se pudo guardar la información personal. Por favor, verifica los datos e intenta nuevamente.';
                        $_SESSION['message_type'] = 'danger';
                    }

                } catch (PDOException $e) {
                    error_log('Error PDO al guardar info personal para usuario ' . $userId . ': ' . $e->getMessage());
                    $_SESSION['message'] = 'Error interno del servidor al guardar la información personal: ' . $e->getMessage();
                    $_SESSION['message_type'] = 'danger';
                }
            } else {
                $_SESSION['message'] = implode('<br>', $errors); // Muestra todos los errores de validación y subida de archivo
                $_SESSION['message_type'] = 'danger';
            }
            // Asegurarse de que el paso actual se mantenga en 'personal' en caso de errores
            $currentStep = 'personal'; 
            break;

            case 'cv_upload':
                if (isset($_FILES['cv_file']) && $_FILES['cv_file']['error'] == UPLOAD_ERR_OK) {
                    $uploadDir = ROOT_PATH . 'uploads/cvs/';
                    $useAltPath = false;

                    // Estrategia 1: Crear el directorio si no existe
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0777, true);
                    }
                    
                    // Estrategia 2: Intentar cambiar permisos
                    if (is_dir($uploadDir)) {
                        @chmod($uploadDir, 0777);
                    }

                    // Estrategia 3: Si falla, usar directorio temporal
                    if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                        $tempDir = sys_get_temp_dir();
                        if (is_writable($tempDir)) {
                            $uploadDir = $tempDir . '/hrms_cvs/';
                            if (!is_dir($uploadDir)) {
                                @mkdir($uploadDir, 0777, true);
                            }
                            $useAltPath = true;
                            error_log('Using temp directory for CVs: ' . $uploadDir);
                        }
                    }

                    // Verificación final
                    if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                        $debugInfo = [
                            'primary_dir' => ROOT_PATH . 'uploads/cvs/',
                            'primary_exists' => is_dir(ROOT_PATH . 'uploads/cvs/'),
                            'primary_writable' => is_writable(ROOT_PATH . 'uploads/cvs/'),
                            'used_alt_path' => $useAltPath
                        ];
                        error_log('CV Upload impossible: ' . json_encode($debugInfo));
                        $errors[] = "No se puede guardar el CV. El servidor no tiene directorios con permisos de escritura. Por favor, contacta al administrador.";
                    }

                    if (empty($errors)) {
                        $fileName = uniqid('cv_') . '_' . basename($_FILES['cv_file']['name']);
                        $targetFilePath = $uploadDir . $fileName;
                        $fileType = strtolower(pathinfo($targetFilePath, PATHINFO_EXTENSION));

                        $allowedTypes = ['pdf', 'doc', 'docx'];
                        if (!in_array($fileType, $allowedTypes)) {
                            $errors[] = "Solo se permiten archivos PDF, DOC y DOCX.";
                        }

                        if ($_FILES['cv_file']['size'] > 5 * 1024 * 1024) {
                            $errors[] = "El archivo es demasiado grande (máximo 5MB).";
                        }

                        if (empty($errors)) {
                            if (move_uploaded_file($_FILES['cv_file']['tmp_name'], $targetFilePath)) {
                                $relativeFilePath = 'uploads/cvs/' . $fileName;

                                try {
                                    $stmt = $pdo->prepare("UPDATE USUARIO SET ruta_hdv = :ruta_hdv WHERE id = :id_usuario");
                                    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                                    $stmt->bindParam(':ruta_hdv', $relativeFilePath);

                                    if ($stmt->execute()) {
                                        $perfilData['ruta_hdv'] = $relativeFilePath;
                                        $_SESSION['profile_completed'] = isProfileComplete($userId);

                                        $_SESSION ['message'] = 'CV subido y guardado exitosamente.';
                                        $_SESSION ['message_type'] = 'success';

                                        header("Location: " . $_SERVER['PHP_SELF'] . "?step=" . $currentStep . "&success=1");
                                        exit();
                                    } else {
                                        $_SESSION ['message'] = 'Error al guardar la ruta del CV en la base de datos.';
                                        $_SESSION ['message_type'] = 'danger';
                                    }
                                } catch (PDOException $e) {
                                    error_log('Error PDO al guardar CV: ' . $e->getMessage());
                                    $_SESSION ['message']  = 'Error interno del servidor al procesar el CV.';
                                    $_SESSION ['message_type'] = 'danger';
                                }
                            } else {
                                $errors[] = 'Error al mover el archivo subido. Verifica que el directorio existe y tiene permisos de escritura.';
                                error_log('Failed to move uploaded file from ' . $_FILES['cv_file']['tmp_name'] . ' to ' . $targetFilePath);
                            }
                        } else {
                            $_SESSION ['message']  = implode('<br>', $errors);
                            $_SESSION ['message_type'] = 'danger';
                        }
                    }
                } else {
                    // Manejar errores de subida
                    $uploadErrors = [
                        UPLOAD_ERR_INI_SIZE => 'El archivo excede el tamaño máximo permitido.',
                        UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido.',
                        UPLOAD_ERR_PARTIAL => 'El archivo solo se subió parcialmente.',
                        UPLOAD_ERR_NO_FILE => 'No se seleccionó ningún archivo.',
                        UPLOAD_ERR_NO_TMP_DIR => 'Falta el directorio temporal.',
                        UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir el archivo en el disco.',
                        UPLOAD_ERR_EXTENSION => 'Una extensión de PHP detuvo la subida del archivo.'
                    ];

                    $_SESSION ['message']  = isset($uploadErrors[$_FILES['cv_file']['error']]) ?
                                $uploadErrors[$_FILES['cv_file']['error']] :
                                'Error desconocido al subir el archivo.';
                    $_SESSION ['message_type'] = 'danger';
                }
                break;

                case 'experience':
                    // Recoger y sanitizar datos
                    $puesto = trim($_POST['puesto'] ?? '');
                    $empresa = trim($_POST['empresa'] ?? '');
                    $fecha_inicio_exp = trim($_POST['fecha_inicio'] ?? '');
                    $fecha_fin_exp = trim($_POST['fecha_fin'] ?? '');
                    $descripcion_exp = trim($_POST['descripcion'] ?? '');
                    $current_job = isset($_POST['current_job']) ? 1 : 0;

                    // Validar datos
                    $errors = [];
                    if (empty($puesto)) $errors[] = "El puesto es requerido.";
                    if (empty($empresa)) $errors[] = "La empresa es requerida.";
                    if (empty($fecha_inicio_exp)) $errors[] = "La fecha de inicio es requerida.";

                    // Si es trabajo actual, establecer fecha_fin como NULL
                    if ($current_job) {
                        $fecha_fin_exp = null;
                    } elseif (!empty($fecha_fin_exp)) {
                        // Validar que fecha_fin sea posterior a fecha_inicio
                        if (strtotime($fecha_fin_exp) < strtotime($fecha_inicio_exp)) {
                            $errors[] = "La fecha de fin debe ser posterior a la fecha de inicio.";
                        }
                    }

                    if (empty($errors)) {
                        try {
                            // Preparar consulta con nombres de campos correctos
                            $sql = "INSERT INTO EXPERIENCIA_LABORAL
                                    (id_usuario, titulo_puesto, empresa_nombre, fecha_inicio, fecha_fin, descripcion)
                                    VALUES
                                    (:id_usuario, :titulo_puesto, :empresa_nombre, :fecha_inicio, :fecha_fin, :descripcion)";

                            $stmt = $pdo->prepare($sql);
                            $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                            $stmt->bindParam(':titulo_puesto', $puesto);
                            $stmt->bindParam(':empresa_nombre', $empresa);
                            $stmt->bindParam(':fecha_inicio', $fecha_inicio_exp);

                            // Manejar fecha_fin (puede ser NULL)
                            if ($fecha_fin_exp === null) {
                                $stmt->bindValue(':fecha_fin', null, PDO::PARAM_NULL);
                            } else {
                                $stmt->bindParam(':fecha_fin', $fecha_fin_exp);
                            }

                            $stmt->bindParam(':descripcion', $descripcion_exp);

                            if ($stmt->execute()) {
                                // Actualizar la lista de experiencias mostrada
                                $stmt = $pdo->prepare("SELECT * FROM EXPERIENCIA_LABORAL WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
                                $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                                $stmt->execute();
                                $experiencias = $stmt->fetchAll(PDO::FETCH_ASSOC);

                                $_SESSION ['message']  = 'Experiencia laboral guardada exitosamente.';
                                $_SESSION ['message_type'] = 'success';

                                header("Location: " . $_SERVER['PHP_SELF'] . "?step=" . $currentStep . "&success=1");
                                exit();
                            } else {
                                $errorInfo = $stmt->errorInfo();
                                $_SESSION ['message']  = 'Error al guardar la experiencia laboral: ' . $errorInfo[2];
                                $_SESSION ['message_type'] = 'danger';
                                error_log("Error SQL: " . print_r($errorInfo, true));
                            }
                        } catch (PDOException $e) {
                            error_log('Error PDO al guardar experiencia: ' . $e->getMessage());
                            $_SESSION ['message']  = 'Error interno del servidor al guardar experiencia. Detalles: ' . $e->getMessage();
                            $_SESSION ['message_type'] = 'danger';
                        }
                    } else {
                        $_SESSION ['message']  = implode('<br>', $errors);
                        $_SESSION ['message_type'] = 'danger';
                    }
                    break;
case 'delete_experience':
    if (!empty($_POST['experience_id'])) {
        try {
            $experienceId = (int)$_POST['experience_id'];

            // Verificar que la experiencia pertenece al usuario actual
            $stmt = $pdo->prepare("SELECT id_usuario FROM EXPERIENCIA_LABORAL WHERE id_experiencia = ?");
            $stmt->execute([$experienceId]);
            $ownerId = $stmt->fetchColumn();

            if ($ownerId == $userId) {
                $stmt = $pdo->prepare("DELETE FROM EXPERIENCIA_LABORAL WHERE id_experiencia = ?");
                $stmt->execute([$experienceId]);

                if ($stmt->rowCount() > 0) {
                    $_SESSION ['message']  = 'Experiencia eliminada correctamente.';
                    $_SESSION ['message_type'] = 'success';

                    // Actualizar la lista de experiencias
                    $stmt = $pdo->prepare("SELECT * FROM EXPERIENCIA_LABORAL WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
                    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                    $stmt->execute();
                    $experiencias = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $_SESSION ['message']  = 'No se pudo eliminar la experiencia.';
                    $_SESSION ['message_type'] = 'warning';
                }
            } else {
                $_SESSION ['message']  = 'No tienes permiso para eliminar esta experiencia.';
                $_SESSION ['message_type'] = 'danger';
            }
        } catch (PDOException $e) {
            error_log('Error al eliminar experiencia: ' . $e->getMessage());
            $_SESSION ['message']  = 'Error al eliminar la experiencia.';
            $_SESSION ['message_type'] = 'danger';
        }
    } else {
        $_SESSION ['message']  = 'ID de experiencia no proporcionado.';
        $_SESSION ['message_type'] = 'warning';
    }
    break;

    case 'education':
        // Recoger y sanitizar datos
        $institucion = trim($_POST['institucion'] ?? '');
        $titulo = trim($_POST['titulo'] ?? '');
        $fecha_inicio_edu = trim($_POST['fecha_inicio'] ?? '');
        $fecha_fin_edu = trim($_POST['fecha_fin'] ?? '');
        $descripcion_edu = trim($_POST['descripcion'] ?? '');
        $current_study = isset($_POST['current_study']) ? 1 : 0;

        // Validaciones
        $errors = [];
        if (empty($institucion)) $errors[] = "La institución es requerida.";
        if (empty($titulo)) $errors[] = "El título/grado es requerido.";
        if (empty($fecha_inicio_edu)) $errors[] = "La fecha de inicio es requerida.";

        // Si es estudio actual, establecer fecha_fin como NULL
        if ($current_study) {
            $fecha_fin_edu = null;
        } elseif (!empty($fecha_fin_edu)) {
            // Validar que fecha_fin sea posterior a fecha_inicio
            if (strtotime($fecha_fin_edu) < strtotime($fecha_inicio_edu)) {
                $errors[] = "La fecha de fin debe ser posterior a la fecha de inicio.";
            }
        }

        if (empty($errors)) {
            try {
                $sql = "INSERT INTO ESTUDIO
                        (id_usuario, institucion, titulo_grado, fecha_inicio, fecha_fin, descripcion)
                        VALUES
                        (:id_usuario, :institucion, :titulo, :fecha_inicio, :fecha_fin, :descripcion)";

                $stmt = $pdo->prepare($sql);
                $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                $stmt->bindParam(':institucion', $institucion);
                $stmt->bindParam(':titulo', $titulo);
                $stmt->bindParam(':fecha_inicio', $fecha_inicio_edu);

                // Manejar fecha_fin (puede ser NULL)
                if ($fecha_fin_edu === null) {
                    $stmt->bindValue(':fecha_fin', null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindParam(':fecha_fin', $fecha_fin_edu);
                }

                $stmt->bindParam(':descripcion', $descripcion_edu);

                if ($stmt->execute()) {
                    // Actualizar la lista de estudios mostrada
                    $stmt = $pdo->prepare("SELECT * FROM ESTUDIO WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
                    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                    $stmt->execute();
                    $estudios = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    $_SESSION ['message']  = 'Estudio guardado exitosamente.';
                    $_SESSION ['message_type'] = 'success';

                    header("Location: " . $_SERVER['PHP_SELF'] . "?step=" . $currentStep . "&success=1");
                    exit();
                } else {
                    $errorInfo = $stmt->errorInfo();
                    $_SESSION ['message']  = 'Error al guardar el estudio: ' . $errorInfo[2];
                    $_SESSION ['message_type'] = 'danger';
                    error_log("Error SQL [Estudios]: " . print_r($errorInfo, true));
                }
            } catch (PDOException $e) {
                error_log('Error PDO al guardar estudio: ' . $e->getMessage());
                $_SESSION ['message']  = 'Error interno del servidor al guardar estudio. Detalles: ' . $e->getMessage();
                $_SESSION ['message_type'] = 'danger';
            }
        } else {
            $_SESSION ['message']  = implode('<br>', $errors);
            $_SESSION ['message_type'] = 'danger';
        }
        break;

        // Dentro del switch($_POST['form_type']) agregar:
case 'delete_education':
    if (!empty($_POST['education_id'])) {
        try {
            $educationId = (int)$_POST['education_id'];

            // Verificar que el estudio pertenece al usuario actual
            $stmt = $pdo->prepare("SELECT id_usuario FROM ESTUDIO WHERE id_estudio = ?");
            $stmt->execute([$educationId]);
            $ownerId = $stmt->fetchColumn();

            if ($ownerId == $userId) {
                $stmt = $pdo->prepare("DELETE FROM ESTUDIO WHERE id_estudio = ?");
                $stmt->execute([$educationId]);

                if ($stmt->rowCount() > 0) {
                    $_SESSION ['message']  = 'Estudio eliminado correctamente.';
                    $_SESSION ['message_type'] = 'success';

                    // Actualizar la lista de estudios
                    $stmt = $pdo->prepare("SELECT * FROM ESTUDIO WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
                    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
                    $stmt->execute();
                    $estudios = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $_SESSION ['message']  = 'No se pudo eliminar el estudio.';
                    $_SESSION ['message_type'] = 'warning';
                }
            } else {
                $_SESSION ['message']  = 'No tienes permiso para eliminar este estudio.';
                $_SESSION ['message_type'] = 'danger';
            }
        } catch (PDOException $e) {
            error_log('Error al eliminar estudio: ' . $e->getMessage());
            $_SESSION ['message']  = 'Error al eliminar el estudio.';
            $_SESSION ['message_type'] = 'danger';
        }
    } else {
        $_SESSION ['message']  = 'ID de estudio no proporcionado.';
        $_SESSION ['message_type'] = 'warning';
    }
    break;

    case 'skills':
        $habilidades_input = trim($_POST['habilidades'] ?? '');
        $nuevas_habilidades = array_map('trim', explode(',', $habilidades_input));
        $nuevas_habilidades = array_filter($nuevas_habilidades);

        if (!empty($nuevas_habilidades)) {
            try {
                $pdo->beginTransaction();

                // 1. Obtener habilidades actuales del usuario
                $stmt_current = $pdo->prepare("SELECT h.nombre_habilidad
                                                FROM HABILIDAD h
                                                JOIN USUARIO_HABILIDAD uh ON h.id_habilidad = uh.id_habilidad
                                                WHERE uh.id_usuario = ?");
                $stmt_current->execute([$userId]);
                $habilidades_actuales = $stmt_current->fetchAll(PDO::FETCH_COLUMN);

                // 2. Identificar habilidades a eliminar (las que ya no están en la lista nueva)
                $a_eliminar = array_diff($habilidades_actuales, $nuevas_habilidades);
                if (!empty($a_eliminar)) {
                    $placeholders = implode(',', array_fill(0, count($a_eliminar), '?'));
                    $stmt_delete = $pdo->prepare("DELETE uh FROM USUARIO_HABILIDAD uh
                                                    JOIN HABILIDAD h ON uh.id_habilidad = h.id_habilidad
                                                    WHERE uh.id_usuario = ?
                                                    AND h.nombre_habilidad IN ($placeholders)");
                    $params = array_merge([$userId], array_values($a_eliminar));
                    $stmt_delete->execute($params);
                }

                // 3. Identificar habilidades a añadir (las que no están en las actuales)
                $a_anadir = array_diff($nuevas_habilidades, $habilidades_actuales);
                if (!empty($a_anadir)) {
                    // Insertar nuevas habilidades en la tabla HABILIDAD si no existen
                    $stmt_insert_habilidad = $pdo->prepare("INSERT IGNORE INTO HABILIDAD (nombre_habilidad) VALUES (?)");

                    // Insertar relaciones usuario-habilidad
                    $stmt_insert_relacion = $pdo->prepare("INSERT INTO USUARIO_HABILIDAD (id_usuario, id_habilidad)
                                                            SELECT ?, id_habilidad FROM HABILIDAD WHERE nombre_habilidad = ?");

                    foreach ($a_anadir as $habilidad) {
                        $stmt_insert_habilidad->execute([$habilidad]);
                        $stmt_insert_relacion->execute([$userId, $habilidad]);
                    }
                }

                $pdo->commit();

                // Actualizar la lista de habilidades para mostrar
                $stmt = $pdo->prepare("SELECT h.nombre_habilidad
                                        FROM HABILIDAD h
                                        JOIN USUARIO_HABILIDAD uh ON h.id_habilidad = uh.id_habilidad
                                        WHERE uh.id_usuario = ?");
                $stmt->execute([$userId]);
                $habilidades = $stmt->fetchAll(PDO::FETCH_COLUMN);

                $message = 'Habilidades actualizadas correctamente.';   
                $message_type = 'success';

            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log('Error al guardar habilidades: ' . $e->getMessage());
                $message = 'Error al guardar las habilidades.';
                $message_type = 'danger';
            }
        } else {
            $message = 'Por favor, ingresa al menos una habilidad.';
            $message_type = 'warning';
        }
        break;

        default:
            $message = 'Tipo de formulario no reconocido.';
            $message_type = 'danger';
            break;
    }
}

// --- Recargar los datos del perfil después de una posible operación POST ---
// Esto es crucial para que los campos del formulario muestren los datos actualizados,
// especialmente si el formulario no utiliza el patrón PRG completo con redirección.
try {
    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
    $stmt->execute();
    // Actualizar $perfilData con los datos más recientes de la DB, o mantener los inicializados si no hay perfil
    $perfilData = $stmt->fetch(PDO::FETCH_ASSOC) ?: $perfilData;
} catch (PDOException $e) {
    error_log('Error al recargar datos del perfil después de POST para usuario ' . $userId . ': ' . $e->getMessage());
    // No cambiamos el $message principal aquí si ya hay un error de post
}

// --- Cargar datos de experiencia, estudios y habilidades para mostrarlos en sus respectivas secciones ---
$experiencias = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM experiencia_laboral WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $experiencias = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Error al cargar experiencias para usuario ' . $userId . ': ' . $e->getMessage());
}

// Cargar estudios existentes al inicio del script
$estudios = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM ESTUDIO WHERE id_usuario = :id_usuario ORDER BY fecha_inicio DESC");
    $stmt->bindParam(':id_usuario', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $estudios = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Error al cargar estudios: ' . $e->getMessage());
    $message = 'Error al cargar tus estudios.';
    $message_type = 'danger';
}

// Al inicio del script, después de conectar a la base de datos
// Al inicio del script, cargar las habilidades actuales
$habilidades = [];
try {
    $stmt = $pdo->prepare("SELECT h.nombre_habilidad
                            FROM HABILIDAD h
                            JOIN USUARIO_HABILIDAD uh ON h.id_habilidad = uh.id_habilidad
                            WHERE uh.id_usuario = ?");
    $stmt->execute([$userId]);
    $habilidades = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    error_log('Error al cargar habilidades: ' . $e->getMessage());
}

// Manejo de las operaciones
if ($_SERVER["REQUEST_METHOD"] == "POST" || isset($_GET['delete_skill'])) {
    if (isset($_POST['add_skill']) && !empty($_POST['new_skill'])) {
        // Añadir nueva habilidad
        $new_skill = trim($_POST['new_skill']);
        if (!in_array($new_skill, $habilidades)) {
            $habilidades[] = $new_skill;
            $message = 'Habilidad añadida temporalmente. Guarda los cambios para confirmar.';
            $message_type = 'info';
        }
    }
    elseif (isset($_GET['delete_skill'])) {
        // Eliminar habilidad de la lista temporal
        $skill_to_delete = urldecode($_GET['delete_skill']);
        $habilidades = array_filter($habilidades, function($skill) use ($skill_to_delete) {
            return $skill !== $skill_to_delete;
        });
        $message = 'Habilidad eliminada temporalmente. Guarda los cambios para confirmar.';
        $message_type = 'info';
    }
    elseif (isset($_POST['form_type']) && $_POST['form_type'] == 'save_skills' && !empty($_POST['skills_list'])) {
        // Guardar definitivamente en la base de datos
        $habilidades_array = explode(',', $_POST['skills_list']);
        $habilidades_array = array_map('trim', $habilidades_array);
        $habilidades_array = array_filter($habilidades_array);

        try {
            $pdo->beginTransaction();

            // 1. Eliminar todas las habilidades actuales del usuario
            $stmt_delete = $pdo->prepare("DELETE FROM USUARIO_HABILIDAD WHERE id_usuario = ?");
            $stmt_delete->execute([$userId]);

            // 2. Insertar las nuevas habilidades
            if (!empty($habilidades_array)) {
                // Insertar habilidades que no existan
                $stmt_insert_skill = $pdo->prepare("INSERT IGNORE INTO HABILIDAD (nombre_habilidad) VALUES (?)");

                // Insertar relaciones usuario-habilidad
                $stmt_insert_rel = $pdo->prepare("INSERT INTO USUARIO_HABILIDAD (id_usuario, id_habilidad)
                                                SELECT ?, id_habilidad FROM HABILIDAD WHERE nombre_habilidad = ?");

                foreach ($habilidades_array as $habilidad) {
                    $stmt_insert_skill->execute([$habilidad]);
                    $stmt_insert_rel->execute([$userId, $habilidad]);
                }
            }

            $pdo->commit();

            $message = 'Habilidades guardadas correctamente.';
            $message_type = 'success';

            // Recargar las habilidades desde la base de datos
            $stmt = $pdo->prepare("SELECT h.nombre_habilidad
                                    FROM HABILIDAD h
                                    JOIN USUARIO_HABILIDAD uh ON h.id_habilidad = uh.id_habilidad
                                    WHERE uh.id_usuario = ?");
            $stmt->execute([$userId]);
            $habilidades = $stmt->fetchAll(PDO::FETCH_COLUMN);

        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log('Error al guardar habilidades: ' . $e->getMessage());
            $message = 'Error al guardar las habilidades.';
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar Perfil - TalentLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>styles/navbar_styles.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>styles/configurar_perfil.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oQPJkl9QevSCWr3W6hA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
</head>
<body>
<?php include 'navbar.php'; ?>


    <div class="container mt-4">
        <h1 class="mb-4 text-center">Configurar Mi Perfil</h1>

        <?php if (!empty($message)): ?>
    <div class="alert alert-<?php echo htmlspecialchars($message_type); ?> alert-dismissible fade show" role="alert">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
        <div class="card">
            <div class="card-header" style="color: white">
                <ul class="nav nav-pills card-header-pills profile-nav" id="profileTabs" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentStep == 'personal') ? 'active' : ''; ?>"
                            id="personal-tab" data-bs-toggle="pill" href="#personal" role="tab"
                            aria-controls="personal" aria-selected="<?php echo ($currentStep == 'personal') ? 'true' : 'false'; ?>">
                            Información Personal
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentStep == 'cv') ? 'active' : ''; ?>"
                            id="cv-tab" data-bs-toggle="pill" href="#cv" role="tab"
                            aria-controls="cv" aria-selected="<?php echo ($currentStep == 'cv') ? 'true' : 'false'; ?>">
                            Subir CV
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentStep == 'experience') ? 'active' : ''; ?>"
                            id="experience-tab" data-bs-toggle="pill" href="#experience" role="tab"
                            aria-controls="experience" aria-selected="<?php echo ($currentStep == 'experience') ? 'true' : 'false'; ?>">
                            Experiencia Laboral
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentStep == 'education') ? 'active' : ''; ?>"
                            id="education-tab" data-bs-toggle="pill" href="#education" role="tab"
                            aria-controls="education" aria-selected="<?php echo ($currentStep == 'education') ? 'true' : 'false'; ?>">
                            Estudios
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo ($currentStep == 'skills') ? 'active' : ''; ?>"
                            id="skills-tab" data-bs-toggle="pill" href="#skills" role="tab"
                            aria-controls="skills" aria-selected="<?php echo ($currentStep == 'skills') ? 'true' : 'false'; ?>">
                            Habilidades
                        </a>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div class="tab-content" id="profileTabContent">
                    <div class="tab-pane fade <?php echo ($currentStep == 'personal') ? 'show active' : ''; ?>" id="personal" role="tabpanel" aria-labelledby="personal-tab">
                        <div class="section-header"><h4>Datos Personales</h4></div>
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=personal'; ?>" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="form_type" value="personal_info">
                            <div class="mb-3 text-center">
                                <?php
                                // Configuración de rutas
                                $defaultImage = BASE_URL . 'images/default-profile.jpg';
                                $profileImage = $defaultImage;
                                
                                if (!empty($perfilData['foto_perfil'])) {
                                    // La ruta en la BD es 'uploads/profile_pictures/filename.jpg'
                                    $dbPath = $perfilData['foto_perfil'];
                                    
                                    // Intenta varias rutas posibles
                                    $possiblePaths = [
                                        ROOT_PATH . $dbPath,  // /var/www/html/uploads/profile_pictures/...
                                        sys_get_temp_dir() . '/profile_pictures/' . basename($dbPath),  // /tmp/profile_pictures/...
                                        ROOT_PATH . 'uploads/profile_pictures/' . basename($dbPath)  // Fallback
                                    ];
                                    
                                    $fileFound = false;
                                    foreach ($possiblePaths as $path) {
                                        if (file_exists($path)) {
                                            $fileFound = true;
                                            error_log("Profile image found at: $path");
                                            break;
                                        }
                                    }
                                    
                                    if ($fileFound) {
                                        // Mostrar la imagen desde la BD
                                        $profileImage = BASE_URL . htmlspecialchars($dbPath);
                                    } else {
                                        error_log("Profile image not found. DB path: $dbPath. Checked paths: " . json_encode($possiblePaths));
                                    }
                                }
                                ?>
    <img src="<?php echo $profileImage; ?>" alt="Foto de Perfil" class="img-thumbnail rounded-circle mb-3" style="width: 150px; height: 150px; object-fit: cover;">
    <label for="foto_perfil" class="form-label d-block">Cambiar Foto de Perfil:</label>
    <input type="file" class="form-control mx-auto" id="foto_perfil" name="foto_perfil" accept="image/*" style="max-width: 300px;">
</div>
                            <div class="mb-3">
                                <label for="genero" class="form-label">Género:</label>
                                <select class="form-select" id="genero" name="genero">
                                    <option value="">Selecciona...</option>
                                    <option value="Masculino" <?php echo (isset($perfilData['genero']) && $perfilData['genero'] == 'Masculino') ? 'selected' : ''; ?>>Masculino</option>
                                    <option value="Femenino" <?php echo (isset($perfilData['genero']) && $perfilData['genero'] == 'Femenino') ? 'selected' : ''; ?>>Femenino</option>
                                    <option value="Otro" <?php echo (isset($perfilData['genero']) && $perfilData['genero'] == 'Otro') ? 'selected' : ''; ?>>Otro</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="telefono" class="form-label">Teléfono:</label>
                                <input type="text" class="form-control" id="telefono" name="telefono"
                                    value="<?php echo htmlspecialchars($perfilData['telefono'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="DNI" class="form-label">Documento:</label>
                                <input type="text" class="form-control" id="DNI" name="DNI"
                                    value="<?php echo htmlspecialchars($perfilData['DNI'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="ciudad" class="form-label">Ciudad:</label>
                                <input type="text" class="form-control" id="ciudad" name="ciudad"
                                    value="<?php echo htmlspecialchars($perfilData['ciudad'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="departamento" class="form-label">Departamento:</label>
                                <input type="text" class="form-control" id="departamento" name="departamento"
                                    value="<?php echo htmlspecialchars($perfilData['departamento'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="pais" class="form-label">País:</label>
                                <input type="text" class="form-control" id="pais" name="pais"
                                    value="<?php echo htmlspecialchars($perfilData['pais'] ?? ''); ?>">
                            </div>
                            <button type="submit" class="btn btn-primary">Guardar Información Personal</button>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo ($currentStep == 'cv') ? 'show active' : ''; ?>" id="cv" role="tabpanel" aria-labelledby="cv-tab">
                        <div class="section-header"><h4>Subir Currículum (CV)</h4></div>
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=cv'; ?>" method="post" enctype="multipart/form-data">
                            <input type="hidden" name="form_type" value="cv_upload">
                            <div class="mb-3">
                                <label for="cv_file" class="form-label">Seleccionar archivo CV (PDF, DOC, DOCX):</label>
                                <input type="file" class="form-control" id="cv_file" name="cv_file" accept=".pdf,.doc,.docx">
                            </div>
                            <?php if (!empty($perfilData['ruta_hdv'])): ?>
                                <div class="mb-3">
                                    <p>CV actual: <a href="<?php echo BASE_URL . htmlspecialchars($perfilData['ruta_hdv']); ?>" target="_blank">Ver CV actual</a></p>
                                </div>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary">Subir CV</button>
                        </form>
                    </div>

                    <div class="tab-pane fade <?php echo ($currentStep == 'experience') ? 'show active' : ''; ?>" id="experience" role="tabpanel" aria-labelledby="experience-tab">
                        <div class="section-header"><h4>Experiencia Laboral</h4></div>
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=experience'; ?>" method="post">
                            <input type="hidden" name="form_type" value="experience">
                            <div class="mb-3">
                                <label for="puesto" class="form-label">Puesto:</label>
                                <input type="text" class="form-control" id="puesto" name="puesto" required>
                            </div>
                            <div class="mb-3">
                                <label for="empresa" class="form-label">Empresa:</label>
                                <input type="text" class="form-control" id="empresa" name="empresa" required>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="fecha_inicio_exp" class="form-label">Fecha de Inicio:</label>
                                    <input type="date" class="form-control" id="fecha_inicio_exp" name="fecha_inicio" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="fecha_fin_exp" class="form-label">Fecha de Fin (o Actual):</label>
                                    <input type="date" class="form-control" id="fecha_fin_exp" name="fecha_fin">
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="current_job" name="current_job">
                                        <label class="form-check-label" for="current_job">
                                            Trabajo actualmente aquí
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="descripcion_exp" class="form-label">Descripción de Responsabilidades:</label>
                                <textarea class="form-control" id="descripcion_exp" name="descripcion" rows="4"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Añadir Experiencia</button>
                        </form>

                        <h5 class="mt-4">Experiencias Añadidas:</h5>
                        <?php if (!empty($experiencias)): ?>
                            <ul class="list-group">
                                <?php foreach ($experiencias as $exp): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-start">
                                        <div class="ms-2 me-auto">
                                            <strong><?php echo isset($exp['titulo_puesto']) ? htmlspecialchars($exp['titulo_puesto']) : 'No especificado'; ?></strong> en
                                            <?php echo isset($exp['empresa_nombre']) ? htmlspecialchars($exp['empresa_nombre']) : 'No especificado'; ?><br>
                                            <small>
                                                <?php echo isset($exp['fecha_inicio']) ? htmlspecialchars($exp['fecha_inicio']) : 'No especificado'; ?> -
                                                <?php echo (isset($exp['fecha_fin']) && !empty($exp['fecha_fin'])) ? htmlspecialchars($exp['fecha_fin']) : 'Actual'; ?>
                                            </small><br>
                                            <?php if (!empty($exp['descripcion'])): ?>
                                                <p class="text-muted"><?php echo nl2br(htmlspecialchars($exp['descripcion'])); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <form method="post" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=experience'; ?>" class="align-self-center">
                                            <input type="hidden" name="form_type" value="delete_experience">
                                            <input type="hidden" name="experience_id" value="<?php echo $exp['id_experiencia']; ?>">
                                            <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#confirmDeleteModal<?php echo $exp['id_experiencia']; ?>">
                                                <i class="fas fa-trash-alt"></i> Eliminar
                                            </button>
                                        </form>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="text-muted">No se ha añadido ninguna experiencia laboral.</p>
                        <?php endif; ?>
                    </div>

                    <div class="tab-pane fade <?php echo ($currentStep == 'education') ? 'show active' : ''; ?>" id="education" role="tabpanel" aria-labelledby="education-tab">
                        <div class="section-header"><h4>Educación</h4></div>
                        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=education'; ?>" method="post">
                            <input type="hidden" name="form_type" value="education">
                            <div class="mb-3">
                                <label for="institucion" class="form-label">Institución Educativa:</label>
                                <input type="text" class="form-control" id="institucion" name="institucion" required>
                            </div>
                            <div class="mb-3">
                                <label for="titulo" class="form-label">Título/Grado:</label>
                                <input type="text" class="form-control" id="titulo" name="titulo" required>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="fecha_inicio_edu" class="form-label">Fecha de Inicio:</label>
                                    <input type="date" class="form-control" id="fecha_inicio_edu" name="fecha_inicio" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="fecha_fin_edu" class="form-label">Fecha de Fin (o Actual):</label>
                                    <input type="date" class="form-control" id="fecha_fin_edu" name="fecha_fin">
                                    <div class="form-check mt-2">
                                        <input class="form-check-input" type="checkbox" id="current_study" name="current_study">
                                        <label class="form-check-label" for="current_study">
                                            Actualmente estudiando aquí
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="descripcion_edu" class="form-label">Descripción (opcional):</label>
                                <textarea class="form-control" id="descripcion_edu" name="descripcion" rows="4"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Añadir Estudio</button>
                        </form>

                        <h5 class="mt-4">Estudios Añadidos:</h5>
                        <?php if (!empty($estudios)): ?>
                            <ul class="list-group">
                                <?php foreach ($estudios as $edu): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-start">
                                        <div class="ms-2 me-auto w-75"> <!-- Añade w-75 para limitar el ancho del texto -->
                                            <div class="fw-bold"><?php echo htmlspecialchars($edu['titulo_grado']); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($edu['institucion']); ?></small><br>
                                                    <span class="text-muted">
                                                <?php echo htmlspecialchars($edu['fecha_inicio']); ?> -
                                                <?php echo (!empty($edu['fecha_fin'])) ? htmlspecialchars($edu['fecha_fin']) : 'Actual'; ?>
                                                </span>
                                                <?php if (!empty($edu['descripcion'])): ?>
                                            <p class="mb-0 mt-1"><?php echo nl2br(htmlspecialchars($edu['descripcion'])); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <div class="align-self-center"> <!-- Contenedor para centrar el botón -->
                            <button type="button"
                                class="btn btn-danger btn-sm"
                                title="Eliminar estudio"
                                data-bs-toggle="modal"
                                data-bs-target="#confirmDeleteEstudioModal<?php echo $edu['id_estudio']; ?>">
                            <i class="fas fa-trash-alt"></i> Eliminar
                        </button>
                    </div>
            </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="text-muted">No se ha añadido ninguna educación.</p>
                        <?php endif; ?>
                    </div>
                    <div class="tab-pane fade <?= ($currentStep == 'skills') ? 'show active' : '' ?>" id="skills" role="tabpanel">
                        <div class="section-header"><h4>Habilidades</h4></div>

                        <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=skills' ?>" method="post">
                            <input type="hidden" name="form_type" value="skills">
                            <div class="mb-3">
    <label class="form-label">Añadir nueva habilidad:</label>
    <div class="skill-input-container">
        <input type="text" class="form-control" name="new_skill" placeholder="Ej: PHP, MySQL, JavaScript">
        <button type="submit" name="add_skill" class="btn btn-primary btn-add-skill">
            <i class="fas fa-plus"></i> Añadir
        </button>
    </div>
    <small class="text-muted">Escribe una habilidad y presiona añadir</small>
</div>
                            <input type="hidden" name="current_skills" value="<?= isset($habilidades) ? htmlspecialchars(implode(',', $habilidades)) : '' ?>">
                        </form>

                        <h5 class="mt-4">Mis Habilidades:</h5>
                        <div class="skills-container mb-3">
                            <?php if (!empty($habilidades)): ?>
                                <?php foreach ($habilidades as $skill): ?>
                                    <span class="skill-badge">
                                        <?= htmlspecialchars($skill) ?>
                                        <a href="?step=skills&delete_skill=<?= urlencode($skill) ?>" class="skill-delete-btn">
                                            &times;
                                        </a>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted">No has agregado habilidades aún.</p>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($habilidades)): ?>
                            <form action="<?= htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=skills' ?>" method="post">
                                <input type="hidden" name="form_type" value="save_skills">
                                <input type="hidden" name="skills_list" value="<?= htmlspecialchars(implode(',', $habilidades)) ?>">
                                <button type="submit" class="btn btn-success">Guardar Cambios</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php if (!empty($experiencias)): ?>
        <?php foreach ($experiencias as $exp): ?>
            <div class="modal fade" id="confirmDeleteModal<?php echo $exp['id_experiencia']; ?>" tabindex="-1" aria-labelledby="confirmDeleteLabel<?php echo $exp['id_experiencia']; ?>" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title" id="confirmDeleteLabel<?php echo $exp['id_experiencia']; ?>">Confirmar eliminación</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            ¿Estás seguro de que deseas eliminar esta experiencia laboral?
                        </div>
                        <div class="modal-footer">
                            <form method="post" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . '?step=experience'; ?>">
                                <input type="hidden" name="form_type" value="delete_experience">
                                <input type="hidden" name="experience_id" value="<?php echo $exp['id_experiencia']; ?>">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-danger">Eliminar</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($estudios)): ?>
        <?php foreach ($estudios as $edu): ?>
            <div class="modal fade" id="confirmDeleteEstudioModal<?php echo $edu['id_estudio']; ?>" tabindex="-1" aria-labelledby="confirmDeleteEstudioLabel<?php echo $edu['id_estudio']; ?>" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title" id="confirmDeleteEstudioLabel<?php echo $edu['id_estudio']; ?>">Confirmar eliminación</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            ¿Estás seguro de que deseas eliminar este estudio académico?
                        </div>
                        <div class="modal-footer">
                            <form method="post" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']) . '?step=education'; ?>">
                                <input type="hidden" name="form_type" value="delete_education">
                                <input type="hidden" name="education_id" value="<?php echo $edu['id_estudio']; ?>">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-danger">Eliminar</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>js/form-transitions.js"></script>
</body>
</html>