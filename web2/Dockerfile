FROM php:8.3-apache
RUN docker-php-ext-install pdo pdo_mysql mysqli
ENV SERVER_ID=web-2
COPY index.php /var/www/html/index.php
EXPOSE 80