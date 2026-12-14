#!/bin/bash
set -e

PORT=${PORT:-8080}

# Paksa hanya satu MPM Apache yang aktif
a2dismod mpm_event mpm_worker >/dev/null 2>&1 || true
a2enmod mpm_prefork >/dev/null 2>&1 || true

# Arahkan Apache ke port Railway
sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Folder upload dan cache
mkdir -p /var/www/html/uploads/absensi \
         /var/www/html/uploads/artikel \
         /var/www/html/uploads/dokumen \
         /var/www/html/uploads/galeri \
         /var/www/html/cache/wilayah

chown -R www-data:www-data /var/www/html/uploads /var/www/html/cache
chmod -R 775 /var/www/html/uploads /var/www/html/cache

exec apache2-foreground