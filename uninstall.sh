#!/bin/bash
# Oracle NAS: take the overlay off again. openmediavault is left as it was installed
# (the file manager plugin is reinstalled to restore the four page definitions that were changed).
#   sudo ./uninstall.sh
# Kept on purpose: /var/lib/oracle (recorded history and stay-signed-in keys) and
# /usr/local/lib/oracle/prev-* (copies made by install.sh). Delete them by hand if you want.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"
[ "$(id -u)" -eq 0 ] || { echo "Run as root (sudo)." >&2; exit 1; }

systemctl disable --now oracle-stats.timer oracle-storage.timer >/dev/null 2>&1 || true

( cd "$HERE/rootfs" && find . -type f | sed 's|^\./||' ) | while read -r f; do
  rm -f "/$f"
done
rmdir /var/www/openmediavault/fmx-pdfjs/cmaps /var/www/openmediavault/fmx-pdfjs/standard_fonts \
      /var/www/openmediavault/fmx-pdfjs /var/www/openmediavault/fmx-fonts \
      /var/www/openmediavault/oracle-theme 2>/dev/null || true

rm -f /usr/share/openmediavault/workbench/navigation.d/services.filemanager.explorer.yaml

# apply.py changed four page definitions of the file manager plugin (links to the viewer, the
# upload page and the Explorer button). Reinstalling the plugin puts its own files back.
apt-get install -y --reinstall openmediavault-filemanager >/dev/null

omv-mkworkbench all >/dev/null
systemctl restart openmediavault-engined
systemctl daemon-reload
nginx -t
systemctl reload nginx
echo "Removed. Reload the web interface in the browser."
