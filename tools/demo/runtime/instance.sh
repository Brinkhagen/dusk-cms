#!/usr/bin/env bash
set -euo pipefail
umask 0077

php_config() {
  php -r 'echo bin2hex(random_bytes(24));'
}

stage() {
  printf '%s\n' "$1" >/socket/.phase
}

if [[ "${1:-}" == configure ]]; then
  [[ "${DUSK_DEMO_ID:-}" =~ ^[a-f0-9]{32}$ ]]
  [[ "${DUSK_DEMO_PROFILE:-}" =~ ^(default|horizon|studio|journal|forma|dusk|empty)$ ]]
  owner="$(head -c 2049)"
  [[ ${#owner} -lt 2049 ]]
  for ((attempt=0; attempt<225; attempt++)); do
    if [[ -f /database/.initialized ]]; then break; fi
    sleep .2
  done
  [[ -f /database/.initialized && ! -e /dusk/var/.configured ]]
  stage owner_database
  export DUSK_DB_HOST=localhost DUSK_DB_NAME=dusk_demo DUSK_DB_USER=dusk_app
  export DUSK_DB_PREFIX="dusk_demo_${DUSK_DEMO_ID:0:16}_"
  export DUSK_DB_PASSWORD="$(php_config)"
  mariadb --no-defaults --socket=/database/mariadb.sock -u root --silent <<SQL
CREATE DATABASE dusk_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'dusk_app'@'localhost' IDENTIFIED BY '$DUSK_DB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON dusk_demo.* TO 'dusk_app'@'localhost';
SQL
  token="$(php /dusk/bin/issue-setup-token)"
  stage owner_setup
  printf '%s' "$owner" | php -r '
    $input = json_decode(stream_get_contents(STDIN), true, depth: 3, flags: JSON_THROW_ON_ERROR);
    $input["token"] = $argv[1];
    echo json_encode($input, JSON_THROW_ON_ERROR);
  ' "$token" | php /dusk/bin/complete-setup >/dev/null
  if [[ "$DUSK_DEMO_PROFILE" != empty ]]; then
    stage site_sample
    printf '%s' "$owner" | DUSK_DEMO_PROVISION=1 php /opt/dusk-demo/samples/seed.php "$DUSK_DEMO_PROFILE" /dusk >/dev/null
  fi
  unset owner token
  php /dusk/bin/save-database-config >/dev/null
  stage database_privileges
  mariadb --no-defaults --socket=/database/mariadb.sock -u root --silent <<'SQL'
REVOKE CREATE, ALTER, DROP, INDEX, REFERENCES ON dusk_demo.* FROM 'dusk_app'@'localhost';
ALTER USER 'root'@'localhost' ACCOUNT LOCK;
SQL
  unset DUSK_DB_PASSWORD
  : >/dusk/var/.configured
  exit
fi

db_pid=''
web_pid=''
socket_pid=''
trap 'for pid in "$socket_pid" "$web_pid" "$db_pid"; do if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; fi; done' EXIT
trap 'exit 143' TERM
stage filesystem
mkdir -m 700 /dusk/var/setup /dusk/var/identity /dusk/var/identity/sessions /dusk/var/identity/rate-limits
stage database_init
mariadb-install-db --no-defaults --basedir=/opt/mariadb --datadir=/database --skip-test-db \
    --auth-root-authentication-method=normal --skip-name-resolve \
    --innodb-buffer-pool-size=32M --innodb-log-file-size=16M >/dev/null 2>&1
stage database_start
mariadbd --no-defaults --basedir=/opt/mariadb --datadir=/database --socket=/database/mariadb.sock \
    --pid-file=/database/server.pid --tmpdir=/tmp --skip-networking --skip-name-resolve \
    --innodb-buffer-pool-size=32M --innodb-log-file-size=16M --max-connections=10 \
    --local-infile=0 --secure-file-priv=/database >/dev/null 2>&1 &
db_pid=$!
for ((attempt=0; attempt<150; attempt++)); do
  if mariadb-admin --no-defaults --socket=/database/mariadb.sock -u root ping >/dev/null 2>&1; then break; fi
  kill -0 "$db_pid"
  sleep .2
done
mariadb-admin --no-defaults --socket=/database/mariadb.sock -u root ping >/dev/null 2>&1
: >/database/.initialized
while [[ ! -f /dusk/var/.configured ]]; do kill -0 "$db_pid"; sleep .15; done
stage web_start

export APACHE_RUN_DIR=/tmp/dusk-apache APACHE_PID_FILE=/tmp/dusk-apache/apache.pid APACHE_LOG_DIR=/tmp/dusk-apache
export APACHE_RUN_USER=dusk APACHE_RUN_GROUP=dusk
mkdir -m 700 "$APACHE_RUN_DIR"
apache2 -DFOREGROUND >/dev/null 2>&1 &
web_pid=$!
socat UNIX-LISTEN:/socket/http.sock,mode=0660,fork,max-children=8 TCP4:127.0.0.1:8080 >/dev/null 2>&1 &
socket_pid=$!
wait -n "$socket_pid" "$web_pid" "$db_pid"
