"""Builds rootfs/var/www/openmediavault/oracle-theme/theme.css: the fixed rules (static.css) plus the colour variables of the
base look (Graphite) and the six themes. Run after changing a palette: python gen.py"""
import io, os
HERE = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(HERE, "..", "rootfs", "var", "www", "openmediavault", "oracle-theme", "theme.css")
MONO = '"Share Tech Mono", "Cascadia Mono", Consolas, "SF Mono", Menlo, monospace'
INTER = 'Inter, Roboto, HelveticaNeue, "Helvetica Neue", helvetica, arial, sans-serif'
# bg, lowest, low, container, high, highest, line, outline, ink, dim, accent, on-accent, selection, on-selection
P = {
 "": {"font": None, "always_dark": False,
  "dark":  ("#0c0d0e", "#070708", "#131416", "#17181b", "#202226", "#2a2c31", "#34363b", "#85888d", "#e4e5e7", "#c3c5c9", "#c9cacd", "#1c1d1f", "#36383d", "#e4e5e7"),
  "light": ("#f3f3f4", "#ffffff", "#ededee", "#e8e8ea", "#e1e2e4", "#dadbdd", "#c6c7ca", "#74767a", "#1a1b1d", "#45474b", "#4d5054", "#ffffff", "#dcdde0", "#2a2c30")},
 "signal": {"font": '"Rajdhani", "Bahnschrift", "Segoe UI", system-ui, sans-serif', "always_dark": True, "scale": 1.07,
  "dark":  ("#05090f", "#03060a", "#0a141d", "#0c1822", "#0e1c27", "#14283a", "#1f4050", "#5f8ea3", "#e2f3f9", "#9dbccb", "#35d6f5", "#03161c", "#0e2a36", "#e2f3f9")},
 "blood": {"font": MONO, "always_dark": True,
  "dark":  ("#0a0a0b", "#060607", "#111113", "#141416", "#19191c", "#222226", "#3b3936", "#8a867f", "#eceae6", "#aaa69f", "#e01b1b", "#ffffff", "#3a0d0d", "#ffffff")},
 "neo": {"font": MONO, "always_dark": True,
  "dark":  ("#0a0a0b", "#060607", "#101012", "#131315", "#17171a", "#202024", "#2f2e2c", "#7f7c76", "#eceae6", "#a3a09a", "#14bd36", "#04170b", "#0c2a13", "#eceae6")},
 "windows": {"font": '"Segoe UI Variable Text", "Segoe UI", system-ui, sans-serif', "always_dark": False,
  "dark":  ("#191919", "#141414", "#202020", "#242424", "#2d2d2d", "#3a3a3a", "#454545", "#8a8a8a", "#ffffff", "#c8c8c8", "#60cdff", "#00131f", "#1f4257", "#ffffff"),
  "light": ("#ffffff", "#ffffff", "#f3f3f3", "#eeeeee", "#e9e9e9", "#dddddd", "#cfcfcf", "#6e6e6e", "#1b1b1b", "#505050", "#005fb8", "#ffffff", "#cce4f7", "#1b1b1b")},
 "ubuntu": {"font": '"Ubuntu", "Noto Sans", system-ui, sans-serif', "always_dark": False,
  "dark":  ("#1d1d1d", "#141414", "#272727", "#2b2b2b", "#333333", "#414141", "#4d4d4d", "#8f8f8f", "#f7f7f7", "#c4c4c4", "#ff8a5c", "#2a0d00", "#5a2a18", "#ffffff"),
  "light": ("#ffffff", "#ffffff", "#f4f3f2", "#eeedeb", "#e8e6e4", "#dbd8d5", "#c9c6c2", "#757575", "#242424", "#565656", "#c7410f", "#ffffff", "#fbdccd", "#242424")},
 "mac": {"font": '-apple-system, BlinkMacSystemFont, "SF Pro Text", "Helvetica Neue", system-ui, sans-serif', "always_dark": False,
  "dark":  ("#1e1e1e", "#161616", "#2a2a2c", "#2e2e30", "#363638", "#454548", "#4a4a4d", "#8e8e93", "#f5f5f7", "#c2c2c7", "#4da3ff", "#00152e", "#123a66", "#ffffff"),
  "light": ("#ffffff", "#ffffff", "#ececec", "#e6e6e7", "#dfdfe0", "#d2d2d4", "#c6c6c8", "#6e6e73", "#1d1d1f", "#515156", "#0064d8", "#ffffff", "#d6e7fb", "#1d1d1f")},
}
TYPO = [("body-large", "400 1rem / 1.5rem"), ("body-medium", "400 .875rem / 1.25rem"), ("body-small", "400 .75rem / 1rem"),
        ("display-large", "400 3.562rem / 4rem"), ("display-medium", "400 2.812rem / 3.25rem"), ("display-small", "400 2.25rem / 2.75rem"),
        ("headline-large", "400 2rem / 2.5rem"), ("headline-medium", "400 1.75rem / 2.25rem"), ("headline-small", "400 1.5rem / 2rem"),
        ("label-large", "500 .875rem / 1.25rem"), ("label-medium", "500 .75rem / 1rem"), ("label-small", "500 .688rem / 1rem"),
        ("title-large", "400 1.375rem / 1.75rem"), ("title-medium", "500 1rem / 1.5rem"), ("title-small", "500 .875rem / 1.25rem")]
