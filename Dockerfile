# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.3 AS base

# Install dependencies
RUN apt-get update && apt-get install -y \
    git unzip libpng-dev libonig-dev libxml2-dev libzip-dev \
    && docker-php-ext-install pdo pdo_mysql zip

WORKDIR /app

COPY composer.json composer.lock /app/
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts

COPY . /app
RUN composer dump-autoload --optimize

# Optimize Laravel
RUN php artisan config:clear || true \
 && php artisan route:clear || true \
 && php artisan view:clear || true

ENV APP_ENV=production
ENV SERVER_NAME=:80

EXPOSE 80

CMD ["php", "artisan", "octane:start", "--server=frankenphp", "--host=0.0.0.0", "--port=80"]
