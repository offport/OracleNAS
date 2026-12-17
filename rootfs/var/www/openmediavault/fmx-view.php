<?php
/**
 * fmx-view.php - file viewer of the file manager (FileManagerX).
 *
 *   fmx-view.php?uuid=<shared folder>&path=<token of a file>
 *
 * Shows images, video, audio, PDF and text in the page and steps through
 * the other files of the same folder. The data comes from fmx-get.php,
 * which authorises every request, so this page only arranges it.
 */

$error = null;
$fmxWho = null;
$uuid = "";
$path = "";
try {
    require_once("openmediavault/autoloader.inc");
    require_once("openmediavault/env.inc");
    require_once("openmediavault/functions.inc");

    $session = &\OMV\Session::getInstance();
    $session->start();
    $session->validate();
    $session->updateLastAccess();
    if ($session->getUsername() !== false && $session->getRole() !== false) {
        // the interface names the roles "admin" and "user" (see Session.login)
        $fmxWho = [strval($session->getUsername()),
            (intval($session->getRole()) === OMV_ROLE_ADMINISTRATOR) ? "admin" : "user"];
    }
    $session->commit();

    $uuid = $_GET['uuid'] ?? "";
    $path = $_GET['path'] ?? "";
    if (!is_string($uuid) || (1 !== preg_match("/^[a-f0-9]{8}-[a-f0-9]{4}-" .
        "4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i", $uuid)) ||
        !is_string($path) || (1 !== preg_match("/^[A-Za-z0-9_-]+$/", $path))) {
        throw new \OMV\HttpErrorException(400, "Invalid parameters.");
    }
} catch (\Exception $e) {
    $error = $e->getMessage();
}

$h = function ($s) {
    return htmlspecialchars(strval($s), ENT_QUOTES, "UTF-8");
};
header("Content-Type: text/html; charset=utf-8");
header("Cache-Control: no-store");
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Preview</title>
<link rel="icon" href="favicon.svg">
<style>
:root {
  --bg: #0f1114; --bar: #1a1d21; --text: #e6e8eb; --muted: #9aa3ad;
  --border: #30353b; --accent: #64b5f6; --err: #ff7b72;
}
* { box-sizing: border-box; }
[hidden] { display: none !important; }
html, body { height: 100%; }
body {
  margin: 0; background: var(--bg); color: var(--text); overflow: hidden;
  font: 14px/1.5 Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
  display: flex; flex-direction: column;
}
header {
  background: var(--bar); border-bottom: 1px solid var(--border);
  display: flex; align-items: center; gap: 8px; padding: 8px 12px;
  min-height: 56px;
}
.title { flex: 1; min-width: 0; }
.title .name {
  font-weight: 600; white-space: nowrap; overflow: hidden;
  text-overflow: ellipsis;
}
.title .meta { color: var(--muted); font-size: 12px; white-space: nowrap;
  overflow: hidden; text-overflow: ellipsis; }
button, a.btn {
  font: inherit; font-weight: 600; color: var(--text); cursor: pointer;
  background: transparent; border: 1px solid var(--border);
  border-radius: 6px; min-width: 40px; min-height: 40px; padding: 0 12px;
  text-decoration: none; display: inline-flex; align-items: center;
  justify-content: center; gap: 6px;
}
button:hover, a.btn:hover { border-color: var(--accent); color: var(--accent); }
button:disabled { opacity: .35; cursor: default; }
a.btn.primary { background: var(--accent); color: #0d1117; border-color: var(--accent); }
main {
  flex: 1; min-height: 0; position: relative; display: flex;
  align-items: center; justify-content: center;
}
#stage {
  width: 100%; height: 100%; display: flex; align-items: center;
  justify-content: center; overflow: auto;
}
#stage img { max-width: 100%; max-height: 100%; object-fit: contain; cursor: zoom-in; }
#stage.zoom { align-items: flex-start; justify-content: flex-start; }
#stage.zoom img { max-width: none; max-height: none; cursor: zoom-out; }
#stage video { max-width: 100%; max-height: 100%; background: #000; }
#stage audio { width: min(640px, 92%); }
#stage iframe { width: 100%; height: 100%; border: 0; background: #fff; }
#stage pre {
  align-self: stretch; width: 100%; margin: 0; padding: 16px; overflow: auto;
  font: 13px/1.5 "Roboto Mono", ui-monospace, Consolas, monospace;
  white-space: pre-wrap; word-break: break-word; tab-size: 4;
}
.doc {
  align-self: stretch; width: 100%; overflow: auto; padding: 20px;
}
.doc .md { max-width: 860px; margin: 0 auto; font-size: 15px; line-height: 1.65; }
.md h1, .md h2, .md h3, .md h4 { line-height: 1.3; margin: 1.2em 0 .5em; }
.md h1 { font-size: 1.8em; } .md h2 { font-size: 1.4em; } .md h3 { font-size: 1.15em; }
.md a { color: var(--accent); }
.md code { font: 13px "Roboto Mono", ui-monospace, Consolas, monospace;
  background: var(--bar); padding: 1px 5px; border-radius: 4px; }
.md pre { background: var(--bar); padding: 12px; border-radius: 6px; overflow: auto; }
.md pre code { padding: 0; background: none; }
.md blockquote { margin: 1em 0; padding: 0 1em; color: var(--muted);
  border-left: 3px solid var(--border); }
.md hr { border: 0; border-top: 1px solid var(--border); margin: 1.5em 0; }
.doc table { border-collapse: collapse; font-size: 13px; }
.doc th, .doc td { border: 1px solid var(--border); padding: 5px 10px;
  text-align: left; white-space: nowrap; max-width: 420px; overflow: hidden;
  text-overflow: ellipsis; }
.doc th { background: var(--bar); position: sticky; top: -20px; }
.doc td.n { color: var(--muted); text-align: right; }
.paper { background: #fff; color: #111; max-width: 880px; margin: 0 auto;
  padding: 40px 48px; border-radius: 4px; font: 15px/1.55 Calibri, "Segoe UI", Arial, sans-serif;
  white-space: pre-wrap; overflow-wrap: break-word; }
