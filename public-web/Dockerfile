FROM composer:2.8.4 AS vendor_builder

WORKDIR /app
COPY composer.json ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress

FROM php:8.2.26-apache-bookworm

RUN a2enmod rewrite headers

WORKDIR /var/www/html

COPY . /var/www/html
COPY --from=vendor_builder /app/vendor /var/www/html/vendor

COPY apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY apache/security.conf /etc/apache2/conf-available/kindy-public-security.conf
COPY php.ini /usr/local/etc/php/conf.d/99-kindy-public.ini
RUN a2enconf kindy-public-security

RUN mkdir -p /var/www/html/storage/ratelimit /var/www/html/storage/logs /var/www/html/storage/sessions \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 750 /var/www/html/storage

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/health.php") !== false ? 0 : 1);'

CMD ["apache2-foreground"]
