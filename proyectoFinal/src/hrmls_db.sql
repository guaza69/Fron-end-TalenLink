-- Crear la base de datos y seleccionarla
CREATE DATABASE IF NOT EXISTS HRMS_DB;
USE HRMS_DB;

-- 1. Tablas Base
CREATE TABLE IF NOT EXISTS ROL (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_rol VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS EMPRESA (
    id_empresa INT AUTO_INCREMENT PRIMARY KEY,
    nombre_empresa VARCHAR(255) NOT NULL UNIQUE,
    descripcion TEXT,
    email_contacto VARCHAR(255),
    telefono_contacto VARCHAR(50),
    pais VARCHAR(100),
    departamento VARCHAR(100),
    ciudad VARCHAR(100),
    url_sitio_web VARCHAR(255),
    logo_ruta VARCHAR(255),
    fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
    estado VARCHAR(50) DEFAULT 'Activa'
);

CREATE TABLE IF NOT EXISTS ROL_EMPRESA (
    id_rol_empresa INT AUTO_INCREMENT PRIMARY KEY,
    nombre_rol_empresa VARCHAR(100) NOT NULL UNIQUE,
    descripcion TEXT
);

CREATE TABLE IF NOT EXISTS USUARIO (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(255) NOT NULL,
    DNI VARCHAR(255) NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    contrasena_hash VARCHAR(255) NOT NULL,
    genero VARCHAR(20) NULL,
    cargo VARCHAR(100) NULL,
    fecha_ingreso DATE NULL,
    salario_base DOUBLE NULL,
    id_rol INT NOT NULL,
    telefono VARCHAR(50) NULL,
    pais VARCHAR(100) NULL,
    departamento VARCHAR(100) NULL,
    ciudad VARCHAR(100) NULL,
    foto_perfil VARCHAR(255) NULL,
    ruta_hdv VARCHAR(255) NULL,
    fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_rol) REFERENCES ROL(id)
);

-- Tabla intermedia para la relación usuario–empresa con rol específico
CREATE TABLE IF NOT EXISTS USUARIO_EMPRESA (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    id_empresa INT NOT NULL,
    id_rol_empresa INT NOT NULL,
    fecha_union DATETIME DEFAULT CURRENT_TIMESTAMP,
    horas_semanales_estandar DECIMAL(5,2) NULL, -- Añadido aquí
    UNIQUE KEY uniq_usuario_empresa (id_usuario, id_empresa),
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_empresa) REFERENCES EMPRESA(id_empresa) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_rol_empresa) REFERENCES ROL_EMPRESA(id_rol_empresa)
);

