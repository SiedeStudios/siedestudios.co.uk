#!/usr/bin/env bash
#
# SiedeStudios — install the Alexa skill that deploys the site by voice.
#
#   sudo bash /var/www/siedestudios/deploy/alexa.sh
#
# Run it on the server after deploy/install.sh. It asks for your Alexa skill
# ID, then:
#   1. Checks Node.js (installs it if missing) and installs the skill's packages.
#   2. Creates a locked-down system user, siedestudios-alexa, to run the skill.
#   3. Copies the skill to /opt/siedestudios-alexa and the deploy runner to
#      /usr/local/sbin, both owned by root.
#   4. Writes /etc/siedestudios-alexa/config.env.
#   5. Adds three systemd units: the skill service, and a path unit that
#      starts deploy/update.sh as root whenever the skill asks for a deploy.
#   6. Forwards https://<your domain>/alexa to the skill through Nginx.
#
# The skill itself can only ask for a deploy. It cannot run commands, choose
# what is deployed or pass anything to the deploy: the runner always runs the
# site's own deploy/update.sh on the branch the server is already on.
#
# Safe to re-run: re-run it after changing the skill's code, or to change the
# skill ID (ALEXA_SKILL_ID=amzn1.ask.skill.… sudo -E bash deploy/alexa.sh).
#
# Remove everything it installed with:  sudo bash deploy/alexa.sh --uninstall

set -Eeuo pipefail

SOURCE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/alexa"
APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
NODE_MAJOR="${NODE_MAJOR:-22}"
NONINTERACTIVE="${NONINTERACTIVE:-0}"

SERVICE_USER="siedestudios-alexa"
INSTALL_DIR="/opt/siedestudios-alexa"
CONFIG_DIR="/etc/siedestudios-alexa"
CONFIG_FILE="${CONFIG_DIR}/config.env"
STATE_DIR="/var/lib/siedestudios-alexa"
RUNNER="/usr/local/sbin/siedestudios-alexa-deploy"
UNIT_DIR="${UNIT_DIR:-/etc/systemd/system}"
NGINX_SNIPPET="/etc/nginx/snippets/siedestudios-alexa.conf"
PORT="${PORT:-3917}"
SKILL_ID_FORMAT='^amzn1\.ask\.skill\.[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$'

# ---------------------------------------------------------------------------
# Output helpers (the same look as install.sh)
# ---------------------------------------------------------------------------
if [[ -t 1 ]]; then
    C_RED=$'\e[31m'; C_GRN=$'\e[32m'; C_YLW=$'\e[33m'; C_CRM=$'\e[38;5;161m'; C_DIM=$'\e[2m'; C_B=$'\e[1m'; C_0=$'\e[0m'
else
    C_RED=''; C_GRN=''; C_YLW=''; C_CRM=''; C_DIM=''; C_B=''; C_0=''
fi

step() { printf '\n%s==>%s %s%s%s\n' "$C_CRM" "$C_0" "$C_B" "$*" "$C_0"; }
info() { printf '    %s\n' "$*"; }
ok()   { printf '    %s✓%s %s\n' "$C_GRN" "$C_0" "$*"; }
warn() { printf '    %s!%s %s\n' "$C_YLW" "$C_0" "$*"; }
die()  { printf '\n%s✗ %s%s\n' "$C_RED" "$*" "$C_0" >&2; exit 1; }

trap 'die "Failed on line $LINENO. Fix the error above and re-run — it is safe to run again."' ERR

[[ $EUID -eq 0 ]] || die "Please run as root: sudo bash $0"

