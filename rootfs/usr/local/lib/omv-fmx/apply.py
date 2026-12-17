#!/usr/bin/python3
"""Point the file manager pages at the FileManagerX endpoints.

Run after installing or upgrading openmediavault-filemanager (an apt hook
does that). Only exact, known strings are replaced, so running it twice,
or against a plugin version that changed them, does nothing harmful: the
stock behaviour simply stays in place.
"""
import glob
import os
import shutil
import subprocess
import sys

COMPONENTS = "/usr/share/openmediavault/workbench/component.d"
BACKUP = "/usr/local/lib/omv-fmx/orig"
QUIET = "--quiet" in sys.argv

REPLACEMENTS = [
    # File name link: open with the streaming endpoint.
    ("""download.php?service=FileManager&method=preview&params={{ ('{"uuid":"' ~ uuid ~ '","path":"' ~ path ~ '"}') | encodeuricomponent }}""",
     """fmx-view.php?uuid={{ uuid }}&path={{ path }}"""),
    # Preview button.
    ("""'/externalRedirect/{{ (''download.php?service=FileManager&method=preview&params={"uuid":"'' ~ uuid ~ ''","path":"'' ~ path ~ ''"}'') | encodeuricomponent }}'""",
     """"/externalRedirect/{{ ('fmx-view.php?uuid=' ~ uuid ~ '&path=' ~ path) | encodeuricomponent }}\""""),
    ("""'/externalRedirect/{{ (''download.php?service=FileManager&method=preview&params={"uuid":"'' ~ _selected[0].uuid ~ ''","path":"'' ~ path ~ ''"}'') | encodeuricomponent }}'""",
     """"/externalRedirect/{{ ('fmx-view.php?uuid=' ~ _selected[0].uuid ~ '&path=' ~ path) | encodeuricomponent }}\""""),
    # Download button: one file as is, anything else as a streamed ZIP.
    ("""'/download?service=FileManager&method={{ "download" if (_selected | length) == 1 else "downloadArchive" }}&params={"uuid":"{{ _selected[0].uuid }}","path":"{{ _selected[0].path }}","paths":"{{ _selected | join(",", "path") }}"}'""",
     """"/externalRedirect/{{ ('fmx-get.php?uuid=' ~ _selected[0].uuid ~ '&paths=' ~ (_selected | join(',', 'path'))) | encodeuricomponent }}\""""),
    # Upload page.
    ("""'filemanager-upload.php?uuid='""", """'fmx-upload.php?uuid='"""),
]


# Extra toolbar buttons, each put in front of a known line (once).
EXPLORER_BROWSE = """      # FMX: explorer
      - type: iconButton
        icon: mdi:view-grid-outline
        tooltip: _("Explorer - grid, tree, drag and drop")
        execute:
          type: url
          url: "/externalRedirect/{{ ('fmx-browse.php?uuid=' ~ (_routeParams.uuid or _selected[0].uuid) ~ '&path=' ~ (_routeParams.path or 'root')) | encodeuricomponent }}"
"""
EXPLORER_SHARES = """      # FMX: explorer
      - type: iconButton
        icon: mdi:view-grid-outline
        tooltip: _("Explorer - grid, tree, drag and drop")
        execute:
          type: url
          url: "/externalRedirect/fmx-browse.php"
"""
INSERTS = [
    ("omv-services-filemanager-browse-datatable-page.yaml",
     "      # Show images, PDFs, audio, video and text in a new browser tab.\n",
     EXPLORER_BROWSE),
    ("omv-services-filemanager-shares-datatable-page.yaml",
     "      - type: iconButton\n        icon: mdi:upload\n", EXPLORER_SHARES),
]
NAV_FILE = "/usr/share/openmediavault/workbench/navigation.d/services.filemanager.explorer.yaml"
NAV = """version: "1.0"
type: navigation-item
data:
  path: "services.filemanager.explorer"
  text: _("Explorer")
  position: 11
  icon: "mdi:view-grid-outline"
  url: "/externalRedirect/fmx-browse.php"
"""


def main():
    needed = ["/var/www/openmediavault/fmx-get.php",
              "/var/www/openmediavault/fmx-upload.php",
              "/var/www/openmediavault/fmx-view.php",
              "/var/www/openmediavault/fmx-browse.php",
              "/usr/local/lib/omv-fmx/fmx-send",
              "/usr/share/openmediavault/engined/rpc/filemanagerx.inc"]
    if not all(os.path.exists(p) for p in needed):
        return 0
    changed = 0
    for path in sorted(glob.glob(COMPONENTS + "/omv-services-filemanager-*.yaml")):
        with open(path, encoding="utf-8") as fh:
            text = fh.read()
        new = text
        for old, repl in REPLACEMENTS:
            new = new.replace(old, repl)
        for name, anchor, block in INSERTS:
            if (os.path.basename(path) == name and "# FMX: explorer" not in new
                    and new.count(anchor) == 1):
                new = new.replace(anchor, block + anchor)
        if new == text:
            continue
        # Never leave a page the workbench cannot read.
        try:
            import yaml
            yaml.safe_load(new)
        except ImportError:
            pass
        except Exception as exc:  # noqa: BLE001
            print("not patching %s: %s" % (os.path.basename(path), exc),
                  file=sys.stderr)
            continue
        os.makedirs(BACKUP, exist_ok=True)
        shutil.copy2(path, os.path.join(BACKUP, os.path.basename(path)))
        with open(path, "w", encoding="utf-8") as fh:
            fh.write(new)
        changed += 1
        if not QUIET:
            print("patched", os.path.basename(path))
    if os.path.isdir(os.path.dirname(NAV_FILE)):
        have = ""
        if os.path.exists(NAV_FILE):
            with open(NAV_FILE, encoding="utf-8") as fh:
                have = fh.read()
        if have != NAV:
            with open(NAV_FILE, "w", encoding="utf-8") as fh:
                fh.write(NAV)
            changed += 1
    if changed:
        subprocess.run(["omv-mkworkbench", "all"], check=False,
                       stdout=subprocess.DEVNULL if QUIET else None)
    elif not QUIET:
        print("nothing to patch")
    return 0


if __name__ == "__main__":
    sys.exit(main())
