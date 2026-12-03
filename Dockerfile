FROM node:24-alpine AS assets
WORKDIR /src
COPY package*.json ./
RUN npm ci --ignore-scripts
COPY . .
RUN npm run build

FROM php:8.4-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev mariadb-client unzip \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && pecl install redis && docker-php-ext-enable redis \
 && docker-php-ext-install -j$(nproc) pdo_mysql mbstring intl zip gd bcmath pcntl opcache \
 && rm -rf /var/lib/apt/lists/*
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" && echo "memory_limit=512M" > "$PHP_INI_DIR/conf.d/mpfm.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-plugins --optimize-autoloader \
 && php artisan package:discover --ansi \
 && mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && chown -R www-data:www-data storage bootstrap/cache
COPY --from=assets --chown=www-data:www-data /src/public/assets ./public/assets
COPY --from=assets --chown=www-data:www-data /src/public/build ./public/build
USER www-data
EXPOSE 9000
CMD ["php-fpm"]
