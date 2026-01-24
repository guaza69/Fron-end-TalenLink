# Usamos PHP 8.2 con Apache
FROM php:8.2-apache

# Instalamos la extensión PDO MySQL que requiere tu script
RUN docker-php-ext-install pdo pdo_mysql

# Habilitamos mod_rewrite de Apache (por si usas rutas amigables)
RUN a2enmod rewrite

# Copiamos todo el contenido de tu carpeta actual al servidor
COPY . /var/www/html/

# Ajustamos permisos para que Apache pueda leer los archivos
RUN chown -rwR www-data:www-data /var/www/html