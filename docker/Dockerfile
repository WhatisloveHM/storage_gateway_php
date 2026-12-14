FROM php:8.3-cli

WORKDIR /app

RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libonig-dev \
    libicu-dev default-mysql-client autoconf g++ gcc make pkg-config re2c \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install bcmath gd pdo_mysql zip mbstring intl

RUN CFLAGS="-Wno-incompatible-pointer-types -Wno-int-conversion -Wno-incompatible-function-pointer-types" pecl install phalcon-5.9.3 && docker-php-ext-enable phalcon

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php.ini /usr/local/etc/php/conf.d/storage-gateway.ini

EXPOSE 8011

CMD ["php", "-S", "0.0.0.0:8011", "-t", "public", "public/index.php"]
