#!/bin/bash
# NFS On Demand for FOG: removes the server part. Run as root:
#
#   sudo bash server/uninstall.sh [--restore-exports | --keep-exports-off] [--purge]
#
# First it closes every rule the helper opened. If the plugin switched off
# exports of this server (lines of /etc/exports or /etc/exports.d it
# commented out), choose: --restore-exports puts them back (open to everyone
# again, as FOG installs them), --keep-exports-off leaves them off (then FOG
# cannot deploy from this server until you add exports yourself).
# --purge removes also limits.conf, the SSH keys and the event log.
#
# Remove the plugin in FOG (Plugin Management) as well.
#
# License: GPL-3.0-or-later. https://github.com/vlapri/fog-plugin-nfsondemand
set -euo pipefail

HELPER=/usr/local/sbin/fog-nfsondemand
RESTORE=0
KEEP_OFF=0
PURGE=0
while [ $# -gt 0 ]; do
    case "$1" in
        --restore-exports) RESTORE=1; shift ;;
        --keep-exports-off) KEEP_OFF=1; shift ;;
        --purge) PURGE=1; shift ;;
        -h|--help) sed -n '2,15p' "$0"; exit 0 ;;
        *) echo "unknown option $1" >&2; exit 64 ;;
    esac
done
[ "$(id -u)" -eq 0 ] || { echo "run it as root" >&2; exit 1; }

if [ "$RESTORE" -eq 0 ] && [ "$KEEP_OFF" -eq 0 ] \
    && grep -qs '^# fog-nfsondemand ' /etc/exports /etc/exports.d/*.exports; then
    echo "The plugin switched off these exports of this server:"
    grep -Hs '^# fog-nfsondemand ' /etc/exports /etc/exports.d/*.exports | sed 's/^/   /'
    echo "Without them FOG cannot deploy from this server. Run this script again with"
    echo "--restore-exports (put them back) or --keep-exports-off (leave them off)."
    exit 1
fi

if [ -x "$HELPER" ]; then
    echo "== Closing every rule the helper opened"
    "$HELPER" close-all || echo "   some rules could not be closed: check the targets by hand (exportfs -v)"
    if [ "$RESTORE" -eq 1 ]; then
        echo "== Putting back the exports the plugin switched off"
        "$HELPER" restore-exports
    fi
fi

echo "== Removing the timer, the sudoers rule and the helper"
systemctl disable --now fog-nfsondemand-cleanup.timer >/dev/null 2>&1 || true
rm -f /etc/systemd/system/fog-nfsondemand-cleanup.timer /etc/systemd/system/fog-nfsondemand-cleanup.service
systemctl daemon-reload
rm -f /etc/sudoers.d/fog-nfsondemand /etc/logrotate.d/fog-nfsondemand "$HELPER"
rm -rf /var/lib/fog-nfsondemand

if [ "$PURGE" -eq 1 ]; then
    echo "== Removing limits.conf, the SSH keys and the event log"
    rm -rf /etc/fog-nfsondemand /var/log/fog-nfsondemand
else
    echo "   kept: /etc/fog-nfsondemand (limits, SSH keys) and /var/log/fog-nfsondemand"
fi

echo "Done. Remove the plugin in FOG as well: Plugin Management."
