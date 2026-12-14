FROM php:8.2-apache-bullseye

# Install dependensi sistem dengan toleransi kegagalan mirror
RUN apt-get update && apt-get install -y --fix-missing \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    unzip \
    git \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Konfigurasi dan install ekstensi PHP
RUN docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install pdo pdo_mysql zip gd curl mbstring fileinfo

# Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

# Install dependensi PHP tanpa dev (PHPMailer belum dipakai, jadi tidak perlu)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Direktori upload dan cache
RUN mkdir -p /var/www/html/uploads/absensi /var/www/html/uploads/artikel \
    /var/www/html/uploads/dokumen /var/www/html/uploads/galeri \
    /var/www/html/cache/wilayah \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/cache \
    && chmod -R 775 /var/www/html/uploads /var/www/html/cache

# Jalankan Apache di port yang diberikan Railway
CMD sed -i "s/80/${PORT:-8080}/g" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf && apache2-foreground