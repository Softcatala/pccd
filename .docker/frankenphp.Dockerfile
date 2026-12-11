FROM dunglas/frankenphp:1.14-php8.5-alpine
LABEL maintainer="Pere Orga pere@orga.cat"
LABEL description="FrankenPHP (Caddy + PHP)."

WORKDIR /srv/app

RUN install-php-extensions apcu gd mbstring pdo_mysql

COPY .docker/php/custom.ini /usr/local/etc/php/conf.d/
COPY .docker/frankenphp/Caddyfile /etc/frankenphp/

# Project files are mounted via volume in docker-compose.frankenphp.yml
