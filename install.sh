#!/usr/bin/env bash
# =============================================================================
#  Joytree Panel installer  (Pterodactyl Panel + the Joytree light/dark theme)
#
#  Supported: Ubuntu 22.04 / 24.04, Debian 11 / 12   (x86_64 or arm64, run as root)
#
#    sudo bash install.sh              interactive menu
#    sudo bash install.sh install      fresh install of the panel
#    sudo bash install.sh update       update an existing install (backs up first)
#    sudo bash install.sh wings        install Docker + Wings on THIS machine (node)
#    sudo bash install.sh status       show service / version status
#    sudo bash install.sh uninstall    remove the panel (database dump is kept)
#
#  Unattended install: export any of these first (all optional, missing ones are asked for)
#    JT_DOMAIN=panel.example.com   JT_EMAIL=admin@example.com   JT_ADMIN_USER=admin   JT_ADMIN_PASS='...'
#    JT_APP_NAME="Joytree Hosting" JT_TZ=UTC   JT_SSL=yes|no   JT_YES=1
#  Source (only when this script is NOT run from inside a checkout of the repo):
#    JT_REPO=https://github.com/joytree-host/joytree-panel.git   JT_BRANCH=main   JT_GIT_TOKEN=<token for a private repo>
# =============================================================================
set -Eeuo pipefail

INSTALL_DIR="${JT_INSTALL_DIR:-/var/www/joytree-panel}"
REPO_URL="${JT_REPO:-https://github.com/joytree-host/joytree-panel.git}"
BRANCH="${JT_BRANCH:-main}"
PHP_V="8.3"
DB_NAME="panel"
DB_USER="joytree"
LOG_FILE="/var/log/joytree-panel-install.log"
CRED_FILE="/root/joytree-panel-credentials.txt"
GIT_CRED_FILE="/root/.joytree-git-credentials"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# ---------------------------------------------------------------- output helpers
if [[ -t 1 ]]; then G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; B=$'\e[1m'; N=$'\e[0m'; else G=; Y=; R=; B=; N=; fi
step() { echo; echo "${B}${G}==>${N} ${B}$*${N}"; }
info() { echo "    $*"; }
warn() { echo "${Y}!!  $*${N}" >&2; }
die()  { echo "${R}xx  $*${N}" >&2; echo "    Full log: $LOG_FILE" >&2; exit 1; }
trap 'die "Failed at line $LINENO (exit $?). Fix the problem and run the same command again - the installer is safe to re-run."' ERR

need_root() { [[ $EUID -eq 0 ]] || die "Run as root:  sudo bash $0 ${1:-}"; }
have() { command -v "$1" >/dev/null 2>&1; }
rand() { LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom | head -c "${1:-32}" || true; }

ask() {  # ask VAR "Question" [default]   - honours an already exported VAR
  local var="$1" q="$2" def="${3:-}" cur="${!1:-}" ans
  if [[ -n "$cur" ]]; then return 0; fi
  if [[ "${JT_YES:-}" == "1" ]]; then
    [[ -n "$def" ]] || die "$var is required for an unattended run (export $var=...)"
    printf -v "$var" '%s' "$def"; return 0
  fi
  read -r -p "    $q${def:+ [$def]}: " ans </dev/tty || true
  printf -v "$var" '%s' "${ans:-$def}"
  [[ -n "${!var}" ]] || die "$var cannot be empty"
}
ask_secret() {
  local var="$1" q="$2" cur="${!1:-}" a b
  if [[ -n "$cur" ]]; then return 0; fi
  if [[ "${JT_YES:-}" == "1" ]]; then printf -v "$var" '%s' "$(rand 20)"; GENERATED_ADMIN_PASS=1; return 0; fi
  read -r -s -p "    $q (empty = generate one): " a </dev/tty || true; echo
  if [[ -z "$a" ]]; then printf -v "$var" '%s' "$(rand 20)"; GENERATED_ADMIN_PASS=1; return 0; fi
  read -r -s -p "    Repeat password: " b </dev/tty || true; echo
  [[ "$a" == "$b" ]] || die "Passwords do not match"
  [[ ${#a} -ge 8 ]] || die "Password must be at least 8 characters"
  printf -v "$var" '%s' "$a"
}
confirm() { [[ "${JT_YES:-}" == "1" ]] && return 0; local a; read -r -p "    $1 [y/N]: " a </dev/tty || true; [[ "$a" =~ ^[Yy]$ ]]; }

# ---------------------------------------------------------------- system checks
detect_os() {
  [[ -r /etc/os-release ]] || die "Cannot detect the operating system"
  # shellcheck disable=SC1091
  . /etc/os-release
  OS_ID="${ID:-}"; OS_VER="${VERSION_ID:-}"; OS_CODENAME="${VERSION_CODENAME:-}"
  case "$OS_ID:$OS_VER" in
    ubuntu:22.04|ubuntu:24.04|debian:11|debian:12) ;;
    *) die "Unsupported OS '$OS_ID $OS_VER'. Supported: Ubuntu 22.04/24.04, Debian 11/12." ;;
  esac
  case "$(uname -m)" in x86_64) ARCH=amd64 ;; aarch64|arm64) ARCH=arm64 ;; *) die "Unsupported CPU $(uname -m)" ;; esac
  have systemctl && [[ -d /run/systemd/system ]] || die "systemd is required (this looks like a container without systemd)."
}

