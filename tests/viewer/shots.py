"""Screenshots of the File Explorer and its viewer for the docs: dark, made-up files from samples/.
  python samples.py && python shots.py <outdir>"""
import os, sys
from playwright.sync_api import sync_playwright
import lab
out = sys.argv[1]; os.makedirs(out, exist_ok=True); srv = lab.start(); B = "http://127.0.0.1:8765/"
UA = "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1"
with sync_playwright() as p:
    b = p.chromium.launch(headless=True)
    c = b.new_context(viewport={"width": 1440, "height": 900}, color_scheme="dark"); pg = c.new_page()
    pg.goto(B + "fmx-browse.php"); pg.wait_for_timeout(1500); pg.screenshot(path=os.path.join(out, "explorer-home.png"))
    pg.goto(B + "fmx-browse.php#%s/root" % lab.uuid_of("Documents")); pg.wait_for_timeout(1500); pg.screenshot(path=os.path.join(out, "explorer.png"))
    pg.goto(lab.url("Documents", "Budget.xlsx")); pg.wait_for_selector(".doc.grid table"); pg.locator(".doc table tr").nth(4).locator("td").nth(1).click(); pg.screenshot(path=os.path.join(out, "viewer-sheet.png")); c.close()
    c = b.new_context(viewport={"width": 390, "height": 844}, has_touch=True, is_mobile=True, user_agent=UA, device_scale_factor=2, color_scheme="dark"); pg = c.new_page()
    pg.goto(B + "fmx-browse.php#%s/root" % lab.uuid_of("Documents")); pg.wait_for_timeout(1500); pg.screenshot(path=os.path.join(out, "phone-explorer.png"))
    pg.goto(lab.url("Documents", "Annual report.pdf", True)); v = pg.frames[1]; v.wait_for_selector(".pdf .pg canvas"); pg.wait_for_timeout(1500); pg.screenshot(path=os.path.join(out, "phone-pdf.png"))
    pg.goto(lab.url("Documents", "Budget.xlsx", True)); v = pg.frames[1]; v.wait_for_selector(".doc.grid table"); v.locator(".doc table tr").nth(4).locator("td").nth(1).tap(); pg.wait_for_timeout(400); pg.screenshot(path=os.path.join(out, "phone-sheet.png"))
    b.close()
srv.shutdown()
