# How it is put together

```
browser
  │  https
nginx (openmediavault's own site)
  ├─ index.html ── sub_filter adds ──> oracle-theme/theme.css + theme.js     the look and the shell
  ├─ rpc.php ─────> omv-engined ─────> stock services + OracleStats/Status/Logs/Tailscale, FileManagerX
  ├─ fmx-browse.php, fmx-view.php, fmx-upload.php                            Explorer pages
  ├─ fmx-get.php ─> sudo fmx-send <ticket>                                   streaming downloads
  └─ oracle-keep.php                                                         stay signed in
```

## The look is an overlay

openmediavault's interface is an Angular application. Oracle does not rebuild or patch it. One
nginx include adds a stylesheet and a script to the start page while it is being sent:

- `theme.css` restyles the existing elements and defines the colours of each look as the
  interface's own Material variables, so stock components pick them up.
- `theme.js` adds what CSS cannot: the search dialog, the phone bottom bar, the rail switch, the
  dashboard panels, the stay-signed-in box, labels for the phone table cards. It watches the page
  and re-applies itself as the application redraws.

Because nothing is rebuilt, removing the include gives the stock interface back at once.

## Data for the dashboard

Two small shell recorders run from systemd timers: one writes processor, memory, network and
temperature once a minute to a file in memory (copied to disk every 15 minutes, a week kept),
one records folder sizes once an hour. The added services only read those files and the system's
own state. They are for administrators and change nothing. Their polling is sent with
`updatelastaccess: false`, so it does not keep an idle session alive.

## File Explorer

The pages are plain PHP and JavaScript with no framework and no build step. They call the file
manager plugin's service for listings and changes, so its rules decide what a user may do.

Downloads work with tickets: the service authorises a request and writes a single-use ticket
into a root-only folder; `fmx-get.php` then runs `fmx-send <ticket>` through sudo. The helper
accepts nothing but a ticket id, sends exactly what the ticket names as the user it names, and
the ticket is gone after one use. This is what allows range requests, large files and ZIPs built
on the fly without copying anything to a temporary folder first.

Folder sizes come from one read-only request, `FileManagerX.dirSizes`. It measures the folders
inside the open folder with `du`, as the signed-in user, at idle priority, without following links
or leaving the file system, and for at most 15 seconds; what is not finished in time is asked for
again and goes faster, because the system remembers what it has read.

## Security notes

- **Scope of sudo**: the web interface's user may run one program, `fmx-send`, which takes a
  ticket id and nothing else.
- **Stay signed in**: the cookie is HttpOnly, the NAS keeps only a SHA-256 fingerprint, keys end
  after 90 days without use. Anyone holding a signed-in browser holds the account, as with any
  "remember me"; do not tick the box on a shared computer. Changing the password does not end
  existing keys yet; delete the files in `/var/lib/oracle/keep` to end them all.
- **Content shown in the viewer**: HTML files run in a sandboxed frame without scripts; SVG is
  shown as a picture; Markdown is escaped before formatting.
- **Content Security Policy**: openmediavault's policy is kept as it is. The PDF library is
  served from the NAS itself; nothing is loaded from another site.
- **Exposure**: this is meant for a NAS reachable from the home network or over a private
  network (VPN) only. Putting any NAS interface straight on the internet is not recommended,
  with or without this layer.
- This is a personal project and has had no outside security review.

## Folders in this repository

| Folder | What |
|---|---|
| `rootfs/` | The files as they sit on the NAS, under the paths they are installed to |
| `theme-src/` | Sources of `theme.css` and the script that builds it |
| `tests/viewer/` | A stand-in server and sample folders to run the Explorer and viewer on a PC, and their checks |
| `tests/interface/` | A read-only bridge to a real NAS to work on the look, its checks, and the screenshot scripts |
| `docs/` | This documentation |