# ---------------------------------------------------------------------------
# Uninstall
# ---------------------------------------------------------------------------
if [[ "${1:-}" == "--uninstall" ]]; then
    step "Removing the Alexa skill"
    systemctl disable --now siedestudios-alexa.service siedestudios-alexa-deploy.path > /dev/null 2>&1 || true
    rm -f "$UNIT_DIR"/siedestudios-alexa.service "$UNIT_DIR"/siedestudios-alexa-deploy.path "$UNIT_DIR"/siedestudios-alexa-deploy.service
    systemctl daemon-reload
    for conf in /etc/nginx/sites-available/*.conf; do
        [[ -f "$conf" ]] && sed -i '/include snippets\/siedestudios-alexa\.conf;/d' "$conf"
    done
    rm -f "$NGINX_SNIPPET"
    if nginx -t > /dev/null 2>&1; then systemctl reload nginx; fi
    rm -rf "$INSTALL_DIR" "$CONFIG_DIR" "$RUNNER"
    if id "$SERVICE_USER" > /dev/null 2>&1; then
        userdel "$SERVICE_USER" 2>/dev/null || warn "Couldn't remove the user ${SERVICE_USER} (is something still running as it?). Remove it later with: userdel ${SERVICE_USER}"
    fi
    ok "Removed. Deploy history in ${STATE_DIR} was kept; delete it yourself if you don't need it."
    exit 0
fi

ask() {
    # ask VAR "Question" "default"
    local __var="$1" __q="$2" __def="${3:-}" __ans
    if [[ -n "${!__var:-}" ]]; then return; fi
    if [[ "$NONINTERACTIVE" == "1" || ! -t 0 ]]; then
        printf -v "$__var" '%s' "$__def"
        return
    fi
    read -r -p "    $__q${__def:+ [$__def]}: " __ans
    printf -v "$__var" '%s' "${__ans:-$__def}"
}

# A value from an existing config file, so re-runs keep what was entered before.
current() {
    if [[ -r "$CONFIG_FILE" ]]; then
        sed -nE "s/^$1=\"?([^\"]*)\"?$/\1/p" "$CONFIG_FILE" | tail -1
    fi
}

# ---------------------------------------------------------------------------
# Checks
# ---------------------------------------------------------------------------
step "Checking the server"
[[ -f "$SOURCE_DIR/server.js" && -f "$SOURCE_DIR/package-lock.json" ]] || die "Can't find the skill files in ${SOURCE_DIR}. Deploy the latest code first: sudo bash ${APP_DIR}/deploy/update.sh"
[[ -f "$APP_DIR/deploy/update.sh" && -f "$APP_DIR/.env" ]] || die "${APP_DIR} doesn't look like the installed site. Run deploy/install.sh first, or set APP_DIR."
command -v systemctl > /dev/null || die "This needs systemd."
command -v nginx > /dev/null || die "This needs Nginx (deploy/install.sh sets it up)."

DOMAIN="$(grep -E '^APP_URL=' "$APP_DIR/.env" | cut -d= -f2- | tr -d '"' | sed -E 's#^https?://##; s#/.*$##')"
[[ -n "$DOMAIN" ]] || die "APP_URL is not set in ${APP_DIR}/.env."
NGINX_CONF="/etc/nginx/sites-available/${DOMAIN}.conf"
[[ -f "$NGINX_CONF" ]] || die "Can't find ${NGINX_CONF}. Run deploy/install.sh first."
grep -q 'listen.*443.*ssl' "$NGINX_CONF" || warn "${DOMAIN} has no HTTPS certificate yet. Alexa only talks to HTTPS, so re-run deploy/install.sh to get one."
ok "Site at ${APP_DIR}, served as ${DOMAIN}"

# ---------------------------------------------------------------------------
# Questions
# ---------------------------------------------------------------------------
step "Your Alexa skill"
info "${C_DIM}Find the skill ID in the Alexa developer console: Alexa Skills → your skill → Copy Skill ID.${C_0}"
info "${C_DIM}It looks like amzn1.ask.skill.12345678-abcd-…  Leave it empty to add it later; the skill refuses every request until then.${C_0}"
ALEXA_SKILL_ID="${ALEXA_SKILL_ID:-$(current ALEXA_SKILL_ID)}"
SITE_NAME="${SITE_NAME:-$(current SITE_NAME)}"
INVOCATION_NAME="${INVOCATION_NAME:-$(current INVOCATION_NAME)}"
ask ALEXA_SKILL_ID "Skill ID" ""
ask INVOCATION_NAME "Invocation name you gave the skill" "site manager"
ask SITE_NAME "What should Alexa call the site?" "portfolio"

ALEXA_SKILL_ID="$(printf '%s' "$ALEXA_SKILL_ID" | tr -d '[:space:]')"
if [[ -n "$ALEXA_SKILL_ID" && ! "$ALEXA_SKILL_ID" =~ $SKILL_ID_FORMAT ]]; then
    die "That isn't a skill ID. It should look like amzn1.ask.skill.12345678-abcd-1234-abcd-123456789abc"
fi
# Spoken words only: these end up in a config file that the root deploy runner reads.
for name in SITE_NAME INVOCATION_NAME; do
    [[ "${!name}" =~ ^[A-Za-z0-9\ \'-]{1,40}$ ]] || die "${name} can only use letters, numbers, spaces, hyphens and apostrophes."
done

# ---------------------------------------------------------------------------
# Node.js
# ---------------------------------------------------------------------------
step "Node.js"
NODE_BIN="$(command -v node || true)"
if [[ -z "$NODE_BIN" ]] || (( $("$NODE_BIN" -p 'process.versions.node.split(".")[0]') < 20 )); then
    info "Installing Node.js ${NODE_MAJOR}…"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    apt-get install -y -qq ca-certificates curl gnupg > /dev/null
    curl -fsSL "https://deb.nodesource.com/setup_${NODE_MAJOR}.x" | bash - > /dev/null
    apt-get install -y -qq nodejs > /dev/null
    NODE_BIN="$(command -v node)"
fi
command -v npm > /dev/null || die "npm is missing. Install Node.js ${NODE_MAJOR} with npm and re-run."
command -v flock > /dev/null || apt-get install -y -qq util-linux > /dev/null
ok "Node.js $("$NODE_BIN" -v) at ${NODE_BIN}"

# ---------------------------------------------------------------------------
# Service user and files
# ---------------------------------------------------------------------------
step "Installing the skill"
if ! id "$SERVICE_USER" > /dev/null 2>&1; then
    useradd --system --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$SERVICE_USER"
    ok "Created system user ${SERVICE_USER}"
fi

# Built in a fresh folder, then swapped in, so a failed npm install leaves the running copy alone.
STAGING="${INSTALL_DIR}.new"
rm -rf "$STAGING"
install -d -o root -g root -m 755 "$STAGING"
install -o root -g root -m 644 "$SOURCE_DIR"/{package.json,package-lock.json,server.js,skill.js,deploy.js,interaction-model.json} "$STAGING"/
(cd "$STAGING" && HOME=/tmp npm ci --omit=dev --no-audit --no-fund --loglevel=error > /dev/null)
chown -R root:root "$STAGING"
chmod -R u=rwX,go=rX "$STAGING"
rm -rf "$INSTALL_DIR"
mv "$STAGING" "$INSTALL_DIR"
ok "Skill in ${INSTALL_DIR} (owned by root, read-only to the service)"

install -o root -g root -m 755 "$SOURCE_DIR/run-deploy.sh" "$RUNNER"
ok "Deploy runner at ${RUNNER}"

# The skill can only write the trigger folder. Everything else in the state folder belongs to root.
install -d -o root -g root -m 755 "$STATE_DIR"
install -d -o "$SERVICE_USER" -g "$SERVICE_USER" -m 700 "$STATE_DIR/trigger"
ok "State in ${STATE_DIR}"

install -d -o root -g "$SERVICE_USER" -m 750 "$CONFIG_DIR"
umask 027
cat > "$CONFIG_FILE" <<ENV
# Managed by deploy/alexa.sh — re-run it to change these.
ALEXA_SKILL_ID="${ALEXA_SKILL_ID}"
INVOCATION_NAME="${INVOCATION_NAME}"
SITE_NAME="${SITE_NAME}"
PORT="${PORT}"
APP_DIR="${APP_DIR}"
ENV
umask 022
chown root:"$SERVICE_USER" "$CONFIG_FILE"
chmod 640 "$CONFIG_FILE"
ok "Settings in ${CONFIG_FILE}"

# ---------------------------------------------------------------------------
# systemd
# ---------------------------------------------------------------------------
step "systemd services"
cat > "$UNIT_DIR/siedestudios-alexa.service" <<UNIT
# Managed by deploy/alexa.sh
[Unit]
Description=SiedeStudios Alexa skill endpoint
After=network-online.target
Wants=network-online.target

[Service]
User=${SERVICE_USER}
Group=${SERVICE_USER}
EnvironmentFile=${CONFIG_FILE}
Environment=NODE_ENV=production STATE_DIR=${STATE_DIR}
WorkingDirectory=${INSTALL_DIR}
ExecStart=${NODE_BIN} ${INSTALL_DIR}/server.js
Restart=on-failure
RestartSec=5

# It answers Alexa and writes one file. Nothing else.
NoNewPrivileges=yes
CapabilityBoundingSet=
ProtectSystem=strict
ReadWritePaths=${STATE_DIR}/trigger
ProtectHome=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectKernelLogs=yes
ProtectControlGroups=yes
ProtectClock=yes
ProtectHostname=yes
RestrictNamespaces=yes
RestrictRealtime=yes
RestrictSUIDSGID=yes
LockPersonality=yes
RestrictAddressFamilies=AF_INET AF_INET6 AF_UNIX
SystemCallArchitectures=native
UMask=0077

[Install]
WantedBy=multi-user.target
UNIT

cat > "$UNIT_DIR/siedestudios-alexa-deploy.path" <<UNIT
# Managed by deploy/alexa.sh — starts a deploy when the skill asks for one.
[Unit]
Description=Watch for voice deploy requests

[Path]
PathExists=${STATE_DIR}/trigger/request
Unit=siedestudios-alexa-deploy.service

[Install]
WantedBy=multi-user.target
UNIT

cat > "$UNIT_DIR/siedestudios-alexa-deploy.service" <<UNIT
# Managed by deploy/alexa.sh — runs deploy/update.sh as root, the same as running it by hand.
[Unit]
Description=Deploy the SiedeStudios site (asked for by voice)

[Service]
Type=oneshot
Environment=HOME=/root STATE_DIR=${STATE_DIR} CONFIG=${CONFIG_FILE}
ExecStart=${RUNNER}
TimeoutStartSec=30min
UNIT

systemctl daemon-reload
systemctl enable siedestudios-alexa.service siedestudios-alexa-deploy.path > /dev/null 2>&1
systemctl restart siedestudios-alexa.service
systemctl restart siedestudios-alexa-deploy.path
ok "siedestudios-alexa.service, siedestudios-alexa-deploy.path"

for _ in {1..20}; do
    curl -fsS "http://127.0.0.1:${PORT}/health" > /dev/null 2>&1 && break
    sleep 0.5
done
curl -fsS "http://127.0.0.1:${PORT}/health" > /dev/null 2>&1 \
    || die "The skill service didn't start. See: journalctl -u siedestudios-alexa -n 50"
ok "Skill service answering on 127.0.0.1:${PORT}"

# ---------------------------------------------------------------------------
# Nginx
# ---------------------------------------------------------------------------
step "Nginx"
cat > "$NGINX_SNIPPET" <<NGINX
# Managed by deploy/alexa.sh — forwards Alexa's requests to the skill service.
location = /alexa {
    limit_except POST { deny all; }
    client_max_body_size 128k;
    proxy_pass http://127.0.0.1:${PORT};
    proxy_http_version 1.1;
    proxy_set_header Host \$host;
    proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto \$scheme;
    proxy_read_timeout 15s;
    access_log off;
}
NGINX

if ! grep -q 'include snippets/siedestudios-alexa.conf;' "$NGINX_CONF"; then
    cp "$NGINX_CONF" "${NGINX_CONF}.bak"
    # Into each server block that serves the app: the one place it has "location / {".
    sed -i -E 's|^([[:space:]]*)location / \{|\1include snippets/siedestudios-alexa.conf;\n\n\1location / {|' "$NGINX_CONF"
    grep -q 'include snippets/siedestudios-alexa.conf;' "$NGINX_CONF" || { mv "${NGINX_CONF}.bak" "$NGINX_CONF"; die "Couldn't find 'location / {' in ${NGINX_CONF}. Add 'include snippets/siedestudios-alexa.conf;' to the server block yourself."; }
fi
if ! nginx -t > /dev/null 2>&1; then
    [[ -f "${NGINX_CONF}.bak" ]] && mv "${NGINX_CONF}.bak" "$NGINX_CONF"
    nginx -t || true
    die "Nginx rejected the change, so it was undone."
fi
rm -f "${NGINX_CONF}.bak"
systemctl reload nginx
ok "https://${DOMAIN}/alexa → skill service"

# ---------------------------------------------------------------------------
# Done
# ---------------------------------------------------------------------------
cat <<DONE

${C_GRN}${C_B}✓ Alexa skill installed${C_0}

  Endpoint for the Alexa developer console:  ${C_B}https://${DOMAIN}/alexa${C_0}
  Interaction model to paste in:              ${INSTALL_DIR}/interaction-model.json
  Invocation name:                            ${INVOCATION_NAME}
DONE

if [[ -z "$ALEXA_SKILL_ID" ]]; then
    printf '\n  %s!%s No skill ID yet, so every request is refused. Add it with:\n' "$C_YLW" "$C_0"
    printf '      sudo ALEXA_SKILL_ID=amzn1.ask.skill.… bash %s\n' "$0"
fi

cat <<DONE

  ${C_DIM}Watch a voice deploy:     journalctl -fu siedestudios-alexa-deploy${C_0}
  ${C_DIM}Last deploy's output:     sudo cat ${STATE_DIR}/last-deploy.log${C_0}
  ${C_DIM}Skill service log:        journalctl -u siedestudios-alexa${C_0}
  ${C_DIM}Setup steps on Amazon:    ${APP_DIR}/deploy/alexa/README.md${C_0}

DONE
