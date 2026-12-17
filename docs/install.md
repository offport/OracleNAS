# Install, update, remove

## Requirements

- openmediavault 8 (built on 8.9, Debian 13).
- The `openmediavault-filemanager` plugin (System > Plugins). The File Explorer uses its service
  for every listing and change, so the plugin's permissions stay in force.
- Root access over SSH.
- Optional: Tailscale, for the Tailscale page. Without it, install with `--no-tailscale`.

## Install

```bash
sudo ./install.sh
```

What the script does, in order:

1. Copies every file it is about to replace to `/usr/local/lib/oracle/prev-<date-time>/`.
2. Copies the tree in `rootfs/` onto the system (table below).
3. Checks the sudo rule, makes `/var/lib/oracle/keep` for the stay-signed-in keys.
4. Runs `apply.py`, which points the file manager plugin's pages at the new viewer, download and
   upload endpoints and adds the Explorer button.
5. Rebuilds the interface's page list (`omv-mkworkbench all`), restarts `openmediavault-engined`
   to load the added services, starts the two recorder timers, checks and reloads nginx.

Then reload the interface in the browser. On a phone, close the tab and open it again.

**Status of the script:** the files in `rootfs/` were checked byte for byte against the NAS they
run on (one stylesheet comment differs). They were put there by hand, step by step. `install.sh`
collects those steps; it was run in staging mode (`DESTDIR=/tmp/stage ./install.sh`) but not from
start to finish on a fresh system. Read it before you run it; it is short.

To look at the files without touching the system:

```bash
DESTDIR=/tmp/stage ./install.sh
```

## What goes where

| Path | What |
|---|---|
| `/var/www/openmediavault/oracle-theme/` | The look: `theme.css`, `theme.js`, logo, icons |
| `/etc/nginx/openmediavault-webgui.d/oracle-theme.conf` | Adds the stylesheet and script to the start page as it is served, sets the icons, names the request log |
| `/etc/nginx/conf.d/oracle-log.conf` | Format of the dashboard's request log |
| `/var/www/openmediavault/fmx-browse.php` | File Explorer |
| `/var/www/openmediavault/fmx-view.php` | Viewer |
| `/var/www/openmediavault/fmx-upload.php` | Upload page |
| `/var/www/openmediavault/fmx-get.php` | Streaming downloads and previews |
| `/var/www/openmediavault/fmx-themes.css`, `fmx-session.js`, `fmx-fonts/`, `fmx-pdfjs/` | Looks, sign-in handling, fonts and the PDF library of the Explorer pages |
| `/var/www/openmediavault/oracle-keep.php` | Stay signed in |
| `/usr/share/openmediavault/engined/rpc/*.inc` | Added services: `filemanagerx`, `oraclestats`, `oraclestatus`, `oraclelogs`, `oracletailscale` |
| `/usr/share/openmediavault/datamodels/rpc.*.json` | Parameter checks for those services |
| `/usr/share/openmediavault/workbench/*/…tailscale…yaml` | The Tailscale page (3 files) |
| `/usr/local/lib/omv-fmx/` | `fmx-send` (download helper) and `apply.py` |
| `/etc/sudoers.d/omv-fmx` | Lets the web interface's user run `fmx-send`, nothing else |
| `/etc/apt/apt.conf.d/99omv-fmx` | Runs `apply.py` again after package changes |
| `/usr/local/lib/oracle/` | `stats-sample` and `storage-sample`, the two recorders |
| `/etc/systemd/system/oracle-*.service`, `.timer` | Run the recorders once a minute and once an hour |

Created while running: `/var/lib/oracle/` (history, stay-signed-in keys), `/run/oracle-stats/`,
`/run/omv-fmx/` (download tickets), `/var/log/nginx/oracle_access.log`, and, when the Tailscale
page is used, `/etc/oracle/`.

## What is changed that is not ours

Nothing in openmediavault itself is edited. Two things touch files of other packages:

- `apply.py` replaces a handful of exact strings in four page definitions of the
  **file manager plugin** (`omv-services-filemanager-*.yaml`) so that file names open in the new
  viewer and downloads stream. It keeps the originals in `/usr/local/lib/omv-fmx/orig/`, only
  replaces text it recognises, and adds one menu entry (`services.filemanager.explorer.yaml`).
  When the plugin is updated, the apt hook applies it again; if the plugin's text has changed,
  nothing is replaced and the plugin simply behaves as shipped.
- The nginx include rewrites the start page **as it is sent** (`sub_filter`); the file on disk
  stays as shipped.

## Update

Pull the repository and run `sudo ./install.sh` again. Raise the `?v=` number in
`oracle-theme.conf` when `theme.css` or `theme.js` changed, so browsers fetch the new files.

## Remove

```bash
sudo ./uninstall.sh
```

Removes every file from the table, reinstalls the file manager plugin so its page definitions
are its own again, rebuilds the page list and reloads the services. Kept: `/var/lib/oracle/` and
the `prev-*` copies.

To switch off only the look and keep the rest: delete
`/etc/nginx/openmediavault-webgui.d/oracle-theme.conf`, then `nginx -t && systemctl reload nginx`.

## If something looks wrong after an openmediavault update

The NAS keeps working; only the look can be off. Remove the nginx include as above to get the
stock interface back at once, then adjust `theme-src/` (see [development.md](development.md)).
