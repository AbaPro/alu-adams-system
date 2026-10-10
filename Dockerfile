FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libzip-dev libonig-dev libicu-dev unzip git \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
        mariadb-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql gd mbstring zip intl bcmath \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/app
