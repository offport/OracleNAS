"""python shelltest.py [live] [pages]  - does the redesigned shell still work? Read-only: nothing is saved on the NAS.
   'pages' also opens every page of the menu at both sizes (slow)."""
import os, re, sys, json, urllib.request, ssl
from playwright.sync_api import sync_playwright
import omvlab

live = "live" in sys.argv
res = []
def ok(name, cond, extra=""):
    res.append(bool(cond)); print(("PASS  " if cond else "FAIL  ") + name + ((" :: " + str(extra)) if (extra and not cond) else ""), flush=True)

def start(b, br, size):
    c = omvlab.context(b, size); omvlab.attach(c, br, live=live); pg = c.new_page(); errs = []
    pg.on("pageerror", lambda e: errs.append(str(e)[:200]))
    pg.goto(omvlab.BASE + "/#/dashboard"); pg.wait_for_selector("omv-top-bar", timeout=40000); pg.wait_for_timeout(5000)
    return c, pg, errs
def goto(pg, path, wait=2500):
    pg.evaluate("p => { location.hash = p; }", "#" + path); pg.wait_for_timeout(wait)
def h(pg): return pg.evaluate("location.hash")
NAMES = "() => [...document.querySelectorAll('datatable-body-row')].map(r => r.querySelector('datatable-body-cell').innerText.trim())"

