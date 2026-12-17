<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="logo/mark-dark.svg">
    <img src="logo/mark-light.svg" width="300" alt="Oracle NAS logo: a utility belt whose buckle is a three-bay NAS, with two red points">
  </picture>
</p>

<h1 align="center">Oracle NAS</h1>

A cleaner, phone-friendly web interface and a real file explorer for a home NAS running
[openmediavault](https://www.openmediavault.org/) 8.

![The Oracle dashboard: live processor, memory, network and temperature charts, storage use and running services](docs/img/dashboard.png)

Oracle NAS is **based on openmediavault**. It is not a fork and not a replacement: openmediavault
keeps doing all the work (disks, shared folders, users, services), and Oracle is a layer on top of
it that can be removed again. It is not affiliated with the openmediavault project, and the name
has nothing to do with Oracle Corporation; "Oracle" is simply the name of the NAS it was built on.

## What it adds

- **A redesigned interface.** A compact menu with clear sections, a breadcrumb inside the top
  bar, one-line tables, forms in a readable column, and an icon-only rail for small screens.
- **Go to any page by typing.** Press `Ctrl+K` or `/`, type "smb shares", press Enter.
- **A live dashboard.** Processor, memory, network and temperature over the last hour to seven
  days, storage use, and what each service is doing right now.
- **File Explorer.** Browse shared folders as a list, tiles or a folder tree; drag and drop to
  upload or move; download a selection as one ZIP; trash, stars, search.
- **A built-in viewer.** Pictures, video, audio, PDF, Word, Excel, PowerPoint text, CSV,
  Markdown, ZIP listings and source code open in the browser, nothing to install.
- **Stay signed in.** An option on the sign-in page, so a trusted browser is not signed out
  after an hour.
- **Seven looks.** Graphite (the default), Signal, Blood, NEO, Windows, Ubuntu and Mac.
- **A Tailscale page** (optional), for those who use Tailscale: choose which services answer on
  the Tailscale address.

Three of the other looks:

![The dashboard in the Signal look](docs/img/dashboard-signal.png)

![The dashboard in the Blood look](docs/img/dashboard-blood.png)

![The dashboard in the NEO look](docs/img/dashboard-neo.png)

## The interface

![Shared folders: one line per row, outlined status marks, the active page marked in the menu](docs/img/shared-folders.png)

![The search dialog listing every page whose name contains "share"](docs/img/search.png)

![A form in a readable column with boxed fields](docs/img/form.png)

More in [docs/interface.md](docs/interface.md).

## Made for the phone too

Everything adapts to a phone screen; it is not the desktop page squeezed smaller.

<p>
  <img src="docs/img/phone-dashboard.png" width="32%" alt="Dashboard on a phone">
  <img src="docs/img/phone-menu.png" width="32%" alt="The menu drawer on a phone">
  <img src="docs/img/phone-shared-folders.png" width="32%" alt="Shared folders as cards on a phone">
</p>

<p>
  <img src="docs/img/phone-explorer.png" width="32%" alt="File Explorer on a phone">
  <img src="docs/img/phone-pdf.png" width="32%" alt="A PDF in the viewer on a phone">
  <img src="docs/img/phone-sheet.png" width="32%" alt="A spreadsheet in the viewer on a phone">
</p>

- A bottom bar with Dashboard, Files, Search and Menu, where a thumb reaches.
- Tables turn into cards with "label: value" lines, and column heads into sort buttons.
- Buttons and rows are at least 44 px tall.
- The File Explorer has its own phone layout: tap to open, a sheet of actions per item, upload
  straight from the photo library.
- PDFs scroll page by page with pinch and double-tap zoom. Spreadsheets move in every direction
  with the row numbers and column letters staying in place.
- It can be added to the home screen and opens like an app.

More in [docs/phone.md](docs/phone.md).

## File Explorer

![The File Explorer with a folder tree on the left and a file list on the right](docs/img/explorer.png)

![A spreadsheet in the viewer with fixed row numbers and column letters and the cell bar](docs/img/viewer-sheet.png)

Folders show their size next to the files. More in [docs/file-explorer.md](docs/file-explorer.md).

## Why run your own NAS

A cloud storage plan is rent: the bill grows with your photo library and never ends, and your
files live on someone else's computers under someone else's rules. A NAS is a one-time purchase
that sits in your home: several terabytes for the price of a year or two of a large cloud plan,
full speed on your own network, no upload limits, and nobody scanning or pricing your files.

It is not free of duties. You become the one who keeps backups, and one disk in one house is not
a backup. The honest comparison, with the costs and the risks on both sides, is in
[docs/own-nas-vs-cloud.md](docs/own-nas-vs-cloud.md).

## Install

Needs openmediavault 8 with the `openmediavault-filemanager` plugin, and root access.

```bash
git clone <this repository> OracleNAS
cd OracleNAS
sudo ./install.sh            # add --no-tailscale if Tailscale is not installed
```

`install.sh` keeps a copy of every file it replaces, and `sudo ./uninstall.sh` takes everything
off again. The files in `rootfs/` are the ones running on the NAS this was built on, but the
install script as a whole has only been tried in its staging mode (`DESTDIR=...`), not on a
fresh system, so read [docs/install.md](docs/install.md) first; it lists every file and step.

## Try it without a NAS

The File Explorer and the viewer run on a PC against made-up sample folders:

```bash
pip install playwright openpyxl && python -m playwright install chromium
cd tests/viewer
python samples.py            # makes the demo folders
python lab.py                # then open http://127.0.0.1:8765/fmx-browse.php
```

## Documentation

| Page | What is in it |
|---|---|
| [docs/install.md](docs/install.md) | Requirements, every file and where it goes, updating, removing |
| [docs/interface.md](docs/interface.md) | Menu, search, tables, forms, dashboard, looks, stay signed in |
| [docs/file-explorer.md](docs/file-explorer.md) | Explorer, uploads, downloads, the viewer and what it can open |
| [docs/phone.md](docs/phone.md) | What changes on a phone, and what was tested |
| [docs/own-nas-vs-cloud.md](docs/own-nas-vs-cloud.md) | Your own NAS against paid cloud storage |
| [docs/architecture.md](docs/architecture.md) | How the layer sits on openmediavault, security notes |
| [docs/development.md](docs/development.md) | Changing the look, the test labs, taking screenshots |
| [docs/design-review.md](docs/design-review.md) | The review that led to the redesign |

## Limits

- Built and used on one NAS: openmediavault 8.9 on Debian 13. Other openmediavault 8 systems
  should work; older major versions will not.
- Tested in Chrome and in WebKit (Safari's engine) at desktop and phone sizes. See
  [docs/phone.md](docs/phone.md) for what was and was not checked on a real phone.
- An openmediavault update can change the pages this layer styles. Nothing breaks the NAS in
  that case, but parts of the look may need adjusting.

## Licence

Oracle NAS is free software under the GNU General Public License, version 3 (GPL-3.0). See
[LICENSE](LICENSE). It comes with no warranty.

## Credits

- [openmediavault](https://www.openmediavault.org/) by Volker Theile and contributors (GPL-3.0)
  is the system underneath. No openmediavault code is included here.
- [PDF.js](https://mozilla.github.io/pdf.js/) 4.10.38 by Mozilla (Apache-2.0) draws PDFs on touch
  devices. Its files and licence are in `rootfs/var/www/openmediavault/fmx-pdfjs/`.
- Rajdhani, Share Tech Mono and Orbitron fonts (SIL Open Font License); licences are in
  `rootfs/var/www/openmediavault/fmx-fonts/`.

The screenshots show made-up folders, files, sizes and counts.
