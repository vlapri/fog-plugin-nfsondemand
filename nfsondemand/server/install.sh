#!/bin/bash
# NFS On Demand for FOG: installs the server part. Run as root, from anywhere:
#
#   sudo bash server/install.sh [--web-user USER] [--no-plugin-copy]
#
# It installs the root helper, the sudoers rule for the web server, a timer
# that closes rules after tasks, log rotation, and a first limits.conf, and it
# copies the web part into FOG's plugin folder. Running it again updates the
# helper and keeps limits.conf, keys and logs.
#
# License: GPL-3.0-or-later. https://github.com/vlapri/fog-plugin-nfsondemand
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_DIR="$(dirname "$HERE")"
HELPER=/usr/local/sbin/fog-nfsondemand
ETC=/etc/fog-nfsondemand
STATE=/var/lib/fog-nfsondemand
LOGS=/var/log/fog-nfsondemand
SUDOERS=/etc/sudoers.d/fog-nfsondemand
UNIT_DIR=/etc/systemd/system
FOG_PLUGINS=/opt/fog/plugins
WEB_USER=""
COPY_PLUGIN=1

die() { echo "ERROR: $*" >&2; exit 1; }
say() { echo "== $*"; }

while [ $# -gt 0 ]; do
    case "$1" in
        --web-user) WEB_USER="${2:-}"; shift 2 ;;
        --no-plugin-copy) COPY_PLUGIN=0; shift ;;
        -h|--help) sed -n '2,12p' "$0"; exit 0 ;;
        *) die "unknown option $1" ;;
    esac
done

[ "$(id -u)" -eq 0 ] || die "run it as root (sudo bash $0)"
[ -f "$HERE/fog-nfsondemand" ] || die "run it from the plugin's folder: $HERE/fog-nfsondemand is missing"

say "Checking the system"
PHP=/usr/bin/php
[ -x "$PHP" ] || die "$PHP is missing (install the PHP command line)"
for ext in pdo_mysql posix json; do
    "$PHP" -m | grep -qix "$ext" || die "the PHP extension $ext is missing"
done
command -v sudo >/dev/null || die "sudo is missing"
command -v visudo >/dev/null || die "visudo is missing"
command -v systemctl >/dev/null || die "systemd is needed for the cleanup timer"
command -v ssh >/dev/null || echo "   note: ssh is missing; targets over SSH will not work"
command -v exportfs >/dev/null || echo "   note: exportfs is missing; a target on this server needs nfs-kernel-server (nfs-utils)"
[ -f /opt/fog/.fogsettings ] || [ -d /var/www/fog ] || [ -d /var/www/html/fog ] \
    || echo "   note: FOG was not found in /opt/fog or /var/www; is this the FOG server?"

if [ -z "$WEB_USER" ]; then
    for u in www-data apache nginx wwwrun http; do
        if id "$u" >/dev/null 2>&1; then WEB_USER="$u"; break; fi
    done
fi
[ -n "$WEB_USER" ] && id "$WEB_USER" >/dev/null 2>&1 || die "cannot find the web server user; give it with --web-user"
[[ "$WEB_USER" =~ ^[a-z_][a-z0-9_-]{0,31}$ ]] || die "the web user name \"$WEB_USER\" is not valid"
WEB_GROUP="$(id -gn "$WEB_USER")"
echo "   web server user: $WEB_USER (group $WEB_GROUP)"

say "Installing the root helper $HELPER"
install -o root -g root -m 0755 "$HERE/fog-nfsondemand" "$HELPER"
"$HELPER" version

say "Creating folders"
install -d -o root -g root -m 0755 "$ETC"
install -d -o root -g root -m 0700 "$ETC/keys"
install -d -o root -g root -m 0755 "$ETC/known_hosts"
install -d -o root -g "$WEB_GROUP" -m 0750 "$STATE"
install -d -o root -g "$WEB_GROUP" -m 0750 "$LOGS"
touch "$LOGS/events.log"
chown root:"$WEB_GROUP" "$LOGS/events.log"
chmod 0640 "$LOGS/events.log"

if [ -f "$ETC/limits.conf" ]; then
    say "Keeping $ETC/limits.conf"
else
    say "Writing a first $ETC/limits.conf (check it)"
    "$HELPER" init-limits "$WEB_USER" > "$ETC/limits.conf.new"
    chown root:root "$ETC/limits.conf.new"
    chmod 0644 "$ETC/limits.conf.new"
    mv "$ETC/limits.conf.new" "$ETC/limits.conf"
