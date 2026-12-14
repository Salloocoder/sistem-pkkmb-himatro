FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libcurl4-openssl-dev \
    unzip \
    git \
    curl \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql zip gd curl mbstring fileinfo

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction

RUN mkdir -p /var/www/html/uploads/absensi /var/www/html/uploads/artikel \
    /var/www/html/uploads/dokumen /var/www/html/uploads/galeri \
    /var/www/html/cache/wilayah \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/cache \
    && chmod -R 775 /var/www/html/uploads /var/www/html/cache

CMD sed -i "s/80/${PORT:-8080}/g" /etc/apache2/sites-available/000-default.conf /etc/apache2/ports.conf && apache2-foreground