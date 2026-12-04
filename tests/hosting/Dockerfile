FROM php:8.5.13-apache-trixie@sha256:256c25149bca6639f538ece3c5dda90684409227dec546b87ca174950569b8f1

RUN --mount=type=bind,source=apache.conf,target=/etc/apache2/sites-available/000-default.conf \
    --mount=type=bind,source=verify-apache.sh,target=/tmp/verify-apache.sh \
    --mount=type=bind,from=package,target=/srv/dusk \
    --mount=type=tmpfs,target=/srv/dusk/var \
    --mount=type=tmpfs,target=/usr/src/php \
    apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev \
    && docker-php-source extract \
    && docker-php-ext-install -j2 intl pdo_mysql zip \
    && bash /tmp/verify-apache.sh \
    && rm -rf /var/lib/apt/lists/*
