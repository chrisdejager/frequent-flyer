# --- base: PHP + extensions + composer. Shared by dev and prod.
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache git unzip icu-dev linux-headers \
 && docker-php-ext-install intl opcache \
 && apk del linux-headers

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# --- dev: base plus pcov, for code coverage (make coverage, make mutation).
# Development and the quality gates use this stage, with the code bind-mounted
# from ./api; prod builds FROM base, so pcov never reaches the production image.
# The version is pinned and its checksum checked, so a rebuild gives the same
# extension. curl fetches it, not pecl: pecl's own downloader speaks HTTP/1.0,
# which some intercepting proxies refuse. The build tools go in the same layer.
FROM base AS dev

ARG PCOV_VERSION=1.0.12
ARG PCOV_SHA256=23255c8c9335a9636ccb743f5302436a97a582a0bbde9869485be911bbc15da8
RUN apk add --no-cache --virtual .pcov-build $PHPIZE_DEPS \
 && curl -fsSL -o /tmp/pcov.tgz "https://pecl.php.net/get/pcov-$PCOV_VERSION.tgz" \
 && echo "$PCOV_SHA256  /tmp/pcov.tgz" | sha256sum -c - \
 && pecl install /tmp/pcov.tgz \
 && docker-php-ext-enable pcov \
 && apk del .pcov-build \
 && rm -rf /tmp/pcov.tgz /tmp/pear

# --- prod: the code is baked into the image, no dev dependencies.
# Build from the repo root: docker build -f docker/php/Dockerfile --target prod .
FROM base AS prod

LABEL org.opencontainers.image.source=https://github.com/chrisdejager/frequent-flyer

ENV APP_ENV=prod APP_DEBUG=0
COPY docker/php/prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY docker/php/fpm-log.conf /usr/local/etc/php-fpm.d/zz-log.conf

# Dependencies first, so this layer is reused when only the code changes.
COPY api/composer.json api/composer.lock api/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

COPY api/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative \
 && php bin/console cache:warmup \
 && chown -R www-data:www-data var
