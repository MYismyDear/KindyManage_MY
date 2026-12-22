# ==============================================================================
# KindyManage MY - Production & Development Application Image
# Pinned base images (no :latest tags)
# ==============================================================================
FROM composer:2.8.4 AS composer_bin

FROM php:8.2.26-apache-bookworm

ARG APP_ENV=production

# Install required OS packages and PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libwebp-dev \
    libfreetype6-dev \
    libzip-dev \
    libonig-dev \
    unzip \
    curl \
    ca-certificates \
    default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        mbstring \
        intl \
        gd \
        zip \
        opcache \
        bcmath \
    && a2enmod rewrite headers \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer binary
COPY --from=composer_bin /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Copy dependency manifest first for better layer caching
COPY composer.json ./

# Install PHP dependencies (no-dev in production, full in development)
RUN if [ "$APP_ENV" = "development" ]; then \
        composer install --no-interaction --prefer-dist --no-progress; \
    else \
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress; \
    fi

# Copy application source
COPY . /var/www/html

# Configure Apache VirtualHost (DocumentRoot -> /var/www/html/public)
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/apache/security.conf /etc/apache2/conf-available/kindy-security.conf
RUN a2enconf kindy-security

# Configure PHP ini based on environment
COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/99-kindy-dev.ini.disabled
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/99-kindy-prod.ini.disabled
RUN if [ "$APP_ENV" = "development" ]; then \
        cp /usr/local/etc/php/conf.d/99-kindy-dev.ini.disabled /usr/local/etc/php/conf.d/99-kindy.ini; \
    else \
        cp /usr/local/etc/php/conf.d/99-kindy-prod.ini.disabled /usr/local/etc/php/conf.d/99-kindy.ini; \
    fi

# Ensure storage directories exist outside public webroot with proper ownership
RUN mkdir -p /var/www/html/storage/logs \
             /var/www/html/storage/private_uploads \
             /var/www/html/storage/sessions \
             /var/www/html/public/assets/vendor/bootstrap \
             /var/www/html/public/assets/vendor/bootstrap-icons/fonts \
             /var/www/html/public/assets/vendor/chartjs \
    && chown -R www-data:www-data /var/www/html/storage \
    && chmod -R 750 /var/www/html/storage \
    && chmod +x /var/www/html/docker/entrypoint.sh /var/www/html/bin/console

# Optionally fetch pinned frontend vendor bundles for strict CSP self-hosting
RUN (curl -fsSL "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" -o /var/www/html/public/assets/vendor/bootstrap/bootstrap.min.css \
    && curl -fsSL "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" -o /var/www/html/public/assets/vendor/bootstrap/bootstrap.bundle.min.js \
    && curl -fsSL "https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" -o /var/www/html/public/assets/vendor/bootstrap-icons/bootstrap-icons.min.css \
    && curl -fsSL "https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/fonts/bootstrap-icons.woff2" -o /var/www/html/public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff2 \
    && curl -fsSL "https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/fonts/bootstrap-icons.woff" -o /var/www/html/public/assets/vendor/bootstrap-icons/fonts/bootstrap-icons.woff \
    && curl -fsSL "https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" -o /var/www/html/public/assets/vendor/chartjs/chart.umd.min.js) || true

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://127.0.0.1/health || exit 1

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
