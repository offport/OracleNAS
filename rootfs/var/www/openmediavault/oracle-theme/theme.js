/* oracle look: page title without the product name, the NAS name beside the logo, grey rain on the
   login page. Cosmetic only; every part is wrapped so a failure can never stop the interface. */
(function () {
  "use strict";
  var PRODUCT = /\s*[-|]?\s*openmediavault\s*Workbench\s*/i;
  function hostName() {
    var h = location.hostname || "";
    return (/^[0-9.]+$/.test(h) || h.indexOf(":") > -1 || !h) ? "" : h.split(".")[0];
  }
  var DISPLAY_NAME = "Oracle";   /* shown beside the logo, in the tab title and on the About page */
  var THEMES = [["", "Graphite"], ["signal", "Signal"], ["blood", "Blood"], ["neo", "NEO"], ["windows", "Windows"], ["ubuntu", "Ubuntu"], ["mac", "Mac"]];
  var THEME_KEY = "fmx.theme";   /* the File Explorer reads the same key, so both follow one choice */
  var name = DISPLAY_NAME;
  function getTheme() {
    try { var t = localStorage.getItem(THEME_KEY) || ""; return THEMES.some(function (x) { return x[0] === t; }) ? t : ""; } catch (e) { return ""; }
  }
  function applyTheme(t) {
    if (t) { document.documentElement.setAttribute("data-oracle-theme", t); } else { document.documentElement.removeAttribute("data-oracle-theme"); }
  }
  applyTheme(getTheme());
  function chooser() {
    var bar = document.getElementById("oracle-navfoot");
    if (!bar || bar.querySelector("#oracle-theme-sel")) { return; }
    var s = document.createElement("select"); s.id = "oracle-theme-sel"; s.title = "Theme"; s.setAttribute("aria-label", "Theme");
    THEMES.forEach(function (x) { var o = document.createElement("option"); o.value = x[0]; o.textContent = x[1]; s.appendChild(o); });
    s.value = getTheme();
    s.addEventListener("change", function () { try { localStorage.setItem(THEME_KEY, s.value); } catch (e) {} applyTheme(s.value); });
    bar.insertBefore(s, bar.querySelector("#oracle-rail-btn"));
  }
  window.addEventListener("storage", function (e) { if (e.key === THEME_KEY) { applyTheme(getTheme()); var s = document.getElementById("oracle-theme-sel"); if (s) { s.value = getTheme(); } } });
  function fixTitle() {
    try {
      document.documentElement.style.setProperty("--oracle-name", JSON.stringify(name));
      if (document.title !== name) { document.title = name; }
    } catch (e) {}
  }
  function watchTitle() {
    try {
      var el = document.querySelector("title");
      if (el) { new MutationObserver(fixTitle).observe(el, { childList: true, characterData: true, subtree: true }); }
      fixTitle();
    } catch (e) {}
  }
  function markScheme() {
    try { document.documentElement.classList.toggle("oracle-dark", document.body.classList.contains("omv-dark-theme")); } catch (e) {}
  }

  /* grey rain behind the login card */
  var rain = null;
  function startRain() {
    if (rain || !document.querySelector("omv-login-page")) { return; }
    var c = document.createElement("canvas"); c.id = "oracle-rain"; c.setAttribute("aria-hidden", "true");
    var host = document.querySelector("omv-login-page"); host.insertBefore(c, host.firstChild);
    var g = c.getContext("2d"), cols = [], size = 16, w = 0, h = 0;
    var glyphs = "01アイウエオカキクケコサシスセソタチツテトナニヌネノ<>[]{}/\\=+*#";
    function col(v, d) { try { return getComputedStyle(document.documentElement).getPropertyValue(v).trim() || d; } catch (e) { return d; } }
    function fit() {
      w = c.width = window.innerWidth; h = c.height = window.innerHeight; cols = [];
      for (var i = 0; i < Math.ceil(w / size); i++) { cols.push(Math.random() * -60); }
      g.fillStyle = col("--orl-bg", "#08090a"); g.fillRect(0, 0, w, h);
    }
    function step() {
      g.globalAlpha = .1; g.fillStyle = col("--orl-bg", "#08090a"); g.fillRect(0, 0, w, h); g.globalAlpha = 1; g.font = size + "px monospace";
      for (var i = 0; i < cols.length; i++) {
        var y = cols[i] * size;
        g.globalAlpha = .9; g.fillStyle = col("--orl-accent", "#e4e5e7"); g.fillText(glyphs.charAt(Math.floor(Math.random() * glyphs.length)), i * size, y);
        g.globalAlpha = .5; g.fillStyle = col("--orl-dim", "#96999e"); g.fillText(glyphs.charAt(Math.floor(Math.random() * glyphs.length)), i * size, y - size);
        cols[i] = (y > h && Math.random() > .975) ? 0 : cols[i] + 1;
        g.globalAlpha = 1;
      }
    }
    fit(); window.addEventListener("resize", fit);
    var still = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (still) { for (var k = 0; k < 90; k++) { step(); } }
    rain = { canvas: c, timer: still ? null : setInterval(function () { if (!document.hidden) { step(); } }, 55), fit: fit };
  }
  function stopRain() {
    if (!rain) { return; }
    if (rain.timer) { clearInterval(rain.timer); }
    window.removeEventListener("resize", rain.fit);
    if (rain.canvas.parentNode) { rain.canvas.parentNode.removeChild(rain.canvas); }
    rain = null;
  }
  /* About page: what this NAS is, hardware and software */
  /* Nothing about the machine is written here: what the page shows about it is read from the NAS. */
  var ABOUT = {
    lead: "A home NAS running openmediavault with the Oracle interface. Files stay on this box.",
    hardware: [["Processor", "…"], ["Memory", "…"], ["Uptime", "…"]],
    software: [["System", "Debian"], ["Kernel", "Linux"], ["NAS base", "openmediavault (GPLv3)"],
      ["Interface", "Oracle NAS: redesigned pages, dashboard, File Explorer and viewer"]]
  };
  function el(tag, text, cls) { var e = document.createElement(tag); if (text) { e.textContent = text; } if (cls) { e.className = cls; } return e; }
  function block(title, rows) {
    var d = el("div"), dl = el("dl"); d.appendChild(el("h2", title));
    rows.forEach(function (r) { var dd = el("dd", r[1]); dd.setAttribute("data-k", r[0]); dl.appendChild(el("dt", r[0])); dl.appendChild(dd); });
    d.appendChild(dl); return d;
  }
  function about() {
    var host = document.querySelector("omv-about-page");
    if (!host || host.querySelector("#oracle-about")) { return; }
    var box = el("div"); box.id = "oracle-about";
    box.appendChild(el("div", "", "mark")); box.appendChild(el("h1", name || hostName() || "NAS")); box.appendChild(el("p", ABOUT.lead, "lead"));
    var cols = el("div", "", "cols"); cols.appendChild(block("Hardware", ABOUT.hardware)); cols.appendChild(block("Software", ABOUT.software)); box.appendChild(cols);
    box.appendChild(el("p", "Built on free software. Licence texts of the parts are on the NAS under /usr/share/doc.", "fine"));
    host.appendChild(box); host.classList.add("oracle-about-on");
    /* live values where the NAS gives them; the fixed text stays if the call fails */
    try {
      fetch("rpc.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ service: "System", method: "getInformation", params: null, options: null }) })
        .then(function (r) { return r.json(); }).then(function (j) {
          var i = j && j.response; if (!i) { return; }
          var set = function (k, v) { var d = box.querySelector('dd[data-k="' + k + '"]'); if (d && v) { d.textContent = v; } };
          if (i.kernel) { set("Kernel", String(i.kernel).slice(0, 60)); }
          if (i.cpuModelName && i.cpuModelName !== "None") { set("Processor", String(i.cpuModelName).slice(0, 60) + (i.cpuCores ? ", " + i.cpuCores + " cores" : "")); } else { set("Processor", "not reported by the system"); }
          if (+i.memTotal > 0) { set("Memory", (+i.memTotal / 1073741824).toFixed(1) + " GB"); }
          if (+i.uptime > 0) { set("Uptime", Math.floor(+i.uptime / 86400) + " d " + Math.floor(+i.uptime % 86400 / 3600) + " h"); }
          if (i.version) { set("NAS base", "openmediavault " + String(i.version).slice(0, 40) + " (GPLv3)"); }
        }).catch(function () {});
    } catch (e) {}
  }
  /* Dashboard: one panel of bar metrics in place of the dial widgets */
  var metricsTimer = null, cpuLog = [], cpuSeen = 0;
  /* The stock first-visit dashboard switches on every widget, several of them twice in different shapes.
     If that untouched set is still stored, replace it once with one of each; a set the owner chose is never touched. */
  var STOCK_SET = ["e2ed9a54-df38-11ea-8976-7786e66d5f43", "9984d6cc-741b-4fda-85bf-fc6471a61e97", "7c088bf6-fc6f-4592-9308-3d2e760e0491", "0f64ac92-8bde-11eb-9a6a-fbacf67258dc", "1dc0ac9a-df14-11ea-8342-6fcac5f2e571", "87c5224a-8ae2-11eb-8be3-1f259589acaf", "20ac67db-b6b5-429c-a304-9a1a4fbb9ea9", "860b55ef-a4fd-4fc8-8153-b79bdf0bbc2a", "2f06f7e5-b34f-47f7-a953-5eba2f386139", "c93898cc-df13-11ea-8f71-0b7e6b4aeb13", "1788ba1e-8bbe-11eb-8e2b-a3943d9b5d3e", "bb8fa1b6-df13-11ea-9ef7-933dec0aeaf3", "5e41d045-bd91-4300-9af3-52ef5f4715df", "725881a1-e0d4-4f59-8efd-acf5398ebfb0", "3cdbc4c4-0678-425a-8269-04d25d397365"];
  var TIDY_SET = ["1788ba1e-8bbe-11eb-8e2b-a3943d9b5d3e", "860b55ef-a4fd-4fc8-8153-b79bdf0bbc2a", "0f64ac92-8bde-11eb-9a6a-fbacf67258dc", "7c088bf6-fc6f-4592-9308-3d2e760e0491", "2f06f7e5-b34f-47f7-a953-5eba2f386139", "725881a1-e0d4-4f59-8efd-acf5398ebfb0"];
  var TIDY_OLD = TIDY_SET.concat(["e2ed9a54-df38-11ea-8976-7786e66d5f43"]);
  function tidyWidgets() {
    var user = sessionStorage.getItem("username"); if (!user) { return; }
    var mark = "oracle.dash.tidy2:" + user; if (localStorage.getItem(mark)) { return; }
    var key = user + "@dashboard_widgets", cur = localStorage.getItem(key); if (cur === null) { return; }
    localStorage.setItem(mark, "1");
    var list; try { list = JSON.parse(cur); } catch (e) { return; }
    if (!Array.isArray(list)) { return; }
    var same = function (x) { return list.slice().sort().join() === x.slice().sort().join(); };
    if (!same(STOCK_SET) && !same(TIDY_OLD)) { return; }
    localStorage.setItem(key, JSON.stringify(TIDY_SET));
    if (document.querySelector("omv-dashboard-page")) { location.reload(); }
  }
  function rpcQuiet(service, method, params) {
    /* updatelastaccess false: this background reading must not keep the session alive */
    return fetch("rpc.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ service: service, method: method, params: params || null, options: { updatelastaccess: false } }) })
      .then(function (r) { return r.json(); }).then(function (j) { if (!j || j.error) { throw new Error("rpc"); } return j.response; });
  }
  function bytes(n) {
    n = Number(n) || 0; var u = ["B", "KB", "MB", "GB", "TB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (n >= 100 || i === 0 ? Math.round(n) : n.toFixed(1)) + " " + u[i];
  }
  function span(sec) {
    sec = Math.floor(Number(sec) || 0); var d = Math.floor(sec / 86400), h = Math.floor(sec % 86400 / 3600), m = Math.floor(sec % 3600 / 60);
    return d ? d + " d " + h + " h" : h ? h + " h " + m + " min" : m + " min";
  }
  function gaugeRow(key, label) {
    var wrap = el("div"), row = el("div", "", "grow-row"), bar = el("div", "", "gauge"), fill = el("i");
    wrap.setAttribute("data-g", key); bar.appendChild(fill); row.appendChild(el("span", label, "glab")); row.appendChild(bar);
    row.appendChild(el("span", "", "gval")); wrap.appendChild(row); wrap.appendChild(el("div", "", "gsub")); return wrap;
  }
  function setGauge(box, key, pct, value, sub) {
    var w = box.querySelector('[data-g="' + key + '"]'); if (!w) { return; }
    var f = w.querySelector(".gauge i"); pct = Math.max(0, Math.min(100, Number(pct) || 0));
    f.style.width = pct + "%"; f.className = pct >= 90 ? "crit" : pct >= 75 ? "warn" : "";
    w.querySelector(".gval").textContent = value; w.querySelector(".gsub").textContent = sub || "";
  }
  /* ---- history charts: one card per reading, the value now and its line over the chosen time ---- */
  var RANGES = [["1 h", 3600], ["6 h", 21600], ["24 h", 86400], ["7 d", 604800]], RANGE_KEY = "oracle.dash.range";
  var CHARTS = [
    { key: "cpu", name: "CPU", series: [["cpu", "CPU"]], max: 100, fmt: function (v) { return Math.round(v) + "%"; } },
    { key: "mem", name: "Memory", series: [["mem", "Memory"]], max: 100, fmt: function (v) { return Math.round(v) + "%"; } },
    { key: "net", name: "Network", series: [["rx", "Received"], ["tx", "Sent"]], fmt: function (v) { return rate(v); } },
    { key: "temp", name: "Temperature", series: [["soc", "Processor"], ["disk", "Disk"]], band: true, fmt: function (v) { return Math.round(v) + " °C"; } }
  ];
  var hist = null, histTimer = null;
  var MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
  var SRANGES = [["7 d", 604800], ["30 d", 2592000], ["90 d", 7776000]], SRANGE_KEY = "oracle.dash.srange";
  function rate(n) { return bytes(n) + "/s"; }
  function getRange() { var r = Number(localStorage.getItem(RANGE_KEY)); return RANGES.some(function (x) { return x[1] === r; }) ? r : 3600; }
  function S(tag, attrs) {
    var e = document.createElementNS("http://www.w3.org/2000/svg", tag);
    for (var k in attrs) { if (Object.prototype.hasOwnProperty.call(attrs, k)) { e.setAttribute(k, attrs[k]); } }
    return e;
  }
  function clock(ts, range) {
    var d = new Date(ts * 1000), hm = ("0" + d.getHours()).slice(-2) + ":" + ("0" + d.getMinutes()).slice(-2);
    if (range > 604800) { return d.getDate() + " " + MONTHS[d.getMonth()]; }
    return range > 86400 ? ["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"][d.getDay()] + " " + hm : hm;
  }
  function niceTop(v) {
    if (v <= 1024) { return 1024; }
    var u = Math.pow(1024, Math.floor(Math.log(v) / Math.log(1024))), m = v / u, steps = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1024];
    for (var i = 0; i < steps.length; i++) { if (m <= steps[i]) { return steps[i] * u; } }
    return v;
  }
  function chartCard(def) {
    var card = el("div", "", "wcard"); card.setAttribute("data-c", def.key);
    var head = el("div", "", "whead"); head.appendChild(el("span", def.name, "wname")); head.appendChild(el("span", "", "wnow")); card.appendChild(head);
    card.appendChild(el("div", "", "wsub"));
    if (def.series.length > 1) {
      var lg = el("div", "", "wlegend");
      def.series.forEach(function (s, i) { var it = el("span", "", "wkey"); it.appendChild(el("i", "", "wline s" + i)); it.appendChild(el("span", s[1])); lg.appendChild(it); });
      card.appendChild(lg);
    }
    var plot = el("div", "", "wplot"); plot.appendChild(el("div", "", "wtip")); card.appendChild(plot);
    return card;
  }
  function drawChart(card, def, data) {
    var plot = card.querySelector(".wplot"); if (!plot || !data) { return; }   /* the panel may be gone or not drawn yet when the size changes */
    var tip = plot.querySelector(".wtip"), old = plot.querySelector("svg"); if (old) { plot.removeChild(old); }
    var W = Math.max(240, plot.clientWidth), H = 150, L = 78, R = 10, T = 10, B = 24, n = data.series[def.series[0][0]].length, range = data.to - data.from;
    var all = []; def.series.forEach(function (s) { (data.series[s[0]] || []).forEach(function (v) { if (v !== null) { all.push(v); } }); });
    var svg = S("svg", { width: W, height: H, viewBox: "0 0 " + W + " " + H, role: "img" });
    svg.setAttribute("aria-label", def.name + " over the last " + RANGES.concat(SRANGES).filter(function (x) { return x[1] === range; }).map(function (x) { return x[0]; }).join(""));
    var lo = 0, hi = def.max || 1;
    if (!def.max && all.length) {
      if (def.band) { lo = Math.floor((Math.min.apply(null, all) - 3) / 5) * 5; hi = Math.ceil((Math.max.apply(null, all) + 3) / 5) * 5; }
      else { hi = niceTop(Math.max.apply(null, all)); }
    } else if (!def.max) { hi = def.band ? 60 : 1024; lo = def.band ? 30 : 0; }
    var X = function (i) { return L + (W - L - R) * (n > 1 ? i / (n - 1) : 0); }, Y = function (v) { return T + (H - T - B) * (1 - (v - lo) / (hi - lo)); };
    [lo, (lo + hi) / 2, hi].forEach(function (g) {
      svg.appendChild(S("line", { x1: L, x2: W - R, y1: Y(g), y2: Y(g), "class": "wgrid" }));
      var tx = S("text", { x: L - 8, y: Y(g) + 4, "text-anchor": "end", "class": "wax" }); tx.textContent = def.fmt(g); svg.appendChild(tx);
    });
    [[L, "start", data.from], [W - R, "end", data.to]].forEach(function (a) {
      var tx = S("text", { x: a[0], y: H - 6, "text-anchor": a[1], "class": "wax" }); tx.textContent = a[2] === data.to ? "now" : clock(a[2], range); svg.appendChild(tx);
    });
    def.series.forEach(function (s, si) {
      var vals = data.series[s[0]] || [], d = "", area = "", open = false, first = 0, lastI = 0, alone = [];
      vals.forEach(function (v, i) {
        if (v === null) { if (open && si === 0 && def.series.length === 1) { area += "L" + X(lastI) + " " + Y(lo) + "L" + X(first) + " " + Y(lo) + "Z"; } open = false; return; }
        if (!open) { first = i; if (vals[i + 1] === null || vals[i + 1] === undefined) { alone.push(i); } }
        d += (open ? "L" : "M") + X(i).toFixed(1) + " " + Y(v).toFixed(1); area += (open ? "L" : "M") + X(i).toFixed(1) + " " + Y(v).toFixed(1); open = true; lastI = i;
      });
      if (open && si === 0 && def.series.length === 1) { area += "L" + X(lastI) + " " + Y(lo) + "L" + X(first) + " " + Y(lo) + "Z"; svg.appendChild(S("path", { d: area, "class": "warea" })); }
      else if (si === 0 && def.series.length === 1 && area) { svg.appendChild(S("path", { d: area, "class": "warea" })); }
      if (d) { svg.appendChild(S("path", { d: d, "class": "wser s" + si })); }
      alone.forEach(function (i) { svg.appendChild(S("circle", { cx: X(i), cy: Y(vals[i]), r: 2.5, "class": "wdot s" + si })); });
    });
    if (!all.length) {
      var none = S("text", { x: (L + W - R) / 2, y: (T + H - B) / 2 + 4, "text-anchor": "middle", "class": "wax" }); none.textContent = "No readings in this time yet"; svg.appendChild(none);
    }
    var cross = S("line", { y1: T, y2: H - B, "class": "wcross", visibility: "hidden" }); svg.appendChild(cross);
    var dots = def.series.map(function (s, si) { var c = S("circle", { r: 4, "class": "wdot s" + si, visibility: "hidden" }); svg.appendChild(c); return c; });
    var hit = S("rect", { x: L, y: T, width: W - L - R, height: H - T - B, fill: "transparent" }); svg.appendChild(hit);
    var hide = function () { cross.setAttribute("visibility", "hidden"); dots.forEach(function (c) { c.setAttribute("visibility", "hidden"); }); tip.style.display = "none"; };
    var move = function (ev) {
      var box = svg.getBoundingClientRect(), x = ev.clientX - box.left, i = Math.max(0, Math.min(n - 1, Math.round((x - L) / (W - L - R) * (n - 1))));
      var lines = [], any = false;
      def.series.forEach(function (s, si) {
        var v = (data.series[s[0]] || [])[i];
        if (v === null || v === undefined) { dots[si].setAttribute("visibility", "hidden"); return; }
        any = true; dots[si].setAttribute("cx", X(i)); dots[si].setAttribute("cy", Y(v)); dots[si].setAttribute("visibility", "visible");
        lines.push((def.series.length > 1 ? s[1] + "  " : "") + def.fmt(v));
      });
      if (!any) { hide(); return; }
      cross.setAttribute("x1", X(i)); cross.setAttribute("x2", X(i)); cross.setAttribute("visibility", "visible");
      tip.textContent = ""; tip.appendChild(el("b", clock(data.from + (i + 0.5) * data.step, range))); lines.forEach(function (l) { tip.appendChild(el("span", l)); });
      tip.style.display = "block"; var tw = tip.offsetWidth, left = X(i) + 12; if (left + tw > W) { left = X(i) - tw - 12; } tip.style.left = Math.max(0, left) + "px";
    };
    hit.addEventListener("pointermove", move); hit.addEventListener("pointerdown", move); hit.addEventListener("pointerleave", hide);
    plot.insertBefore(svg, tip);
  }
  function drawAll(box) {
    if (!hist) { return; }
    CHARTS.forEach(function (def) { var c = box.querySelector('[data-c="' + def.key + '"]'); if (c) { drawChart(c, def, hist); } });
    var l = hist.latest || {}, fresh = hist.latesttime && hist.to - hist.latesttime < 300, t = function (k, v) { var c = box.querySelector('[data-c="' + k + '"] .wnow'); if (c) { c.textContent = v; } };
    var sub = function (k, v) { var c = box.querySelector('[data-c="' + k + '"] .wsub'); if (c) { c.textContent = v; } };
    if (fresh && l.rx !== null && l.tx !== null) { t("net", rate(l.rx + l.tx)); sub("net", "received " + rate(l.rx) + "  ·  sent " + rate(l.tx)); } else { t("net", "–"); sub("net", "no reading yet"); }
    if (fresh && l.soc !== null) { t("temp", Math.round(l.soc) + " °C"); sub("temp", "processor " + Math.round(l.soc) + " °C" + (l.disk !== null ? "  ·  disk " + Math.round(l.disk) + " °C" : "")); } else { t("temp", "–"); sub("temp", "no reading yet"); }
  }
  function readHistory(box) {
    rpcQuiet("OracleStats", "get", { range: getRange() }).then(function (d) { hist = d; drawAll(box); }).catch(function () {});
  }
  function readMetrics(box) {
    rpcQuiet("System", "getInformation").then(function (i) {
      /* One reading is a snapshot, and the first one is taken while the page itself loads and keeps the processor busy:
         show the average of the last readings and drop that first one as soon as there is a second. */
      var raw = Number(i.cpuUtilization) || 0;
      if (cpuSeen === 1) { cpuLog = []; }
      cpuSeen++; cpuLog.push(raw); if (cpuLog.length > 4) { cpuLog.shift(); }
      var cpu = Math.round(cpuLog.reduce(function (x, y) { return x + y; }, 0) / cpuLog.length), la = i.loadAverage || {};
      var put = function (k, now, sub) { var c = box.querySelector('[data-c="' + k + '"]'); if (c) { c.querySelector(".wnow").textContent = now; c.querySelector(".wsub").textContent = sub; } };
      put("cpu", cpu + "%", "load " + [la["1min"], la["5min"], la["15min"]].map(function (x) { return (Number(x) || 0).toFixed(2); }).join("  "));
      var tot = Number(i.memTotal) || 0, used = Number(i.memUsed) || 0, mp = tot ? 100 * used / tot : 0;
      put("mem", Math.round(mp) + "%", bytes(used) + " of " + bytes(tot));
      var ph = box.querySelector(".phost"); if (ph) { ph.textContent = (i.hostname || "") + "  ·  up " + span(i.uptime) + "  ·  " + (i.kernel || ""); }
    }).catch(function () {});
    rpcQuiet("FileSystemMgmt", "enumerateMountedFilesystems", { includeroot: true }).then(function (list) {
      (list || []).forEach(function (f) {
        var key = f.mountpoint === "/" ? "sys" : (box.querySelector('[data-g="data"]').getAttribute("data-mp") || f.mountpoint);
        if (f.mountpoint !== "/") { if (key !== f.mountpoint) { return; } box.querySelector('[data-g="data"]').setAttribute("data-mp", f.mountpoint); key = "data"; }
        var size = Number(f.size) || 0, free = Number(f.available) || 0, pct = size ? 100 * (size - free) / size : 0;
        setGauge(box, key, pct, Math.round(pct) + "%", bytes(free) + " free of " + bytes(size));
      });
    }).catch(function () {});
  }
  function metrics() {
    var page = document.querySelector("omv-dashboard-page .omv-dashboard-page-container"), box = document.getElementById("oracle-metrics");
    if (!page) {
      if (metricsTimer) { clearInterval(metricsTimer); metricsTimer = null; }
      if (histTimer) { clearInterval(histTimer); histTimer = null; }
      document.documentElement.classList.remove("oracle-metrics-on"); return;
    }
    if (box && page.contains(box)) { return; }
    box = el("div"); box.id = "oracle-metrics";
    var ph = el("div", "", "ph"); ph.appendChild(el("span", "System", "pname")); ph.appendChild(el("span", "", "phost"));
    var seg = el("div", "", "wrange"); seg.setAttribute("role", "group"); seg.setAttribute("aria-label", "Time shown in the charts");
    RANGES.forEach(function (r) {
      var b = el("button", r[0]); b.type = "button"; b.setAttribute("aria-pressed", String(getRange() === r[1]));
      b.addEventListener("click", function () {
        localStorage.setItem(RANGE_KEY, String(r[1]));
        Array.prototype.forEach.call(seg.children, function (c) { c.setAttribute("aria-pressed", String(c === b)); });
        readHistory(box);
      });
      seg.appendChild(b);
    });
    ph.appendChild(seg); box.appendChild(ph);
    var cards = el("div", "", "wcards"); CHARTS.forEach(function (def) { cards.appendChild(chartCard(def)); }); box.appendChild(cards);
    var main = el("div", "", "wmain");
    [["data", "DATA"], ["sys", "SYSTEM"]].forEach(function (g) { main.appendChild(gaugeRow(g[0], g[1])); });
    box.appendChild(main); page.insertBefore(box, page.firstChild);
    document.documentElement.classList.add("oracle-metrics-on");
    /* The stock history graphs are pictures made by the performance statistics service; while that is off they are stale: hide them. */
    rpcQuiet("PerfStats", "get").then(function (s) { document.documentElement.classList.toggle("oracle-norrd", !(s && s.enable)); }).catch(function () {});
    cpuLog = []; cpuSeen = 0; hist = null; readMetrics(box); readHistory(box);
    setTimeout(function () { var b = document.getElementById("oracle-metrics"); if (b) { readMetrics(b); } }, 2500);
    if (metricsTimer) { clearInterval(metricsTimer); }
    metricsTimer = setInterval(function () { var b = document.getElementById("oracle-metrics"); if (b && !document.hidden) { readMetrics(b); } }, 5000);
    if (histTimer) { clearInterval(histTimer); }
    histTimer = setInterval(function () { var b = document.getElementById("oracle-metrics"); if (b && !document.hidden) { readHistory(b); } }, 60000);
    var lastW = 0;
    try { new ResizeObserver(function () { var w = box.clientWidth; if (Math.abs(w - lastW) > 8) { lastW = w; drawAll(box); } }).observe(box); } catch (e) {}
  }
  /* ---- dashboard, administrators only: access, sign-in and file activity records, side by side, each scrollable, each exportable as text ---- */
  var LOGS = [
    { kind: "access", name: "Access", note: "Visits to the web interface, newest first",
      cols: [["time", "Last seen"], ["ip", "Source address"], ["host", "Host name"], ["device", "Device"], ["via", "Network"], ["used", "Used"], ["requests", "Requests"], ["tsuser", "Tailscale user"], ["agent", "Program (user agent)"]], show: 7 },
    { kind: "logins", name: "Sign-ins", note: "Web interface, SSH and file shares",
      cols: [["time", "Time"], ["event", "Event"], ["user", "User"], ["service", "Service"], ["ip", "Source address"], ["host", "Host name"], ["device", "Device"], ["via", "Network"], ["agent", "Program (user agent)"]], show: 8 },
    { kind: "activity", name: "File activity", note: "Web file manager and file shares",
      cols: [["time", "Time"], ["user", "User"], ["action", "Action"], ["item", "Item"], ["via", "Through"], ["ip", "Source address"], ["host", "Host name"]], show: 7 }
  ];
  var logsTimer = null;
  function isAdmin() { try { return JSON.parse(sessionStorage.getItem("permissions") || "{}").role === "admin"; } catch (e) { return false; } }
  function stamp(ts, full) {
    var d = new Date(ts * 1000), p = function (n) { return ("0" + n).slice(-2); };
    var day = full ? d.getFullYear() + "-" + p(d.getMonth() + 1) + "-" + p(d.getDate()) : p(d.getDate()) + " " + ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"][d.getMonth()];
    return day + " " + p(d.getHours()) + ":" + p(d.getMinutes()) + ":" + p(d.getSeconds());
  }
  function fillLog(panel, def, rows) {
    var body = panel.querySelector("tbody"), wrap = panel.querySelector(".lscroll"), keep = wrap.scrollTop;
    body.textContent = "";
    rows.forEach(function (r) {
      var tr = el("tr"); if (r.event === "Failed login" || r.errors > 0 && def.kind === "nope") { tr.className = "bad"; }
      def.cols.slice(0, def.show).forEach(function (c) {
        var v = c[0] === "time" ? stamp(r.time) : (r[c[0]] === undefined || r[c[0]] === null ? "" : String(r[c[0]]));
        var td = el("td", v || "–"); if (c[0] === "item" || c[0] === "agent") { td.title = v; } if (c[0] === "time" && r.agent) { tr.title = r.agent; }
        tr.appendChild(td);
      });
      body.appendChild(tr);
    });
    if (!rows.length) { var tr = el("tr"), td = el("td", "Nothing recorded yet."); td.colSpan = def.show; tr.appendChild(td); body.appendChild(tr); }
    panel.querySelector(".lcount").textContent = rows.length + (rows.length === 1 ? " entry" : " entries");
    wrap.scrollTop = keep;
  }
  function readLogs(box) {
    LOGS.forEach(function (def) {
      rpcQuiet("OracleLogs", "get", { kind: def.kind, limit: 300 }).then(function (d) {
        var p = box.querySelector('[data-log="' + def.kind + '"]'); if (p) { fillLog(p, def, d.rows || []); }
      }).catch(function () {});
    });
  }
  function exportLog(def) {
    rpcQuiet("OracleLogs", "get", { kind: def.kind, limit: 2000 }).then(function (d) {
      var rows = d.rows || [], cols = def.cols, cell = function (r, c) { return c[0] === "time" ? stamp(r.time, true) : String(r[c[0]] === undefined || r[c[0]] === null ? "" : r[c[0]]).replace(/[\t\r\n]+/g, " "); };
      var lines = ["Oracle - " + def.name + " log", def.note, "Exported " + stamp(Math.floor(Date.now() / 1000), true) + ", " + rows.length + " entries, newest first", "",
        cols.map(function (c) { return c[1]; }).join("\t")];
      rows.forEach(function (r) { lines.push(cols.map(function (c) { return cell(r, c); }).join("\t")); });
      var a = document.createElement("a"), now = stamp(Math.floor(Date.now() / 1000), true).replace(/[: ]/g, "-");
      a.href = URL.createObjectURL(new Blob([lines.join("\r\n") + "\r\n"], { type: "text/plain;charset=utf-8" }));
      a.download = "oracle-" + def.kind + "-log-" + now + ".txt"; document.body.appendChild(a); a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    }).catch(function () {});
  }
  function logs() {
    var page = document.querySelector("omv-dashboard-page .omv-dashboard-page-container"), box = document.getElementById("oracle-logs");
    if (!page || !isAdmin()) { if (logsTimer) { clearInterval(logsTimer); logsTimer = null; } if (box && !isAdmin()) { box.remove(); } return; }
    var metricsBox = document.getElementById("oracle-metrics");
    if ((box && page.contains(box)) || !metricsBox) { return; }
    box = el("div"); box.id = "oracle-logs";
    LOGS.forEach(function (def) {
      var p = el("section", "", "lpanel"); p.setAttribute("data-log", def.kind);
      var h = el("div", "", "ph"); h.appendChild(el("span", def.name, "pname")); h.appendChild(el("span", "", "lcount"));
      var ex = el("button", "Export .txt", "lexport"); ex.type = "button"; ex.title = "Save up to 2000 entries of this log as a text file";
      ex.addEventListener("click", function () { exportLog(def); }); h.appendChild(ex); p.appendChild(h);
      var sc = el("div", "", "lscroll"); sc.tabIndex = 0; sc.setAttribute("role", "region"); sc.setAttribute("aria-label", def.name + " log. " + def.note);
      var tb = el("table"), th = el("thead"), tr = el("tr");
      def.cols.slice(0, def.show).forEach(function (c) { tr.appendChild(el("th", c[1])); });
      th.appendChild(tr); tb.appendChild(th); tb.appendChild(el("tbody")); sc.appendChild(tb); p.appendChild(sc); box.appendChild(p);
    });
    var above = document.getElementById("oracle-status") || metricsBox;
    above.parentNode.insertBefore(box, above.nextSibling);
    readLogs(box);
    if (logsTimer) { clearInterval(logsTimer); }
    logsTimer = setInterval(function () { var b = document.getElementById("oracle-logs"); if (b && !document.hidden) { readLogs(b); } }, 30000);
  }
  /* ---- dashboard, administrators only: running services, who is connected, storage and security ---- */
  var STORE_DEF = { key: "store", name: "Used space", series: [["used", "Used"]], fmt: function (v) { return bytes(v); } };
  var STATE_WORD = { running: "Running", down: "Stopped", off: "Off" };
  var statusTimers = [], statusOff = false, storeData = null;
  function getSRange() { var r = Number(localStorage.getItem(SRANGE_KEY)); return SRANGES.some(function (x) { return x[1] === r; }) ? r : 604800; }
  function plural(n, one, many) { return n + " " + (n === 1 ? one : (many || one + "s")); }
  function ago(ts, now) {
    var s = Math.max(0, now - ts);
    return s < 90 ? "just now" : s < 5400 ? Math.round(s / 60) + " min ago" : s < 129600 ? Math.round(s / 3600) + " h ago" : Math.round(s / 86400) + " d ago";
  }
  function when(ts) {
    var d = new Date(ts * 1000), n = new Date(), p = function (x) { return ("0" + x).slice(-2); }, t = p(d.getHours()) + ":" + p(d.getMinutes());
    return d.toDateString() === n.toDateString() ? t : d.getDate() + " " + MONTHS[d.getMonth()] + " " + t;
  }
  function signed(n) { return (n < 0 ? "−" : "+") + bytes(Math.abs(n)); }
  function join(parts) { return parts.filter(function (x) { return x !== "" && x !== null && x !== undefined; }).join("  ·  "); }
  function panel(key, title) {
    var p = el("section", "", "spanel"); p.setAttribute("data-p", key); p.setAttribute("aria-label", title);
    var h = el("div", "", "ph"); h.appendChild(el("span", title, "pname")); h.appendChild(el("span", "", "pnote")); p.appendChild(h);
    p.appendChild(el("div", "", "pbody")); return p;
  }
  function note(p, text, att) { var n = p.querySelector(".pnote"); n.textContent = text; n.classList.toggle("att", !!att); }
  function fillServices(p, d) {
    var body = p.querySelector(".pbody"), list = d.services || [], run = 0, bad = 0, grid = el("div", "", "sgrid");
    list.forEach(function (s) {
      if (s.state === "running") { run++; } else { bad++; }
      var c = el("div", "", "box scard " + s.state), top = el("div", "", "stop"); c.setAttribute("data-s", s.key);
      top.appendChild(el("span", s.name, "sname")); top.appendChild(el("span", STATE_WORD[s.state] || s.state, "sstate")); c.appendChild(top);
      c.appendChild(el("div", s.what, "swhat"));
      c.appendChild(el("div", s.state === "down" && s.stopped && s.stopped.length ? "Not running: " + s.stopped.join(", ") : (s.detail || "–"), "sdetail"));
      c.appendChild(el("div", join([s.since ? "up " + span(d.now - s.since) : "", s.mem ? bytes(s.mem) + " memory" : "",
        s.ports ? (s.ports.indexOf(",") > -1 ? "ports " : "port ") + s.ports : "", s.restarts ? "restarted " + plural(s.restarts, "time") : ""]) || "–", "sfacts"));
      var st = el("div", "", "sstrip"), text = s.avail === null ? "no record yet" : "running " + s.avail + "% of the time";
      st.setAttribute("role", "img"); st.setAttribute("aria-label", "Last 24 hours: " + text);
      String(s.strip || "").split("").forEach(function (ch) { st.appendChild(el("i", "", ch === "u" ? "u" : ch === "d" ? "d" : "")); });
      c.appendChild(st);
      var foot = el("div", "", "sfoot"); foot.appendChild(el("span", "last 24 h")); foot.appendChild(el("span", text)); c.appendChild(foot);
      grid.appendChild(c);
    });
    body.textContent = ""; body.appendChild(grid);
    if (d.off && d.off.length) { body.appendChild(el("div", "Switched off: " + d.off.join(", "), "soff")); }
    note(p, run + " running" + (bad ? "  ·  " + bad + " stopped" : ""), bad);
  }
  function connRow(who, right, on, parts, off) {
    var r = el("div", "", "crow" + (off ? " off" : "")), a = el("div", "", "c1");
    a.appendChild(el("span", who, "cwho")); a.appendChild(el("span", right, "cwhen" + (on ? " on" : ""))); r.appendChild(a);
    var t = join(parts); if (t) { r.appendChild(el("div", t, "c2")); }
    return r;
  }
  function fillConnected(p, d) {
    var c = d.connected || {}, body = p.querySelector(".pbody"), grid = el("div", "", "cgrid");
    var sh = c.shares || [], web = c.web || [], ssh = c.ssh || [], ts = c.tailscale || [], online = ts.filter(function (x) { return x.online; }).length;
    var groups = [
      ["shares", "File shares", plural(sh.length, "device"), "No device is connected to a share.", sh.map(function (r) {
        return connRow(join([r.user, r.device || r.host]), "since " + when(r.since), false,
          [r.ip, r.device && r.host && r.host.toLowerCase() !== r.device.toLowerCase() ? r.host : "", r.via, r.shares && r.shares.length ? r.shares.join(", ") : "no share open",
            r.files ? plural(r.files, "file") + " open" : "", r.encrypted ? "encrypted" : ""]);
      })],
      ["web", "Web interface", plural(web.length, "sign-in"), "Nobody is signed in.", web.map(function (r) {
        return connRow(join([r.user, r.device]), "active " + ago(r.last, d.now), false, [r.ip, r.host, r.via, r.role]);
      })],
      ["ssh", "SSH", plural(ssh.length, "session"), "No open session.", ssh.map(function (r) {
        return connRow(r.user, r.since ? "since " + when(r.since) : "", false, [r.ip, r.host, r.via]);
      })],
      ["tailscale", "Tailscale devices", online + " of " + ts.length + " online", "No other device in the Tailscale network.", ts.map(function (r) {
        return connRow(join([r.name, r.os]), r.online ? "online" : (r.seen ? "seen " + ago(r.seen, d.now) : "offline"), r.online,
          [r.ip, r.online ? (r.active ? (r.direct ? "talking to this NAS, direct link" : "talking to this NAS, relayed") : "idle") : ""], !r.online);
      })]
    ];
    groups.forEach(function (g) {
      var b = el("div", "", "box cgroup"), h = el("div", "", "bhead"); b.setAttribute("data-g", g[0]);
      h.appendChild(el("span", g[1])); h.appendChild(el("span", g[2])); b.appendChild(h);
      if (g[4].length) { g[4].forEach(function (r) { b.appendChild(r); }); } else { b.appendChild(el("div", g[3], "none")); }
      grid.appendChild(b);
    });
    body.textContent = ""; body.appendChild(grid);
    var n = sh.length + web.length + ssh.length;
    note(p, plural(n, "connection") + " now  ·  " + plural(online, "Tailscale device") + " online");
  }
  function drawStorage(p) {
    var d = storeData, card = p.querySelector('[data-c="store"]'); if (!d || !card) { return; }
    drawChart(card, STORE_DEF, d);
  }
  function fillStorage(p, d) {
    storeData = d;
    var body = p.querySelector(".pbody"), wrap = body.querySelector(".stwrap");
    if (!wrap) {
      wrap = el("div", "", "stwrap"); wrap.appendChild(chartCard(STORE_DEF));
      var b = el("div", "", "box shbox"), h = el("div", "", "bhead"); h.appendChild(el("span", "Shared folders")); h.appendChild(el("span", "", "shtotal")); b.appendChild(h);
      b.appendChild(el("div", "", "shrows")); wrap.appendChild(b); body.appendChild(wrap);
    }
    var card = wrap.querySelector('[data-c="store"]'), label = SRANGES.filter(function (x) { return x[1] === d.to - d.from; }).map(function (x) { return x[0]; }).join("");
    if (d.used === null || d.used === undefined) {
      card.querySelector(".wnow").textContent = "–"; card.querySelector(".wsub").textContent = "The first measurement is still to come";
      note(p, "not measured yet"); drawStorage(p); return;
    }
    var short = d.since && d.since - d.from > 0.15 * (d.to - d.from), over = short ? "since " + when(d.since) + ", when recording began" : "in the last " + label;
    card.querySelector(".wnow").textContent = bytes(d.used);
    card.querySelector(".wsub").textContent = (d.grown === null ? "" : (d.grown === 0 ? "no change" : signed(d.grown)) + " " + over + "  ·  ") + "of " + bytes(d.size);
    var rows = wrap.querySelector(".shrows"), list = d.shares || [], total = list.reduce(function (a, s) { return a + s.bytes; }, 0);
    rows.textContent = "";
    list.forEach(function (s) {
      var r = el("div", "", "shrow"), line = el("div", "", "shline"), g = el("div", "", "gauge"), f = el("i");
      f.style.width = (total ? Math.max(s.bytes ? 0.5 : 0, 100 * s.bytes / total) : 0) + "%"; g.appendChild(f);
      var nm = el("span", s.name, "shname"); nm.title = s.name; line.appendChild(nm); line.appendChild(g); line.appendChild(el("span", bytes(s.bytes), "shval")); r.appendChild(line);
      r.appendChild(el("div", join([total ? (100 * s.bytes / total < 0.1 && s.bytes ? "under 0.1" : (100 * s.bytes / total).toFixed(1)) + "% of the shared data" : "",
        s.grown === null ? "new" : (s.grown === 0 ? "no change" : signed(s.grown)), s.trash ? bytes(s.trash) + " in trash" : "trash empty"]), "shsub"));
      rows.appendChild(r);
    });
    if (!list.length) { rows.appendChild(el("div", "No shared folder is set up.", "none")); }
    wrap.querySelector(".shtotal").textContent = bytes(total) + " in " + plural(list.length, "folder");
    note(p, "measured " + ago(d.measured || d.updated, d.now) + "  ·  change shown " + over);
    drawStorage(p);
  }
  function fillSecurity(p, d) {
    var body = p.querySelector(".pbody"), wrap = el("div", "", "secwrap"), checks = el("div", "", "box checks"), side = el("div", "", "secside");
    (d.checks || []).forEach(function (c) {
      var r = el("div", "", "chk " + c.state); r.setAttribute("data-k", c.key);
      var m = el("span", "", "mark"); m.setAttribute("role", "img"); m.setAttribute("aria-label", { ok: "Fine", warn: "Worth a look", bad: "Needs attention", info: "For information" }[c.state] || "");
      r.appendChild(m); r.appendChild(el("span", c.label, "clab")); r.appendChild(el("span", c.value, "cval"));
      var nt = join([c.time ? when(c.time) : "", c.note]); if (nt) { r.appendChild(el("span", nt, "cnote")); }
      checks.appendChild(r);
    });
    var days = d.days || [], top = Math.max.apply(null, days.map(function (x) { return x.failed; }).concat([1]));
    var db = el("div", "", "box dbox"), dh = el("div", "", "bhead"); dh.appendChild(el("span", "Failed sign-ins per day")); dh.appendChild(el("span", d.failed7 + " in 7 days")); db.appendChild(dh);
    var bars = el("div", "", "dbars"); bars.setAttribute("role", "img");
    bars.setAttribute("aria-label", "Failed sign-ins per day: " + days.map(function (x) { return x.label + " " + x.failed; }).join(", "));
    days.forEach(function (x) {
      var b = el("div", "", "dbar"), col = el("div", "", "dcol"), f = el("i"); f.style.height = (x.failed ? Math.max(4, 100 * x.failed / top) : 0) + "%"; col.appendChild(f);
      b.title = x.day + ": " + x.failed + " failed, " + x.ok + " successful";
      b.appendChild(el("span", String(x.failed), "dn")); b.appendChild(col); b.appendChild(el("span", x.label, "dl")); bars.appendChild(b);
    });
    db.appendChild(bars); side.appendChild(db);
    var sb = el("div", "", "box srcbox"), sh = el("div", "", "bhead"), src = d.sources || []; sh.appendChild(el("span", "Where failed sign-ins came from")); sh.appendChild(el("span", plural(src.length, "source"))); sb.appendChild(sh);
    if (src.length) {
      var sc = el("div", "", "srcscroll"), tb = el("table"), th = el("thead"), hr = el("tr"), tbody = el("tbody"); sc.tabIndex = 0; sc.setAttribute("role", "region"); sc.setAttribute("aria-label", "Sources of failed sign-ins in the last 7 days");
      ["Source address", "Host name", "Network", "Tries", "Last", "Users tried", "Service"].forEach(function (t) { hr.appendChild(el("th", t)); });
      th.appendChild(hr); tb.appendChild(th);
      src.forEach(function (s) {
        var tr = el("tr"); [s.ip, s.host, s.via, String(s.tries), when(s.last), (s.users || []).join(", "), (s.services || []).join(", ")].forEach(function (v) { var td = el("td", v || "–"); td.title = v || ""; tr.appendChild(td); });
        tbody.appendChild(tr);
      });
      tb.appendChild(tbody); sc.appendChild(tb); sb.appendChild(sc);
    } else { sb.appendChild(el("div", "No failed sign-in in the last 7 days.", "none")); }
    side.appendChild(sb); wrap.appendChild(checks); wrap.appendChild(side);
    var old = body.querySelector(".srcscroll"), keep = old ? old.scrollTop : 0;
    body.textContent = ""; body.appendChild(wrap);
    var now = body.querySelector(".srcscroll"); if (now) { now.scrollTop = keep; }
    note(p, d.attention ? plural(d.attention, "point") + " to look at" : "nothing needs attention", d.attention);
  }
  function kv(box, k, v, cls) {
    if (v === "" || v === null || v === undefined) { return; }
    var r = el("div", "", "kv"); r.appendChild(el("span", k, "kk")); r.appendChild(el("span", String(v), "kvv" + (cls ? " " + cls : ""))); box.appendChild(r);
  }
  function copyText(s) {
    if (navigator.clipboard && navigator.clipboard.writeText) { return navigator.clipboard.writeText(s); }
    return new Promise(function (ok, no) {
      var t = el("textarea"); t.value = s; t.setAttribute("readonly", ""); t.style.cssText = "position:fixed;top:0;left:0;opacity:0";
      document.body.appendChild(t); t.select(); var done = false; try { done = document.execCommand("copy"); } catch (e) {} t.remove(); if (done) { ok(); } else { no(); }
    });
  }
  /* a row whose addresses are buttons: one press copies that address */
  function kvCopy(box, k, v) {
    var r = el("div", "", "kv"), val = el("span", "", "kvv cps"), re = /(https?:\/\/[^\s)]+|smb:\/\/[^\s)]+|\\\\[^\s)]+)/g, at = 0, m;
    r.appendChild(el("span", k, "kk"));
    var plain = function (s) { s = s.replace(/[()]/g, "").trim().replace(/:$/, ""); if (s.trim()) { val.appendChild(el("span", s.trim(), "cpt")); } };
    while ((m = re.exec(v))) {
      plain(v.slice(at, m.index)); at = m.index + m[0].length;
      (function (addr) {
        var b = el("button", addr, "cp"); b.type = "button"; b.title = "Copy " + addr; b.setAttribute("aria-label", "Copy " + addr);
        b.addEventListener("click", function () {
          copyText(addr).then(function () { b.classList.add("done"); b.setAttribute("aria-label", "Copied " + addr); setTimeout(function () { b.classList.remove("done"); b.setAttribute("aria-label", "Copy " + addr); }, 1600); })
            .catch(function () { b.classList.add("fail"); setTimeout(function () { b.classList.remove("fail"); }, 1600); });
        });
        val.appendChild(b);
      })(m[0]);
    }
    plain(v.slice(at)); r.appendChild(val); box.appendChild(r);
  }
  function fillNetwork(p, d) {
    var n = d.network || {}, body = p.querySelector(".pbody"), grid = el("div", "", "cgrid"), first = "";
    var group = function (key, title, right) {
      var b = el("div", "", "box ngroup"), h = el("div", "", "bhead"); b.setAttribute("data-n", key); h.appendChild(el("span", title)); h.appendChild(el("span", right || "")); b.appendChild(h); grid.appendChild(b); return b;
    };
    (n.ifaces || []).forEach(function (i) {
      var b = group("lan", "Home network  ·  " + i.name, i.up ? "connected" : "not connected");
      if (!first && i.v4.length) { first = i.v4[0].split("/")[0]; }
      kv(b, "IP address", i.v4.join(", ") || "none", "big"); kv(b, "Given by", i.v4.length ? (i.dhcp ? "the router (DHCP)" : "fixed setting") : "");
      if (n.gwdev === i.name) { kv(b, "Router", n.gateway); kv(b, "Name servers", (n.dns || []).join(", ")); kv(b, "Search domain", (n.search || []).join(", ")); }
      kv(b, "IPv6", i.v6.join(", ")); kv(b, "Link", i.speed ? (i.speed >= 1000 ? i.speed / 1000 + " Gbit/s" : i.speed + " Mbit/s") + (i.duplex ? ", " + i.duplex + " duplex" : "") : "");
      kv(b, "Hardware address", i.mac); kv(b, "Since start", "received " + bytes(i.rx) + "  ·  sent " + bytes(i.tx));
    });
    var t = n.tailscale;
    if (t) {
      var on = t.state === "Running", b = group("ts", "Tailscale", on ? "connected" : (t.state || "off"));
      kv(b, "Tailscale IP", t.ip4, "big"); kv(b, "Name", t.name); kv(b, "IPv6", t.ip6);
      kv(b, "Answers on it", join([t.web ? "web interface" : "", t.smb ? "file shares" : "", t.ssh ? "SSH" : ""]) || "nothing");
      kv(b, "Certificate", t.cert ? "trusted, renewed by Tailscale" : "the one made on this NAS"); kv(b, "Relay region", t.relay ? t.relay.toUpperCase() + " (used when no direct link)" : "");
      if (t.expires) { var days = Math.floor((t.expires - d.now) / 86400), dt = new Date(t.expires * 1000); kv(b, "Sign-in lasts until", dt.getDate() + " " + MONTHS[dt.getMonth()] + " " + dt.getFullYear() + (days < 0 ? "  ·  expired" : "  ·  " + days + " days"), days < 30 ? "warn" : ""); }
    }
    var r = group("reach", "How to open " + (n.host || "this NAS"), "");
    (n.reach || []).forEach(function (x) { kvCopy(r, x.where, String(x.value || "")); });
    body.textContent = ""; body.appendChild(grid);
    note(p, join([n.host, first, t && t.ip4 ? "Tailscale " + t.ip4 : ""]));
  }
  function hideStockServices() {
    /* the stock Services and Network interfaces tiles: the Services and Network information panels say the same and more */
    Array.prototype.forEach.call(document.querySelectorAll("omv-dashboard-page .widgets-container mat-card-title"), function (t) {
      var name = t.textContent.trim().toLowerCase(); if (name !== "services" && name !== "network interfaces") { return; }
      var w = t.closest(".widgets-container > div"); if (w && !w.hasAttribute("data-oracle-hidden")) { w.setAttribute("data-oracle-hidden", "1"); }
    });
  }
  function readLive(box) {
    return rpcQuiet("OracleStatus", "live").then(function (d) {
      var a = box.querySelector('[data-p="services"]'), b = box.querySelector('[data-p="connected"]');
      var c = box.querySelector('[data-p="network"]');
      if (a) { fillServices(a, d); } if (b) { fillConnected(b, d); } if (c) { fillNetwork(c, d); }
      document.documentElement.classList.add("oracle-status-on");
    });
  }
  function readStorage(box) {
    rpcQuiet("OracleStatus", "storage", { range: getSRange() }).then(function (d) { var p = box.querySelector('[data-p="storage"]'); if (p) { fillStorage(p, d); } }).catch(function () {});
  }
  function readSecurity(box) {
    rpcQuiet("OracleStatus", "security").then(function (d) { var p = box.querySelector('[data-p="security"]'); if (p) { fillSecurity(p, d); } }).catch(function () {});
  }
  function status() {
    var page = document.querySelector("omv-dashboard-page .omv-dashboard-page-container"), box = document.getElementById("oracle-status");
    if (!page || !isAdmin() || statusOff) {
      statusTimers.forEach(clearInterval); statusTimers = [];
      if (box && (!isAdmin() || statusOff)) { box.remove(); }
      document.documentElement.classList.remove("oracle-status-on"); return;
    }
    hideStockServices();
    var metricsBox = document.getElementById("oracle-metrics");
    if ((box && page.contains(box)) || !metricsBox) { return; }
    box = el("div"); box.id = "oracle-status";
    [["services", "Services"], ["network", "Network information"], ["connected", "Connected now"], ["storage", "Storage"], ["security", "Security"]].forEach(function (x) { box.appendChild(panel(x[0], x[1])); });
    var sp = box.querySelector('[data-p="storage"]'), seg = el("div", "", "wrange"); seg.setAttribute("role", "group"); seg.setAttribute("aria-label", "Time shown in the storage chart");
    SRANGES.forEach(function (r) {
      var b = el("button", r[0]); b.type = "button"; b.setAttribute("aria-pressed", String(getSRange() === r[1]));
      b.addEventListener("click", function () {
        localStorage.setItem(SRANGE_KEY, String(r[1]));
        Array.prototype.forEach.call(seg.children, function (c) { c.setAttribute("aria-pressed", String(c === b)); });
        readStorage(box);
      });
      seg.appendChild(b);
    });
    sp.querySelector(".ph").appendChild(seg);
    metricsBox.parentNode.insertBefore(box, metricsBox.nextSibling);
    storeData = null;
    /* a signed-in user who only claims to be an administrator is refused by the NAS: show nothing then */
    readLive(box).catch(function () { statusOff = true; });
    readStorage(box); readSecurity(box);
    statusTimers.forEach(clearInterval);
    var each = function (ms, fn) { statusTimers.push(setInterval(function () { var b = document.getElementById("oracle-status"); if (b && !document.hidden) { fn(b); } }, ms)); };
    each(20000, function (b) { readLive(b).catch(function () {}); }); each(120000, readSecurity); each(300000, readStorage);
    var lastW = 0;
    try { new ResizeObserver(function () { var w = box.clientWidth; if (Math.abs(w - lastW) > 8) { lastW = w; drawStorage(sp); } }).observe(box); } catch (e) {}
  }
  /* ---- sign-in: come back to where you were, and "Stay signed in" ----
     Stay signed in: a tick box on the sign-in page. With it, the NAS gives this browser a key
     (oracle-keep.php) and a session that has run out is renewed without the password.
     Coming back: a File Explorer page that finds itself signed out leaves its address in
     "oracle.return"; after signing in the browser is sent back there. Inside this interface the
     last page is remembered the same way. */
  var KEEP_WANT = "oracle.keep.want", KEEP_ON = "oracle.keep", RETURN = "oracle.return", LAST = "oracle.last";
  var wasLogin = false, resumeTried = false, settling = false;
  function keepCall(action) {
    return fetch("oracle-keep.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest" }, body: JSON.stringify({ action: action }) })
      .then(function (r) { return r.json().catch(function () { return {}; }); });
  }
  function stored(key, maxAge) {
    var v = null; try { v = JSON.parse(localStorage.getItem(key) || "null"); } catch (e) {}
    return v && typeof v.to === "string" && Date.now() - Number(v.at) < maxAge ? v.to : "";
  }
  function goBack(fresh, last) {
    /* only this NAS's own File Explorer pages are accepted as a place to return to */
    var to = stored(RETURN, 30 * 60000); try { localStorage.removeItem(RETURN); } catch (e) {}
    if (/^fmx-(browse|view|upload)\.php(\?[^#]*)?(#.*)?$/.test(to)) { location.replace(to); return; }
    var page = /^#\/(?!login)[\w\-\/.%=?&:]*$/.test(last) ? last : "";
    if (fresh) { location.replace(location.pathname + (page || "#/dashboard")); location.reload(); }
    else if (page && page !== location.hash && /^#\/dashboard/.test(location.hash)) { location.hash = page; }
  }
  function cover(on) {
    var c = document.getElementById("oracle-resume");
    if (on && !c) { c = el("div", "Signing you back in …"); c.id = "oracle-resume"; c.setAttribute("role", "status"); document.body.appendChild(c); }
    else if (!on && c) { c.remove(); }
  }
  function keepBox() {
    var card = document.querySelector("omv-login-page mat-card-content"); if (!card || document.getElementById("oracle-keep")) { return; }
    var l = el("label"), c = el("input"); l.id = "oracle-keep"; c.type = "checkbox"; c.checked = localStorage.getItem(KEEP_WANT) === "1";
    c.addEventListener("change", function () { try { localStorage.setItem(KEEP_WANT, c.checked ? "1" : "0"); } catch (e) {} });
    l.appendChild(c); l.appendChild(el("span", "Stay signed in on this device"));
    var h = el("div", "No automatic sign-out. Ends when you sign out here, or after 90 days without use."); h.id = "oracle-keep-hint";
    card.appendChild(l); card.appendChild(h);
  }
  function signin() {
    var onLogin = !!document.querySelector("omv-login-page"), user = sessionStorage.getItem("username");
    if (onLogin) {
      keepBox();
      if (!wasLogin) { wasLogin = true; resumeTried = false; }
      if (!resumeTried && localStorage.getItem(KEEP_ON) === "1") {
        resumeTried = true;
        /* never go round in circles: three tries within a minute and the sign-in page stays */
        var tries = []; try { tries = JSON.parse(sessionStorage.getItem("oracle.resumes") || "[]").filter(function (t) { return Date.now() - t < 60000; }); } catch (e) {}
        if (tries.length >= 3) { return; }
        tries.push(Date.now()); try { sessionStorage.setItem("oracle.resumes", JSON.stringify(tries)); } catch (e) {}
        cover(true);
        keepCall("resume").then(function (j) {
          if (j && j.ok) {
            sessionStorage.setItem("username", j.username); sessionStorage.setItem("permissions", JSON.stringify(j.permissions));
            goBack(true, stored(LAST, 12 * 3600000));
          } else { localStorage.removeItem(KEEP_ON); cover(false); }
        }).catch(function () { cover(false); });
      }
      return;
    }
    if (!user || settling) { return; }
    if (wasLogin) {
      /* just signed in with the password */
      wasLogin = false; settling = true;
      var want = localStorage.getItem(KEEP_WANT) === "1", last = stored(LAST, 12 * 3600000);
      keepCall(want ? "issue" : "forget").then(function (j) {
        if (want && j && j.ok) { localStorage.setItem(KEEP_ON, "1"); } else { localStorage.removeItem(KEEP_ON); }
      }).catch(function () {}).then(function () { settling = false; goBack(false, last); });
      return;
    }
    if (/^#\/(?!login)/.test(location.hash)) { try { localStorage.setItem(LAST, JSON.stringify({ to: location.hash, at: Date.now() })); } catch (e) {} }
    stayAlive();
  }
  /* With "Stay signed in": the interface signs an idle tab out by itself after the set time, and
     the NAS ends a session that is not used. Every few minutes, count as activity for the
     interface and use the session once, so an open tab is never signed out. */
  var aliveAt = Date.now();
  function stayAlive() {
    if (localStorage.getItem(KEEP_ON) !== "1" || Date.now() - aliveAt < 4 * 60000) { return; }
    aliveAt = Date.now();
    try { window.dispatchEvent(new Event("mousemove")); } catch (e) {}
    fetch("rpc.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ service: "WebGui", method: "getAutoLogoutSettings", params: null, options: null }) }).catch(function () {});
  }
  function watchLogout() {
    /* "Logout" in the user menu also ends the key of this browser */
    var isOut = function (b) { return typeof b === "string" && /"service"\s*:\s*"Session"/i.test(b) && /"method"\s*:\s*"logout"/i.test(b); };
    /* the interface sends the same request when it signs an idle tab out by itself; only a press on
       "Logout" ends the key, so an idle sign-out is followed by signing back in */
    var pressed = 0;
    document.addEventListener("click", function (e) {
      var b = e.target && e.target.closest ? e.target.closest("button, a, [mat-menu-item], [role=menuitem]") : null;
      if (b && b.querySelector('mat-icon[data-mat-icon-name="logout-variant"]')) { pressed = Date.now(); }
    }, true);
    var out = function () {
      if (Date.now() - pressed > 10000 && localStorage.getItem(KEEP_ON) === "1") { return; }
      try { localStorage.removeItem(KEEP_ON); localStorage.removeItem(LAST); } catch (e) {} keepCall("forget").catch(function () {});
    };
    try { var send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function (b) { try { if (isOut(b)) { out(); } } catch (e) {} return send.apply(this, arguments); }; } catch (e) {}
    try { var f = window.fetch; window.fetch = function (u, o) { try { if (o && isOut(o.body)) { out(); } } catch (e) {} return f.apply(this, arguments); }; } catch (e) {}
  }
  /* ===== shell (2026-12-17): menu extras, search that jumps to any page, phone bar, table labels ===== */
  var RAIL_KEY = "oracle.rail", FILES_URL = "fmx-browse.php";
  var IC = {
    find: "M9.5 3a6.5 6.5 0 0 1 5.2 10.4l5 5-1.4 1.4-5-5A6.5 6.5 0 1 1 9.5 3m0 2a4.5 4.5 0 1 0 0 9 4.5 4.5 0 0 0 0-9z",
    files: "M10 4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h6z",
    dash: "M3 3h8v10H3V3m10 0h8v6h-8V3M3 15h8v6H3v-6m10-4h8v10h-8V11z",
    menu: "M3 6h18v2H3V6m0 5h18v2H3v-2m0 5h18v2H3v-2z",
    rail: "M3 4h18v16H3V4m2 2v12h4V6H5m6 0v12h8V6h-8z"
  };
  function svg(d) { return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"/></svg>'; }
  function mk(tag, id, html) { var e = document.createElement(tag); if (id) { e.id = id; } if (html) { e.innerHTML = html; } return e; }
  function signedIn() { return !!document.querySelector("omv-top-bar") && !document.querySelector("omv-login-page"); }

  function applyRail() {
    var on = false; try { on = localStorage.getItem(RAIL_KEY) === "1"; } catch (e) {}
    document.documentElement.classList.toggle("oracle-rail", on);
    var b = document.getElementById("oracle-rail-btn");
    if (b) { b.setAttribute("aria-pressed", on ? "true" : "false"); b.title = on ? "Keep the menu open" : "Shrink the menu to icons"; b.setAttribute("aria-label", b.title); }
  }
  window.addEventListener("storage", function (e) { if (e.key === RAIL_KEY) { applyRail(); } });

  function navExtras() {
    var nav = document.querySelector(".omv-navigation-bar");
    if (!nav) { return; }
    if (!nav.querySelector("#oracle-navtop")) {
      var top = mk("div", "oracle-navtop");
      var f = mk("button", "oracle-find", svg(IC.find) + "<span>Go to a page</span><kbd>Ctrl K</kbd>"); f.type = "button";
      f.addEventListener("click", function () { openPalette(); });
      var a = mk("a", "oracle-files", svg(IC.files) + "<span>Files</span>"); a.href = FILES_URL; a.title = "Open the File Explorer";
      top.appendChild(f); top.appendChild(a);
      var content = nav.querySelector(":scope > .content");
      nav.insertBefore(top, content || null);
    }
    if (!nav.querySelector("#oracle-navfoot")) {
      var foot = mk("div", "oracle-navfoot");
      var lab = mk("label", null, "Theme"); lab.setAttribute("for", "oracle-theme-sel");
      var r = mk("button", "oracle-rail-btn", svg(IC.rail)); r.type = "button";
      r.addEventListener("click", function () {
        var on = document.documentElement.classList.contains("oracle-rail");
        try { localStorage.setItem(RAIL_KEY, on ? "0" : "1"); } catch (e) {}
        applyRail();
        try { window.dispatchEvent(new Event("resize")); } catch (e) {}
      });
      foot.appendChild(lab); foot.appendChild(r);
      nav.appendChild(foot);
      applyRail();
    }
    var bar = document.querySelector("omv-top-bar mat-toolbar");
    if (bar && !bar.querySelector("#oracle-find-top")) {
      var t = mk("button", "oracle-find-top", svg(IC.find) + "<span>Go to a page</span><kbd>Ctrl K</kbd>"); t.type = "button";
      t.title = "Go to a page (Ctrl K)"; t.setAttribute("aria-label", "Go to a page");
      t.addEventListener("click", function () { openPalette(); });
      var btns = bar.querySelectorAll(":scope > button");
      bar.insertBefore(t, btns.length > 1 ? btns[1] : null);
    }
  }

  /* pages of the interface, from its own menu file */
  var pages = null, pagesAsked = false;
  function loadPages() {
    if (pagesAsked) { return; }
    pagesAsked = true;
    fetch("assets/navigation-config.json", { credentials: "same-origin" }).then(function (r) { return r.ok ? r.json() : []; }).then(function (list) {
      var admin = true;
      try { admin = /admin/.test(sessionStorage.getItem("permissions") || "admin"); } catch (e) {}
      var by = {}; list.forEach(function (x) { if (x && x.path) { by[x.path] = x; } });
      var kids = {}; list.forEach(function (x) { var p = x.path.split("."); p.pop(); if (p.length) { kids[p.join(".")] = true; } });
      var out = [];
      list.forEach(function (x) {
        if (!x || !x.path || !x.url || !x.text) { return; }
        var parts = x.path.split("."), trail = [], ok = true, i, anc;
        for (i = 1; i <= parts.length; i++) {
          anc = by[parts.slice(0, i).join(".")];
          if (!anc) { continue; }
          var role = anc.permissions && anc.permissions.role;
          if (role && role.indexOf(admin ? "admin" : "user") < 0) { ok = false; }
          if (i < parts.length) { trail.push(anc.text); }
        }
        if (!ok) { return; }
        out.push({ text: x.text, trail: trail.length ? trail.join(" / ") : (kids[x.path] ? "Section" : ""), sort: trail.concat([x.text]).join(" / "), url: "#" + x.url,
          hay: (trail.join(" ") + " " + x.text + " " + x.path.replace(/[.\-]/g, " ")).toLowerCase() });
      });
      out.sort(function (a, b) { return a.sort.localeCompare(b.sort); });
      out.unshift({ text: "File Explorer", trail: "Browse, upload and share files", url: FILES_URL, section: false, hay: "file explorer files browse upload folders share" });
      pages = out;
      var p = document.getElementById("oracle-palette"); if (p && p._draw) { p._draw(); }
    }).catch(function () { pages = []; pagesAsked = false; });
  }
  function go(url) {
    if (url.charAt(0) === "#") { if (location.hash !== url) { location.hash = url; } } else { location.href = url; }
  }
  function closePalette() {
    var p = document.getElementById("oracle-palette");
    if (p) { var back = p._back; p.remove(); if (back && back.focus && document.contains(back)) { try { back.focus(); } catch (e) {} } }
  }
  function openPalette() {
    if (!signedIn()) { return; }
    if (document.getElementById("oracle-palette")) { closePalette(); return; }
    loadPages();
    var p = mk("div", "oracle-palette"); p._back = document.activeElement;
    p.setAttribute("role", "dialog"); p.setAttribute("aria-modal", "true"); p.setAttribute("aria-label", "Go to a page");
    p.innerHTML = '<div class="pbox"><div class="pin">' + svg(IC.find) +
      '<input type="text" placeholder="Go to a page" autocomplete="off" autocapitalize="off" spellcheck="false" aria-label="Go to a page" aria-controls="oracle-plist">' +
      '<button type="button" class="pclose" aria-label="Close">Esc</button></div><div class="plist" id="oracle-plist" role="listbox"></div>' +
      '<div class="pfoot"><span><kbd>&uarr;</kbd> <kbd>&darr;</kbd> choose</span><span><kbd>Enter</kbd> open</span><span><kbd>Esc</kbd> close</span></div></div>';
    var input = p.querySelector("input"), list = p.querySelector(".plist"), sel = 0, shown = [];
    function draw() {
      var q = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      list.textContent = "";
      if (pages === null) { list.appendChild(mk("div", null, "Loading the pages …")).className = "pnone"; shown = []; return; }
      shown = pages.filter(function (x) { return q.every(function (w) { return x.hay.indexOf(w) >= 0; }); });
      if (q.length) {
        shown.sort(function (a, b) {
          function rank(x) { var t = x.text.toLowerCase(); return t === q.join(" ") ? 0 : t.indexOf(q[0]) === 0 ? 1 : t.indexOf(q[0]) > 0 ? 2 : 3; }
          return rank(a) - rank(b);
        });
      }
      if (!shown.length) { list.appendChild(mk("div", null, "No page with that name.")).className = "pnone"; return; }
      if (sel >= shown.length) { sel = shown.length - 1; }
      if (!q.length) { list.appendChild(mk("div", null, "All pages")).className = "phead"; }
      shown.forEach(function (x, i) {
        var b = document.createElement("button"); b.type = "button"; b.className = "pitem" + (i === sel ? " on" : ""); b.setAttribute("role", "option"); b.setAttribute("aria-selected", i === sel ? "true" : "false");
        var t = document.createElement("b"); t.textContent = x.text; b.appendChild(t);
        if (x.trail) { var s = document.createElement("i"); s.textContent = x.trail; b.appendChild(s); }
        b.addEventListener("click", function () { closePalette(); go(x.url); });
        b.addEventListener("mousemove", function () { if (sel !== i) { sel = i; mark(); } });
        list.appendChild(b);
      });
    }
    function mark() {
      Array.prototype.forEach.call(list.querySelectorAll(".pitem"), function (b, i) {
        b.classList.toggle("on", i === sel); b.setAttribute("aria-selected", i === sel ? "true" : "false");
        if (i === sel && b.scrollIntoView) { b.scrollIntoView({ block: "nearest" }); }
      });
    }
    p._draw = draw;
    input.addEventListener("input", function () { sel = 0; draw(); });
    p.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { e.preventDefault(); e.stopPropagation(); closePalette(); }
      else if (e.key === "ArrowDown") { e.preventDefault(); if (shown.length) { sel = (sel + 1) % shown.length; mark(); } }
      else if (e.key === "ArrowUp") { e.preventDefault(); if (shown.length) { sel = (sel - 1 + shown.length) % shown.length; mark(); } }
      else if (e.key === "Enter") { e.preventDefault(); if (shown[sel]) { var u = shown[sel].url; closePalette(); go(u); } }
      else if (e.key === "Tab") { e.preventDefault(); input.focus(); }
    });
    p.addEventListener("click", function (e) { if (e.target === p) { closePalette(); } });   /* on click, not on press: a press that closes lets the click land on what is underneath */
    p.querySelector(".pclose").addEventListener("click", closePalette);
    document.body.appendChild(p);
    draw(); input.focus();
  }
  function typing(t) {
    if (!t || !t.tagName) { return false; }
    var n = t.tagName.toLowerCase();
    return n === "input" || n === "textarea" || n === "select" || t.isContentEditable;
  }
  function watchKeys() {
    document.addEventListener("keydown", function (e) {
      if (!signedIn()) { return; }
      var k = (e.key || "").toLowerCase();
      if ((e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey && k === "k") { e.preventDefault(); openPalette(); return; }
      if (k === "/" && !e.ctrlKey && !e.metaKey && !e.altKey && !typing(e.target) && !document.querySelector(".cdk-overlay-container .mat-mdc-dialog-container")) { e.preventDefault(); openPalette(); }
    }, true);
    window.addEventListener("hashchange", function () { closePalette(); tabsMark(); });
  }

  /* phone: bar at the bottom */
  function drawerOpen() { var d = document.getElementById("omv-workbench-navigation"); return !!d && d.classList.contains("mat-drawer-opened"); }
  function toggleMenu() { var b = document.querySelector("omv-top-bar mat-toolbar > button"); if (b) { b.click(); } }
  function tabsMark() {
    var t = document.getElementById("oracle-tabs"); if (!t) { return; }
    var dash = /^#\/dashboard/.test(location.hash);
    t.querySelector("[data-t=dash]").classList.toggle("on", dash && !(drawerOpen() && innerWidth <= 700));
    t.querySelector("[data-t=menu]").classList.toggle("on", drawerOpen() && innerWidth <= 700);
  }
  function tabs() {
    var have = document.getElementById("oracle-tabs");
    if (!signedIn()) { if (have) { have.remove(); } closePalette(); return; }
    if (!have) {
      have = mk("nav", "oracle-tabs"); have.setAttribute("aria-label", "Main");
      [["dash", "Dashboard", IC.dash], ["files", "Files", IC.files], ["find", "Search", IC.find], ["menu", "Menu", IC.menu]].forEach(function (x) {
        var b = mk("button", null, svg(x[2]) + "<span>" + x[1] + "</span>"); b.type = "button"; b.setAttribute("data-t", x[0]);
        b.addEventListener("click", function () {
          if (x[0] === "menu") { closePalette(); toggleMenu(); setTimeout(tabsMark, 350); return; }
          if (drawerOpen() && innerWidth <= 700) { toggleMenu(); }
          if (x[0] === "dash") { closePalette(); go("#/dashboard"); }
          else if (x[0] === "files") { go(FILES_URL); }
          else { openPalette(); }
        });
        have.appendChild(b);
      });
      document.body.appendChild(have);
    }
    tabsMark();
  }

  /* tables: every cell knows its column name (phone cards) and shows its full text on hover */
  function tableLabels() {
    var tables = document.querySelectorAll("ngx-datatable"), i;
    for (i = 0; i < tables.length; i++) {
      var heads = Array.prototype.map.call(tables[i].querySelectorAll("datatable-header datatable-header-cell"), function (h) { return h.textContent.replace(/\s+/g, " ").trim(); });
      var rows = tables[i].querySelectorAll("datatable-body-row"), r;
      for (r = 0; r < rows.length; r++) {
        var cells = rows[r].querySelectorAll("datatable-body-cell"), c;
        for (c = 0; c < cells.length; c++) {
          var name = heads[c] || "";
          if (cells[c].getAttribute("data-label") !== name) { cells[c].setAttribute("data-label", name); }
          var lab = cells[c].querySelector(".datatable-body-cell-label");
          if (lab && !lab.querySelector("mat-chip, button, mat-checkbox, mat-slide-toggle")) {
            var txt = lab.textContent.replace(/\s+/g, " ").trim();
            if (txt.length > 12) { if (lab.title !== txt) { lab.title = txt; } } else if (lab.title) { lab.removeAttribute("title"); }
          }
        }
      }
    }
  }
  function shell() { navExtras(); tabs(); tableLabels(); }
  /* ===== end of shell ===== */

  function tick() {
    try {
      signin(); markScheme(); about(); shell(); chooser(); tidyWidgets(); metrics(); status(); logs();
      if (document.querySelector("omv-login-page")) { startRain(); } else { stopRain(); }
    } catch (e) {}
  }
  function boot() {
    watchLogout(); watchTitle(); watchKeys(); tick();
    try { new MutationObserver(tick).observe(document.body, { attributes: true, attributeFilter: ["class"] }); } catch (e) {}
    setInterval(tick, 700);
  }
  if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", boot); } else { boot(); }
})();
