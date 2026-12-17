"""Screenshots for the docs, dark, with demo data (see demo.py).
  ORACLE_HOST=<address> ORACLE_SSH_KEY=<key file> python shots.py <outdir>"""
import os, sys
from playwright.sync_api import sync_playwright
import omvlab, demo
out = sys.argv[1]; os.makedirs(out, exist_ok=True)
br = omvlab.Bridge(); br.scrub = demo.Scrub()
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)
    def session(size, theme=None, **kw):
        c = omvlab.context(b, size, **kw); omvlab.attach(c, br)
        if theme: c.add_init_script("try{localStorage.setItem('fmx.theme', %r)}catch(e){}" % theme)
        pg = c.new_page(); pg.goto(omvlab.BASE + "/#/storage/shared-folders"); pg.wait_for_selector("omv-top-bar", timeout=40000); pg.wait_for_timeout(5000)
        return c, pg
    def go(pg, path, wait=3500): pg.goto(omvlab.BASE + path); pg.wait_for_timeout(wait)
    c, pg = session((1440, 900))
    go(pg, "/#/dashboard", 6000); pg.screenshot(path=os.path.join(out, "dashboard.png")); pg.screenshot(path=os.path.join(out, "dashboard-full.png"), full_page=True)
    go(pg, "/#/storage/shared-folders"); pg.screenshot(path=os.path.join(out, "shared-folders.png"))
    pg.keyboard.press("Control+k"); pg.wait_for_timeout(500); pg.keyboard.type("share"); pg.wait_for_timeout(500); pg.screenshot(path=os.path.join(out, "search.png")); pg.keyboard.press("Escape")
    go(pg, "/#/storage/shared-folders/create"); pg.screenshot(path=os.path.join(out, "form.png")); c.close()
    for t in ("signal", "blood", "neo"):
        c, pg = session((1440, 900), theme=t); go(pg, "/#/dashboard", 6000); pg.screenshot(path=os.path.join(out, "dashboard-%s.png" % t)); c.close()
    c, pg = session("390")
    go(pg, "/#/dashboard", 6000); pg.screenshot(path=os.path.join(out, "phone-dashboard.png"))
    go(pg, "/#/storage/shared-folders"); pg.screenshot(path=os.path.join(out, "phone-shared-folders.png"))
    pg.locator("#oracle-tabs [data-t=menu]").tap(); pg.wait_for_timeout(900); pg.screenshot(path=os.path.join(out, "phone-menu.png")); c.close()
    b.close()
br.close()
