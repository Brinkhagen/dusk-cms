FROM php:8.5.13-apache-trixie@sha256:256c25149bca6639f538ece3c5dda90684409227dec546b87ca174950569b8f1

RUN set -eux; \
    rm -f /etc/apt/sources.list.d/debian.sources; \
    printf '%s\n' \
        'deb https://snapshot.debian.org/archive/debian/20261208T000000Z/ trixie main' \
        'deb https://snapshot.debian.org/archive/debian/20261208T000000Z/ trixie-updates main' \
        'deb https://snapshot.debian.org/archive/debian-security/20261208T000000Z/ trixie-security main' \
        > /etc/apt/sources.list; \
    apt-get -o Acquire::Check-Valid-Until=false update; \
    apt-get install -y --no-install-recommends libicu-dev libsodium-dev libzip-dev libaio1t64 libcrypt1 libncurses6 libnuma1 libsystemd0 socat; \
    docker-php-ext-install -j2 intl pdo_mysql zip; \
    if ! php -m | grep -qw sodium; then docker-php-ext-install -j2 sodium; fi; \
    rm -rf /var/lib/apt/lists/*; \
    groupadd --gid 10000 dusk; \
    useradd --uid 10000 --gid 10000 --no-create-home --shell /usr/sbin/nologin dusk; \
    mkdir -p /dusk/var /database /socket; \
    printf '%s\n' 'Listen 127.0.0.1:8080' > /etc/apache2/ports.conf; \
    printf '%s\n' 'pdo_mysql.default_socket=/database/mariadb.sock' 'expose_php=Off' \
        'display_errors=Off' 'upload_max_filesize=12M' 'post_max_size=13M' 'memory_limit=192M' \
        'max_execution_time=20' 'max_input_time=10' > /usr/local/etc/php/conf.d/dusk-demo.ini; \
    printf '%s\n' 'StartServers 1' 'MinSpareServers 1' 'MaxSpareServers 2' \
        'ServerLimit 3' 'MaxRequestWorkers 3' 'MaxConnectionsPerChild 100' \
        > /etc/apache2/mods-enabled/mpm_prefork.conf

RUN set -eux; \
    curl -fsSL --connect-timeout 15 --max-time 180 --retry 3 --retry-all-errors \
        'https://archive.mariadb.org/mariadb-11.4.14/bintar-linux-systemd-x86_64/mariadb-11.4.14-linux-systemd-x86_64.tar.gz' -o /tmp/mariadb.tar.gz; \
    printf '%s  %s\n' 6fa13ea11d07a53ae4795c8c3736dc5aa99c2ef22ece754cff07363dc1faba0d /tmp/mariadb.tar.gz | sha256sum --check; \
    mkdir -p /opt/mariadb; \
    tar -xf /tmp/mariadb.tar.gz -C /opt/mariadb --strip-components=1 --wildcards \
        '*/bin/mariadb' '*/bin/mariadb-admin' '*/bin/mariadbd' '*/bin/my_print_defaults' '*/bin/resolveip' \
        '*/scripts/mariadb-install-db' '*/share' '*/COPYING' '*/THIRDPARTY'; \
    strip --strip-debug /opt/mariadb/bin/mariadbd; \
    /opt/mariadb/bin/mariadbd --version; \
    rm /tmp/mariadb.tar.gz

ENV PATH="/opt/mariadb/bin:/opt/mariadb/scripts:${PATH}"
COPY package/ /dusk/
COPY samples/ /opt/dusk-demo/samples/
COPY apache.conf /etc/apache2/sites-enabled/000-default.conf
COPY instance.sh /opt/dusk-demo/instance.sh
WORKDIR /dusk
USER 10000:10000
ENTRYPOINT ["/bin/bash", "/opt/dusk-demo/instance.sh"]
