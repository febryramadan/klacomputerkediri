FROM php:8.3-apache

# Install ekstensi MySQL PDO & mysqli serta set timezone WIB (Asia/Jakarta)
RUN docker-php-ext-install pdo pdo_mysql mysqli \
    && a2enmod rewrite headers \
    && echo "date.timezone = Asia/Jakarta" > /usr/local/etc/php/conf.d/timezone.ini

WORKDIR /var/www/html
COPY . /var/www/html/

# Pastikan Apache mendukung PORT dinamis dari Railway / Cloud hosting
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

CMD ["sh", "-c", "PORT=${PORT:-80}; sed -i \"s/Listen 80/Listen ${PORT}/g\" /etc/apache2/ports.conf; sed -i \"s/:80/:${PORT}/g\" /etc/apache2/sites-available/000-default.conf; apache2-foreground"]
