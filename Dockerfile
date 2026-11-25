# SiPustaka: Apache + PHP (tanpa Node, tanpa Laravel/Composer).
FROM php:8.4-apache

RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev; \
    docker-php-ext-configure gd --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gd pdo_mysql; \
    rm -rf /var/lib/apt/lists/*; \
    a2enmod rewrite

# Konfigurasi produksi: error tidak ditampilkan, versi tidak diumumkan.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-sipustaka.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
# Port 8080 agar Apache bisa berjalan sebagai www-data, bukan root.
RUN echo 'Listen 8080' > /etc/apache2/ports.conf

# Hanya file yang dibutuhkan aplikasi; tests, docs, dan .env tidak ikut.
WORKDIR /var/www/app
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY bin ./bin
RUN mkdir -p storage/covers storage/mail && chown www-data:www-data storage/covers storage/mail && chmod 700 storage/mail

USER www-data
EXPOSE 8080
