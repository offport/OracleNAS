# Working on it

Needs Python 3 with `playwright` and `openpyxl`, and the test browsers:

```bash
pip install playwright openpyxl pillow
python -m playwright install chromium webkit
```

## Changing the look

`theme.css` is generated. Edit the sources, then build:

| File | What |
|---|---|
| `theme-src/static.css` | Fixed rules: sign-in page, dashboard panels, base restyling |
| `theme-src/shell.css` | Menu, top bar, tables, forms, phone layout |
| `theme-src/gen.py` | The colours and typefaces of the seven looks; writes `theme.css` |

```bash
python theme-src/gen.py      # writes rootfs/var/www/openmediavault/oracle-theme/theme.css
```

`theme.js` is edited directly. After a change run `node --check` on it; a function name that
exists twice silently replaces the first one.

Raise `?v=` in `rootfs/etc/nginx/openmediavault-webgui.d/oracle-theme.conf` before installing, so
browsers fetch the new files.

## The viewer lab: no NAS needed

`tests/viewer/lab.py` serves the Explorer and the viewer with their PHP parts filled in, a folder
of made-up files as shared folders, and the same security header the real interface sends. It is
read-only: opening and listing work, changes are answered with nothing.

```bash
cd tests/viewer
python samples.py            # make the demo folders (PDF, workbook, CSV, text, pictures)
python lab.py                # http://127.0.0.1:8765/fmx-browse.php
python phonetest.py          # 116 phone checks of the viewer, Chrome and WebKit
python sizetest.py           # folder sizes in the Explorer, desktop and phone
python shots.py out/         # dark screenshots for the docs
```

## The interface lab: the real pages, read-only

`tests/interface/omvlab.py` opens the real web interface of a NAS without a web password. The
pages come from the NAS; their data requests are answered by asking the NAS the same question
over SSH, and **anything that is not a plain read is refused before it reaches the NAS**. The
look is served from this repository, so a change can be tried before it is installed.

```bash
cd tests/interface
export ORACLE_HOST=<address of the NAS>
export ORACLE_SSH_KEY=<private key that may log in as root>
python shelltest.py          # does the shell still work? add "pages" to open every menu page
python shelltest.py live     # the same against the look that is installed
python shots.py out/         # dark screenshots with demo data
```

`demo.py` replaces every folder name, address, identifier, memory and disk size and device count
in the answers on their way to the browser, and leaves the Tailscale tile out, so screenshots
never show the real NAS. Set `ORACLE_DEMO_HIDE=word,word` for anything
else that should not appear, such as a disk label, and look at every image before publishing it.

Because the lab only reads, nothing in these checks saves a form. Saving has to be tried by hand
in a signed-in browser.

## Rules this project keeps

- No file of openmediavault is edited; see [install.md](install.md) for the two exceptions that
  touch other packages and how they are undone.
- Anything that polls in the background sends `options: {updatelastaccess: false}`.
- Tests never click the last button of the top bar: that is the power menu.
- Every finger target on a phone is at least 44 px.
- Screenshots in the docs are dark and show made-up data only.
