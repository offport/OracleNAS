#!/bin/bash
# Oracle NAS: put the overlay on an openmediavault 8 system.
#
#   sudo ./install.sh                 install (keeps a copy of every file it replaces)
#   sudo ./install.sh --no-tailscale  leave out the Tailscale page (when Tailscale is not installed)
#   DESTDIR=/tmp/stage ./install.sh   only copy the files into a folder, to look at them
#
# No file that belongs to openmediavault is edited. Everything added is listed in docs/install.md
# and removed again by uninstall.sh.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
DEST="${DESTDIR:-}"
TAILSCALE=1
for a in "$@"; do
  case "$a" in
    --no-tailscale) TAILSCALE=0 ;;
    *) echo "unknown option: $a" >&2; exit 2 ;;
  esac
done

if [ -z "$DEST" ]; then
  [ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }
  [ -d /var/www/openmediavault ] || { echo "openmediavault's web interface was not found on this system." >&2; exit 1; }
  dpkg -s openmediavault-filemanager >/dev/null 2>&1 || {
    echo "Install the openmediavault-filemanager plugin first (System > Plugins): the File Explorer uses its service." >&2; exit 1; }
fi

is_tailscale() { case "$1" in *tailscale*) return 0 ;; *) return 1 ;; esac; }

# 1. keep what is about to be replaced
KEEP="$DEST/usr/local/lib/oracle/prev-$(date +%Y-%m-%d-%H%M%S)"
( cd "$HERE/rootfs" && find . -type f | sed 's|^\./||' ) | while read -r f; do
  if [ "$TAILSCALE" -eq 0 ] && is_tailscale "$f"; then continue; fi
  if [ -f "$DEST/$f" ] && ! cmp -s "$HERE/rootfs/$f" "$DEST/$f"; then
    mkdir -p "$KEEP/$(dirname "$f")"; cp -p "$DEST/$f" "$KEEP/$f"
  fi
done

# 2. copy the files
( cd "$HERE/rootfs" && find . -type f | sed 's|^\./||' ) | while read -r f; do
  if [ "$TAILSCALE" -eq 0 ] && is_tailscale "$f"; then continue; fi
  mkdir -p "$DEST/$(dirname "$f")"
  install -m 644 "$HERE/rootfs/$f" "$DEST/$f"
done
chmod 755 "$DEST/usr/local/lib/omv-fmx/apply.py" "$DEST/usr/local/lib/omv-fmx/fmx-send" \
          "$DEST/usr/local/lib/oracle/stats-sample" "$DEST/usr/local/lib/oracle/storage-sample"
chmod 440 "$DEST/etc/sudoers.d/omv-fmx"

if [ -n "$DEST" ]; then
  echo "Files staged in $DEST. Nothing was started or reloaded."
  exit 0
fi

# 3. the pieces that need more than a copy
visudo -cf /etc/sudoers.d/omv-fmx >/dev/null
install -d -m 700 -o openmediavault-webgui -g openmediavault-webgui /var/lib/oracle/keep
/usr/local/lib/omv-fmx/apply.py --quiet || true      # point the stock file manager pages at the new endpoints
omv-mkworkbench all >/dev/null                         # rebuild the interface's page list
systemctl restart openmediavault-engined               # load the added services
systemctl daemon-reload
systemctl enable --now oracle-stats.timer oracle-storage.timer >/dev/null
nginx -t
systemctl reload nginx

[ -d "$KEEP" ] && echo "Replaced files were kept in $KEEP"
echo "Done. Reload the web interface in the browser (a hard reload on a phone)."
