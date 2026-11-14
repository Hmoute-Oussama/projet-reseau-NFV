# =============================================================
# Dockerfile – Serveur Web PHP + Apache
# Base : php:8.3-apache (image officielle légère)
# =============================================================

FROM php:8.3-apache

# Installer les extensions PHP nécessaires à la connexion MariaDB/MySQL
RUN docker-php-ext-install pdo pdo_mysql mysqli

# Copier le site web dans le répertoire racine d'Apache
COPY index.php /var/www/html/index.php

# Exposer le port 80 (Apache)
EXPOSE 80
