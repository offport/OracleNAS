# File Explorer and viewer

![The File Explorer with a folder tree on the left and a file list on the right](img/explorer.png)

The Explorer is one page, `fmx-browse.php`, opened from **Files** in the menu. It only arranges
things on screen: every listing and every change is a request to the file manager plugin's
service, which checks the signed-in user's rights each time.

## Browsing

- Three views: list, grid and large tiles (with picture thumbnails), plus a folder tree.
- A filter box; pressing Enter searches the folders below.
- Folders show their size, like files do. The list appears first and the sizes are filled in a
  moment later, because measuring a folder means reading everything in it. The start page shows
  the total of each shared folder. Sorting by size works for folders too.
- Hidden files can be shown.
- Stars mark items you return to; they are kept per browser.
- Deleted items go to a trash and can be restored or deleted for good.
- Right-click (or `⋯` on a phone) lists every action for an item, including details with a
  SHA-256 checksum and, for administrators, who may access a shared folder.

## Uploading

- Drop files or whole folders anywhere on the page, paste, or use **Upload**.
- Uploads start by themselves, retry after a network hiccup, and ask once what to do with files
  that already exist.
- Overall progress shows speed and time left.
- From an iPhone the photo library can be picked directly.

## Downloading

- One file is sent as it is, with resume and seeking, without a size limit.
- A folder or a selection is sent as one ZIP that is built while it downloads; nothing is
  staged on the NAS first.
- A ZIP can be protected with a passphrase.

## Moving and editing

Drag items onto a folder to move them (hold Ctrl to copy), or cut, copy and paste. New folder,
new file, rename. Text files open in a small editor and are saved back with a check that nobody
changed the file meanwhile.

## Viewer

![A spreadsheet in the viewer with fixed row numbers and column letters and the cell bar](img/viewer-sheet.png)

`fmx-view.php` opens a file in the page and steps through the other files of the same folder
with the arrow keys or `‹ ›`.

| Kind | Types | Notes |
|---|---|---|
| Pictures | png jpg gif webp bmp avif ico svg | Click to zoom |
| Video | mp4 m4v webm ogv mov mkv | What the browser can play; `.srt`/`.vtt` beside the file become subtitles |
| Audio | mp3 ogg opus wav flac m4a aac | |
| PDF | pdf | Desktop: the browser's own view. Touch devices: drawn page by page (see [phone.md](phone.md)) |
| Word | docx docm dotx | Text, headings, tables, pictures |
| Excel | xlsx xlsm | All sheets, first 2000 rows each, dates shown as dates; tap or click a cell to read all of it |
| PowerPoint | pptx ppsx | Text of the slides only |
| Tables | csv tsv | As a sheet, or as source |
| Markdown, HTML, JSON | md html json | Rendered or as source; HTML runs in a sandbox with no scripts |
| ZIP | zip | List of contents |
| Text and code | txt log yaml xml sh py js … | First 1 MB |

The old Office formats (`.doc`, `.xls`, `.ppt`) cannot be shown; the viewer says so and offers
the download. Office files are read in the browser by a small reader written for this project,
so nothing leaves the NAS and no office suite is needed.

## Classic view

The file manager plugin's own pages are still there (**Classic view**). Their file links and
download buttons use the new viewer and streaming download too.