ensure_swap() {  # the webpack production build wants ~2 GB
  local mem swap
  mem=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo); swap=$(awk '/SwapTotal/ {print int($2/1024)}' /proc/meminfo)
  if (( mem + swap < 2300 )); then
    warn "Only ${mem} MB RAM + ${swap} MB swap: adding a 2 GB swap file so the frontend build does not run out of memory."
    if [[ ! -f /swapfile-joytree ]]; then
      fallocate -l 2G /swapfile-joytree 2>/dev/null || dd if=/dev/zero of=/swapfile-joytree bs=1M count=2048 status=none
      chmod 600 /swapfile-joytree; mkswap /swapfile-joytree >/dev/null
    fi
    swapon /swapfile-joytree 2>/dev/null || true
  fi
}

# ---------------------------------------------------------------- packages
install_packages() {
  step "Installing system packages"
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -y
  apt-get install -y ca-certificates curl gnupg lsb-release git unzip tar zip rsync cron openssl software-properties-common apt-transport-https

  if [[ "$OS_ID" == "ubuntu" ]]; then
    add-apt-repository -y ppa:ondrej/php
  else
    curl -fsSL https://packages.sury.org/php/apt.gpg -o /etc/apt/trusted.gpg.d/sury-php.gpg
    echo "deb https://packages.sury.org/php/ ${OS_CODENAME} main" >/etc/apt/sources.list.d/sury-php.list
  fi
  apt-get update -y
  apt-get install -y "php${PHP_V}" "php${PHP_V}-"{cli,fpm,common,gd,mysql,mbstring,bcmath,xml,curl,zip,intl,sqlite3} \
                     nginx mariadb-server redis-server certbot python3-certbot-nginx

  # Node 22 + yarn (the frontend is built on this machine)
  local nodemajor=0
  have node && nodemajor=$(node -v | sed 's/^v\([0-9]*\).*/\1/')
  if (( nodemajor < 22 )); then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y nodejs
  fi
  have yarn || npm install -g yarn

  if ! have composer; then
    local expected actual
    expected="$(curl -fsSL https://composer.github.io/installer.sig)"
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    actual="$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
    [[ "$expected" == "$actual" ]] || { rm -f /tmp/composer-setup.php; die "Composer installer checksum mismatch - aborting."; }
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
  fi
  systemctl enable --now mariadb redis-server "php${PHP_V}-fpm" nginx cron
}