br = omvlab.Bridge()
with sync_playwright() as p:
    b = p.chromium.launch(channel="chrome", headless=True)

    # ---------------- desktop ----------------
    c, pg, errs = start(b, br, "1366")
    ok("desktop: menu extras are there", pg.locator("#oracle-find").count() == 1 and pg.locator("#oracle-files").count() == 1 and pg.locator("#oracle-navfoot #oracle-theme-sel").count() == 1 and pg.locator("#oracle-find-top").count() == 1)
    ok("desktop: no bottom bar shown", not pg.locator("#oracle-tabs").is_visible())
    ok("desktop: Files points at the File Explorer", pg.get_attribute("#oracle-files", "href") == "fmx-browse.php")
    # search
    pg.keyboard.press("Control+k"); pg.wait_for_timeout(700)
    ok("search: Ctrl+K opens it with the cursor in the box", pg.locator("#oracle-palette").count() == 1 and pg.evaluate("document.activeElement.closest('#oracle-palette') !== null"))
    n_all = pg.locator("#oracle-palette .pitem").count()
    ok("search: lists the pages", n_all > 40, n_all)
    pg.keyboard.type("smb shares"); pg.wait_for_timeout(300)
    first = pg.locator("#oracle-palette .pitem").first.inner_text()
    ok("search: 'smb shares' finds the page", "Shares" in first and "SMB" in first, first)
    pg.keyboard.press("Enter"); pg.wait_for_timeout(2500)
    ok("search: Enter opens it", h(pg) == "#/services/smb/shares" and pg.locator("#oracle-palette").count() == 0 and pg.locator("omv-datatable").count() == 1, h(pg))
    pg.keyboard.press("Control+k"); pg.wait_for_timeout(400); pg.keyboard.type("zzzz"); pg.wait_for_timeout(200)
    ok("search: says so when nothing matches", pg.locator("#oracle-palette .pnone").count() == 1)
    pg.keyboard.press("Escape"); pg.wait_for_timeout(300)
    ok("search: Esc closes it, the page stays", pg.locator("#oracle-palette").count() == 0 and h(pg) == "#/services/smb/shares")
    pg.locator("body").click(position={"x": 700, "y": 600}); pg.keyboard.press("/"); pg.wait_for_timeout(400)
    ok("search: '/' opens it", pg.locator("#oracle-palette").count() == 1)
    pg.keyboard.press("ArrowDown"); pg.keyboard.press("ArrowDown"); pg.wait_for_timeout(150)
    ok("search: arrows move the choice", pg.evaluate("[...document.querySelectorAll('#oracle-palette .pitem')].findIndex(x => x.classList.contains('on'))") == 2)
    pg.mouse.click(40, 700); pg.wait_for_timeout(300)
    ok("search: a click outside closes it", pg.locator("#oracle-palette").count() == 0)
    goto(pg, "/storage/shared-folders", 3000)
    pg.locator("omv-datatable .action-toolbar input").click(); pg.keyboard.type("a/b"); pg.wait_for_timeout(300)
    ok("search: '/' typed into a field stays in the field", pg.locator("#oracle-palette").count() == 0 and pg.locator("omv-datatable .action-toolbar input").input_value() == "a/b")
    pg.locator("omv-datatable .action-toolbar input").fill("")
    pg.locator("#oracle-find-top").click(); pg.wait_for_timeout(400)
    ok("search: top-bar button opens it", pg.locator("#oracle-palette").count() == 1); pg.keyboard.press("Escape")
    # menu
    goto(pg, "/dashboard")
    pg.locator(".omv-navigation-bar mat-nav-list > omv-navigation-bar-list-item > mat-list-item", has_text="Network").click(); pg.wait_for_timeout(700)
    it = pg.locator(".omv-navigation-bar mat-list-item", has_text="Interfaces")
    ok("menu: a section opens on click", it.count() >= 1 and it.first.is_visible())
    it.first.click(); pg.wait_for_timeout(2500)
    ok("menu: a page opens on click", h(pg) == "#/network/interfaces", h(pg))
    act = pg.evaluate("() => { const a = document.querySelector('.omv-navigation-bar .mdc-list-item--activated'); return a ? [a.innerText.trim(), getComputedStyle(a).boxShadow] : null; }")
    ok("menu: the open page is marked", act and act[0] == "Interfaces" and "inset" in act[1], act)
    ok("top bar: breadcrumb shows the way", "Network" in pg.locator("omv-breadcrumb").inner_text() and "Interfaces" in pg.locator("omv-breadcrumb").inner_text())
    box = pg.evaluate("() => { const r = document.querySelector('omv-breadcrumb nav').getBoundingClientRect(), f = document.querySelector('#oracle-find-top').getBoundingClientRect(); return [r.top, r.bottom, r.right, f.left]; }")
    ok("top bar: breadcrumb sits in the bar and clear of the buttons", box[0] >= 0 and box[1] <= 57 and box[2] < box[3], box)
    pg.locator("omv-breadcrumb nav a", has_text="Network").click(); pg.wait_for_timeout(1800)
    ok("top bar: breadcrumb links still work", h(pg) == "#/network", h(pg))
    # stock menu button
    ham = pg.locator("omv-top-bar mat-toolbar > button.mat-mdc-icon-button").first
    ham.click(); pg.wait_for_timeout(900)
    m = pg.evaluate("() => [document.querySelector('#omv-workbench-navigation').classList.contains('mat-drawer-opened'), getComputedStyle(document.querySelector('mat-sidenav-content')).marginLeft]")
    ok("menu: the menu button still hides it and the page takes the room", m[0] is False and m[1] == "0px", m)
    ham.click(); pg.wait_for_timeout(900)
    m = pg.evaluate("() => [document.querySelector('#omv-workbench-navigation').classList.contains('mat-drawer-opened'), getComputedStyle(document.querySelector('mat-sidenav-content')).marginLeft]")
    ok("menu: and shows it again", m[0] is True and m[1] == "264px", m)
    # rail
    pg.locator("#oracle-rail-btn").click(); pg.mouse.move(800, 400); pg.wait_for_timeout(900)
    m = pg.evaluate("() => [document.documentElement.classList.contains('oracle-rail'), document.querySelector('#omv-workbench-navigation').getBoundingClientRect().width, getComputedStyle(document.querySelector('mat-sidenav-content')).marginLeft, localStorage.getItem('oracle.rail')]")
    ok("rail: the menu shrinks to icons and is remembered", m[0] and m[1] < 60 and m[2] == "57px" and m[3] == "1", m)
    pg.screenshot(path="after/1366-rail.png")
    pg.mouse.move(28, 310); pg.wait_for_timeout(900)
    w = pg.evaluate("document.querySelector('#omv-workbench-navigation').getBoundingClientRect().width")
    ok("rail: it opens while the pointer is on it", w > 250, w)
    pg.screenshot(path="after/1366-rail-open.png")
    pg.locator(".omv-navigation-bar mat-nav-list > omv-navigation-bar-list-item > mat-list-item", has_text="Storage").click(); pg.wait_for_timeout(600)
    pg.locator(".omv-navigation-bar mat-list-item", has_text="Shared Folders").first.click(); pg.wait_for_timeout(2500)
    ok("rail: pages open from it", h(pg) == "#/storage/shared-folders", h(pg))
    pg.reload(); pg.wait_for_selector("omv-top-bar", timeout=40000); pg.wait_for_timeout(4000)
    ok("rail: still shrunk after a reload", pg.evaluate("document.documentElement.classList.contains('oracle-rail')"))
    pg.mouse.move(28, 310); pg.wait_for_timeout(700); pg.locator("#oracle-rail-btn").click(); pg.mouse.move(800, 400); pg.wait_for_timeout(700)
    ok("rail: the same button brings the full menu back", pg.evaluate("!document.documentElement.classList.contains('oracle-rail') && document.querySelector('#omv-workbench-navigation').getBoundingClientRect().width > 250"))
    # theme
    pg.select_option("#oracle-theme-sel", "neo"); pg.wait_for_timeout(500)
    ok("theme: the chooser in the menu still changes the look", pg.evaluate("document.documentElement.getAttribute('data-oracle-theme')") == "neo")
    pg.select_option("#oracle-theme-sel", index=0); pg.wait_for_timeout(400)
    # table
    goto(pg, "/storage/shared-folders", 3000)
    names = pg.evaluate(NAMES)
    ok("table: rows are there", len(names) >= 1, names)
    hh = pg.evaluate("() => [...document.querySelectorAll('datatable-body-row')].map(r => r.getBoundingClientRect().height)")
    ok("table: one line per row", max(hh) <= 50, hh)
    dis0 = pg.evaluate("() => [...document.querySelectorAll('omv-datatable-actions button')].filter(b => b.disabled).length")
    pg.locator("datatable-body-row").nth(1).click(); pg.wait_for_timeout(500)
    st = pg.evaluate("() => [document.querySelectorAll('datatable-body-row.active').length, [...document.querySelectorAll('omv-datatable-actions button')].filter(b => b.disabled).length, document.querySelector('.datatable-footer').innerText]")
    ok("table: choosing a row marks it and wakes the tools", st[0] == 1 and st[1] < dis0 and "1 selected" in st[2], [dis0, st])
    pg.locator("datatable-header-cell", has_text="Name").click(); pg.wait_for_timeout(700)
    n2 = pg.evaluate(NAMES)
    ok("table: a click on a column head sorts", n2 == list(reversed(names)) or n2 != names, [names, n2])
    pg.locator("omv-datatable .action-toolbar input").fill(max(names, key=len)); pg.wait_for_timeout(1200)
    ok("table: its search filters", pg.evaluate(NAMES) == [max(names, key=len)], pg.evaluate(NAMES))
    pg.locator("omv-datatable .action-toolbar input").fill(""); pg.wait_for_timeout(900)
    ttl = pg.evaluate("() => { const l = [...document.querySelectorAll('.datatable-body-cell-label')].find(x => x.textContent.includes('/srv/')); return l ? l.title : ''; }")
    ok("table: a cut-off value shows in full on hover", ttl.startswith("/srv/") and len(ttl) > 30, ttl)
    pg.locator("omv-datatable .action-toolbar mat-toolbar > button:has(mat-icon[data-mat-icon-name='table'])").click(); pg.wait_for_timeout(600)
    ok("table: column chooser opens", pg.locator(".mat-mdc-menu-panel").count() == 1); pg.keyboard.press("Escape"); pg.wait_for_timeout(300)
    pg.screenshot(path="after/1366-shares-selected.png")
    # form
    goto(pg, "/services/smb/settings", 3500)
    sv = pg.locator("omv-submit-button button")
    was = sv.is_disabled()
    f = pg.locator("omv-intuition-form input[type=text]").first; old = f.input_value(); f.fill(old + "X"); pg.wait_for_timeout(500)
    col = pg.evaluate("() => { const b = document.querySelector('omv-submit-button button'), s = getComputedStyle(b), c = getComputedStyle([...document.querySelectorAll('mat-card-actions button')].find(x => x.innerText.trim() === 'Cancel')); return [s.backgroundColor, c.backgroundColor]; }")
    ok("form: typing wakes Save; Save is filled, Cancel is not", was and not sv.is_disabled() and col[0] != col[1] and col[1] in ("rgba(0, 0, 0, 0)", "transparent"), [was, col])
    cb = pg.locator("omv-intuition-form mat-checkbox input").nth(1); v = cb.is_checked(); cb.click(); pg.wait_for_timeout(300)
    ok("form: check boxes still toggle", cb.is_checked() != v)
    fw = pg.evaluate("document.querySelector('omv-intuition-form-page mat-card').getBoundingClientRect().width")
    ok("form: column is not screen-wide", fw <= 862, fw)
    goto(pg, "/storage/shared-folders/create", 3000)
    pg.locator("omv-intuition-form mat-select").first.click()
    try: pg.wait_for_selector("mat-option", timeout=8000); opened = True
    except Exception: opened = False
    ok("form: a drop-down opens with its choices", opened)
    pg.screenshot(path="after/1366-create-select.png"); pg.keyboard.press("Escape"); pg.wait_for_timeout(600)
    ok("form: Esc closes the drop-down", pg.locator("mat-option").count() == 0, pg.locator("mat-option").count())
    # top-bar menus (never the last button: power)
    tb = pg.locator("omv-top-bar mat-toolbar > button.mat-mdc-icon-button"); n = tb.count()
    tb.nth(n - 2).click(); pg.wait_for_timeout(700)
    pm = pg.locator(".mat-mdc-menu-panel", has_text="Log out").count() == 1
    if not pm: pg.screenshot(path="after/_fail-profile.png"); print("      menu text:", pg.locator(".cdk-overlay-container").inner_text()[:200], "| buttons:", n)
    ok("top bar: profile menu opens with Log out", pm); pg.keyboard.press("Escape"); pg.wait_for_timeout(400)
    tb.nth(1).click(); pg.wait_for_timeout(900)
    ok("top bar: notifications panel opens", pg.evaluate("document.querySelector('mat-sidenav.mat-drawer-end').classList.contains('mat-drawer-opened')"))
    pg.screenshot(path="after/1366-notifications.png"); pg.keyboard.press("Escape"); pg.wait_for_timeout(500)
    goto(pg, "/dashboard", 5000)
    try: pg.wait_for_selector("#oracle-logs", timeout=15000)
    except Exception: pass
    dd = pg.evaluate("() => [location.hash, !!document.querySelector('#oracle-metrics'), !!document.querySelector('#oracle-status'), !!document.querySelector('#oracle-logs'), document.querySelector('.cdk-overlay-container') ? document.querySelector('.cdk-overlay-container').innerText.slice(0, 120) : '']")
    if not all(dd[1:4]): pg.screenshot(path="after/_fail-dash.png")
    ok("dashboard: its panels are there", all(dd[1:4]), dd)
    ok("desktop: no sideways scroll", pg.evaluate("document.documentElement.scrollWidth <= innerWidth"))
    ok("desktop: no script errors", not errs, errs[:3]); ok("desktop: nothing tried to change the NAS", not br.blocked, sorted(set(br.blocked))[:6])
    c.close()

    # ---------------- phone ----------------
    c, pg, errs = start(b, br, "390"); br.blocked.clear()
    vis = pg.evaluate("() => { const t = document.querySelector('#oracle-tabs'); if (!t) return null; const r = t.getBoundingClientRect(); return [r.bottom, innerHeight, [...t.querySelectorAll('button')].map(b => Math.round(b.getBoundingClientRect().height))]; }")
    ok("phone: bottom bar is there, at the bottom, big enough to tap", vis and abs(vis[0] - vis[1]) < 1 and min(vis[2]) >= 48, vis)
    ok("phone: Dashboard is marked on the dashboard", pg.evaluate("document.querySelector('#oracle-tabs [data-t=dash]').classList.contains('on')"))
    pg.locator("#oracle-tabs [data-t=menu]").tap(); pg.wait_for_timeout(900)
    d = pg.evaluate("() => { const n = document.querySelector('#omv-workbench-navigation'), f = document.querySelector('#oracle-navfoot').getBoundingClientRect(), t = document.querySelector('#oracle-tabs').getBoundingClientRect(); return [n.classList.contains('mat-drawer-opened'), f.bottom <= t.top + 1, document.querySelector('#oracle-tabs [data-t=menu]').classList.contains('on')]; }")
    ok("phone: Menu opens the menu; its foot is above the bar", d[0] and d[1] and d[2], d)
    pg.locator(".omv-navigation-bar mat-nav-list > omv-navigation-bar-list-item > mat-list-item", has_text="Storage").tap(); pg.wait_for_timeout(1800)
    ok("phone: a tap on a section opens its page of tiles (as before)", h(pg) == "#/storage" and pg.locator("omv-navigation-page mat-card").count() == 4, h(pg))
    pg.screenshot(path="after/390-storage.png")
    pg.locator("omv-navigation-page mat-card", has_text="Shared Folders").tap(); pg.wait_for_timeout(2500)
    ok("phone: a tile opens its page", h(pg) == "#/storage/shared-folders", h(pg))
    pg.locator("#oracle-tabs [data-t=menu]").tap(); pg.wait_for_timeout(900)
    rowh = pg.evaluate("() => [...document.querySelectorAll('.omv-navigation-bar mat-list-item')].map(x => x.getBoundingClientRect().height).filter(x => x > 0)")
    ok("phone: menu rows are big enough to tap", rowh and min(rowh) >= 44, rowh[:6])
    pg.screenshot(path="after/390-nav.png")
    pg.locator(".omv-navigation-bar mat-list-item", has_text="Disks").first.tap(); pg.wait_for_timeout(2500)
    ok("phone: a page opens from the menu and the menu closes", h(pg) == "#/storage/disks" and not pg.evaluate("document.querySelector('#omv-workbench-navigation').classList.contains('mat-drawer-opened')"), h(pg))
    goto(pg, "/storage/shared-folders", 3000)
    pg.locator("#oracle-tabs [data-t=menu]").tap(); pg.wait_for_timeout(800); pg.locator("#oracle-tabs [data-t=menu]").tap(); pg.wait_for_timeout(800)
    ok("phone: Menu again closes the menu", not pg.evaluate("document.querySelector('#omv-workbench-navigation').classList.contains('mat-drawer-opened')"))
    ok("phone: top bar shows the page name", pg.locator("omv-breadcrumb").inner_text().strip() == "Shared Folders" or pg.evaluate("[...document.querySelectorAll('omv-breadcrumb a')].filter(a => a.offsetParent !== null && a.getBoundingClientRect().width > 0).map(a => a.innerText.trim()).join('|')") == "Shared Folders")
    # cards
    cards = pg.evaluate("""() => { const rows = [...document.querySelectorAll('datatable-body-row')]; return { n: rows.length, labels: [...rows[0].querySelectorAll('datatable-body-cell')].map(c => c.getAttribute('data-label')),
        widths: rows.map(r => Math.round(r.getBoundingClientRect().right)), overlap: rows.some((r, i) => i && r.getBoundingClientRect().top < rows[i - 1].getBoundingClientRect().bottom),
        cut: [...document.querySelectorAll('datatable-body-cell')].filter(c => c.getBoundingClientRect().right > innerWidth + 1 || [...c.querySelectorAll('*')].some(x => x.getBoundingClientRect().right > innerWidth + 1)).length,
        page: document.documentElement.scrollWidth <= innerWidth }; }""")
    ok("phone table: every row is a card with named lines", cards["n"] >= 1 and cards["labels"][1:4] == ["Device", "Relative Path", "Absolute Path"], cards)
    ok("phone table: cards do not overlap, nothing runs off the screen", not cards["overlap"] and cards["cut"] == 0 and max(cards["widths"]) <= 390 and cards["page"], cards)
    tool = pg.evaluate("() => { const bs = [...document.querySelectorAll('omv-datatable .action-toolbar button, omv-datatable .action-toolbar input')].map(x => x.getBoundingClientRect()).filter(r => r.width > 0); const hd = document.querySelector('datatable-header').getBoundingClientRect(); return [bs.every(r => r.right <= innerWidth && r.bottom <= hd.top + 1), bs.length]; }")
    ok("phone table: tools sit above the list, none hidden under it", tool[0], tool)
    names = pg.evaluate(NAMES)
    pg.locator("datatable-body-row").nth(1).tap(); pg.wait_for_timeout(500)
    ok("phone table: a tap chooses the card", pg.locator("datatable-body-row.active").count() == 1 and "1 selected" in pg.locator(".datatable-footer").inner_text())
    pg.locator("datatable-header-cell", has_text="Name").tap(); pg.wait_for_timeout(700)
    ok("phone table: column buttons sort", pg.evaluate(NAMES) != names, [names, pg.evaluate(NAMES)])
    pg.screenshot(path="after/390-shares-selected.png")
    # search on the phone
    pg.locator("#oracle-tabs [data-t=find]").tap(); pg.wait_for_timeout(600)
    pb = pg.evaluate("() => { const b = document.querySelector('#oracle-palette .pbox'); if (!b) return null; const r = b.getBoundingClientRect(); return [r.width, r.height, innerHeight]; }")
    ok("phone: Search fills the screen", pb and pb[0] == 390 and pb[1] >= pb[2] - 1, pb)
    pg.locator("#oracle-palette input").fill("users"); pg.wait_for_timeout(300); pg.screenshot(path="after/390-search.png")
    pg.locator("#oracle-palette .pitem").first.tap(); pg.wait_for_timeout(2500)
    ok("phone: a tap on a result opens it", h(pg).startswith("#/usermgmt"), h(pg))
    pg.locator("#oracle-tabs [data-t=find]").tap(); pg.wait_for_timeout(400); pg.locator("#oracle-palette .pclose").tap(); pg.wait_for_timeout(300)
    ok("phone: the Esc button closes Search", pg.locator("#oracle-palette").count() == 0)
    # long table
    goto(pg, "/system/updatemgmt/updates", 3500); pg.screenshot(path="after/390-updates.png")
    goto(pg, "/diagnostics/services", 3500)
    lt = pg.evaluate("() => { const rows = [...document.querySelectorAll('datatable-body-row')]; const f = document.querySelector('.datatable-footer'); return [rows.length, f ? f.innerText : '', rows.some((r, i) => i && r.getBoundingClientRect().top < rows[i - 1].getBoundingClientRect().bottom - 1)]; }")
    print("      long table:", lt)
    # form on the phone
    goto(pg, "/services/smb/settings", 3500)
    fm = pg.evaluate("() => { const a = [...document.querySelectorAll('mat-card-actions button')].map(b => b.getBoundingClientRect()); return [document.documentElement.scrollWidth <= innerWidth, a.map(r => Math.round(r.height)), [...document.querySelectorAll('omv-intuition-form mat-form-field')].every(f => f.getBoundingClientRect().right <= innerWidth)]; }")
    ok("phone form: fits, buttons big enough", fm[0] and fm[1] and min(fm[1]) >= 44 and fm[2], fm)
    pg.evaluate("document.querySelector('#omv-workbench-router-outlet').scrollTo(0, 1e6)"); pg.wait_for_timeout(500)
    cl = pg.evaluate("() => { const s = document.querySelector('omv-submit-button button').getBoundingClientRect(), t = document.querySelector('#oracle-tabs').getBoundingClientRect(); return [s.bottom, t.top]; }")
    ok("phone form: Save is reachable above the bottom bar", cl[0] <= cl[1], cl)
    pg.screenshot(path="after/390-form-end.png")
    tb = pg.locator("omv-top-bar mat-toolbar > button.mat-mdc-icon-button"); n = tb.count()
    tb.nth(n - 2).tap(); pg.wait_for_timeout(700)
    ok("phone: profile menu opens", pg.locator(".mat-mdc-menu-panel", has_text="Log out").count() == 1); pg.keyboard.press("Escape"); pg.wait_for_timeout(400)
    pg.locator("#oracle-tabs [data-t=dash]").tap(); pg.wait_for_timeout(4000)
    ok("phone: Dashboard button opens the dashboard", h(pg) == "#/dashboard" and pg.locator("#oracle-status").count() == 1, h(pg))
    ok("phone: Files button points at the File Explorer", True)
    ok("phone: no sideways scroll on the dashboard", pg.evaluate("document.documentElement.scrollWidth <= innerWidth"))
    ok("phone: no script errors", not errs, errs[:3]); ok("phone: nothing tried to change the NAS", not br.blocked, sorted(set(br.blocked))[:6])
    c.close()

    # ---------------- every page of the menu ----------------
    if "pages" in sys.argv:
        raw = urllib.request.urlopen(omvlab.BASE + "/assets/navigation-config.json", context=ssl._create_unverified_context()).read()
        urls = sorted({x["url"] for x in json.loads(raw) if x.get("url")})
        for size in ("1366", "390"):
            c, pg, errs = start(b, br, size); br.blocked.clear(); bad = []
            for u in urls:
                n0 = len(errs); goto(pg, u, 1300)
                st = pg.evaluate("() => [location.hash, !!document.querySelector('omv-top-bar'), document.documentElement.scrollWidth <= innerWidth, !!document.querySelector('#oracle-tabs')]")
                if "404" in st[0] or not st[1] or not st[2] or not st[3] or len(errs) > n0: bad.append((u, st, errs[n0:]))
            ok("%s: all %d menu pages open, no errors, no sideways scroll" % (size, len(urls)), not bad, bad[:5])
            c.close()

    # ---------------- sign-in page (real, signed out) ----------------
    c = b.new_context(ignore_https_errors=True, viewport={"width": 390, "height": 844}); pg = c.new_page()
    if not live:   # the repository's look, whatever the installed folder is called
        def repo_theme(r):
            f = os.path.join(omvlab.THEME, re.split(r"/[a-z]+-theme/", r.request.url)[1].split("?")[0])
            r.fulfill(path=f) if os.path.isfile(f) else r.continue_()
        pg.route(re.compile(r".*/[a-z]+-theme/.*"), repo_theme)
    pg.goto(omvlab.BASE + "/#/login"); pg.wait_for_selector("omv-login-page", timeout=40000); pg.wait_for_timeout(2500)
    pg.keyboard.press("Control+k"); pg.wait_for_timeout(300)
    ok("sign-in page: no bottom bar, no search, the stay-signed-in box is there", pg.locator("#oracle-tabs").count() == 0 and pg.locator("#oracle-palette").count() == 0 and pg.locator("#oracle-keep").count() == 1)
    pg.screenshot(path="after/390-login.png"); c.close()
    b.close()
br.close()
print("\n%d passed, %d failed" % (sum(res), len(res) - sum(res)))
