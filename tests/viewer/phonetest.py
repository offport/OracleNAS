"""Phone check of the file viewer: PDF pages, spreadsheet, table, text; in Chrome and in WebKit (Safari's engine), opened directly and inside the Explorer's frame.
Runs against lab.py, so no NAS is needed. First: python samples.py
Usage: python phonetest.py [chromium|webkit]"""
import os, sys
from playwright.sync_api import sync_playwright
import lab
HERE = os.path.dirname(os.path.abspath(__file__)); SHOTS = os.path.join(HERE, "shots"); os.makedirs(SHOTS, exist_ok=True)
ENG = [a for a in sys.argv[1:] if a in ("chromium", "webkit")] or ["chromium", "webkit"]
UA = "Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1"
res = []
def ok(n, g, d=""):
    res.append(bool(g)); print("%s  %-74s %s" % ("PASS" if g else "FAIL", n, "" if g and len(str(d)) > 120 else str(d)[:260]), flush=True)
FIRE = """const fire = (e, type, now, changed) => { let ev; try { const mk = p => new Touch({identifier: p.id, target: e, clientX: p.x, clientY: p.y});
    ev = new TouchEvent(type, {bubbles: true, cancelable: true, touches: now.map(mk), changedTouches: changed.map(mk)}); }
  catch (x) { const mk = p => ({identifier: p.id, target: e, clientX: p.x, clientY: p.y}); ev = new Event(type, {bubbles: true, cancelable: true}); ev.touches = now.map(mk); ev.changedTouches = changed.map(mk); }
  e.dispatchEvent(ev); };"""
SWIPE = """([sel, dx, dy]) => { """ + FIRE + """ const e = document.querySelector(sel), r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + r.height / 2;
  const a = [{id: 1, x: x, y: y}], b = [{id: 1, x: x + dx, y: y + dy}];
  fire(e, 'touchstart', a, a); fire(e, 'touchmove', b, b); fire(e, 'touchend', [], b); }"""
PINCH = """([d0, d1]) => { """ + FIRE + """ const e = window.__fmxPdf.box, r = e.getBoundingClientRect(), x = r.left + r.width / 2, y = r.top + 200;
  const two = d => [{id: 1, x: x - d / 2, y: y}, {id: 2, x: x + d / 2, y: y}];
  fire(e, 'touchstart', two(d0), two(d0)); fire(e, 'touchmove', two((d0 + d1) / 2), two((d0 + d1) / 2)); fire(e, 'touchmove', two(d1), two(d1)); fire(e, 'touchend', [], two(d1)); }"""
INK = """(n) => { const c = document.querySelector('.pg[data-page="' + n + '"] canvas'); if (!c) return -1; const w = Math.min(c.width, 500), h = Math.min(c.height, 500);
  const d = c.getContext('2d').getImageData(0, 0, w, h).data; let k = 0; for (let i = 0; i < d.length; i += 4) if (d[i] < 200 || d[i+1] < 200 || d[i+2] < 200) k++; return k; }"""
PDFS = """() => { const b = document.querySelector('.pdf'); if (!b) return null; const pg = [...b.querySelectorAll('.pg')];
  return {pages: pg.length, drawn: pg.filter(p => p.querySelector('canvas')).map(p => +p.dataset.page), w: pg[0].offsetWidth, cw: Math.max(0, ...pg.map(p => (p.querySelector('canvas') || {}).width || 0)),
    sh: b.scrollHeight, ch: b.clientHeight, sw: b.scrollWidth, cl: b.clientWidth, top: b.scrollTop, left: b.scrollLeft, no: document.getElementById('pgNo').value, of: document.getElementById('pgOf').textContent,
    tools: !document.getElementById('tools').hidden, frames: document.querySelectorAll('#stage iframe').length, zoom: window.__fmxPdf.zoom(), bad: b.querySelectorAll('.bad').length,
    p5: [pg[4].offsetWidth, pg[4].offsetHeight], fits: document.documentElement.scrollWidth <= innerWidth, name: document.getElementById('name').textContent} }"""
def drag(cdp, pg, x, y, dx, dy):
    """A real finger drag: touch down, move in steps, lift. The browser turns it into scrolling."""
    pt = lambda px, py: [{"x": px, "y": py, "id": 1}]
    cdp.send("Input.dispatchTouchEvent", {"type": "touchStart", "touchPoints": pt(x, y)})
    for i in range(1, 13):
        cdp.send("Input.dispatchTouchEvent", {"type": "touchMove", "touchPoints": pt(x + dx * i / 12, y + dy * i / 12)}); pg.wait_for_timeout(16)
    cdp.send("Input.dispatchTouchEvent", {"type": "touchEnd", "touchPoints": []}); pg.wait_for_timeout(1200)
