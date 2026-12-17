# On a phone

Oracle NAS changes layout below 700 px of width. The pages are rearranged for a thumb, not just
scaled down.

<p>
  <img src="img/phone-dashboard.png" width="32%" alt="Dashboard on a phone">
  <img src="img/phone-menu.png" width="32%" alt="The menu drawer on a phone">
  <img src="img/phone-shared-folders.png" width="32%" alt="Shared folders as cards on a phone">
</p>

<p>
  <img src="img/phone-explorer.png" width="32%" alt="File Explorer on a phone">
  <img src="img/phone-pdf.png" width="32%" alt="A PDF in the viewer on a phone">
  <img src="img/phone-sheet.png" width="32%" alt="A spreadsheet in the viewer on a phone">
</p>

## The interface

| Desktop | Phone |
|---|---|
| Menu on the left | A drawer, opened from **Menu** in the bottom bar |
| Top bar with breadcrumb and search box | Top bar shows only the page name |
| Search with `Ctrl+K` | **Search** in the bottom bar, full screen |
| Tables with columns | One card per row with "label: value" lines |
| Column headers | A sideways-scrolling row of sort buttons |
| Buttons beside the form | Full-width buttons, 46 px tall, above the bottom bar |

The bottom bar holds Dashboard, Files, Search and Menu. Menu rows and buttons are at least 44 px
tall. Tapping a section in the menu opens that section's page and closes the drawer; that is
openmediavault's own behaviour and is kept.

## File Explorer

- Tap a folder to open it, tap a file to view it. The `⋯` on a row opens a sheet with every
  action for that item.
- **Select** switches to ticking rows; the bar at the bottom then acts on the whole selection.
- The `+` button uploads. On an iPhone the photo library can be picked from directly; preparing
  many photos takes the phone a while before the upload starts, because iOS converts them first.
- Tabs at the bottom: Browse, Starred, Trash.

## Viewer

- **PDF**: pages are drawn one under the other. Scroll normally, pinch or double tap to zoom,
  use `−`, **Fit** and `+`, or type a page number. The browser's own PDF frame is not used on
  touch devices, because an iPhone shows only the first page in it. Text in this view cannot be
  selected or searched; **Download** opens the file in the phone's own reader for that.
- **Spreadsheets and CSV**: drag in any direction. Row numbers and column letters stay in
  place. Tap a cell to read all of it in the bar under the sheet.
- **Pictures, video, audio**: swipe left or right for the next file. In documents a swipe moves
  the document, so use the `‹ ›` buttons there.

## Home screen

In Safari use Share > Add to Home Screen (in Chrome: Add to Home screen). Oracle gets its own
icon and name there.

## What was tested

- Emulated phones, 390x844, with touch, in Chrome and in WebKit (Safari's engine): 116 checks of
  the viewer (`tests/viewer/phonetest.py`) and the phone half of the interface checks
  (`tests/interface/shelltest.py`).
- On a real iPhone: uploading photos and videos from the photo library was confirmed working.
  The redesigned interface and the PDF and spreadsheet views have not been confirmed on a real
  device by the author of the tests; emulation is close but not identical.
- Android was only checked in emulated Chrome.
