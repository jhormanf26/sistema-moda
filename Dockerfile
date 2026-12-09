FROM php:8.2-apache

# Instalación de dependencias y extensiones de PHP necesarias (pdo_mysql, gd con JPEG/PNG/WebP)
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libwebp-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_mysql gd zip

# Habilitar mod_rewrite en Apache
RUN a2enmod rewrite

# Configurar Apache DocumentRoot hacia /var/www/html/public
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Habilitar AllowOverride All para soporte de .htaccess
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Configurar límites de subida PHP para imágenes de alta resolución
RUN printf "upload_max_filesize = 50M\npost_max_size = 64M\nmemory_limit = 256M\n" > /usr/local/etc/php/conf.d/uploads.ini

# Copiar el código fuente
COPY . /var/www/html/

# Respaldar imágenes iniciales para sembrar volúmenes persistentes vacíos al arrancar
RUN mkdir -p /var/www/html/.seed-uploads/productos /var/www/html/.seed-uploads/combos /var/www/html/.seed-uploads/logos \
    && ([ -d /var/www/html/public/img/productos ] && cp -a /var/www/html/public/img/productos/. /var/www/html/.seed-uploads/productos/ || true) \
    && ([ -d /var/www/html/public/uploads/combos ] && cp -a /var/www/html/public/uploads/combos/. /var/www/html/.seed-uploads/combos/ || true) \
    && (cp -a /var/www/html/public/img/logo_* /var/www/html/.seed-uploads/logos/ 2>/dev/null || true)

# Instalar entrypoint que prepara volúmenes persistentes y permisos en cada despliegue
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/docker-entrypoint.sh \
    && chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p /var/www/html/public/uploads/productos /var/www/html/public/uploads/combos /var/www/html/public/uploads/logos /var/www/html/public/img \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 775 /var/www/html/public/uploads /var/www/html/public/img

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2-foreground"]
