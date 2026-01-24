FROM php:8.2-apache

# 1. Instalamos extensiones de base de datos
RUN docker-php-ext-install pdo pdo_mysql

# 2. Copiamos tus archivos de la carpeta src a la raíz del servidor
COPY proyectoFinal/src/ /var/www/html/

# 3. CONFIGURACIÓN CLAVE: Definimos bienvenida.php como el archivo de inicio
RUN echo "DirectoryIndex bienvenida.php index.php index.html" >> /etc/apache2/apache2.conf

# 4. Evitamos el error ServerName de los logs
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf

# 5. Permisos de archivos
RUN chown -R www-data:www-data /var/www/html