"""Demo data for screenshots: the real interface, with every name and address from the NAS replaced.
Used as Bridge.scrub. Nothing here is sent to the NAS; answers are rewritten on their way to the browser."""
import json, os, re
HIDE = [w for w in os.environ.get("ORACLE_DEMO_HIDE", "").split(",") if w]   # further words to replace, e.g. a disk label
SHARES = [("Documents", "papers and scans", ["private"]), ("Media", "films and music", ["media"]), ("Backups", "computer backups", ["backup"]),
          ("Public", "open to guests", ["public", "guest"]), ("Photos", "photo library", ["media"]), ("Projects", "work in progress", ["private"])]
FAKE_FS = "3f6c1a2e-9b4d-4c7e-8a11-5d2e7c9b0f31"
class Scrub:
    def __init__(self): self.names = {}; self.ips = {}
    def _ip(self, m):
        ip = m.group(0)
        if ip.startswith(("127.", "0.", "255.")) or ip in ("192.168.1.1",): return ip
        if ip not in self.ips: self.ips[ip] = ("100.64.0.%d" if ip.startswith("100.") else "192.168.1.%d") % (10 + len(self.ips))
        return self.ips[ip]
    def text(self, t):
        for real in sorted(self.names, key=len, reverse=True): t = t.replace(real, self.names[real])
        t = re.sub(r"[\w-]+\.tail[0-9a-z]+\.ts\.net", "oracle.example.ts.net", t)
        t = re.sub(r"[\w.+-]+@[\w-]+\.[\w.]+", "you@example.com", t)
        t = re.sub(r"dev-disk-by-uuid-[0-9a-f-]{36}", "dev-disk-by-uuid-" + FAKE_FS, t)
        t = re.sub(r"\b(?:[0-9a-f]{2}:){5}[0-9a-f]{2}\b", "02:00:00:00:00:01", t, flags=re.I)
        t = re.sub(r"\b(?:\d{1,3}\.){3}\d{1,3}\b", self._ip, t)
        for w in HIDE: t = t.replace(w, "DATA")
        return t
    def __call__(self, service, method, resp):
        if resp is None: return resp
        if service == "ShareMgmt" and isinstance(resp, dict) and isinstance(resp.get("data"), list):
            for i, row in enumerate(resp["data"]):
                name, comment, tags = SHARES[i % len(SHARES)]
                if isinstance(row, dict) and row.get("name"):
                    self.names[row["name"]] = name
                    if "comment" in row: row["comment"] = comment
                    if "tags" in row: row["tags"] = tags if isinstance(row["tags"], list) else ",".join(tags)
        if service == "System" and method == "getInformation" and isinstance(resp, dict):
            used = float(resp.get("memUsed") or 0) / max(1.0, float(resp.get("memTotal") or 1))
            total = 4 * 1024 ** 3
            resp.update({"memTotal": str(total), "memUsed": str(int(total * used)), "memFree": str(int(total * (1 - used))),
                         "memAvailable": str(int(total * (1 - used))), "kernel": "Linux 6.12"})
        if service == "FileSystemMgmt" and isinstance(resp, list):
            big = max(resp, key=lambda f: float(f.get("size") or 0), default=None)
            for f in resp:
                if not isinstance(f, dict) or not float(f.get("size") or 0): continue
                size, free = (4 * 1024 ** 4, int(2.9 * 1024 ** 4)) if f is big else (32 * 1024 ** 3, 26 * 1024 ** 3)
                keep = type(f.get("size"))
                f.update({"size": keep(size), "available": keep(free), "used": keep(size - free) if not isinstance(f.get("used"), str) or f.get("used", "").isdigit() else f.get("used"),
                          "percentage": round(100 * (size - free) / size)})
        if service == "OracleStatus" and method == "live" and isinstance(resp, dict):
            resp["services"] = [x for x in resp.get("services", []) if "tailscale" not in str(x.get("key", "")).lower() and "tailscale" not in str(x.get("name", "")).lower()]
            if isinstance(resp.get("connected"), dict): resp["connected"]["tailscale"] = []
            if isinstance(resp.get("network"), dict): resp["network"]["tailscale"] = {}
            for x in resp["services"]:
                x["detail"] = re.sub(r"\d+ of \d+ devices", "2 of 3 devices", str(x.get("detail", "")))
                x["detail"] = re.sub(r"\d+ (devices connected|signed in|shares|open sessions)", lambda m: "2 " + m.group(1), x["detail"])
                x["detail"] = re.sub(r"\d+ requests", "640 requests", x["detail"])
                if str(x.get("key", "")).lower() == "ssh" or str(x.get("name", "")) == "SSH": x["detail"] = "0 open sessions"
        return json.loads(self.text(json.dumps(resp)))
