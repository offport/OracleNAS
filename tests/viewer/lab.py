"""Local stand-in for a NAS, to try the File Explorer and its viewer on a PC with no NAS at all.
Serves fmx-browse.php and fmx-view.php (their PHP parts filled in), the folder samples/ as shared
folders (make it with samples.py), and the same security header the web interface sends.
Read-only: listing and opening work, anything that would change a file is answered with nothing.
  python lab.py          then open http://127.0.0.1:8765/fmx-browse.php"""
import base64, hashlib, io, json, os, re, sys, threading, time
from http.server import ThreadingHTTPServer, BaseHTTPRequestHandler
from urllib.parse import urlparse, parse_qs
HERE = os.path.dirname(os.path.abspath(__file__))
WEB = os.path.join(HERE, "..", "..", "rootfs", "var", "www", "openmediavault")
SAMPLES = os.path.join(HERE, "samples")
SLOW = 0   # seconds a folder-size answer is held back, to see the list before the sizes
COMMENTS = {"Documents": "papers and scans", "Media": "pictures, films and music", "Backups": "computer backups", "Public": "open to guests"}
CSP = "default-src 'self'; script-src 'self' 'unsafe-eval' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:;"
TYPES = {".css": "text/css", ".js": "application/javascript", ".woff2": "font/woff2", ".pdf": "application/pdf", ".png": "image/png",
         ".txt": "text/plain", ".csv": "text/csv", ".md": "text/plain", ".svg": "image/svg+xml"}
def tok(rel): return "root" if rel in ("", ".") else base64.urlsafe_b64encode(rel.encode()).decode().rstrip("=")
def untok(t): return "" if t == "root" else base64.urlsafe_b64decode(t + "=" * (-len(t) % 4)).decode()
def uuid_of(share):
    h = hashlib.md5(share.encode()).hexdigest(); return "%s-%s-4%s-a%s-%s" % (h[:8], h[8:12], h[13:16], h[17:20], h[20:32])
def shares(): return sorted(d for d in os.listdir(SAMPLES) if os.path.isdir(os.path.join(SAMPLES, d)))
def share_dir(uuid):
    for s in shares():
        if uuid_of(s) == uuid: return os.path.join(SAMPLES, s)
    raise KeyError(uuid)
def inside(uuid, token):
    base = os.path.normpath(share_dir(uuid)); f = os.path.normpath(os.path.join(base, untok(token)))
    if f != base and not f.startswith(base + os.sep): raise KeyError(token)
    return f
def page(name, q):
    s = io.open(os.path.join(WEB, name), encoding="utf-8").read()
    s = s[s.index("?><!doctype html>") + 2:]
    s = re.sub(r"<\?php if \(\$fmxWho !== null\) \{ \?>.*?<\?php \} \?>", "", s, count=1, flags=re.S)
    s = re.sub(r"<\?php if \(!is_null\(\$error\)\): \?>.*?<\?php else: \?>", "", s, count=1, flags=re.S)
    s = s.replace("<?php endif; ?>", "")
    s = s.replace("<?= json_encode($uuid) ?>", json.dumps(q.get("uuid", [""])[0])).replace("<?= json_encode($path) ?>", json.dumps(q.get("path", [""])[0]))
    assert "<?" not in s, s[s.index("<?"):][:80]
    return s
def listing(uuid, token):
    d = inside(uuid, token); rel = untok(token); rows = []
    for f in sorted(os.listdir(d)):
        p = os.path.join(d, f); isdir = os.path.isdir(p)
        rows.append({"name": f, "path": tok((rel + "/" if rel else "") + f), "type": "dir" if isdir else "file",
                     "size": 0 if isdir else os.path.getsize(p), "mtime": int(os.path.getmtime(p)), "uuid": uuid})
    return {"total": len(rows), "data": rows}