.paper p { margin: 0 0 .7em; } .paper h1, .paper h2, .paper h3, .paper h4, .paper h5, .paper h6 { margin: 1em 0 .4em; line-height: 1.25; }
.paper img { max-width: 100%; height: auto; }
.paper table { border-collapse: collapse; margin: .6em 0; font-size: inherit; }
.paper td { border: 1px solid #999; padding: 4px 8px; vertical-align: top; white-space: pre-wrap; max-width: none; }
.paper td p { margin: 0 0 .3em; }
.paper a { color: #0b57d0; } .paper hr { border: 0; border-top: 1px dashed #bbb; margin: 1.5em 0; }
.slide { background: #fff; color: #111; max-width: 880px; margin: 0 auto 16px; padding: 24px 32px; border-radius: 4px; white-space: pre-wrap; }
.slide small { color: #777; } .slide h3 { margin: .2em 0 .6em; }
.sheets { background: var(--bar); border-top: 1px solid var(--border); padding: 6px 12px; display: flex; gap: 6px; overflow: auto; }
.sheets button { min-height: 32px; min-width: 0; white-space: nowrap; }
.sheets button.on { border-color: var(--accent); color: var(--accent); }
@media (max-width: 640px) { .paper { padding: 20px 16px; } }
.note { text-align: center; color: var(--muted); padding: 24px; max-width: 520px; }
.note .big { font-size: 48px; line-height: 1; margin-bottom: 12px; }
.note .err { color: var(--err); }
.side {
  position: absolute; top: 50%; transform: translateY(-50%);
  width: 44px; height: 72px; border-radius: 8px; font-size: 22px;
  background: rgba(26, 29, 33, .7); z-index: 2;
}
#prevSide { left: 8px; } #nextSide { right: 8px; }
.cut { background: var(--bar); color: var(--muted); padding: 6px 12px;
  font-size: 12px; border-top: 1px solid var(--border); }
@media (max-width: 640px) {
  .wide { display: none; }
  .side { height: 56px; width: 38px; }
}
/* Documents scroll under the finger; the side arrows would sit on top of them. */
.doc, #stage pre, .pdf { -webkit-overflow-scrolling: touch; overscroll-behavior: contain; }
@media (max-width: 640px), (pointer: coarse) {
  main:not(.media) .side { display: none; }
}
/* Spreadsheet and table view: column letters and row numbers stay in place. */
.doc.grid { padding: 0; }
.doc.grid table { border-collapse: separate; border-spacing: 0; }
.doc.grid th, .doc.grid td { border-width: 0 1px 1px 0; background: var(--bg); }
.doc.grid th { top: 0; z-index: 2; background: var(--bar); }
.doc.grid tr > :first-child { position: sticky; left: 0; z-index: 1; background: var(--bar);
  min-width: 38px; text-align: right; color: var(--muted); }
.doc.grid tr > th:first-child { z-index: 3; }
.doc.grid .on { outline: 2px solid var(--accent); outline-offset: -2px; }
.doc.grid td { cursor: cell; }
.cellbar { background: var(--bar); border-top: 1px solid var(--border); padding: 7px 12px;
  display: flex; gap: 10px; align-items: baseline; max-height: 5.6em; overflow: auto; font-size: 13px; }
.cellbar b { color: var(--accent); flex: none; min-width: 34px; }
.cellbar span { white-space: pre-wrap; overflow-wrap: anywhere; user-select: text; -webkit-user-select: text; }
@media (max-width: 640px) {
  .doc { padding: 12px; }
  .doc th { top: -12px; }
  .doc.grid th { top: 0; }
  .doc th, .doc td { max-width: 240px; padding: 7px 10px; }
  .sheets button { min-height: 40px; }
}
/* PDF on touch devices: pages drawn one under the other. */
.pdf { align-self: stretch; width: 100%; overflow: auto; padding: 8px; touch-action: pan-x pan-y; }
.pdf .pg { margin: 0 auto 8px; background: #fff; position: relative; overflow: hidden; }
.pdf .pg canvas { display: block; width: 100%; height: 100%; }
.pdf .pg.bad::after { content: "This page could not be drawn."; position: absolute; inset: 0;
  display: flex; align-items: center; justify-content: center; color: #666; font-size: 13px; }
.tools { background: var(--bar); border-top: 1px solid var(--border); padding: 6px 12px;
  display: flex; gap: 6px; align-items: center; }
.tools label { color: var(--muted); font-size: 13px; display: flex; align-items: center; gap: 6px; flex: 1; white-space: nowrap; }
.tools input { width: 58px; height: 40px; font: inherit; font-size: 16px; text-align: center; color: var(--text);
  background: var(--bg); border: 1px solid var(--border); border-radius: 0; padding: 0 4px; }
.tools input:focus { outline: none; border-color: var(--accent); }
.tools button { min-width: 44px; font-size: 16px; }
.note a.btn { margin-top: 6px; }
</style>
<?php if ($fmxWho !== null) { ?><script>
/* The classic interface keeps its "logged in" marker per browser tab. A tab opened straight on
   this page has none, and the classic interface would then end the session. The server session
   is valid here, so write the same marker the login page writes. It grants nothing: every
   request is still authorised by the server. */
try{sessionStorage.setItem("username",<?= json_encode($fmxWho[0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);sessionStorage.setItem("permissions",JSON.stringify({role:<?= json_encode($fmxWho[1], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>}));}catch(e){}
</script>
<?php } ?>
<link rel="apple-touch-icon" href="oracle-theme/icon-180.png"><link rel="icon" type="image/png" sizes="192x192" href="oracle-theme/icon-192.png">
<meta name="apple-mobile-web-app-title" content="Oracle Files">
<link rel="stylesheet" href="fmx-themes.css?v=2">
<script src="fmx-session.js?v=1"></script>
<script>try{var t=localStorage.getItem("fmx.theme");if(/^(signal|blood|neo|windows|ubuntu|mac)$/.test(t)){document.documentElement.setAttribute("data-fmx-theme",t);}}catch(e){}</script>
</head>
<body>
<?php if (!is_null($error)): ?>
<main><div class="note"><p class="err"><?= $h($error) ?></p>
  <p>You are signed out. <a href="./#/login">Sign in</a> and open the file again.</p></div></main>
<?php if ($fmxWho === null) { ?><script>
/* opened without a valid sign-in: sign in quietly if this browser stays signed in, else go to the sign-in page and come back */
(function () { try { var k = "fmx.opened", t = Number(sessionStorage.getItem(k) || 0); if (Date.now() - t < 15000) { return; } sessionStorage.setItem(k, String(Date.now())); window.fmxSession.opened(); } catch (e) {} })();
</script><?php } ?>
<?php else: ?>
<header>
  <div class="title">
    <div class="name" id="name">Loading …</div>
    <div class="meta" id="meta"></div>
  </div>
  <button type="button" id="prev" title="Previous (left arrow)" aria-label="Previous">&#8249;</button>
  <button type="button" id="next" title="Next (right arrow)" aria-label="Next">&#8250;</button>
  <button type="button" id="mode" hidden title="Switch between the rendered view and the source"></button>
  <a class="btn wide" id="folder" href="#" title="Open the folder in the file manager">Folder</a>
  <a class="btn primary" id="download" href="#" title="Download this file">Download</a>
  <button type="button" id="close" hidden title="Close the preview (Esc)" aria-label="Close">&#10005;</button>
</header>
<main>
  <button type="button" class="side" id="prevSide" aria-label="Previous">&#8249;</button>
  <div id="stage"></div>
  <button type="button" class="side" id="nextSide" aria-label="Next">&#8250;</button>
</main>
<div class="cellbar" id="cellbar" hidden><b id="cellRef"></b><span id="cellVal"></span></div>
<div class="sheets" id="sheets" hidden></div>
<div class="tools" id="tools" hidden>
  <label>Page <input id="pgNo" type="text" inputmode="numeric" autocomplete="off" aria-label="Page number"> <span id="pgOf"></span></label>
  <button type="button" id="zOut" title="Zoom out" aria-label="Zoom out">&minus;</button>
  <button type="button" id="zFit" title="Fit the page to the screen">Fit</button>
  <button type="button" id="zIn" title="Zoom in" aria-label="Zoom in">+</button>
</div>
<div class="cut" id="cut" hidden></div>
<script>
(function () {
  "use strict";
  var TEXT_LIMIT = 1024 * 1024;
  var uuid = <?= json_encode($uuid) ?>, startPath = <?= json_encode($path) ?>;
  var $ = function (id) { return document.getElementById(id); };
  var stage = $("stage"), files = [], index = -1, shown = 0;

  function b64urlEncode(str) {
    var bytes = new TextEncoder().encode(str), bin = "";
    for (var i = 0; i < bytes.length; i++) { bin += String.fromCharCode(bytes[i]); }
    return btoa(bin).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
  }
  function b64urlDecode(tok) {
    var b64 = tok.replace(/-/g, "+").replace(/_/g, "/");
    while (b64.length % 4) { b64 += "="; }
    var bin = atob(b64), bytes = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) { bytes[i] = bin.charCodeAt(i); }
    return new TextDecoder().decode(bytes);
  }
  function dirToken(tok) {
    var rel = b64urlDecode(tok), cut = rel.lastIndexOf("/");
    return cut < 0 ? "root" : b64urlEncode(rel.slice(0, cut));
  }
  function fmtSize(n) {
    var u = ["B", "KiB", "MiB", "GiB", "TiB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (i ? n.toFixed(1) : n) + " " + u[i];
  }
  function src(file, inline) {
    return "fmx-get.php?" + (inline ? "inline=1&" : "") + "uuid=" + uuid +
      "&paths=" + file.path;
  }
  function rpc(method, params, again) {
    return fetch("rpc.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ service: "FileManager", method: method,
        params: params, options: null })
    }).then(function (r) {
      if (r.status === 401 && !again && window.fmxSession) { return { signedOut: true }; }
      return r.json();
    }).then(function (body) {
      if (body && body.signedOut) { return window.fmxSession.lost(function () { return rpc(method, params, true); }); }
      if (body && body.error) { throw new Error(body.error.message || "Request failed."); }
      return body ? body.response : null;
    });
  }
  function note(icon, text, isError) {
    stage.textContent = "";
    var box = document.createElement("div"), big = document.createElement("div"),
      p = document.createElement("p");
    box.className = "note"; big.className = "big"; big.textContent = icon;
    p.textContent = text;
    if (isError) { p.className = "err"; }
    box.appendChild(big); box.appendChild(p);
    stage.appendChild(box);
    return box;
  }
  var EXT = {
    image: "png jpg jpeg jfif gif webp bmp avif ico",
    svg: "svg",
    video: "mp4 m4v webm ogv mov mkv",
    audio: "mp3 ogg oga opus wav flac m4a aac weba",
    pdf: "pdf",
    html: "html htm xhtml",
    md: "md markdown",
    table: "csv tsv",
    json: "json geojson",
    docx: "docx docm dotx",
    xlsx: "xlsx xlsm",
    pptx: "pptx ppsx",
    zip: "zip",
    old: "doc xls ppt",
    text: "txt log yaml yml xml ini conf cfg sh bash bat cmd ps1 py js mjs ts " +
      "php c h cpp hpp cs go rs java kt swift rb pl lua nfo srt vtt sub toml " +
      "env sql css scss diff patch tex rst properties gitignore dockerfile"
  };
  var TEXTY = { svg: 1, html: 1, md: 1, table: 1, json: 1, text: 1 };
  var PACKED = { docx: 1, xlsx: 1, pptx: 1, zip: 1 };
  var PACK_LIMIT = 60 * 1024 * 1024;
  var embed = /[?&]embed=1(&|$)/.test(location.search);
  var kindByExt = {};
  Object.keys(EXT).forEach(function (k) {
    EXT[k].split(" ").forEach(function (e) { kindByExt[e] = k; });
  });
  function extOf(name) {
    var dot = name.lastIndexOf(".");
    return dot > 0 ? name.slice(dot + 1).toLowerCase() : "";
  }
  function baseOf(name) {
    var dot = name.lastIndexOf(".");
    return dot > 0 ? name.slice(0, dot) : name;
  }
  function kindOf(file) {
    return kindByExt[extOf(file.name)] || file.preview || "";
  }
  var rawMode = false;
  function esc(s) {
    return s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }
  // Small Markdown renderer. Everything is escaped first; only the tags
  // written here can appear, and links are limited to http(s) and mailto.
  function mdInline(s) {
    var codes = [];
    s = s.replace(/`([^`]+)`/g, function (m, c) {
      codes.push("<code>" + c + "</code>"); return "\u0000" + (codes.length - 1) + "\u0000";
    });
    s = s.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, "$1");
    s = s.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (m, label, href) {
      return /^(https?:\/\/|mailto:)/i.test(href) ?
        '<a href="' + href + '" target="_blank" rel="noopener noreferrer">' + label + "</a>" :
        label;
    });
    s = s.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>")
      .replace(/__([^_]+)__/g, "<strong>$1</strong>")
      .replace(/(^|[^*])\*([^*\s][^*]*)\*/g, "$1<em>$2</em>")
      .replace(/~~([^~]+)~~/g, "<del>$1</del>");
    return s.replace(/\u0000(\d+)\u0000/g, function (m, i) { return codes[+i]; });
  }
  function mdRender(text) {
    var lines = esc(text.replace(/\r\n?/g, "\n")).split("\n"), out = [], i = 0;
    var para = [], listType = "";
    function flush() {
      if (para.length) { out.push("<p>" + mdInline(para.join(" ")) + "</p>"); para = []; }
      if (listType) { out.push("</" + listType + ">"); listType = ""; }
    }
    while (i < lines.length) {
      var line = lines[i], m;
      if (/^```/.test(line)) {
        flush();
        var code = [];
        i++;
        while (i < lines.length && !/^```/.test(lines[i])) { code.push(lines[i]); i++; }
        out.push("<pre><code>" + code.join("\n") + "</code></pre>");
      } else if ((m = /^(#{1,4})\s+(.*)$/.exec(line))) {
        flush();
        out.push("<h" + m[1].length + ">" + mdInline(m[2]) + "</h" + m[1].length + ">");
      } else if (/^\s*([-*_])(\s*\1){2,}\s*$/.test(line)) {
        flush(); out.push("<hr>");
      } else if ((m = /^\s*&gt;\s?(.*)$/.exec(line))) {
        flush(); out.push("<blockquote>" + mdInline(m[1]) + "</blockquote>");
      } else if ((m = /^\s*([-*+]|\d+[.)])\s+(.*)$/.exec(line))) {
        var type = /\d/.test(m[1]) ? "ol" : "ul";
        if (para.length) { out.push("<p>" + mdInline(para.join(" ")) + "</p>"); para = []; }
        if (listType !== type) {
          if (listType) { out.push("</" + listType + ">"); }
          out.push("<" + type + ">"); listType = type;
        }
        out.push("<li>" + mdInline(m[2]) + "</li>");
      } else if (/^\s*$/.test(line)) {
        flush();
      } else {
        if (listType) { out.push("</" + listType + ">"); listType = ""; }
        para.push(line);
      }
      i++;
    }
    flush();
    return out.join("\n");
  }
  function parseTable(text, tab) {
    var first = text.slice(0, text.indexOf("\n") < 0 ? text.length : text.indexOf("\n"));
    var sep = tab ? "\t" : (first.split(";").length > first.split(",").length ? ";" : ",");
    var rows = [], row = [], cell = "", quoted = false;
    for (var i = 0; i < text.length && rows.length < 2001; i++) {
      var ch = text[i];
      if (quoted) {
        if (ch === '"' && text[i + 1] === '"') { cell += '"'; i++; }
        else if (ch === '"') { quoted = false; }
        else { cell += ch; }
      } else if (ch === '"' && cell === "") { quoted = true; }
      else if (ch === sep) { row.push(cell); cell = ""; }
      else if (ch === "\n" || ch === "\r") {
        if (ch === "\r" && text[i + 1] === "\n") { i++; }
        row.push(cell); cell = "";
        if (row.length > 1 || row[0] !== "") { rows.push(row); }
        row = [];
      } else { cell += ch; }
    }
    if (cell !== "" || row.length) { row.push(cell); rows.push(row); }
    return rows;
  }
  // Subtitles (SRT or WebVTT) as a list of cues.
  function parseCues(text) {
    function secs(s) {
      var p = s.replace(",", ".").split(":"), n = 0;
      for (var i = 0; i < p.length; i++) { n = n * 60 + parseFloat(p[i]); }
      return n;
    }
    var cues = [];
    text.replace(/\r\n?/g, "\n").split(/\n{2,}/).forEach(function (block) {
      var lines = block.split("\n"), at = -1;
      for (var i = 0; i < lines.length; i++) {
        if (lines[i].indexOf("-->") >= 0) { at = i; break; }
      }
      if (at < 0) { return; }
      var m = /([\d:.,]+)\s*-->\s*([\d:.,]+)/.exec(lines[at]);
      var body = lines.slice(at + 1).join("\n").trim();
      if (!m || !body) { return; }
      var from = secs(m[1]), to = secs(m[2]);
      if (isFinite(from) && isFinite(to) && to > from) {
        cues.push({ from: from, to: to, text: body });
      }
    });
    return cues;
  }
  // ---- ZIP based documents (Word, Excel, PowerPoint), read in the browser
  function zipOpen(buf) {
    var dv = new DataView(buf), n = buf.byteLength, i = n - 22, dec = new TextDecoder();
    while (i >= 0 && dv.getUint32(i, true) !== 0x06054b50) { i--; }
    if (i < 0) { throw new Error("This file is damaged or not what its name says."); }
    var count = dv.getUint16(i + 10, true), off = dv.getUint32(i + 16, true);
    var entries = {}, names = [];
    for (var k = 0; k < count && off + 46 <= n; k++) {
      if (dv.getUint32(off, true) !== 0x02014b50) { break; }
      var nl = dv.getUint16(off + 28, true), xl = dv.getUint16(off + 30, true),
        cl = dv.getUint16(off + 32, true);
      var name = dec.decode(new Uint8Array(buf, off + 46, nl));
      entries[name] = { flags: dv.getUint16(off + 8, true), method: dv.getUint16(off + 10, true),
        csize: dv.getUint32(off + 20, true), usize: dv.getUint32(off + 24, true),
        at: dv.getUint32(off + 42, true) };
      names.push(name);
      off += 46 + nl + xl + cl;
    }
    var zip = { names: names, entries: entries };
    zip.read = async function (name) {
      var e = entries[name];
      if (!e) { return null; }
      if (e.flags & 1) { throw new Error("This file is protected with a password."); }
      if (e.at + 30 > n) { throw new Error("This file is damaged."); }
      var start = e.at + 30 + dv.getUint16(e.at + 26, true) + dv.getUint16(e.at + 28, true);
      if (start + e.csize > n) { throw new Error("This file is damaged."); }
      var data = new Uint8Array(buf, start, e.csize);
      if (e.method === 0) { return data; }
      if (e.method !== 8 || !window.DecompressionStream) {
        throw new Error("This browser cannot unpack the file.");
      }
      var stream = new Blob([data]).stream().pipeThrough(new DecompressionStream("deflate-raw"));
      return new Uint8Array(await new Response(stream).arrayBuffer());
    };
    zip.xml = async function (name) {
      var data = await zip.read(name);
      if (!data) { return null; }
      var doc = new DOMParser().parseFromString(new TextDecoder().decode(data), "application/xml");
      return doc.getElementsByTagName("parsererror").length ? null : doc;
    };
    return zip;
  }
  function kids(n, name) {
    return n ? Array.prototype.filter.call(n.children, function (c) { return c.localName === name; }) : [];
  }
  function kid(n, name) { return kids(n, name)[0] || null; }
  function desc(n, name) {
    return n ? Array.prototype.slice.call(n.getElementsByTagNameNS("*", name)) : [];
  }
  function at(n, name) {
    if (!n) { return null; }
    for (var i = 0; i < n.attributes.length; i++) {
      if (n.attributes[i].localName === name) { return n.attributes[i].value; }
    }
    return null;
  }
  function relsOf(doc) {
    var map = {};
    desc(doc, "Relationship").forEach(function (r) {
      map[r.getAttribute("Id")] = { target: r.getAttribute("Target") || "",
        external: r.getAttribute("TargetMode") === "External" };
    });
    return map;
  }
  function dataUrl(bytes, mime) {
    var bin = "";
    for (var i = 0; i < bytes.length; i += 0x8000) {
      bin += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
    }
    return "data:" + mime + ";base64," + btoa(bin);
  }
  var IMG_MIME = { png: "image/png", jpg: "image/jpeg", jpeg: "image/jpeg", gif: "image/gif",
    bmp: "image/bmp", webp: "image/webp" };

  async function renderDocx(zip, out) {
    var doc = await zip.xml("word/document.xml");
    if (!doc) { throw new Error("This is not a Word document."); }
    var relDoc = await zip.xml("word/_rels/document.xml.rels");
    var rels = relDoc ? relsOf(relDoc) : {};
    var nums = {}, counters = {};
    var numDoc = await zip.xml("word/numbering.xml");
    if (numDoc) {
      var abs = {};
      desc(numDoc, "abstractNum").forEach(function (a) {
        var lv = {};
        kids(a, "lvl").forEach(function (l) { lv[at(l, "ilvl")] = at(kid(l, "numFmt"), "val"); });
        abs[at(a, "abstractNumId")] = lv;
      });
      desc(numDoc, "num").forEach(function (x) {
        nums[at(x, "numId")] = abs[at(kid(x, "abstractNumId"), "val")] || {};
      });
    }
    var paper = document.createElement("div");
    paper.className = "paper";

    async function run(r, parent) {
      var rpr = kid(r, "rPr"), span = document.createElement("span");
      var on = function (name) {
        var x = kid(rpr, name), v = at(x, "val");
        return !!x && v !== "false" && v !== "0" && v !== "none";
      };
      if (on("b")) { span.style.fontWeight = "bold"; }
      if (on("i")) { span.style.fontStyle = "italic"; }
      var deco = (on("u") ? "underline " : "") + (on("strike") ? "line-through" : "");
      if (deco) { span.style.textDecoration = deco; }
      var color = at(kid(rpr, "color"), "val");
      if (color && /^[0-9a-f]{6}$/i.test(color)) { span.style.color = "#" + color; }
      if (kid(rpr, "highlight")) { span.style.background = "#fff59d"; }
      var size = parseInt(at(kid(rpr, "sz"), "val"), 10);
      if (size >= 12 && size <= 96) { span.style.fontSize = (size / 2) + "pt"; }
      var va = at(kid(rpr, "vertAlign"), "val");
      if (va === "superscript" || va === "subscript") {
        span.style.verticalAlign = va === "superscript" ? "super" : "sub";
        span.style.fontSize = "smaller";
      }
      for (var i = 0; i < r.children.length; i++) {
        var c = r.children[i];
        if (c.localName === "t") { span.appendChild(document.createTextNode(c.textContent)); }
        else if (c.localName === "tab") { span.appendChild(document.createTextNode("\t")); }
        else if (c.localName === "br") {
          span.appendChild(document.createElement(at(c, "type") === "page" ? "hr" : "br"));
        } else if (c.localName === "drawing" || c.localName === "pict") {
          var blips = desc(c, "blip").concat(desc(c, "imagedata"));
          for (var b = 0; b < blips.length; b++) {
            var rel = rels[at(blips[b], "embed") || at(blips[b], "id")];
            var ext = rel ? extOf(rel.target) : "";
            var bytes = rel && !rel.external && IMG_MIME[ext] ?
              await zip.read("word/" + rel.target.replace(/^\/?word\//, "").replace(/^\//, "")) : null;
            if (bytes && bytes.length < 8 * 1024 * 1024) {
              var img = document.createElement("img");
              img.alt = "";
              img.src = dataUrl(bytes, IMG_MIME[ext]);
              span.appendChild(img);
            } else {
              span.appendChild(document.createTextNode("[picture]"));
            }
          }
        }
      }
      parent.appendChild(span);
    }
    async function inline(node, parent) {
      for (var i = 0; i < node.children.length; i++) {
        var c = node.children[i];
        if (c.localName === "r") { await run(c, parent); }
        else if (c.localName === "hyperlink") {
          var rel = rels[at(c, "id")], a = document.createElement("a");
          if (rel && rel.external && /^(https?:\/\/|mailto:)/i.test(rel.target)) {
            a.href = rel.target; a.target = "_blank"; a.rel = "noopener noreferrer";
          }
          await inline(c, a);
          parent.appendChild(a);
        } else if (c.localName === "ins" || c.localName === "smartTag" || c.localName === "fldSimple") {
          await inline(c, parent);
        } else if (c.localName === "sdt") {
          await inline(kid(c, "sdtContent") || c, parent);
        }
      }
    }
    async function para(p) {
      var ppr = kid(p, "pPr"), style = at(kid(ppr, "pStyle"), "val") || "";
      var m = /^heading\s?(\d)$/i.exec(style);
      var e = document.createElement(m ? "h" + Math.min(6, Math.max(1, +m[1])) :
        (/^title$/i.test(style) ? "h1" : "p"));
      var jc = at(kid(ppr, "jc"), "val");
      if (jc === "center" || jc === "right") { e.style.textAlign = jc; }
      if (jc === "both") { e.style.textAlign = "justify"; }
      var numPr = kid(ppr, "numPr");
      if (numPr) {
        var id = at(kid(numPr, "numId"), "val"), lvl = parseInt(at(kid(numPr, "ilvl"), "val") || "0", 10);
        if (id && id !== "0") {
          var fmt = (nums[id] || {})[String(lvl)], mark = "• ";
          if (fmt && fmt !== "bullet" && fmt !== "none") {
            var key = id + "|" + lvl;
            counters[key] = (counters[key] || 0) + 1;
            Object.keys(counters).forEach(function (k) {
              if (k.indexOf(id + "|") === 0 && +k.split("|")[1] > lvl) { delete counters[k]; }
            });
            mark = counters[key] + ". ";
          }
          e.style.marginLeft = (1.5 * (lvl + 1)) + "em";
          e.style.textIndent = "-1.2em";
          e.appendChild(document.createTextNode(mark));
        }
      }
      await inline(p, e);
      if (!e.textContent && !e.querySelector("img, hr")) { e.appendChild(document.createElement("br")); }
      return e;
    }
    async function blocks(node, parent) {
      for (var i = 0; node && i < node.children.length; i++) {
        var c = node.children[i];
        if (c.localName === "p") { parent.appendChild(await para(c)); }
        else if (c.localName === "tbl") {
          var table = document.createElement("table"), trs = kids(c, "tr");
          for (var r = 0; r < trs.length; r++) {
            var tr = document.createElement("tr"), tcs = kids(trs[r], "tc");
            for (var k = 0; k < tcs.length; k++) {
              var td = document.createElement("td");
              var span = parseInt(at(kid(kid(tcs[k], "tcPr"), "gridSpan"), "val") || "1", 10);
              if (span > 1 && span < 64) { td.colSpan = span; }
              await blocks(tcs[k], td);
              tr.appendChild(td);
            }
            table.appendChild(tr);
          }
          parent.appendChild(table);
        } else if (c.localName === "sdt") { await blocks(kid(c, "sdtContent"), parent); }
      }
    }
    await blocks(desc(doc, "body")[0], paper);
    if (!paper.childNodes.length) { paper.textContent = "(This document has no text.)"; }
    out.appendChild(paper);
  }

  function colName(i) {
    var s = "";
    for (i++; i > 0; i = Math.floor((i - 1) / 26)) { s = String.fromCharCode(65 + (i - 1) % 26) + s; }
    return s;
  }
  // Tap a cell to read all of it in the bar under the sheet.
  function cellPicker(table) {
    table.addEventListener("click", function (e) {
      var td = e.target.closest ? e.target.closest("td, th") : null;
      if (!td || !td.cellIndex || (td.tagName === "TH" && !td.title)) { return; }
      var old = table.querySelector(".on");
      if (old) { old.classList.remove("on"); }
      td.classList.add("on");
      $("cellRef").textContent = colName(td.cellIndex - 1) + td.parentNode.firstChild.textContent;
      $("cellVal").textContent = td.textContent;
      $("cellbar").hidden = false;
    });
  }
  async function renderXlsx(zip, out, alive) {
    out.classList.add("grid");
    var wb = await zip.xml("xl/workbook.xml");
    if (!wb) { throw new Error("This is not an Excel workbook."); }
    var relDoc = await zip.xml("xl/_rels/workbook.xml.rels");
    var rels = relDoc ? relsOf(relDoc) : {};
    var sheets = desc(wb, "sheet").map(function (s) {
      var rel = rels[at(s, "id")];
      return { name: s.getAttribute("name") || "Sheet",
        path: rel ? "xl/" + rel.target.replace(/^\/?xl\//, "").replace(/^\//, "") : "" };
    }).filter(function (s) { return s.path; });
    if (!sheets.length) { throw new Error("This workbook has no sheets."); }
    var strings = [];
    var ss = await zip.xml("xl/sharedStrings.xml");
    desc(ss, "si").forEach(function (si) {
      var text = "";
      for (var i = 0; i < si.children.length; i++) {
        var c = si.children[i];
        if (c.localName === "t") { text += c.textContent; }
        else if (c.localName === "r") { kids(c, "t").forEach(function (x) { text += x.textContent; }); }
      }
      strings.push(text);
    });
    var st = await zip.xml("xl/styles.xml"), custom = {}, xfs = [];
    desc(st, "numFmt").forEach(function (f) { custom[f.getAttribute("numFmtId")] = f.getAttribute("formatCode") || ""; });
    kids(desc(st, "cellXfs")[0], "xf").forEach(function (x) { xfs.push(parseInt(x.getAttribute("numFmtId") || "0", 10)); });
    var isDate = function (id) {
      if ((id >= 14 && id <= 22) || (id >= 45 && id <= 47)) { return true; }
      var code = (custom[id] || "").replace(/"[^"]*"|\[[^\]]*\]|\\./g, "");
      return /[dmyhs]/i.test(code) && !/general/i.test(code);
    };
    var d1904 = /^(1|true)$/.test(at(desc(wb, "workbookPr")[0], "date1904") || "");
    var pad = function (n) { return (n < 10 ? "0" : "") + n; };
    var fmtDateCell = function (serial) {
      var d = new Date(Math.round((serial + (d1904 ? 1462 : 0) - 25569) * 86400000));
      if (isNaN(d)) { return String(serial); }
      var date = d.getUTCFullYear() + "-" + pad(d.getUTCMonth() + 1) + "-" + pad(d.getUTCDate());
      var time = pad(d.getUTCHours()) + ":" + pad(d.getUTCMinutes());
      return serial < 1 ? time : (serial % 1 ? date + " " + time : date);
    };
    var holder = document.createElement("div");
    out.appendChild(holder);
    async function showSheet(n) {
      var x = await zip.xml(sheets[n].path);
      if (!alive()) { return; }
      holder.textContent = "";
      $("cellbar").hidden = true;
      out.scrollTop = 0; out.scrollLeft = 0;
      var rowsX = desc(x, "row"), maxCol = 0, data = [];
      rowsX.slice(0, 2000).forEach(function (row, ri) {
        var cells = [], next = 0;
        kids(row, "c").forEach(function (c) {
          var ref = c.getAttribute("r") || "", m = /^([A-Z]+)/.exec(ref), col = next;
          if (m) { col = 0; for (var i = 0; i < m[1].length; i++) { col = col * 26 + (m[1].charCodeAt(i) - 64); } col--; }
          next = col + 1;
          if (col > 199) { return; }
          var type = c.getAttribute("t"), v = kid(c, "v"), val = v ? v.textContent : "";
          if (type === "s") { val = strings[+val] || ""; }
          else if (type === "inlineStr") { val = desc(c, "t").map(function (t) { return t.textContent; }).join(""); }
          else if (type === "b") { val = val === "1" ? "TRUE" : "FALSE"; }
          else if (!type || type === "n") {
            if (val !== "" && isFinite(val)) {
              var num = Number(val);
              val = isDate(xfs[+c.getAttribute("s") || 0] || 0) ? fmtDateCell(num) :
                String(parseFloat(num.toPrecision(15)));
            }
          }
          if (val !== "") { cells[col] = { v: val, num: !type || type === "n" }; maxCol = Math.max(maxCol, col); }
        });
        data.push({ n: row.getAttribute("r") || String(ri + 1), cells: cells });
      });
      if (!data.length) {
        var empty = document.createElement("p");
        empty.textContent = "This sheet is empty.";
        holder.appendChild(empty);
      } else {
        var table = document.createElement("table"), head = document.createElement("tr");
        head.appendChild(document.createElement("th"));
        for (var c = 0; c <= maxCol; c++) {
          var th = document.createElement("th"); th.textContent = colName(c); head.appendChild(th);
        }
        table.appendChild(head);
        data.forEach(function (r) {
          var tr = document.createElement("tr"), no = document.createElement("td");
          no.className = "n"; no.textContent = r.n; tr.appendChild(no);
          for (var c = 0; c <= maxCol; c++) {
            var td = document.createElement("td"), cell = r.cells[c];
            if (cell) { td.textContent = cell.v; td.title = cell.v; if (cell.num) { td.style.textAlign = "right"; } }
            tr.appendChild(td);
          }
          table.appendChild(tr);
        });
        cellPicker(table);
        holder.appendChild(table);
      }
      $("cut").hidden = rowsX.length <= 2000;
      $("cut").textContent = "Showing the first 2000 of " + rowsX.length + " rows.";
      Array.prototype.forEach.call($("sheets").children, function (b, i) { b.classList.toggle("on", i === n); });
    }
    $("sheets").textContent = "";
    sheets.forEach(function (s, i) {
      var b = document.createElement("button");
      b.type = "button"; b.textContent = s.name;
      b.onclick = function () { showSheet(i).catch(function (e) { holder.textContent = e.message; }); };
      $("sheets").appendChild(b);
    });
    await showSheet(0);
    if (alive()) { $("sheets").hidden = false; }
  }

  async function renderPptx(zip, out) {
    var slides = zip.names.map(function (n) { return /^ppt\/slides\/slide(\d+)\.xml$/.exec(n); })
      .filter(Boolean).sort(function (a, b) { return a[1] - b[1]; });
    if (!slides.length) { throw new Error("This is not a PowerPoint presentation."); }
    for (var i = 0; i < slides.length; i++) {
      var x = await zip.xml(slides[i][0]), card = document.createElement("div"), first = true;
      card.className = "slide";
      var label = document.createElement("small");
      label.textContent = "Slide " + (i + 1) + " of " + slides.length;
      card.appendChild(label);
      desc(x, "p").forEach(function (p) {
        var text = desc(p, "t").map(function (t) { return t.textContent; }).join("");
        if (!text.trim()) { return; }
        var e = document.createElement(first ? "h3" : "p");
        e.textContent = text; first = false;
        card.appendChild(e);
      });
      out.appendChild(card);
    }
    $("cut").textContent = "Text of the slides only; pictures and layout are not shown.";
    $("cut").hidden = false;
  }

  async function renderZip(zip, out) {
    var table = document.createElement("table"), head = document.createElement("tr");
    ["Name", "Size"].forEach(function (h) { var th = document.createElement("th"); th.textContent = h; head.appendChild(th); });
    table.appendChild(head);
    zip.names.slice(0, 2000).forEach(function (name) {
      var tr = document.createElement("tr"), a = document.createElement("td"), b = document.createElement("td");
      a.textContent = name; a.style.maxWidth = "none";
      b.textContent = /\/$/.test(name) ? "" : fmtSize(zip.entries[name].usize); b.className = "n";
      tr.appendChild(a); tr.appendChild(b); table.appendChild(tr);
    });
    out.appendChild(table);
    $("cut").textContent = zip.names.length + " entries in this archive" +
      (zip.names.length > 2000 ? "; showing the first 2000." : ". Use Extract in the classic view to unpack it.");
    $("cut").hidden = false;
  }

  function loadText(file, limit) {
    var headers = {};
    if (file.size > limit) { headers.Range = "bytes=0-" + (limit - 1); }
    return fetch(src(file, true), { credentials: "same-origin", headers: headers })
      .then(function (r) {
        if (!r.ok) { throw new Error("The file could not be read (HTTP " + r.status + ")."); }
        return r.arrayBuffer();
      })
      .then(function (buf) { return new TextDecoder("utf-8").decode(buf); });
  }
  function renderText(file, kind, text) {
    var cutOff = file.size > TEXT_LIMIT;
    var canRender = kind !== "text" && !(cutOff && (kind === "svg" || kind === "json"));
    var mode = $("mode");
    mode.hidden = !canRender;
    mode.textContent = rawMode ? "Rendered" : "Source";
    stage.textContent = "";
    if (cutOff) {
      $("cut").textContent = "Showing the first " + fmtSize(TEXT_LIMIT) +
        " of " + fmtSize(file.size) + ". Download the file to see all of it.";
      $("cut").hidden = false;
    }
    if (canRender && !rawMode) {
      if (kind === "html") {
        // No scripts, no forms, no access to this site: sandbox without flags.
        var frame = document.createElement("iframe");
        frame.setAttribute("sandbox", "");
        frame.setAttribute("referrerpolicy", "no-referrer");
        frame.title = file.name;
        frame.srcdoc = text;
        stage.appendChild(frame);
        return;
      }
      if (kind === "svg") {
        var pic = document.createElement("img");
        pic.alt = file.name;
        pic.style.background = "#fff";
        pic.style.minWidth = "40%";
        // As a picture, an SVG cannot run scripts or load other files.
        pic.src = "data:image/svg+xml;charset=utf-8," + encodeURIComponent(text);
        stage.appendChild(pic);
        return;
      }
      var doc = document.createElement("div");
      doc.className = "doc";
      if (kind === "md") {
        var md = document.createElement("div");
        md.className = "md";
        md.innerHTML = mdRender(text);
        doc.appendChild(md);
        stage.appendChild(doc);
        return;
      }
      if (kind === "table") {
        var rows = parseTable(text, extOf(file.name) === "tsv");
        var table = document.createElement("table");
        rows.slice(0, 2000).forEach(function (cells, r) {
          var tr = document.createElement("tr");
          var num = document.createElement(r ? "td" : "th");
          num.className = "n"; num.textContent = r ? String(r) : "";
          tr.appendChild(num);
          cells.forEach(function (c) {
            var td = document.createElement(r ? "td" : "th");
            td.textContent = c; td.title = c;
            tr.appendChild(td);
          });
          table.appendChild(tr);
        });
        doc.classList.add("grid");
        cellPicker(table);
        doc.appendChild(table);
        stage.appendChild(doc);
        if (rows.length > 2000 && !cutOff) {
          $("cut").textContent = "Showing the first 2000 rows.";
          $("cut").hidden = false;
        }
        return;
      }
      if (kind === "json") {
        try { text = JSON.stringify(JSON.parse(text), null, 2); } catch (e) {}
      }
    }
    var pre = document.createElement("pre");
    pre.textContent = text;
    stage.appendChild(pre);
  }
  var current = null;
  $("mode").onclick = function () {
    if (!current) { return; }
    rawMode = !rawMode;
    $("cut").hidden = true; $("cellbar").hidden = true;
    renderText(current.file, current.kind, current.text);
  };

  // ---- PDF on touch devices ----
  // The browser's own PDF frame shows only the first page on an iPhone and cannot be scrolled,
  // and Android shows nothing in a frame. There the pages are drawn here, one under the other.
  var TOUCH = (window.matchMedia && matchMedia("(pointer: coarse)").matches) ||
    /iPad|iPhone|iPod|Android/.test(navigator.userAgent) ||
    (navigator.maxTouchPoints > 1 && /Macintosh/.test(navigator.userAgent)) ||
    /[?&]pdf=pages(&|$)/.test(location.search);
  var PDF_V = "4.10.38", PDF_MAX_PX = 9000000, pdfLib = null, cleanup = null;
  function pdfjs() {
    if (!pdfLib) {
      pdfLib = import("./fmx-pdfjs/pdf.min.js?v=" + PDF_V).then(function (m) {
        m.GlobalWorkerOptions.workerSrc = "fmx-pdfjs/pdf.worker.min.js?v=" + PDF_V;
        return m;
      });
      pdfLib.catch(function () { pdfLib = null; });
    }
    return pdfLib;
  }
  function pdfFail(file, text) {
    var box = note("📄", text + " Open it in the browser's own PDF view, or download it.", true);
    var a = document.createElement("a");
    a.className = "btn"; a.textContent = "Open the PDF";
    a.href = src(file, true); a.target = "_blank"; a.rel = "noopener";
    box.appendChild(a);
  }
  function showPdf(file, mine) {
    note("…", "Loading …");
    var dead = false, task = null, io = null, timer = 0, raf = 0, locked = false;
    var onResize = null;
    cleanup = function () {
      dead = true;
      if (io) { io.disconnect(); }
      clearTimeout(timer); cancelAnimationFrame(raf);
      if (onResize) { window.removeEventListener("resize", onResize); }
      $("tools").hidden = true;
      try { if (task) { task.destroy(); } } catch (e) {}
    };
    pdfjs().then(function (lib) {
      if (dead) { return; }
      task = lib.getDocument({
        url: src(file, true), withCredentials: true,
        cMapUrl: "fmx-pdfjs/cmaps/", cMapPacked: true,
        standardFontDataUrl: "fmx-pdfjs/standard_fonts/",
        isEvalSupported: false, enableXfa: false
      });
      task.onPassword = function () {
        locked = true;
        if (!dead && mine === shown) { pdfFail(file, "This PDF is protected with a password."); }
        try { task.destroy(); } catch (e) {}
      };
      return task.promise.then(function (pdf) {
        return pdf.getPage(1).then(function (first) {
          if (!dead && mine === shown) { build(pdf, first); }
        });
      });
    }).catch(function () {
      if (!dead && !locked && mine === shown) { pdfFail(file, "This PDF could not be shown here."); }
    });

    function build(pdf, first) {
      var box = document.createElement("div");
      box.className = "pdf";
      stage.textContent = "";
      stage.appendChild(box);
      var count = pdf.numPages, zoom = 1, pages = [], queue = [], running = 0;
      var dpr = Math.min(window.devicePixelRatio || 1, 3);
      var v1 = first.getViewport({ scale: 1 }), r1 = v1.height / v1.width;
      function fitW() { return Math.max(120, box.clientWidth - 16); }
      function layout() {
        var w = Math.round(fitW() * zoom);
        pages.forEach(function (p) {
          p.el.style.width = w + "px";
          p.el.style.height = Math.round(w * p.ratio) + "px";
        });
      }
      for (var n = 1; n <= count; n++) {
        var el = document.createElement("div");
        el.className = "pg"; el.setAttribute("data-page", n);
        box.appendChild(el);
        pages.push({ n: n, el: el, ratio: r1, page: n === 1 ? first : null, canvas: null,
          scale: 0, near: false, busy: false, again: false, queued: false });
      }
      layout();

      function drop(p) {
        if (p.canvas) { p.canvas.width = 0; p.canvas.height = 0; p.canvas.remove(); p.canvas = null; p.scale = 0; }
      }
      function ask(p) {
        if (p.busy) { p.again = true; return; }
        if (!p.queued) { p.queued = true; queue.push(p); }
        pump();
      }
      function pump() {
        while (running < 2 && queue.length) {
          var p = queue.shift();
          p.queued = false;
          if (p.near && !dead) { draw(p); }
        }
      }
      function draw(p) {
        running++; p.busy = true;
        (p.page ? Promise.resolve(p.page) : pdf.getPage(p.n)).then(function (page) {
          if (dead) { return; }
          p.page = page;
          var v = page.getViewport({ scale: 1 }), w = Math.round(fitW() * zoom);
          var ratio = v.height / v.width;
          if (Math.abs(ratio - p.ratio) > 0.002) {
            p.ratio = ratio;
            p.el.style.height = Math.round(w * ratio) + "px";
          }
          var px = w * dpr, area = px * px * ratio;
          if (area > PDF_MAX_PX) { px *= Math.sqrt(PDF_MAX_PX / area); }
          var s = px / v.width;
          if (p.canvas && Math.abs(p.scale - s) < 0.01) { return; }
          var vp = page.getViewport({ scale: s }), c = document.createElement("canvas");
          c.width = Math.max(1, Math.floor(vp.width)); c.height = Math.max(1, Math.floor(vp.height));
          return page.render({ canvasContext: c.getContext("2d"), viewport: vp }).promise.then(function () {
            if (dead || !p.near) { c.width = 0; c.height = 0; return; }
            drop(p);
            p.canvas = c; p.scale = s;
            p.el.classList.remove("bad");
            p.el.appendChild(c);
          });
        }).catch(function () {
          if (!dead) { p.el.classList.add("bad"); }
        }).then(function () {
          running--; p.busy = false;
          if (p.again) { p.again = false; if (p.near && !dead) { ask(p); } }
          pump();
        });
      }
      function redraw() { pages.forEach(function (p) { if (p.near) { ask(p); } }); }
      function later() { clearTimeout(timer); timer = setTimeout(redraw, 160); }

      // Draw the pages near the screen, let go of the ones far away (a phone has little picture memory).
      io = new IntersectionObserver(function (list) {
        list.forEach(function (e) {
          var p = pages[+e.target.getAttribute("data-page") - 1];
          p.near = e.isIntersecting;
          if (p.near) { ask(p); } else { drop(p); }
        });
      }, { root: box, rootMargin: "150% 0px" });
      pages.forEach(function (p) { io.observe(p.el); });

      function current() {
        var mid = box.scrollTop + box.clientHeight / 2, lo = 0, hi = count - 1;
        while (lo < hi) {
          var m = (lo + hi + 1) >> 1;
          if (pages[m].el.offsetTop <= mid) { lo = m; } else { hi = m - 1; }
        }
        return lo + 1;
      }
      function mark() {
        if (document.activeElement !== $("pgNo")) { $("pgNo").value = String(current()); }
        $("zOut").disabled = zoom <= 1.001; $("zFit").disabled = zoom <= 1.001;
        $("zIn").disabled = zoom >= 4.999;
      }
      box.addEventListener("scroll", function () {
        cancelAnimationFrame(raf); raf = requestAnimationFrame(mark);
      }, { passive: true });

      // Zoom keeps the point under the finger (or the middle of the screen) in place.
      function setZoom(z, ax, ay) {
        z = Math.min(5, Math.max(1, z));
        if (Math.abs(z - zoom) < 0.001) { return; }
        if (ax === undefined) { ax = box.clientWidth / 2; ay = box.clientHeight / 2; }
        var k = z / zoom, x = box.scrollLeft + ax, y = box.scrollTop + ay;
        zoom = z;
        layout();
        box.scrollLeft = x * k - ax;
        box.scrollTop = y * k - ay;
        mark(); later();
      }
      $("zIn").onclick = function () { setZoom(zoom * 1.4); };
      $("zOut").onclick = function () { setZoom(zoom / 1.4); };
      $("zFit").onclick = function () { setZoom(1); };
      $("pgNo").onchange = function () {
        var n = Math.min(count, Math.max(1, parseInt(this.value, 10) || current()));
        box.scrollTop = pages[n - 1].el.offsetTop - 8;
        this.blur(); mark();
      };
      $("pgNo").onfocus = function () { this.select(); };
      $("pgNo").onkeydown = function (e) { if (e.key === "Enter") { this.onchange(); } };

      // Two fingers zoom, a double tap switches between the whole page and a close-up.
      var pinch = null, tap = null, moved = false;
      function spread(e) {
        var a = e.touches[0], b = e.touches[1], r = box.getBoundingClientRect();
        return { d: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) || 1,
          x: (a.clientX + b.clientX) / 2 - r.left, y: (a.clientY + b.clientY) / 2 - r.top };
      }
      box.addEventListener("touchstart", function (e) {
        moved = false;
        if (e.touches.length === 2) { var s = spread(e); pinch = { d: s.d, z: zoom }; }
      }, { passive: true });
      box.addEventListener("touchmove", function (e) {
        moved = true;
        if (pinch && e.touches.length === 2) {
          e.preventDefault();
          var s = spread(e);
          setZoom(pinch.z * s.d / pinch.d, s.x, s.y);
        }
      }, { passive: false });
      box.addEventListener("touchend", function (e) {
        if (pinch) { if (e.touches.length < 2) { pinch = null; tap = null; } return; }
        if (moved || e.touches.length || e.changedTouches.length !== 1) { tap = null; return; }
        var t = e.changedTouches[0], now = Date.now(), r = box.getBoundingClientRect();
        if (tap && now - tap.t < 320 && Math.abs(t.clientX - tap.x) < 30 && Math.abs(t.clientY - tap.y) < 30) {
          tap = null;
          e.preventDefault();
          setZoom(zoom > 1.05 ? 1 : 2.5, t.clientX - r.left, t.clientY - r.top);
        } else {
          tap = { t: now, x: t.clientX, y: t.clientY };
        }
      }, { passive: false });
      ["gesturestart", "gesturechange"].forEach(function (name) {
        box.addEventListener(name, function (e) { e.preventDefault(); });
      });

      var lastW = box.clientWidth;
      onResize = function () {
        if (box.clientWidth === lastW) { return; }
        var keep = current(), off = box.scrollTop - pages[keep - 1].el.offsetTop;
        var scale = box.clientWidth / (lastW || 1);
        lastW = box.clientWidth;
        layout();
        box.scrollTop = pages[keep - 1].el.offsetTop + off * scale;
        later();
      };
      window.addEventListener("resize", onResize);

      $("pgOf").textContent = "of " + count;
      $("pgNo").value = "1";
      $("tools").hidden = false;
      mark();
      window.__fmxPdf = { zoom: function () { return zoom; }, pages: pages, box: box };
    }
  }

  function show(i) {
    if (i < 0 || i >= files.length) { return; }
    index = i;
    var file = files[i], kind = kindOf(file), mine = ++shown;
    // Stop whatever was playing.
    Array.prototype.forEach.call(stage.querySelectorAll("video, audio"),
      function (m) { try { m.pause(); m.removeAttribute("src"); m.load(); } catch (e) {} });
    if (cleanup) { try { cleanup(); } catch (e) {} cleanup = null; }
    stage.textContent = "";
    stage.className = "";
    stage.parentNode.classList.toggle("media", kind === "image" || kind === "video" || kind === "audio");
    $("cellbar").hidden = true; $("tools").hidden = true;
    $("cut").hidden = true;
    $("mode").hidden = true;
    $("sheets").hidden = true; $("sheets").textContent = "";
    current = null; rawMode = false;
    $("name").textContent = file.name;
    $("meta").textContent = (i + 1) + " of " + files.length + "  ·  " +
      fmtSize(file.size) + "  ·  " + new Date(file.mtime * 1000).toLocaleString();
    document.title = file.name;
    $("download").href = src(file, false);
    $("prev").disabled = $("prevSide").disabled = i === 0;
    $("next").disabled = $("nextSide").disabled = i === files.length - 1;
    $("prevSide").hidden = i === 0;
    $("nextSide").hidden = i === files.length - 1;
    try {
      history.replaceState(null, "", "fmx-view.php?" + (embed ? "embed=1&" : "") +
        "uuid=" + uuid + "&path=" + file.path);
    } catch (e) {}

    if (kind === "image") {
      var img = document.createElement("img");
      img.alt = file.name;
      img.onerror = function () {
        if (mine === shown) {
          note("🖼", "This picture format cannot be shown by this browser. " +
            "Download it to open it with another program.");
        }
      };
      img.onclick = function () { stage.classList.toggle("zoom"); };
      img.src = src(file, true);
      stage.appendChild(img);
      // Fetch the next picture ahead, so stepping through feels instant.
      var nextFile = files[i + 1];
      if (nextFile && kindOf(nextFile) === "image" && nextFile.size < 30 * 1024 * 1024) {
        new Image().src = src(nextFile, true);
      }
    } else if (kind === "video" || kind === "audio") {
      var media = document.createElement(kind);
      media.controls = true;
      media.autoplay = true;
      media.preload = "metadata";
      media.onerror = function () {
        if (mine === shown) {
          note("🎞", "This " + kind + " format cannot be played by this browser. " +
            "Download it to play it with another program.");
        }
      };
      media.src = src(file, true);
      stage.appendChild(media);
      if (kind === "video") {
        // A subtitle file with the same name beside the video.
        var subs = files.filter(function (f) {
          return f.name.indexOf(baseOf(file.name)) === 0 && f.size < 2 * 1024 * 1024 &&
            /^(srt|vtt)$/.test(extOf(f.name));
        });
        subs.slice(0, 4).forEach(function (sub, n) {
          loadText(sub, 2 * 1024 * 1024).then(function (text) {
            if (mine !== shown) { return; }
            var cues = parseCues(text);
            if (!cues.length || !window.VTTCue) { return; }
            var label = baseOf(sub.name).slice(baseOf(file.name).length)
              .replace(/^[._ -]+/, "") || "Subtitles";
            var track = media.addTextTrack("subtitles", label);
            cues.forEach(function (c) {
              try { track.addCue(new VTTCue(c.from, c.to, c.text)); } catch (e) {}
            });
            track.mode = n === 0 ? "showing" : "hidden";
          }).catch(function () {});
        });
      }
    } else if (kind === "pdf" && TOUCH) {
      showPdf(file, mine);
    } else if (kind === "pdf") {
      var frame = document.createElement("iframe");
      frame.title = file.name;
      frame.src = src(file, true);
      stage.appendChild(frame);
    } else if (PACKED[kind]) {
      if (file.size > PACK_LIMIT) {
        note("📄", "This file is too large to show here (" + fmtSize(file.size) +
          "). Download it to open it.");
        return;
      }
      note("…", "Loading …");
      fetch(src(file, false), { credentials: "same-origin" })
        .then(function (r) {
          if (!r.ok) { throw new Error("The file could not be read (HTTP " + r.status + ")."); }
          return r.arrayBuffer();
        })
        .then(function (buf) {
          var zip = zipOpen(buf);
          var doc = document.createElement("div");
          doc.className = "doc";
          var work = kind === "docx" ? renderDocx(zip, doc) :
            kind === "xlsx" ? renderXlsx(zip, doc, function () { return mine === shown; }) :
            kind === "pptx" ? renderPptx(zip, doc) : renderZip(zip, doc);
          return work.then(function () {
            if (mine !== shown) { return; }
            stage.textContent = "";
            stage.appendChild(doc);
          });
        })
        .catch(function (e) { if (mine === shown) { note("⚠", e.message, true); } });
    } else if (kind === "old") {
      note("📄", "This is the old Office format (before 2007), which a browser cannot " +
        "show. Download it, or save it as ." + extOf(file.name) + "x to preview it here.");
    } else if (TEXTY[kind]) {
      note("…", "Loading …");
      loadText(file, TEXT_LIMIT)
        .then(function (text) {
          if (mine !== shown) { return; }
          current = { file: file, kind: kind, text: text };
          renderText(file, kind, text);
        })
        .catch(function (e) { if (mine === shown) { note("⚠", e.message, true); } });
    } else {
      note("📄", "No preview for this type of file. Use Download to open it " +
        "on your device.");
    }
  }

  function step(delta) { show(index + delta); }
  $("prev").onclick = $("prevSide").onclick = function () { step(-1); };
  $("next").onclick = $("nextSide").onclick = function () { step(1); };
  if (embed) {
    $("folder").hidden = true;
    $("close").hidden = false;
    $("close").onclick = function () { window.parent.postMessage("fmx-close", location.origin); };
  }
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && embed && window.parent !== window) {
      window.parent.postMessage("fmx-close", location.origin);
    }
    if (e.target && /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) { return; }
    if (e.key === "ArrowLeft") { step(-1); }
    if (e.key === "ArrowRight") { step(1); }
  });
  // Swipe left / right on touch screens (not while zoomed into a picture).
  // Documents, sheets, PDFs and text are moved with the finger, so a swipe there is not a step.
  var touch = null;
  stage.addEventListener("touchstart", function (e) {
    var inDoc = e.target.closest && e.target.closest(".doc, .pdf, pre, iframe");
    touch = e.touches.length === 1 && !inDoc ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
  }, { passive: true });
  stage.addEventListener("touchend", function (e) {
    if (!touch || stage.classList.contains("zoom")) { return; }
    var dx = e.changedTouches[0].clientX - touch.x, dy = e.changedTouches[0].clientY - touch.y;
    if (Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) { step(dx < 0 ? 1 : -1); }
    touch = null;
  }, { passive: true });

  var dir;
  try { dir = dirToken(startPath); } catch (e) { dir = "root"; }
  $("folder").href = "./#/services/filemanager/browse/" + uuid + "/" + dir;
  note("…", "Loading …");
  rpc("getList", { uuid: uuid, path: dir, start: 0, limit: -1,
    sortfield: "name", sortdir: "asc" })
    .then(function (res) {
      files = (res && res.data ? res.data : []).filter(function (row) {
        return row.type === "file";
      });
      files.sort(function (a, b) {
        return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: "base" });
      });
      var at = -1;
      for (var i = 0; i < files.length; i++) {
        if (files[i].path === startPath) { at = i; break; }
      }
      if (at < 0) {
        note("⚠", "The file was not found. It may have been moved or deleted.", true);
        $("name").textContent = "Not found";
        return;
      }
      show(at);
    })
    .catch(function (e) {
      $("name").textContent = "Preview";
      note("⚠", e.message, true);
    });
})();
</script>
<?php endif; ?>
</body>
</html>
