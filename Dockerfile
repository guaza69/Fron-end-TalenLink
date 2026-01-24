# Usamos PHP con Apache
FROM php:8.2-apache

# Instalamos extensiones para MySQL
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Habilitamos el módulo de reescritura de Apache
RUN a2enmod rewrite

# COPIAMOS EL CONTENIDO DE TU CARPETA SRC A LA RAÍZ DEL SERVIDOR
# Según tu repo: proyectoFinal/src/
COPY proyectoFinal/src/ /var/www/html/

# Ajustamos permisos
RUN chown -R www-data:www-data /var/www/html

# Exponemos el puerto 80
EXPOSE 80