# ---------------------------------------------------------------- source code
fetch_source() {
  step "Getting the panel source into $INSTALL_DIR"
  mkdir -p "$INSTALL_DIR"
  if [[ -f "$SCRIPT_DIR/artisan" && -f "$SCRIPT_DIR/composer.json" ]]; then
    info "Running from a checkout ($SCRIPT_DIR) - copying it."
    if [[ "$(realpath "$SCRIPT_DIR")" != "$(realpath "$INSTALL_DIR")" ]]; then
      rsync -a --delete --exclude '/.env' --exclude '/storage/' --exclude '/node_modules/' --exclude '/vendor/' "$SCRIPT_DIR/" "$INSTALL_DIR/"
      [[ -d "$INSTALL_DIR/storage" ]] || rsync -a "$SCRIPT_DIR/storage/" "$INSTALL_DIR/storage/"
    fi
  else
    local url="$REPO_URL"
    if [[ -n "${JT_GIT_TOKEN:-}" ]]; then
      # keep the token out of the remote URL and out of the process list: store it for git in a root-only file
      umask 077
      printf 'https://x-access-token:%s@github.com\n' "$JT_GIT_TOKEN" >"$GIT_CRED_FILE"
      umask 022
      git config --global credential.helper "store --file=$GIT_CRED_FILE"
    fi
    if [[ -d "$INSTALL_DIR/.git" ]]; then
      git -C "$INSTALL_DIR" fetch origin "$BRANCH" && git -C "$INSTALL_DIR" reset --hard "origin/$BRANCH"
    else
      rm -rf "${INSTALL_DIR:?}"/* 2>/dev/null || true
      git clone --depth 1 --branch "$BRANCH" "$url" "$INSTALL_DIR" || die "Could not clone $url (private repo? export JT_GIT_TOKEN=...)"
    fi
  fi
  [[ -f "$INSTALL_DIR/artisan" ]] || die "$INSTALL_DIR does not contain the panel (no artisan file)."
}

build_app() {
  step "Installing PHP dependencies (composer)"
  ( cd "$INSTALL_DIR" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction )
  step "Building the frontend (yarn - takes a few minutes)"
  ( cd "$INSTALL_DIR" && yarn install --frozen-lockfile --ignore-engines && NODE_OPTIONS=--max-old-space-size=2048 yarn run build:production )
}

fix_permissions() {
  chown -R www-data:www-data "$INSTALL_DIR"
  chmod -R 755 "$INSTALL_DIR/storage" "$INSTALL_DIR/bootstrap/cache"
}

# ---------------------------------------------------------------- database
setup_database() {
  step "Creating the database"
  DB_PASS="$(rand 32)"
  HOST_DB_PASS="$(rand 32)"
  mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1' WITH GRANT OPTION;
CREATE USER IF NOT EXISTS 'joytreehost'@'127.0.0.1' IDENTIFIED BY '${HOST_DB_PASS}';
ALTER USER 'joytreehost'@'127.0.0.1' IDENTIFIED BY '${HOST_DB_PASS}';
GRANT ALL PRIVILEGES ON *.* TO 'joytreehost'@'127.0.0.1' WITH GRANT OPTION;
FLUSH PRIVILEGES;
SQL
}

# ---------------------------------------------------------------- panel config
configure_panel() {
  step "Configuring the panel"
  cd "$INSTALL_DIR"
  [[ -f .env ]] || cp .env.example .env
  local scheme="http"; [[ "${JT_SSL:-no}" == "yes" ]] && scheme="https"
  php artisan key:generate --force --no-interaction
  php artisan p:environment:setup --no-interaction --new-salt \
      --author="$JT_EMAIL" --url="${scheme}://${JT_DOMAIN}" --timezone="$JT_TZ" \
      --cache=redis --session=redis --queue=redis --redis-host=127.0.0.1 --redis-pass= --redis-port=6379 \
      --settings-ui=true --telemetry=false
  php artisan p:environment:database --no-interaction --host=127.0.0.1 --port=3306 --database="$DB_NAME" --username="$DB_USER" --password="$DB_PASS"
  grep -q '^APP_NAME=' .env && sed -i "s|^APP_NAME=.*|APP_NAME=\"${JT_APP_NAME}\"|" .env || echo "APP_NAME=\"${JT_APP_NAME}\"" >>.env
  php artisan migrate --seed --force --no-interaction
  php artisan p:user:make --no-interaction --email="$JT_EMAIL" --username="$JT_ADMIN_USER" \
      --name-first="Admin" --name-last="User" --password="$JT_ADMIN_PASS" --admin=1
  php artisan config:cache
  php artisan view:cache
  fix_permissions
}

# ---------------------------------------------------------------- web server, queue, cron
setup_services() {
  step "Setting up nginx, the queue worker and the scheduler"
  cat >/etc/nginx/sites-available/joytree-panel.conf <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name ${JT_DOMAIN};

    root ${INSTALL_DIR}/public;
    index index.php;

    access_log /var/log/nginx/joytree-panel.access.log;
    error_log  /var/log/nginx/joytree-panel.error.log error;

    client_max_body_size 100m;
    client_body_timeout 120s;
    sendfile off;

    add_header X-Content-Type-Options nosniff;
    add_header X-Frame-Options DENY;
    add_header Referrer-Policy same-origin;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        fastcgi_split_path_info ^(.+\.php)(/.+)\$;
        fastcgi_pass unix:/run/php/php${PHP_V}-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param PHP_VALUE "upload_max_filesize = 100M \n post_max_size=100M";
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_intercept_errors off;
        fastcgi_buffer_size 16k;
        fastcgi_buffers 4 16k;
        fastcgi_connect_timeout 300;
        fastcgi_send_timeout 300;
        fastcgi_read_timeout 300;
    }

    location ~ /\.ht { deny all; }
}
NGINX
  ln -sf /etc/nginx/sites-available/joytree-panel.conf /etc/nginx/sites-enabled/joytree-panel.conf
  rm -f /etc/nginx/sites-enabled/default
  nginx -t
  systemctl reload nginx

  cat >/etc/systemd/system/joytree-queue.service <<UNIT
[Unit]
Description=Joytree Panel queue worker
After=redis-server.service mariadb.service

[Service]
User=www-data
Group=www-data
Restart=always
ExecStart=/usr/bin/php ${INSTALL_DIR}/artisan queue:work --queue=high,standard,low --sleep=3 --tries=3
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
UNIT
  systemctl daemon-reload
  systemctl enable --now joytree-queue.service

  # scheduler: one cron line, replaced (not duplicated) on re-runs
  local line="* * * * * php ${INSTALL_DIR}/artisan schedule:run >> /dev/null 2>&1"
  ( crontab -l 2>/dev/null | grep -v 'joytree-panel/artisan schedule:run' || true; echo "$line" ) | crontab -
}

setup_ssl() {
  [[ "${JT_SSL:-no}" == "yes" ]] || return 0
  step "Requesting a Let's Encrypt certificate for ${JT_DOMAIN}"
  if certbot --nginx -d "$JT_DOMAIN" --non-interactive --agree-tos -m "$JT_EMAIL" --redirect; then
    info "HTTPS enabled."
  else
    warn "Certificate request failed (is ${JT_DOMAIN} pointing at this server and port 80 open?). The panel works over http for now."
    warn "Retry later with:  certbot --nginx -d ${JT_DOMAIN}   then set APP_URL to https in ${INSTALL_DIR}/.env and run: php artisan config:cache"
    sed -i "s|^APP_URL=.*|APP_URL=http://${JT_DOMAIN}|" "$INSTALL_DIR/.env"
    ( cd "$INSTALL_DIR" && php artisan config:cache )
  fi
}

firewall_hint() {
  if have ufw && ufw status 2>/dev/null | grep -q "Status: active"; then
    ufw allow 80/tcp >/dev/null; ufw allow 443/tcp >/dev/null; info "ufw: opened ports 80 and 443."
  fi
}

# ---------------------------------------------------------------- commands
cmd_install() {
  need_root install; detect_os
  if [[ -f "$INSTALL_DIR/.env" ]] && grep -q '^APP_KEY=base64' "$INSTALL_DIR/.env"; then
    die "A panel is already installed in $INSTALL_DIR. Use 'update' to upgrade it (re-installing would not touch your data but would reset the database password)."
  fi
  echo "${B}Joytree Panel installer${N}  (log: $LOG_FILE)"
  step "A few questions"
  ask JT_DOMAIN "Panel domain (must already point to this server, e.g. panel.example.com)"
  ask JT_EMAIL "Admin e-mail address"
  ask JT_ADMIN_USER "Admin username" "admin"
  GENERATED_ADMIN_PASS=0
  ask_secret JT_ADMIN_PASS "Admin password (min 8 characters)"
  ask JT_APP_NAME "Panel name shown in the UI" "Joytree Hosting"
  ask JT_TZ "Timezone (e.g. UTC, Europe/Berlin)" "UTC"
  if [[ -z "${JT_SSL:-}" ]]; then
    if [[ "$JT_DOMAIN" =~ ^[0-9.]+$ ]]; then JT_SSL=no; elif confirm "Get a free HTTPS certificate from Let's Encrypt now?"; then JT_SSL=yes; else JT_SSL=no; fi
  fi
  [[ -f "/usr/share/zoneinfo/$JT_TZ" ]] || die "Unknown timezone '$JT_TZ'"
  [[ "$JT_EMAIL" == *@*.* ]] || die "That does not look like an e-mail address: $JT_EMAIL"

  ensure_swap
  install_packages
  fetch_source
  setup_database
  build_app
  configure_panel
  setup_services
  firewall_hint
  setup_ssl

  local scheme="http"; [[ "$JT_SSL" == "yes" ]] && scheme="https"
  umask 077
  cat >"$CRED_FILE" <<CREDS
Joytree Panel - generated $(date -u +"%Y-%m-%d %H:%M UTC")
URL:                ${scheme}://${JT_DOMAIN}
Admin login:        ${JT_ADMIN_USER}  (${JT_EMAIL})
Admin password:     ${JT_ADMIN_PASS}
Install directory:  ${INSTALL_DIR}
Panel database:     ${DB_NAME} / user ${DB_USER} / password ${DB_PASS}   (127.0.0.1:3306)
Database host user for game-server databases (add under Admin > Database Hosts):
                    joytreehost / ${HOST_DB_PASS}   (127.0.0.1:3306)
CREDS
  umask 022
  step "Done"
  echo "    Panel:      ${B}${scheme}://${JT_DOMAIN}${N}"
  echo "    Admin:      ${JT_ADMIN_USER}"
  [[ "$GENERATED_ADMIN_PASS" == "1" ]] && echo "    Password:   (generated) - see $CRED_FILE" || echo "    Password:   the one you entered"
  echo "    All credentials are saved in ${CRED_FILE} (root only). Move them to a password manager and delete the file."
  echo
  echo "    Next: add a node. Create a Location + Node in Admin, then on the game-server machine run:  sudo bash install.sh wings"
}

cmd_update() {
  need_root update; detect_os
  [[ -f "$INSTALL_DIR/artisan" ]] || die "No panel found in $INSTALL_DIR. Run 'install' first."
  step "Backing up before the update"
  local ts bak; ts="$(date +%Y%m%d-%H%M%S)"; bak="/root/joytree-backups/$ts"; mkdir -p "$bak"
  cp -a "$INSTALL_DIR/.env" "$bak/.env"
  local dbn dbu dbp
  dbn=$(grep '^DB_DATABASE=' "$INSTALL_DIR/.env" | cut -d= -f2-); dbu=$(grep '^DB_USERNAME=' "$INSTALL_DIR/.env" | cut -d= -f2-); dbp=$(grep '^DB_PASSWORD=' "$INSTALL_DIR/.env" | cut -d= -f2-)
  MYSQL_PWD="$dbp" mysqldump -h 127.0.0.1 -u "$dbu" "$dbn" >"$bak/database.sql"
  info "Backup in $bak"

  ( cd "$INSTALL_DIR" && php artisan down ) || true
  if [[ -d "$INSTALL_DIR/.git" ]]; then
    step "Pulling the latest code ($BRANCH)"
    git -C "$INSTALL_DIR" fetch origin "$BRANCH" && git -C "$INSTALL_DIR" reset --hard "origin/$BRANCH"
  elif [[ -f "$SCRIPT_DIR/artisan" && "$(realpath "$SCRIPT_DIR")" != "$(realpath "$INSTALL_DIR")" ]]; then
    rsync -a --delete --exclude '/.env' --exclude '/storage/' --exclude '/node_modules/' --exclude '/vendor/' "$SCRIPT_DIR/" "$INSTALL_DIR/"
  fi
  build_app
  cd "$INSTALL_DIR"
  php artisan view:clear; php artisan config:clear
  php artisan migrate --seed --force --no-interaction
  php artisan config:cache; php artisan view:cache
  fix_permissions
  php artisan queue:restart
  php artisan up
  systemctl reload "php${PHP_V}-fpm" nginx
  step "Updated. If something is wrong, restore: $bak/database.sql and $bak/.env"
}

cmd_status() {
  need_root status
  for s in nginx "php${PHP_V}-fpm" mariadb redis-server joytree-queue wings docker; do
    printf '    %-18s %s\n' "$s" "$(systemctl is-active "$s" 2>/dev/null || echo not-installed)"
  done
  [[ -f "$INSTALL_DIR/artisan" ]] && ( cd "$INSTALL_DIR" && php artisan --version 2>/dev/null | sed 's/^/    /' ) || info "Panel not installed in $INSTALL_DIR"
  [[ -d "$INSTALL_DIR/.git" ]] && info "Code: $(git -C "$INSTALL_DIR" log -1 --format='%h %s' 2>/dev/null)"
  [[ -f "$INSTALL_DIR/.env" ]] && info "URL: $(grep '^APP_URL=' "$INSTALL_DIR/.env" | cut -d= -f2-)"
}

cmd_wings() {
  need_root wings; detect_os
  step "Installing Docker and Wings (the game-server daemon) on this machine"
  warn "Do this on the machine that will RUN game servers. It can be the panel machine for a small setup."
  have docker || curl -fsSL https://get.docker.com | sh
  systemctl enable --now docker
  mkdir -p /etc/pterodactyl /var/lib/pterodactyl /var/log/pterodactyl /tmp/pterodactyl
  curl -fsSL -o /usr/local/bin/wings "https://github.com/pterodactyl/wings/releases/latest/download/wings_linux_${ARCH}"
  chmod u+x /usr/local/bin/wings
  cat >/etc/systemd/system/wings.service <<'UNIT'
[Unit]
Description=Pterodactyl Wings Daemon
After=docker.service
Requires=docker.service
PartOf=docker.service

[Service]
User=root
WorkingDirectory=/etc/pterodactyl
LimitNOFILE=4096
PIDFile=/var/run/wings/daemon.pid
ExecStart=/usr/local/bin/wings
Restart=on-failure
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
UNIT
  systemctl daemon-reload
  systemctl enable wings
  echo
  echo "    Wings is installed but not started yet - it needs the node configuration from your panel:"
  echo "      1. Panel > Admin > Nodes > (your node) > Configuration tab"
  echo "      2. Copy the YAML into /etc/pterodactyl/config.yml   (or use the 'Auto-Deploy' command shown there)"
  echo "      3. systemctl start wings"
  echo "    Open ports 8080 (Wings API) and 2022 (SFTP) plus your game-server ports in the firewall."
}

cmd_uninstall() {
  need_root uninstall
  [[ -f "$INSTALL_DIR/.env" ]] || die "No panel found in $INSTALL_DIR"
  warn "This removes the panel files, nginx site, queue service and cron entry. Game server data under /var/lib/pterodactyl is NOT touched."
  local dbn dbu dbp
  dbn=$(grep '^DB_DATABASE=' "$INSTALL_DIR/.env" | cut -d= -f2-); dbu=$(grep '^DB_USERNAME=' "$INSTALL_DIR/.env" | cut -d= -f2-); dbp=$(grep '^DB_PASSWORD=' "$INSTALL_DIR/.env" | cut -d= -f2-)
  local want="remove"
  if [[ "${JT_YES:-}" != "1" ]]; then
    read -r -p "    Type '${want}' to continue: " a </dev/tty || true
    [[ "${a:-}" == "$want" ]] || die "Cancelled."
  fi
  local dump; dump="/root/joytree-panel-final-$(date +%Y%m%d-%H%M%S).sql"
  MYSQL_PWD="$dbp" mysqldump -h 127.0.0.1 -u "$dbu" "$dbn" >"$dump" && chmod 600 "$dump" && info "Database dump kept at $dump"
  systemctl disable --now joytree-queue.service 2>/dev/null || true
  rm -f /etc/systemd/system/joytree-queue.service /etc/nginx/sites-enabled/joytree-panel.conf /etc/nginx/sites-available/joytree-panel.conf
  systemctl daemon-reload; nginx -t && systemctl reload nginx || true
  ( crontab -l 2>/dev/null | grep -v 'artisan schedule:run' || true ) | crontab -
  rm -rf "${INSTALL_DIR:?}"
  if confirm "Also drop the '${dbn}' database and the '${dbu}' user?"; then
    mysql -u root -e "DROP DATABASE IF EXISTS \`${dbn}\`; DROP USER IF EXISTS '${dbu}'@'127.0.0.1'; DROP USER IF EXISTS 'joytreehost'@'127.0.0.1'; FLUSH PRIVILEGES;"
  fi
  step "Removed."
}

menu() {
  echo "${B}Joytree Panel${N}"
  echo "  1) Install the panel"
  echo "  2) Update the panel"
  echo "  3) Install Wings + Docker on this machine"
  echo "  4) Status"
  echo "  5) Uninstall"
  echo "  0) Exit"
  local c; read -r -p "Choose: " c </dev/tty
  case "$c" in 1) cmd_install ;; 2) cmd_update ;; 3) cmd_wings ;; 4) cmd_status ;; 5) cmd_uninstall ;; *) exit 0 ;; esac
}

main() {
  [[ $EUID -eq 0 ]] && { mkdir -p "$(dirname "$LOG_FILE")"; exec > >(tee -a "$LOG_FILE") 2>&1; }
  case "${1:-menu}" in
    install) cmd_install ;; update) cmd_update ;; wings) cmd_wings ;; status) cmd_status ;;
    uninstall) cmd_uninstall ;; menu) need_root; menu ;;
    -h|--help|help) sed -n '2,22p' "$0" ;;
    *) die "Unknown command '$1'. Try: install | update | wings | status | uninstall" ;;
  esac
}
main "$@"
