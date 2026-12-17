"""omvlab - open Oracle's real web interface without a web password, for design work.

The interface's files come from the NAS as they are. Its data requests (rpc.php) are answered by
asking the NAS the same question over the SSH key (omv-rpc), READ-ONLY: anything that is not a
plain read is refused here and never reaches the NAS. The look (oracle-theme/*) is served from the
local working copy unless live=True, so changes can be tried before they are installed."""
import os, io, json, subprocess, threading, re
NAS = os.environ.get("ORACLE_HOST", "nas.local"); BASE = "https://" + NAS; KEY = os.environ.get("ORACLE_SSH_KEY", os.path.expanduser("~/.ssh/id_ed25519"))
THEME = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "..", "rootfs", "var", "www", "openmediavault", "oracle-theme")
TYPES = {".css": "text/css", ".js": "application/javascript", ".svg": "image/svg+xml", ".png": "image/png", ".woff2": "font/woff2"}
READ = re.compile(r"^(get|enumerate|list|is|has|stat|read|query|show|find|search|calc|check|live|storage|security|noop)", re.I)
REMOTE = r'''
import sys, json, subprocess
for line in sys.stdin:
    try:
        q = json.loads(line); a = ["omv-rpc", "-u", "admin", q["service"], q["method"]]
        if q.get("params") is not None: a.append(json.dumps(q["params"]))
        p = subprocess.run(a, capture_output=True, text=True, timeout=60)
        print(json.dumps({"rc": p.returncode, "out": p.stdout.strip(), "err": p.stderr.strip()[-800:]}), flush=True)
    except Exception as e:
        print(json.dumps({"rc": 99, "out": "", "err": str(e)}), flush=True)
'''
class Bridge:
    def __init__(self):
        loc = os.path.join(os.path.dirname(os.path.abspath(__file__)), "_bridge.py")
        io.open(loc, "w", encoding="utf-8", newline="\n").write(REMOTE)
        subprocess.run(["scp", "-i", KEY, "-q", loc, "root@%s:/tmp/omvlab_bridge.py" % NAS], check=True)
        self.p = subprocess.Popen(["ssh", "-i", KEY, "-o", "BatchMode=yes", "root@" + NAS, "python3 -u /tmp/omvlab_bridge.py"],
                                  stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, encoding="utf-8")
        self.lock = threading.Lock(); self.cache = {}; self.blocked = []; self.calls = []; self.scrub = None   # scrub(service, method, response) -> response, for screenshots with demo data
    def ask(self, service, method, params):
        k = json.dumps([service, method, params], sort_keys=True)
        with self.lock:
            self.p.stdin.write(json.dumps({"service": service, "method": method, "params": params}) + "\n"); self.p.stdin.flush()
            r = json.loads(self.p.stdout.readline())
        return r
    def close(self):
        try: self.p.stdin.close(); self.p.wait(timeout=5)
        except Exception: self.p.kill()
def attach(ctx, bridge, live=False, user="admin", role="admin", theme_dir=THEME):
    """Wire a browser context: read-only data from the NAS, sign-in marker, local look."""
    def rpc(route):
        try: q = json.loads(route.request.post_data or "{}")
        except Exception: q = {}
        sv, m, pr = q.get("service", ""), q.get("method", ""), q.get("params")
        bridge.calls.append(sv + "." + m)
        def answer(resp=None, err=None, status=200):
            route.fulfill(status=status, content_type="application/json", body=json.dumps({"response": resp, "error": err}))
        if sv == "Session": return answer(None)
        if sv == "WebGui" and m in ("setLocalStorageItem", "clearLocalStorageItems"): return answer(None)
        if not READ.match(m):
            bridge.blocked.append(sv + "." + m); return answer(None, {"code": 0, "message": "Not done: the design lab only reads.", "trace": ""}, 500)
        r = bridge.ask(sv, m, pr)
        if r["rc"] != 0:
            try: e = json.loads(r["out"] or r["err"]); e = e.get("error", e)
            except Exception: e = {"code": 0, "message": (r["err"] or r["out"])[:300], "trace": ""}
            return answer(None, e, 500)
        try: resp = json.loads(r["out"]) if r["out"] != "" else None
        except Exception: resp = r["out"]
        answer(bridge.scrub(sv, m, resp) if bridge.scrub else resp)
    ctx.route("**/rpc.php", rpc)
    ctx.route("**/oracle-keep.php", lambda r: r.fulfill(status=200, content_type="application/json", body='{"ok":true,"keep":false}'))
    if not live:
        def asset(route):
            f = os.path.join(theme_dir, re.split(r"/[a-z]+-theme/", route.request.url)[1].split("?")[0])
            route.fulfill(path=f, content_type=TYPES.get(os.path.splitext(f)[1], "application/octet-stream"), headers={"Cache-Control": "no-store"}) if os.path.isfile(f) else route.fulfill(status=404, body="")
        ctx.route(re.compile(r".*/[a-z]+-theme/.*"), asset)   # whatever the installed folder is called, serve this repository's files
    ctx.add_init_script("try{sessionStorage.setItem('username',%s);sessionStorage.setItem('permissions',JSON.stringify({role:%s}));}catch(e){}" % (json.dumps(user), json.dumps(role)))
SIZES = {"1920": (1920, 1080), "1366": (1366, 768), "390": (390, 844)}
def context(browser, size, scheme="dark", **kw):
    w, h = SIZES[size] if isinstance(size, str) else size
    phone = w < 700
    extra = dict(has_touch=True, is_mobile=True, device_scale_factor=2, user_agent="Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1") if phone else {}
    extra.update(kw)
    return browser.new_context(ignore_https_errors=True, viewport={"width": w, "height": h}, color_scheme=scheme, **extra)
