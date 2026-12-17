FROM php:8.3-apache

COPY docker/pdo_mysql.so /usr/local/lib/php/extensions/no-debug-non-zts-20230831/pdo_mysql.so

RUN printf 'extension=pdo_mysql.so\n' > /usr/local/etc/php/conf.d/docker-php-ext-pdo_mysql.ini \
    && php -r 'exit(extension_loaded("pdo_mysql") ? 0 : 1);' \
    && a2enmod rewrite headers \
    && echo 'ServerName localhost' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

WORKDIR /var/www/html
COPY src/ /var/www/html/
RUN chmod -R a+rX /var/www/html

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/login.php") !== false ? 0 : 1);'

EXPOSE 80