class H(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"
    def log_message(self, *a): pass
    def send(self, code, body, ctype, extra=None):
        self.send_response(code); self.send_header("Content-Type", ctype); self.send_header("Content-Length", str(len(body)))
        self.send_header("Content-Security-Policy", CSP); self.send_header("X-Content-Type-Options", "nosniff")
        for k, v in (extra or {}).items(): self.send_header(k, v)
        self.end_headers(); self.wfile.write(body)
    def do_POST(self):
        n = int(self.headers.get("Content-Length") or 0); q = json.loads(self.rfile.read(n) or b"{}"); m = q.get("method"); pr = q.get("params") or {}
        resp = None
        if m == "getSharedFolderList":
            resp = {"total": len(shares()), "data": [{"uuid": uuid_of(s), "name": s, "comment": COMMENTS.get(s, ""), "writable": True} for s in shares()]}
        elif m == "getList": resp = listing(pr.get("uuid", ""), pr.get("path", "root"))
        elif m == "dirSizes":
            if SLOW: time.sleep(SLOW)
            d = inside(pr.get("uuid", ""), pr.get("path", "root"))
            du = lambda top: sum(os.path.getsize(os.path.join(r, f)) for r, _, fs in os.walk(top) for f in fs)
            resp = {"sizes": {".": du(d)} if pr.get("self") else {n: du(os.path.join(d, n)) for n in os.listdir(d) if os.path.isdir(os.path.join(d, n))}, "complete": True}
        elif m == "enumerateMountedFilesystems": resp = [{"size": str(4 * 1024 ** 4), "available": str(int(2.9 * 1024 ** 4))}]
        self.send(200, json.dumps({"response": resp, "error": None}).encode(), "application/json")
    def do_GET(self):
        u = urlparse(self.path); q = parse_qs(u.query); p = u.path.lstrip("/")
        if p in ("fmx-view.php", "fmx-browse.php"): return self.send(200, page(p, q).encode("utf-8"), "text/html; charset=utf-8")
        if p == "frame.html":   # the Explorer opens the viewer inside a frame
            return self.send(200, ('<!doctype html><meta name="viewport" content="width=device-width, initial-scale=1"><style>html,body{margin:0;height:100%%}iframe{border:0;width:100%%;height:100%%;display:block}</style><iframe src="fmx-view.php?embed=1&%s"></iframe>' % u.query).encode(), "text/html")
        if p == "fmx-get.php":
            try: f = inside(q["uuid"][0], q["paths"][0]); body = open(f, "rb").read()
            except Exception: return self.send(404, b"not found", "text/plain")
            size = len(body); ctype = TYPES.get(os.path.splitext(f)[1].lower(), "application/octet-stream"); extra = {"Accept-Ranges": "bytes"}
            m = re.match(r"bytes=(\d*)-(\d*)$", self.headers.get("Range") or "")
            if m and (m.group(1) or m.group(2)):
                a = int(m.group(1)) if m.group(1) else max(0, size - int(m.group(2))); b = min(int(m.group(2)), size - 1) if m.group(1) and m.group(2) else size - 1
                extra["Content-Range"] = "bytes %d-%d/%d" % (a, b, size); return self.send(206, body[a:b + 1], ctype, extra)
            return self.send(200, body, ctype, extra)
        f = os.path.normpath(os.path.join(WEB, p))
        if f.startswith(os.path.normpath(WEB)) and os.path.isfile(f):
            return self.send(200, open(f, "rb").read(), TYPES.get(os.path.splitext(f)[1].lower(), "application/octet-stream"))
        self.send(404, b"not found", "text/plain")
def start(port=8765):
    srv = ThreadingHTTPServer(("127.0.0.1", port), H); threading.Thread(target=srv.serve_forever, daemon=True).start(); return srv
def url(share, rel, frame=False, port=8765):
    return "http://127.0.0.1:%d/%s?uuid=%s&path=%s" % (port, "frame.html" if frame else "fmx-view.php", uuid_of(share), tok(rel))
if __name__ == "__main__":
    start(); print("http://127.0.0.1:8765/fmx-browse.php   (Ctrl+C to stop)")
    try:
        while True: time.sleep(3600)
    except KeyboardInterrupt: pass
