# The interface

Every page of openmediavault is still there and works as before. What changes is how you get to
it and how it reads.

![Shared folders: one line per row, outlined status marks, the active page marked in the menu](img/shared-folders.png)

## Menu

- 264 px wide. Sections are small capitals with an icon; pages are plain text on a guide line.
- The open page has an accent bar and its section is lit.
- **Files** at the top opens the File Explorer directly.
- The button at the foot shrinks the menu to a rail of icons that opens on hover. The choice is
  remembered per browser. The rail is offered from 1000 px of width.
- The look chooser is at the foot as well.

## Go to a page

![The search dialog listing every page whose name contains "share"](img/search.png)

`Ctrl+K` (or `Cmd+K`), `/`, the box in the top bar, or Search on a phone. Type any words from the
page's name or section, choose with the arrow keys, Enter opens it. The list is built from the
interface's own page list and only shows pages your account may open.

## Top bar

The breadcrumb sits inside the bar. Notifications, help and the profile menu are together; the
power menu (restart, shut down) is set apart so it is not hit by accident.

## Tables

- One line per row. A value that does not fit ends in "…" and shows in full on hover.
- Status and tags are outlined marks; colour is kept for state.
- The add button carries the accent colour; tools that cannot be used are clearly dim; delete
  turns red on hover.
- Selecting a row wakes the tools that apply to it. Sorting, search, the column chooser, reload
  and paging are openmediavault's own and work as before.

## Forms

![A form in a readable column with boxed fields](img/form.png)

Fields sit in a column of 860 px instead of running across the screen. Help text is smaller and
dimmer than the values. Save is filled in the accent colour; Cancel is outlined.

## Dashboard

- **System**: processor, memory, network and temperature, live and over 1 hour, 6 hours,
  24 hours or 7 days. A small recorder writes one reading a minute; nothing else is installed
  for it.
- **Storage**: use of the data volume and of the system disk.
- **Services**: what runs, what each service is doing now (devices connected, files open,
  requests in the last hour), memory, ports, and a strip showing the last 24 hours.

The dashboard's own checks are read-only and do not keep the session alive, so an idle browser
still signs out on time.

## Looks

Graphite is the default and follows the device's light or dark setting. Signal, Blood and NEO
are always dark, with their own typefaces. Windows, Ubuntu and Mac follow the device setting.
The choice is kept per browser and is shared with the File Explorer.

## Stay signed in

A box on the sign-in page. A browser that ticks it gets a long-lived key in a cookie that page
scripts cannot read. When the session has run out, the browser shows the key and gets a new
session without the password. The NAS stores only a fingerprint of the key. A key ends after
90 days without use, on sign out, or when its file in `/var/lib/oracle/keep` is deleted.

If the session ends while the File Explorer is open, signing in again brings you back to the
folder you were in.

## Tailscale page

Under Services. Shows whether the NAS is signed in to Tailscale and lets an administrator choose
which services answer on the Tailscale address. See the note on exposure in
[architecture.md](architecture.md).
