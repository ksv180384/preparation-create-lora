FROM php:8.5.13-fpm

WORKDIR /var/www/pcl

RUN apt-get update && apt-get install -y \
    ca-certificates \
    curl \
    zlib1g-dev \
    g++ \
    git \
    gnupg \
    libicu-dev \
    libpq-dev \
    openssl \
    zip \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libwebp-dev \
    && update-ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install intl pdo pdo_pgsql gd zip \
    && pecl install apcu \
    && docker-php-ext-enable apcu


COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN chown -R www-data:www-data /var/www/pcl

EXPOSE 9000
