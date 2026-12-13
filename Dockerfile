# Build the Vite bundle in a Node stage so the runtime image does not need Node.
FROM node:22-alpine AS assets

WORKDIR /app

COPY . .

RUN npm ci --ignore-scripts
RUN npm run build

FROM php:8.4-fpm

RUN apt-get update && apt-get install -y \
    git curl zip unzip libpng-dev libonig-dev libxml2-dev libzip-dev libpq-dev libicu-dev nginx \
    && docker-php-ext-install pdo_mysql pdo_pgsql pgsql mbstring exif pcntl bcmath gd zip intl \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . .

# The Node stage produced a fresh, hashed bundle; use it instead of any local
# public/build left in the build context.
COPY --from=assets /app/public/build /var/www/public/build

RUN composer install --no-dev --optimize-autoloader --no-interaction
RUN php artisan key:generate --force || true
RUN php artisan config:clear && php artisan route:clear && php artisan view:clear
RUN php artisan filament:assets || true
RUN chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
RUN cp /var/www/deploy/nginx.conf /etc/nginx/sites-available/default

EXPOSE 10000

CMD php artisan config:clear \
    && php artisan migrate --force \
    && php-fpm -D \
    && nginx -g 'daemon off;'
