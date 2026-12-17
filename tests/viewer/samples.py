"""Make the demo shared folders in samples/: made-up files only, nothing from a real NAS.
Documents has a 14-page PDF (one page on its side, a picture, two scripts), a wide two-sheet workbook, a CSV and a long text."""
import os, struct, zlib, base64
from playwright.sync_api import sync_playwright
import openpyxl
HERE = os.path.dirname(os.path.abspath(__file__)); S = os.path.join(HERE, "samples")
def put(rel, data, mode="wb"):
    f = os.path.join(S, rel); os.makedirs(os.path.dirname(f), exist_ok=True); open(f, mode).write(data)
def png(w, h, top, bottom):
    rows = []
    for y in range(h):
        k = y / max(1, h - 1); rgb = bytes(int(top[i] + (bottom[i] - top[i]) * k) for i in range(3)); rows.append(b"\x00" + rgb * w)
    ch = lambda k, d: struct.pack(">I", len(d)) + k + d + struct.pack(">I", zlib.crc32(k + d) & 0xffffffff)
    return b"\x89PNG\r\n\x1a\n" + ch(b"IHDR", struct.pack(">IIBBBBB", w, h, 8, 2, 0, 0, 0)) + ch(b"IDAT", zlib.compress(b"".join(rows))) + ch(b"IEND", b"")
for name, a, b in (("Harbour", (20, 60, 120), (230, 170, 90)), ("Sunset", (250, 120, 50), (60, 20, 80)), ("Valley", (120, 190, 230), (40, 110, 60)), ("Winter road", (200, 215, 230), (90, 100, 120))):
    put("Media/Pictures/%s.png" % name, png(640, 420, a, b))
for d in ("Media/Films", "Media/Music", "Documents/Invoices", "Documents/Manuals", "Backups/Laptop", "Backups/Desktop", "Public/Inbox"): os.makedirs(os.path.join(S, d), exist_ok=True)
pic = "data:image/png;base64," + base64.b64encode(png(300, 120, (30, 160, 90), (20, 90, 140))).decode()
html = "<style>@page{size:A4;margin:18mm} @page wide{size:A4 landscape} .wide{page:wide} section{break-after:page;font:14px Georgia,serif} h1{font:700 30px Arial}</style>"
for i in range(1, 15):
    html += "<section%s><h1>Annual report, part %d</h1><p>%s</p><img src='%s'><p>مرحبا بالعالم — نص عربي للتجربة</p></section>" % (" class=wide" if i == 5 else "", i, ("The quick brown fox jumps over the lazy dog. " * 40), pic)
with sync_playwright() as p:
    b = p.chromium.launch(headless=True); pg = b.new_page(); pg.set_content(html)
    os.makedirs(os.path.join(S, "Documents"), exist_ok=True); pg.pdf(path=os.path.join(S, "Documents", "Annual report.pdf"), prefer_css_page_size=True); b.close()
wb = openpyxl.Workbook(); ws = wb.active; ws.title = "Budget"
ws.append(["Item"] + ["Month %d" % m for m in range(1, 40)])
for r in range(1, 300): ws.append(["Row %d with a fairly long label that is cut in the cell" % r if r == 3 else "Row %d" % r] + [r * m for m in range(1, 40)])
w2 = wb.create_sheet("Notes"); w2.append(["Note", "Value"]); w2.append(["second sheet", 42])
wb.save(os.path.join(S, "Documents", "Budget.xlsx"))
put("Documents/Price list.csv", "name," + ",".join("col%d" % c for c in range(30)) + "\n" + "\n".join("r%d," % r + ",".join(str(r * c) for c in range(30)) for r in range(200)), "w")
put("Documents/Release notes.txt", "\n".join("line %d of the long text" % n for n in range(1500)), "w")
for n in range(1, 7): put("Documents/Invoices/Invoice %03d.txt" % n, ("Invoice %d\n" % n + "item, amount\n" * 400 * n), "w")
for n, size in (("Router", 180), ("Printer", 420), ("Camera", 950)): put("Documents/Manuals/%s manual.txt" % n, "page of the manual\n" * size * 40, "w")
put("Backups/Laptop/backup-week-1.bin", bytes(3_500_000)); put("Backups/Desktop/backup-week-1.bin", bytes(9_200_000))
put("Public/Welcome.md", "# Welcome\n\nDrop files into **Inbox** to share them.\n", "w")
print("made", sum(len(f) for _, _, f in os.walk(S)), "files in", S)
