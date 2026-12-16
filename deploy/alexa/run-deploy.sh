#!/usr/bin/env bash
#
# Runs one deploy for the Alexa skill. Installed root-owned at
# /usr/local/sbin/siedestudios-alexa-deploy by deploy/alexa.sh and started by
# systemd when the skill asks for a deploy. It takes no input from the skill:
# it always runs the site's own deploy/update.sh and records how that went.

set -uo pipefail
umask 022

STATE_DIR="${STATE_DIR:-/var/lib/siedestudios-alexa}"
LOG="$STATE_DIR/last-deploy.log"

# First, so a request can never start more than one run.
rm -f "$STATE_DIR/trigger/request"

CONFIG="${CONFIG:-/etc/siedestudios-alexa/config.env}"
# shellcheck disable=SC1090
[[ -r "$CONFIG" ]] && source "$CONFIG"
: "${APP_DIR:?APP_DIR is not set in $CONFIG}"

exec 9> "$STATE_DIR/deploy.lock"
flock -n 9 || { echo "A deploy is already running."; exit 0; }

report() {
    # report STATE — writes status.json in one step, so the skill never reads half a file.
    STATE="$1" STARTED="$started" FINISHED="${2:-}" SUBJECT="$(git -C "$APP_DIR" log -1 --format=%s 2>/dev/null || true)" \
    COMMIT="$(git -C "$APP_DIR" log -1 --format=%h 2>/dev/null || true)" OUT="$STATE_DIR/status.json" \
    node -e '
        const fs = require("node:fs");
        const e = process.env;
        fs.writeFileSync(e.OUT + ".tmp", JSON.stringify({
            state: e.STATE, started_at: e.STARTED, finished_at: e.FINISHED || null,
            commit: e.COMMIT || null, commit_subject: e.SUBJECT || null,
        }) + "\n", { mode: 0o644 });
        fs.renameSync(e.OUT + ".tmp", e.OUT);
    '
}

now() { date -u +%Y-%m-%dT%H:%M:%SZ; }

started="$(now)"
report running

# The deploy's output can include server details, so only root may read it.
rm -f "$LOG"
install -m 600 /dev/null "$LOG"

echo "Deploy requested by voice at $started"
if bash "$APP_DIR/deploy/update.sh" 2>&1 | tee "$LOG"; then
    report succeeded "$(now)"
else
    report failed "$(now)"
    exit 1
fi
