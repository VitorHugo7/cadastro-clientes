FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libsqlite3-dev libcurl4-openssl-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pdo_sqlite curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY app/ app/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/php.ini /usr/local/etc/php/conf.d/app.ini
RUN mkdir -p storage && chown www-data:www-data storage

EXPOSE 80
CMD ["apache2-foreground"]