srv = lab.start()
with sync_playwright() as p:
    for eng in ENG:
        b = (p.chromium.launch(headless=True) if eng == "chromium" else p.webkit.launch(headless=True))
        for framed in (False, True):
            tag = "%s%s" % (eng, " in frame" if framed else "")
            c = b.new_context(viewport={"width": 390, "height": 844}, has_touch=True, is_mobile=True, user_agent=UA, device_scale_factor=3, color_scheme="dark")
            pg = c.new_page(); errs = []
            pg.on("pageerror", lambda e: errs.append("ERR " + str(e)[:200]))
            pg.on("console", lambda m: errs.append("CON " + m.text[:200]) if (m.type == "error" and "404" not in m.text) or "Content Security" in m.text else None)
            pg.on("response", lambda r: errs.append("404 " + r.url) if r.status >= 400 and "favicon" not in r.url and "oracle-theme/icon" not in r.url else None)
            def view():
                return pg.frames[1] if framed else pg
            def openf(name):
                pg.goto(lab.url("Media" if name.endswith(".png") else "Documents", ("Pictures/" if name.endswith(".png") else "") + name, framed)); pg.wait_for_timeout(600)
                return view()
            shot = lambda n: pg.screenshot(path=os.path.join(SHOTS, "%s-%s%s.png" % (eng, n, "-frame" if framed else "")))
            # ---------- PDF ----------
            v = openf("Annual report.pdf"); v.wait_for_selector(".pdf .pg canvas", timeout=20000); v.wait_for_timeout(1200); s = v.evaluate(PDFS)
            ok(tag + ": PDF drawn as pages, not in the browser frame", s and s["pages"] == 14 and s["frames"] == 0 and s["tools"] and s["of"] == "of 14" and s["no"] == "1", s)
            ok(tag + ": first page has content, fits the width, sharp", v.evaluate(INK, 1) > 500 and 340 <= s["w"] <= 390 and s["cw"] >= 2 * s["w"] and s["fits"], [v.evaluate(INK, 1), s["w"], s["cw"]])
            ok(tag + ": the document is longer than the screen and can scroll", s["sh"] > 5 * s["ch"] and len(s["drawn"]) <= 8, [s["sh"], s["ch"], s["drawn"]])
            shot("pdf-top")
            if eng == "chromium":
                cdp = c.new_cdp_session(pg)
                drag(cdp, pg, 195, 650, 0, -500); drag(cdp, pg, 195, 650, 0, -500); drag(cdp, pg, 195, 650, 0, -500)
                t = v.evaluate(PDFS); ok(tag + ": a real finger drag scrolls the pages", t["top"] > 1000 and int(t["no"]) >= 2 and t["name"] == "Annual report.pdf", [t["top"], t["no"]])
            v.evaluate("() => { const b = document.querySelector('.pdf'); b.scrollTop = b.querySelector('.pg[data-page=\"9\"]').offsetTop + 40; }"); v.wait_for_timeout(1500); t = v.evaluate(PDFS)
            ok(tag + ": page number follows, later pages are drawn, far ones let go", t["no"] == "9" and 9 in t["drawn"] and 1 not in t["drawn"] and len(t["drawn"]) <= 8 and v.evaluate(INK, 9) > 500 and t["bad"] == 0, [t["no"], t["drawn"], t["bad"]])
            ok(tag + ": the page lying on its side keeps its shape", t["p5"][0] > t["p5"][1] or 5 not in t["drawn"], t["p5"])
            v.evaluate("() => { const b = document.querySelector('.pdf'); b.scrollTop = b.querySelector('.pg[data-page=\"5\"]').offsetTop; }"); v.wait_for_timeout(1500); t = v.evaluate(PDFS)
            ok(tag + ": landscape page 5 is wider than tall once drawn", t["p5"][0] > t["p5"][1] and 5 in t["drawn"], t["p5"]); shot("pdf-landscape")
            v.locator("#pgNo").fill("12"); v.locator("#pgNo").press("Enter"); v.wait_for_timeout(1500); t = v.evaluate(PDFS)
            ok(tag + ": typing a page number goes there", t["no"] == "12" and 12 in t["drawn"] and v.evaluate(INK, 12) > 500, [t["no"], t["drawn"]])
            v.locator("#zIn").tap(); v.locator("#zIn").tap(); v.wait_for_timeout(1500); z = v.evaluate(PDFS)
            ok(tag + ": + zooms in, page gets wider than the screen and scrolls sideways, redrawn sharper", abs(z["zoom"] - 1.96) < 0.02 and z["w"] > 1.9 * s["w"] and z["sw"] > z["cl"] + 200 and z["cw"] > s["cw"] and z["no"] == "12" and z["fits"], [z["zoom"], z["w"], z["sw"], z["cl"], z["cw"], z["no"]])
            shot("pdf-zoom")
            v.evaluate(SWIPE, [".pdf .pg[data-page='12']", -220, 5]); v.wait_for_timeout(500)
            ok(tag + ": a sideways swipe on a PDF does not jump to another file", v.evaluate(PDFS)["name"] == "Annual report.pdf")
            v.locator("#zFit").tap(); v.wait_for_timeout(1200); z = v.evaluate(PDFS)
            ok(tag + ": Fit goes back to the whole page", abs(z["zoom"] - 1) < 0.01 and z["w"] == s["w"] and z["sw"] <= z["cl"] and z["no"] == "12", [z["zoom"], z["w"], z["no"]])
            try:
                v.evaluate(PINCH, [100, 250]); v.wait_for_timeout(1200); z = v.evaluate(PDFS)
                ok(tag + ": two fingers apart zoom in", abs(z["zoom"] - 2.5) < 0.05 and z["sw"] > z["cl"], [z["zoom"], z["sw"]])
                v.evaluate(PINCH, [250, 60]); v.wait_for_timeout(600); z = v.evaluate(PDFS)
                ok(tag + ": two fingers together zoom out, not below the whole page", abs(z["zoom"] - 1) < 0.01, z["zoom"])
            except Exception as e:
                ok(tag + ": two-finger zoom (synthetic touch)", False, str(e)[:200])
            v.locator("#next").tap(); v.wait_for_timeout(1500)
            ok(tag + ": next file leaves the PDF cleanly", v.locator("#name").inner_text() == "Budget.xlsx" and v.locator("#tools").is_hidden() and v.locator(".pdf").count() == 0)
            # ---------- workbook ----------
            v.wait_for_selector(".doc.grid table"); X = """() => { const d = document.querySelector('.doc'), t = d.querySelector('table'), r = d.getBoundingClientRect(), row = t.rows[30], h = t.rows[0];
              return {sw: d.scrollWidth, cw: d.clientWidth, sh: d.scrollHeight, ch: d.clientHeight, left: d.scrollLeft, top: d.scrollTop, numLeft: Math.round(row.cells[0].getBoundingClientRect().left - r.left),
                headTop: Math.round(h.cells[5].getBoundingClientRect().top - r.top), cornerLeft: Math.round(h.cells[0].getBoundingClientRect().left - r.left), name: document.getElementById('name').textContent,
                fits: document.documentElement.scrollWidth <= innerWidth, side: [...document.querySelectorAll('.side')].filter(e => e.offsetWidth).length,
                bar: document.getElementById('cellbar').hidden ? null : [document.getElementById('cellRef').textContent, document.getElementById('cellVal').textContent],
                tabs: [...document.querySelectorAll('#sheets button')].map(b => b.textContent + (b.classList.contains('on') ? '*' : '')), rows: t.rows.length} }"""
            x = v.evaluate(X)
            ok(tag + ": sheet is wider and longer than the screen, page itself does not move", x["sw"] > x["cw"] + 1000 and x["sh"] > x["ch"] + 1000 and x["fits"] and x["rows"] == 301, x)
            ok(tag + ": side arrows are off the sheet, sheet tabs shown", x["side"] == 0 and x["tabs"] == ["Budget*", "Notes"], [x["side"], x["tabs"]])
            if eng == "chromium":
                drag(cdp, pg, 340, 400, -300, 3); drag(cdp, pg, 340, 400, -300, 3)
                y = v.evaluate(X); ok(tag + ": a real finger drag moves across the sheet and stays in the file", y["left"] > 400 and y["name"] == "Budget.xlsx", [y["left"], y["name"]])
                drag(cdp, pg, 200, 650, 0, -500)
                y = v.evaluate(X); ok(tag + ": a real finger drag moves down the sheet", y["top"] > 400, y["top"])
            v.evaluate(SWIPE, [".doc table tr:nth-child(8) td:nth-child(3)", -250, 4]); v.wait_for_timeout(500)
            ok(tag + ": a sideways swipe on a sheet does not jump to another file", v.evaluate(X)["name"] == "Budget.xlsx")
            v.evaluate("() => { const d = document.querySelector('.doc'); d.scrollLeft = 900; d.scrollTop = 1500; }"); v.wait_for_timeout(400); y = v.evaluate(X)
            ok(tag + ": row numbers and column letters stay in place while moving", y["left"] >= 890 and y["top"] >= 1490 and y["numLeft"] == 0 and y["headTop"] == 0 and y["cornerLeft"] == 0, y)
            shot("sheet-moved")
            v.evaluate("() => { const d = document.querySelector('.doc'); d.scrollLeft = 0; d.scrollTop = 0; }"); v.wait_for_timeout(700); v.locator("#name").tap(); v.wait_for_timeout(300)
            v.locator(".doc table tr").nth(4).locator("td").nth(1).tap(); v.wait_for_timeout(300); y = v.evaluate(X)
            ok(tag + ": tapping a cell shows all of it under the sheet", y["bar"] == ["A4", "Row 3 with a fairly long label that is cut in the cell"] and v.locator(".doc td.on").count() == 1, y["bar"]); shot("sheet-cell")
            v.locator("#sheets button", has_text="Notes").tap(); v.wait_for_timeout(600); y = v.evaluate("() => ({rows: document.querySelector('.doc table').rows.length, bar: document.getElementById('cellbar').hidden, on: document.querySelector('#sheets .on').textContent})")
            ok(tag + ": second sheet opens", y == {"rows": 3, "bar": True, "on": "Notes"}, y)
            # ---------- CSV, text, pictures ----------
            v.locator("#next").tap(); v.wait_for_selector(".doc.grid table"); v.wait_for_timeout(400)
            v.locator(".doc table tr").nth(5).locator("td").nth(3).tap(); y = v.evaluate("() => ({name: document.getElementById('name').textContent, bar: [document.getElementById('cellRef').textContent, document.getElementById('cellVal').textContent], sw: document.querySelector('.doc').scrollWidth > innerWidth + 300, sheets: document.getElementById('sheets').hidden})")
            ok(tag + ": CSV as a sheet, cell tap works", y == {"name": "Price list.csv", "bar": ["C5", "4"], "sw": True, "sheets": True}, y)
            v.evaluate(SWIPE, [".doc table tr:nth-child(8) td:nth-child(3)", -250, 4]); v.wait_for_timeout(400)
            ok(tag + ": swipe on the CSV stays in the file", v.locator("#name").inner_text() == "Price list.csv")
            v.locator("#next").tap(); v.wait_for_selector("#stage pre"); v.wait_for_timeout(300)
            y = v.evaluate("() => { const p = document.querySelector('#stage pre'); p.scrollTop = 5000; return {top: p.scrollTop, sh: p.scrollHeight > p.clientHeight * 5, bar: document.getElementById('cellbar').hidden}; }")
            ok(tag + ": long text scrolls, cell bar gone", y["top"] == 5000 and y["sh"] and y["bar"], y)
            v.evaluate(SWIPE, ["#stage pre", -250, 4]); v.wait_for_timeout(400); ok(tag + ": swipe on text stays in the file", v.locator("#name").inner_text() == "Release notes.txt")
            v = openf("Harbour.png"); v.wait_for_selector("#stage img"); v.wait_for_timeout(400)
            ok(tag + ": pictures keep their side arrow", v.evaluate("() => [...document.querySelectorAll('.side')].filter(e => e.offsetWidth).length") == 1)
            v.evaluate(SWIPE, ["#stage img", -250, 4]); v.wait_for_timeout(600); ok(tag + ": swipe on a picture still goes to the next file", v.locator("#name").inner_text() == "Sunset.png")
            v.evaluate(SWIPE, ["#stage img", 250, 4]); v.wait_for_timeout(600); ok(tag + ": swipe back works", v.locator("#name").inner_text() == "Harbour.png")
            ok(tag + ": no script errors, nothing blocked by the security header", not errs, errs[:4])
            c.close()
        # desktop keeps the browser's own PDF frame
        if eng == "chromium":
            c = b.new_context(viewport={"width": 1366, "height": 768}); pg = c.new_page(); pg.goto(lab.url("Documents", "Annual report.pdf")); pg.wait_for_timeout(1500)
            ok("desktop: PDF still opens in the browser's own PDF frame, side arrows shown", pg.locator("#stage iframe").count() == 1 and pg.locator(".pdf").count() == 0 and pg.locator("#tools").is_hidden() and pg.evaluate("() => [...document.querySelectorAll('.side')].filter(e => e.offsetWidth).length") >= 1)
            pg.goto(lab.url("Documents", "Budget.xlsx")); pg.wait_for_selector(".doc.grid table"); pg.locator(".doc table tr").nth(4).locator("td").nth(1).click()
            ok("desktop: sheet opens, cell click shows the value", pg.locator("#cellRef").inner_text() == "A4"); pg.screenshot(path=os.path.join(SHOTS, "desktop-sheet.png")); c.close()
        b.close()
srv.shutdown()
print("\n%d passed, %d failed" % (sum(res), len(res) - sum(res))); sys.exit(0 if all(res) else 1)
