# syntax=docker/dockerfile:1

# Composer binary comes straight from the official image - no curl bootstrap
FROM composer:2 AS composer

FROM php:8.5-fpm-alpine3.25 AS base

LABEL org.opencontainers.image.authors="Aleksey Ilyin <alksily@outlook.com>"
LABEL org.opencontainers.image.source="https://github.com/getwebspace/platform"
LABEL org.opencontainers.image.description="Optimised container with nginx & PHP-FPM based on Alpine Linux for WebSpace Engine"
LABEL org.opencontainers.image.licenses="MIT"

ENV EXTRA_EXTENSIONS="pdo_mysql" \
    PLATFORM_HOME="/var/container"

WORKDIR ${PLATFORM_HOME}

# Runtime packages + PHP extensions.
# Build toolchain is installed as a virtual package and dropped afterwards,
# keeping only the shared libraries the compiled extensions actually link against.
RUN set -eux; \
    apk add --no-cache \
        dcron \
        runit \
        nginx \
        file; \
    apk add --no-cache --virtual .build-deps \
        ${PHPIZE_DEPS} \
        pax-utils \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libxml2-dev \
        libxpm-dev \
        libzip-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-xpm; \
    docker-php-ext-install -j"$(nproc)" gd intl zip ${EXTRA_EXTENSIONS}; \
    php -m | grep -q 'Zend OPcache'; \
    docker-php-source delete; \
    runDeps="$( \
        scanelf --needed --nobanner --format '%n#p' --recursive /usr/local/lib/php/extensions \
            | tr ',' '\n' | sort -u \
            | awk 'system("[ -e /usr/local/lib/" $1 " ]") == 0 { next } { print "so:" $1 }' \
    )"; \
    apk add --no-cache ${runDeps}; \
    apk del --no-network .build-deps; \
    php -m | grep -q 'Zend OPcache'

# Service definitions (nginx, php-fpm, cron via runit) and entrypoint.
# Copied after the heavy extension layer so config edits do not recompile it.
COPY docker/rootfs/ /
COPY --from=composer /usr/bin/composer /usr/bin/composer

RUN set -eux; \
    rm -f /etc/nginx/http.d/default.conf; \
    mkdir -p /etc/cron.d /docker-entrypoint-init.d; \
    chmod 0755 /bin/docker-entrypoint.sh; \
    chmod -R 0755 /etc/service /docker-entrypoint-init.d; \
    echo "* * * * * /usr/local/bin/php ${PLATFORM_HOME}/bin/cron_worker.php >/proc/1/fd/1 2>&1" > /etc/crontabs/root; \
    nginx -V; \
    php -v; \
    php -m


# Admin panel stylesheet: Tailwind standalone CLI, no Node. Same version as bin/css.sh.
# Only what the class scan reads is copied, so the layer is reused
# until a template, a script or a style actually changes.
FROM alpine:3.25 AS css

ARG TARGETARCH
ARG TAILWIND_VERSION=v4.3.5

RUN apk add --no-cache curl libstdc++ libgcc
RUN set -eux; \
    case "${TARGETARCH}" in \
        amd64) asset="linux-x64-musl" ;; \
        arm64) asset="linux-arm64-musl" ;; \
        *) echo "unsupported arch ${TARGETARCH}" >&2; exit 1 ;; \
    esac; \
    base="https://github.com/tailwindlabs/tailwindcss/releases/download/${TAILWIND_VERSION}"; \
    curl -fsSL -o /usr/local/bin/tailwindcss "${base}/tailwindcss-${asset}"; \
    want="$(curl -fsSL "${base}/sha256sums.txt" | awk -v f="./tailwindcss-${asset}" '$2 == f { print $1 }')"; \
    echo "${want}  /usr/local/bin/tailwindcss" | sha256sum -c -; \
    chmod +x /usr/local/bin/tailwindcss

WORKDIR /build
COPY assets-src assets-src
COPY public/assets/js/cup public/assets/js/cup
COPY src/Template src/Template
COPY theme/default theme/default
RUN tailwindcss -i assets-src/cup/tailwind.css -o public/assets/cup/cup.css --minify


# Application build: permissions are fixed here, so the final stage copies
# the tree once instead of storing every file twice (COPY + chmod -R).
FROM base AS app

ARG NO_DEV=""
ENV COMPOSER_CACHE_DIR=/tmp/composer-cache

# Dependencies first so the vendor layer is reused when only source changes
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    composer install ${NO_DEV} --no-scripts --no-autoloader --no-interaction --no-progress

COPY --chmod=755 . .
COPY --from=css --chmod=755 /build/public/assets/cup public/assets/cup

RUN --mount=type=cache,target=/tmp/composer-cache \
    set -eux; \
    composer dump-autoload ${NO_DEV} --optimize --no-interaction; \
    mkdir -p \
        var/cache var/log var/xml \
        public/resource public/uploads; \
    chmod -R 0777 \
        bin \
        plugin \
        public/resource \
        public/uploads \
        theme \
        var


FROM base

ARG VERSION="dev"
ARG COMMIT=""

ENV COMMIT_BRANCH=${VERSION} \
    COMMIT_SHA=${COMMIT}

COPY --from=app ${PLATFORM_HOME} ${PLATFORM_HOME}

EXPOSE 80

CMD ["/bin/docker-entrypoint.sh"]
