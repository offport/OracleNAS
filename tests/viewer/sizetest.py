"""Folder sizes in the File Explorer: shown after the list, in every view, on the start page and on a phone.
Runs against lab.py (python samples.py first)."""
import os, sys
from playwright.sync_api import sync_playwright
import lab
res = []
def ok(n, g, d=""):
    res.append(bool(g)); print("%s  %-70s %s" % ("PASS" if g else "FAIL", n, "" if g else str(d)[:260]), flush=True)
def du(*parts):
    top = os.path.join(lab.SAMPLES, *parts); return sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(top) for f in fs)
def fmt(n):
    u = ["B", "KB", "MB", "GB", "TB"]; i = 0
    while n >= 1024 and i < 4: n /= 1024; i += 1
    return ("%.1f" % n if n < 10 else "%.0f" % n) + " " + u[i] if i else "%d B" % n
ROWS = "() => [...document.querySelectorAll('#items .it')].map(e => ({name: e.querySelector('.nm').textContent.replace('★', ''), r: (e.querySelector('.r') || {}).textContent, sub: (e.querySelector('.sub') || {}).textContent, m: e.querySelector('.msub').textContent}))"
lab.SLOW = 1.2; srv = lab.start(); B = "http://127.0.0.1:8765/fmx-browse.php"
with sync_playwright() as p:
    b = p.chromium.launch(headless=True)
    c = b.new_context(viewport={"width": 1366, "height": 768}, color_scheme="dark"); pg = c.new_page(); errs = []
    pg.on("pageerror", lambda e: errs.append(str(e)[:200])); pg.on("console", lambda m: errs.append(m.text[:200]) if m.type == "error" and "404" not in m.text else None)
    media = lab.uuid_of("Media")
    pg.goto(B + "#%s/root" % media); pg.wait_for_selector("#items .it"); pg.wait_for_timeout(300); r = {x["name"]: x for x in pg.evaluate(ROWS)}
    ok("list is on screen before the sizes; folders show a waiting mark", r["Pictures"]["r"] == "…" and r["Films"]["r"] == "…", r)
    pg.wait_for_timeout(1800); r = {x["name"]: x for x in pg.evaluate(ROWS)}; want = fmt(du("Media", "Pictures"))
    ok("folders get their size in the Size column", r["Pictures"]["r"] == want and r["Films"]["r"] == "0 B" and r["Music"]["r"] == "0 B", [r, want])
    pg.locator("#items .it", has_text="Pictures").locator("input").check(); pg.wait_for_timeout(200)
    ok("status line counts a selected folder with its size", want in pg.locator("#status").inner_text(), pg.locator("#status").inner_text())
    pg.locator("#items .head span", has_text="Size").click(); pg.wait_for_timeout(300); up = [x["name"] for x in pg.evaluate(ROWS)]
    pg.locator("#items .head span", has_text="Size").click(); pg.wait_for_timeout(300); down = [x["name"] for x in pg.evaluate(ROWS)]
    ok("sorting by size orders folders by their size", up[-1] == "Pictures" and down[0] == "Pictures", [up, down])
    pg.locator("#items .head span", has_text="Name").click(); pg.wait_for_timeout(200)
    pg.locator("[data-view=grid]").click(); pg.wait_for_timeout(300); r = {x["name"]: x for x in pg.evaluate(ROWS)}
    ok("tiles: size under the folder name, known sizes shown at once", r["Pictures"]["sub"] == "Folder · " + want, r["Pictures"])
    pg.locator("[data-view=list]").click()
    pg.goto(B + "#%s/%s" % (media, lab.tok("Pictures"))); pg.wait_for_selector("#items .it"); pg.wait_for_timeout(600)
    ok("a folder with files only asks nothing and shows file sizes", all(x["r"] not in ("", "…") for x in pg.evaluate(ROWS)), pg.evaluate(ROWS)[:2])
    pg.goto(B + "#%s/root" % media); pg.wait_for_selector("#items .it"); pg.wait_for_timeout(250); r = {x["name"]: x for x in pg.evaluate(ROWS)}
    ok("coming back: the size known from before is shown without waiting", r["Pictures"]["r"] == want, r["Pictures"])
    pg.goto(B + "#"); pg.wait_for_timeout(300); pg.reload(); pg.wait_for_selector("#items .it"); pg.wait_for_timeout(1.3 * 1000 * 4 + 1500); r = {x["name"]: x for x in pg.evaluate(ROWS)}
    ok("start page: every shared folder shows its total", r["Media"]["r"] == fmt(du("Media")) and r["Documents"]["r"] == fmt(du("Documents")) and r["Backups"]["r"] == fmt(du("Backups")), r)
    pg.screenshot(path=os.path.join(lab.HERE, "shots", "sizes-home.png")) if os.path.isdir(os.path.join(lab.HERE, "shots")) else None
    ok("desktop: no script errors", not errs, errs[:3]); c.close()
    lab.SLOW = 0.3
    c = b.new_context(viewport={"width": 390, "height": 844}, has_touch=True, is_mobile=True, device_scale_factor=2, color_scheme="dark",
                      user_agent="Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1")
    pg = c.new_page(); errs = []; pg.on("pageerror", lambda e: errs.append(str(e)[:200]))
    pg.goto(B + "#%s/root" % media); pg.wait_for_selector("#items .it"); pg.wait_for_timeout(1200); r = {x["name"]: x for x in pg.evaluate(ROWS)}
    ok("phone: folder rows show date and size", r["Pictures"]["m"].endswith(" · " + want) and r["Films"]["m"].endswith(" · 0 B"), r["Pictures"])
    ok("phone: row still fits the screen", pg.evaluate("() => document.documentElement.scrollWidth <= innerWidth"))
    ok("phone: no script errors", not errs, errs[:3]); b.close()
srv.shutdown(); print("\n%d passed, %d failed" % (sum(res), len(res) - sum(res))); sys.exit(0 if all(res) else 1)