def scaled(spec, k):
    w, rest = spec.split(" ", 1); size, lh = [x.strip() for x in rest.split("/")]
    return "%s %.3frem / %s" % (w, float(size.replace("rem", "")) * k, lh)
def mat(p):
    bg, lowest, low, cont, high, highest, line, outline, ink, dim, acc, onacc, sel, onsel = p
    return {"background": bg, "on-background": ink, "surface": bg, "surface-bright": highest, "surface-dim": bg,
        "surface-container-lowest": lowest, "surface-container-low": low, "surface-container": cont,
        "surface-container-high": high, "surface-container-highest": highest, "surface-variant": high, "surface-tint": acc,
        "on-surface": ink, "on-surface-variant": dim, "outline": outline, "outline-variant": line,
        "primary": acc, "on-primary": onacc, "primary-container": sel, "on-primary-container": onsel,
        "primary-fixed": sel, "primary-fixed-dim": acc, "on-primary-fixed": onsel, "on-primary-fixed-variant": onsel,
        "secondary": dim, "on-secondary": bg, "secondary-container": sel, "on-secondary-container": onsel,
        "secondary-fixed": sel, "secondary-fixed-dim": dim, "on-secondary-fixed": onsel, "on-secondary-fixed-variant": onsel,
        "inverse-surface": ink, "inverse-on-surface": bg, "inverse-primary": onacc}
def block(sel, p, font=None, scale=1.0, login=False):
    v = ["--mat-sys-%s: %s" % kv for kv in mat(p).items()]
    v += ["--omv-color-corporate: %s" % p[10], "--omv-color-corporate-dark: %s" % p[10], "--omv-color-corporate-darker: %s" % p[10]]
    if font:
        v += ["--mat-sys-%s: %s %s" % (n, scaled(s, scale), font) for n, s in TYPO] + ["--or-font: %s" % font]
    out = "%s {\n  %s;\n}\n" % (sel, ";\n  ".join(v))
    if login:
        out += "%s {\n  --orl-bg: %s; --orl-panel: %s; --orl-field: %s; --orl-line: %s; --orl-ink: %s; --orl-dim: %s; --orl-accent: %s; --orl-on-accent: %s;\n}\n" % (
            login, p[1], p[2], p[4], p[6], p[8], p[9], p[10], p[11])
    return out
o = io.StringIO(); o.write(open(os.path.join(HERE, "static.css"), encoding="utf-8").read()); o.write("\n" + open(os.path.join(HERE, "shell.css"), encoding="utf-8").read()); o.write("\n/* ===== colours and type: generated by gen.py, do not edit here ===== */\n")
for name, t in P.items():
    root = 'html[data-oracle-theme="%s"]' % name if name else "html"
    o.write("/* %s */\n" % (name or "Graphite (base)"))
    if t["always_dark"]:
        o.write(block("%s body, %s body.omv-dark-theme" % (root, root), t["dark"], t["font"], t.get("scale", 1.0), login=root))
    else:
        o.write(block("%s body" % root, t["light"], t["font"], t.get("scale", 1.0)))
        o.write(block("%s body.omv-dark-theme" % root, t["dark"], None, 1.0, login=root))
open(OUT, "w", encoding="utf-8", newline="\n").write(o.getvalue()); print("theme.css", len(o.getvalue()))
