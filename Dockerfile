FROM php:8.4-fpm

RUN apt-get update && apt-get install -y \
    git curl zip unzip libpng-dev libonig-dev libxml2-dev libzip-dev libpq-dev libicu-dev nginx gettext-base \
    && docker-php-ext-install pdo_mysql pdo_pgsql pgsql mbstring exif pcntl bcmath gd zip intl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction
RUN php artisan key:generate --force || true
RUN php artisan config:clear && php artisan route:clear && php artisan view:clear
RUN php artisan filament:assets --force || true
RUN chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

EXPOSE 8000

CMD php artisan migrate --force \
    && php artisan db:seed --force --class=AdminSeeder \
    && php artisan config:clear \
    && envsubst '$$PORT' < /var/www/deploy/nginx.conf > /etc/nginx/sites-available/default \
    && php-fpm -D \
    && nginx --daemon off
