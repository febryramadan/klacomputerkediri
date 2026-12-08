FROM php:8.3-apache

# Install CA certificates (untuk TLS/SSL TiDB Cloud & Aiven MySQL), ekstensi PDO MySQL, dan timezone WIB
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo pdo_mysql mysqli \
    && a2enmod rewrite headers \
    && echo "date.timezone = Asia/Jakarta" > /usr/local/etc/php/conf.d/timezone.ini \
    && echo "upload_max_filesize = 20M\npost_max_size = 25M\nmemory_limit = 256M" > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html
COPY . /var/www/html/

# Aktifkan .htaccess & pastikan permission rapi
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && chown -R www-data:www-data /var/www/html

EXPOSE 10000

# Render.com menyuntikkan env var PORT secara otomatis (idempoten untuk restart)
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -ri \"s/Listen [0-9]+/Listen ${PORT}/g\" /etc/apache2/ports.conf; sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/g\" /etc/apache2/sites-available/000-default.conf; apache2-foreground"]
