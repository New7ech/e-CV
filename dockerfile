# === 1) PHP et ses extensions (sert aussi seul en local, voir docker-compose.yml) ===
FROM php:8.3-fpm AS base

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libpng-dev libjpeg-dev libfreetype6-dev \
      libzip-dev libicu-dev libxml2-dev libonig-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip bcmath gd intl opcache \
 && pecl install redis && docker-php-ext-enable redis \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'upload_max_filesize=50M\npost_max_size=60M\nmemory_limit=512M\n' > "$PHP_INI_DIR/conf.d/ecv.ini" \
 && apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www

# === 2) Dépendances PHP du projet ===
FROM base AS builder

RUN apt-get update && apt-get install -y --no-install-recommends git unzip curl
COPY . .
RUN curl -sS https://getcomposer.org/installer \
      | php -- --install-dir=/usr/local/bin --filename=composer \
 && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

# === 3) Image de production ===
FROM base

COPY --from=builder /usr/local/bin/composer /usr/local/bin/composer
COPY --from=builder --chown=www-data:www-data /var/www /var/www
USER www-data

EXPOSE 9000
CMD ["php-fpm"]