-- 2. Tablas de Recursos Humanos
CREATE TABLE IF NOT EXISTS NOMINA (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    horas_trabajadas DOUBLE NOT NULL,
    salario_bruto DOUBLE NOT NULL,
    deducciones DOUBLE NOT NULL,
    salario_neto DOUBLE NOT NULL,
    fecha_generacion DATE NOT NULL,
    fecha_inicio_periodo DATE NOT NULL,
    fecha_fin_periodo DATE NOT NULL,
    ruta_pdf_nomina VARCHAR(255) NULL, -- Añadido aquí
    bonificaciones DOUBLE DEFAULT 0, -- Añadido aquí
    horas_extras DECIMAL(10, 2) DEFAULT 0, -- Añadido aquí
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS SEGUIMIENTO_DESEMPEÑO (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    evaluador_id INT NULL,
    fecha_evaluacion DATE NOT NULL,
    tipo_evaluacion VARCHAR(50) NOT NULL,
    puntuacion FLOAT,
    comentarios VARCHAR(500),
    objetivos_logrados VARCHAR(500),
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (evaluador_id) REFERENCES USUARIO(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CHECK (puntuacion IS NULL OR (puntuacion BETWEEN 0.0 AND 5.0))
);

CREATE TABLE IF NOT EXISTS CAPACITACION (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_capacitacion VARCHAR(100) NOT NULL,
    descripcion VARCHAR(500) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    costo DOUBLE NOT NULL,
    creador_id INT NULL, -- Añadido aquí
    CONSTRAINT fk_capacitacion_creador FOREIGN KEY (creador_id) REFERENCES USUARIO(id) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS INSCRIPCION (
    id_usuario INT NOT NULL,
    id_capacitacion INT NOT NULL,
    fecha_inscripcion DATE NOT NULL,
    estado_inscripcion VARCHAR(50) NOT NULL,
    PRIMARY KEY (id_usuario, id_capacitacion),
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_capacitacion) REFERENCES CAPACITACION(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS SOLICITUD_VACACIONES (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    dias_solicitados INT NOT NULL,
    estado_solicitud VARCHAR(50) NOT NULL,
    fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_aprobacion DATE NULL,
    aprobador_id INT NULL,
    comentarios_aprobador VARCHAR(500),
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (aprobador_id) REFERENCES USUARIO(id) ON DELETE SET NULL ON UPDATE CASCADE
);

-- 3. Perfil de Talento y Búsqueda de Empleo
CREATE TABLE IF NOT EXISTS HABILIDAD (
    id_habilidad INT AUTO_INCREMENT PRIMARY KEY,
    nombre_habilidad VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS EXPERIENCIA_LABORAL (
    id_experiencia INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    titulo_puesto VARCHAR(255) NOT NULL,
    empresa_nombre VARCHAR(255) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    descripcion TEXT,
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS ESTUDIO (
    id_estudio INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL,
    titulo_grado VARCHAR(255) NOT NULL,
    institucion VARCHAR(255) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NULL,
    descripcion TEXT,
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS USUARIO_HABILIDAD (
    id_usuario INT NOT NULL,
    id_habilidad INT NOT NULL,
    nivel_dominio VARCHAR(50),
    PRIMARY KEY (id_usuario, id_habilidad),
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_habilidad) REFERENCES HABILIDAD(id_habilidad) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS PERFIL_BUSQUEDA_EMPLEO (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NOT NULL UNIQUE,
    fecha_activacion DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
    esta_disponible BOOLEAN NOT NULL DEFAULT TRUE,
    titulo_buscado VARCHAR(100),
    tipo_contrato_preferido VARCHAR(50),
    modalidad_preferida VARCHAR(50),
    expectativa_salarial DOUBLE,
    habilidades_clave TEXT,
    notas_perfil TEXT,
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

-- 4. Ofertas y postulaciones
CREATE TABLE IF NOT EXISTS OFERTA_TRABAJO (
    id_oferta INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa INT NOT NULL,
    id_creador_oferta INT NOT NULL,
    titulo_oferta VARCHAR(255) NOT NULL,
    descripcion_oferta TEXT NOT NULL,
    presupuesto_min DECIMAL(10,2) NULL,
    presupuesto_max DECIMAL(10,2) NULL,
    fecha_publicacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_cierre DATE,
    estado_oferta VARCHAR(50) DEFAULT 'Abierta',
    ubicacion VARCHAR(255),
    modalidad VARCHAR(50),
    requisitos TEXT,
    limite_participantes INT DEFAULT NULL,
    FOREIGN KEY (id_empresa) REFERENCES EMPRESA(id_empresa) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_creador_oferta) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS POSTULACION (
    id_postulacion INT AUTO_INCREMENT PRIMARY KEY,
    id_oferta INT NOT NULL,
    id_usuario INT NOT NULL,
    fecha_postulacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    estado_postulacion ENUM('Postulado', 'Contratado', 'Rechazado', 'Oferta Enviada', 'Oferta Aceptada', 'Oferta Rechazada') DEFAULT 'Postulado',
    mensaje_postulacion TEXT,
    rechazo_permanente TINYINT(1) DEFAULT 0, -- Añadido aquí
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, -- Añadido aquí
    FOREIGN KEY (id_oferta) REFERENCES OFERTA_TRABAJO(id_oferta) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

-- 5. Sistema de Mensajería Unificado
CREATE TABLE IF NOT EXISTS CONVERSACION (
    id_conversacion INT AUTO_INCREMENT PRIMARY KEY,
    tipo_conversacion ENUM(
        'oferta_grupal',     -- Para chats grupales de ofertas
        'oferta_privada',    -- Para chats 1-a-1 sobre ofertas
        'empresa_interna',   -- Para comunicaciones internas de empresa
        'perfil_publico'     -- Para contactar candidatos por su perfil
    ) NOT NULL,
    id_proyecto INT NULL, -- Puede ser id_oferta o id_empresa según el tipo
    titulo_conversacion VARCHAR(255),
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    ultimo_mensaje DATETIME NULL,
    FOREIGN KEY (id_proyecto) REFERENCES OFERTA_TRABAJO(id_oferta) ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS CONVERSACION_METADATA (
    id_metadata INT AUTO_INCREMENT PRIMARY KEY,
    id_conversacion INT NOT NULL,
    clave VARCHAR(50) NOT NULL,
    valor TEXT,
    FOREIGN KEY (id_conversacion) REFERENCES CONVERSACION(id_conversacion) ON DELETE CASCADE,
    UNIQUE KEY (id_conversacion, clave)
);

CREATE TABLE IF NOT EXISTS CONVERSACION_PARTICIPANTE (
    id_conversacion INT NOT NULL,
    id_usuario INT NOT NULL,
    fecha_union DATETIME DEFAULT CURRENT_TIMESTAMP,
    notificaciones_activas BOOLEAN DEFAULT TRUE,
    es_favorito BOOLEAN DEFAULT FALSE, -- Añadido aquí
    PRIMARY KEY (id_conversacion, id_usuario),
    FOREIGN KEY (id_conversacion) REFERENCES CONVERSACION(id_conversacion) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS MENSAJE (
    id_mensaje INT AUTO_INCREMENT PRIMARY KEY,
    id_conversacion INT NOT NULL,
    id_remitente INT NOT NULL,
    contenido TEXT NOT NULL,
    tipo_mensaje ENUM(
        'normal',
        'sistema',
        'contratacion',
        'rechazo',
        'oferta_enviada',
        'oferta_aceptada',
        'oferta_rechazada',
        'solicitud_contratacion_enviada',
        'solicitud_contratacion_aceptada',
        'solicitud_contratacion_rechazada'
    ) DEFAULT 'normal', -- ENUM actualizado aquí
    metadata JSON DEFAULT NULL,
    fecha_envio DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_leido DATETIME NULL,
    FOREIGN KEY (id_conversacion) REFERENCES CONVERSACION(id_conversacion) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_remitente) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE
);

-- 6. Solicitud de Contratación (Movida aquí para asegurar que exista antes de NOTIFICACIONES)
CREATE TABLE IF NOT EXISTS SOLICITUD_CONTRATACION (
    id_solicitud INT AUTO_INCREMENT PRIMARY KEY,
    id_empresa INT NOT NULL,
    id_contratador INT NOT NULL,
    id_usuario_solicitado INT NOT NULL,
    salario_ofrecido DOUBLE NULL,
    horas_semanales_ofrecidas DOUBLE NULL,
    mensaje TEXT,
    estado ENUM('Pendiente', 'Aceptada', 'Rechazada') DEFAULT 'Pendiente',
    fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_respuesta DATETIME NULL,
    id_rol_empresa_ofrecido INT NULL COMMENT 'ID del rol de empresa ofrecido al usuario en esta solicitud', -- Añadido aquí
    FOREIGN KEY (id_empresa) REFERENCES EMPRESA(id_empresa) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_contratador) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario_solicitado) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_rol_empresa_ofrecido) REFERENCES ROL_EMPRESA(id_rol_empresa) ON DELETE SET NULL ON UPDATE CASCADE
);

-- 7. Notificaciones (Ahora con FK a SOLICITUD_CONTRATACION)
CREATE TABLE IF NOT EXISTS NOTIFICACIONES (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    mensaje TEXT NOT NULL,
    tipo ENUM('info', 'warning', 'error', 'success', 'oferta', 'contratacion', 'danger') DEFAULT 'info', -- ENUM actualizado aquí
    icono VARCHAR(100) DEFAULT 'fas fa-info-circle',
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    leida BOOLEAN DEFAULT FALSE,
    url_redireccion VARCHAR(255),
    id_conversacion INT NULL,
    id_mensaje INT NULL,
    postulacion_id INT NULL, -- Añadido aquí
    solicitud_contratacion_id INT NULL, -- Añadido aquí
    FOREIGN KEY (user_id) REFERENCES USUARIO(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_conversacion) REFERENCES CONVERSACION(id_conversacion) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_mensaje) REFERENCES MENSAJE(id_mensaje) ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (postulacion_id) REFERENCES POSTULACION(id_postulacion) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (solicitud_contratacion_id) REFERENCES SOLICITUD_CONTRATACION(id_solicitud) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Inserciones iniciales
INSERT IGNORE INTO ROL (id, nombre_rol) VALUES
    (1,'ADMINISTRADOR'), (2,'USUARIO'), (3,'TRABAJADOR');

INSERT IGNORE INTO ROL_EMPRESA (id_rol_empresa, nombre_rol_empresa, descripcion) VALUES
    (1,'Administrador de Empresa','Control total'),
    (2,'Contratador','Publicar ofertas y gestionar contratación'),
    (3,'Empleado Interno','Miembro estándar interno');

INSERT IGNORE INTO HABILIDAD (nombre_habilidad) VALUES
    ('Diseño Gráfico'),('Desarrollo Web'),('Fotografía'),
    ('Edición de Video'),('Redacción Publicitaria'),
    ('Marketing Digital'),('Música y Audio'),('Ilustración');