fi
grep -E '^allowed_(ro|rw)_path' "$ETC/limits.conf" | sed 's/^/   /'

say "Writing the sudoers rule $SUDOERS"
TMP="$(mktemp)"
cat > "$TMP" <<EOF
# NFS On Demand for FOG: the web server may ask the root helper, and nothing
# else. The helper checks every request against the FOG database and against
# $ETC/limits.conf.
Defaults!$HELPER !requiretty
$WEB_USER ALL=(root) NOPASSWD: $HELPER web *
EOF
visudo -cf "$TMP" >/dev/null || { rm -f "$TMP"; die "the sudoers rule did not pass visudo"; }
install -o root -g root -m 0440 "$TMP" "$SUDOERS"
rm -f "$TMP"

say "Installing the cleanup timer"
cat > "$UNIT_DIR/fog-nfsondemand-cleanup.service" <<EOF
[Unit]
Description=NFS On Demand for FOG: close rules of finished tasks and check the targets
After=network-online.target mariadb.service mysql.service nfs-server.service
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=$HELPER cleanup
TimeoutStartSec=120
Nice=5
EOF
cat > "$UNIT_DIR/fog-nfsondemand-cleanup.timer" <<EOF
[Unit]
Description=NFS On Demand for FOG: run the cleanup every 30 seconds

[Timer]
OnBootSec=30s
OnUnitActiveSec=30s
AccuracySec=5s

[Install]
WantedBy=timers.target
EOF
systemctl daemon-reload
systemctl enable --now fog-nfsondemand-cleanup.timer >/dev/null
systemctl is-active fog-nfsondemand-cleanup.timer | sed 's/^/   timer: /'

say "Installing log rotation"
cat > /etc/logrotate.d/fog-nfsondemand <<EOF
$LOGS/events.log {
    weekly
    rotate 12
    compress
    delaycompress
    missingok
    notifempty
    create 0640 root $WEB_GROUP
}
EOF

if [ "$COPY_PLUGIN" -eq 1 ]; then
    if [ -d "$FOG_PLUGINS" ] || [ -d /opt/fog ]; then
        say "Copying the web part to $FOG_PLUGINS/nfsondemand"
        install -d -o root -g root -m 0755 "$FOG_PLUGINS"
        if [ "$(readlink -f "$PLUGIN_DIR")" != "$(readlink -f "$FOG_PLUGINS/nfsondemand" 2>/dev/null || true)" ]; then
            rm -rf "$FOG_PLUGINS/nfsondemand.new"
            mkdir "$FOG_PLUGINS/nfsondemand.new"
            cp -r "$PLUGIN_DIR/config" "$PLUGIN_DIR/src" "$PLUGIN_DIR/lang" "$PLUGIN_DIR/guide" "$PLUGIN_DIR/js" "$PLUGIN_DIR/server" "$FOG_PLUGINS/nfsondemand.new/"
            chown -R root:root "$FOG_PLUGINS/nfsondemand.new"
            find "$FOG_PLUGINS/nfsondemand.new" -type d -exec chmod 0755 {} +
            find "$FOG_PLUGINS/nfsondemand.new" -type f -exec chmod 0644 {} +
            chmod 0755 "$FOG_PLUGINS/nfsondemand.new/server/"*.sh "$FOG_PLUGINS/nfsondemand.new/server/fog-nfsondemand"
            rm -rf "$FOG_PLUGINS/nfsondemand.old"
            [ -d "$FOG_PLUGINS/nfsondemand" ] && mv "$FOG_PLUGINS/nfsondemand" "$FOG_PLUGINS/nfsondemand.old"
            mv "$FOG_PLUGINS/nfsondemand.new" "$FOG_PLUGINS/nfsondemand"
            rm -rf "$FOG_PLUGINS/nfsondemand.old"
        fi
        # FOG keeps its list of plugin classes in a cache for five minutes.
        # Drop it, so that installing the plugin in FOG right now finds its
        # classes (the web uploader does the same).
        rm -f /opt/fog/cache/pluginsrc.*.json
    else
        echo "   /opt/fog is missing: upload the plugin in FOG (Plugin Management) instead"
    fi
fi

say "Done. Next steps:"
cat <<EOF
   1. FOG web UI > Plugin Management: activate "nfsondemand", then install it.
   2. Menu "NFS On Demand" > Targets: add a target, then on the page
      "Storage nodes" choose it for your nodes.
   3. Check the installation any time with: sudo $HELPER doctor
   The guide inside the plugin (tab Guide) explains every step.
EOF
