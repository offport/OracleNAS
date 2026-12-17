# Oracle web interface — design review (17 Dec 2026)

Captured from the signed-in interface through the read-only lab (`tests/interface/omvlab.py`),
at 1920x1080, 1366x768 and 390x844. The "Evidence" column names the capture each finding was seen in.

## Findings, most important first

| # | Finding | Evidence | Fix | Views |
|---|---------|----------|-----|-------|
| 1 | Reaching a page takes up to three clicks through an accordion (Services > SMB/CIFS > Shares); the menu's own search is a full-width field that is always open. | 1366-smb | Search that jumps to any page (Ctrl+K, "/", button in the menu and on the phone bar). | all |
| 2 | Menu has no hierarchy: every level looks the same, every entry carries an icon, the active page is a grey slab and its section is not marked. 300 px wide. | 1920-shares | 264 px; sections in small capitals with icon, pages as plain text on a guide line; active page = accent bar; section of the active page lit. | desktop, drawer |
| 3 | The File Explorer, the most used tool, is three levels down. | 1366-smb | "Files" pinned at the top of the menu and on the phone bar. | all |
| 4 | Menu cannot shrink: on a 1366 px screen it takes 22% of the width for good. | 1366-create | Rail mode (icons only, opens on hover), remembered. | desktop |
| 5 | Top bar wastes its width; the breadcrumb takes a second 50 px row; theme chooser sits in prime position; power sits right next to the profile button. | 1920-shares | Breadcrumb moves into the top bar (56 px), theme chooser moves to the menu foot, power is set apart. | all |
| 6 | Tables: box inside a box; path wraps to three lines so four rows fill the screen; status and tags are solid blocks that outshout the data; icon-only tools all look alike, disabled or not. | 1920-shares | Flat table, one line per row with the full value on hover, outlined status marks, tools with clear enabled/disabled/primary/danger states. | desktop |
| 7 | Tables on a phone: columns are crushed, rows are 300 px tall, values are cut. | 390-shares | Each row becomes a card with "label: value" lines; column heads become a row of sort buttons. | phone |
| 8 | Forms: fields run the full width of the screen (a 9-letter workgroup in a 1000 px field), help text reads like content, Cancel and Save look the same. | 1366-smb, 1366-create | Form column of 860 px, boxed fields, quieter help text, Save filled in the accent, Cancel outlined. | all |
| 9 | Section pages are four oversized centred tiles. | 1366-storage | Compact left-aligned entries. | all |
| 10 | Phone: all navigation is behind a small button in the top-left corner, the hardest place to reach. | 390-nav | Bottom bar: Dashboard, Files, Search, Menu. Top bar shows the page name. | phone |

## Principles
1. One line per fact: rows do not wrap; the full value is one hover or tap away.
2. Colour means state. Accent = where you are and the main action. Red = danger. Everything else is ink on dark.
3. Hierarchy by type, not by boxes: fewer borders, capitals for sections.
4. Reach: on a phone the main destinations are at the bottom.
5. Nothing of openmediavault is edited; everything stays an overlay that can be removed.

## Must not break
Every menu page opens; the stock hamburger still opens and closes the menu; phone drawer opens and closes;
table row selection enables the tools; sorting; table search, column chooser and reload; paging;
form fields, selects and check boxes; Save/Cancel; the pending-changes bar; notifications panel;
help, profile and power menus (power menu is never clicked in tests); theme chooser and all seven themes,
light and dark; dashboard panels; login page with Stay signed in; logout.

## Viewports
1920x1080, 1366x768, 390x844 (plus 360x740 for the phone bar). Themes: Graphite dark and light, Signal, Blood, NEO, Windows, Ubuntu, Mac.

## Caveat
Checked through the read-only lab: pages show real data, but nothing is saved in tests.
