<?php
/**
 * fmx-upload.php - upload page of the file manager (FileManagerX).
 *
 * Replaces the page of filemanager-upload.php; the chunks are still
 * received by that script, so its checks stay in force. Adds: whole
 * folders (picker and drag & drop), pasting, automatic start, retries,
 * a choice what to do with existing files, overall progress with speed
 * and remaining time, and a link back to the folder.
 */

$error = null;
$fmxWho = null;
$location = ["sharename" => "", "location" => ""];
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
    $context = \OMV\Rpc\Rpc::createContext($session->getUsername(),
        $session->getRole());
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
    $location = \OMV\Rpc\Rpc::call("FileManager", "getLocation", [
        "uuid" => $uuid,
        "path" => $path
    ], $context, \OMV\Rpc\Rpc::MODE_REMOTE);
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
<title>Upload files</title>
<link rel="icon" href="favicon.svg">
<style>
:root {
  --bg: #f4f5f7; --card: #ffffff; --text: #1f2328; --muted: #656d76;
  --border: #d0d7de; --accent: #1976d2; --accent-soft: #e3effb;
  --ok: #1a7f37; --err: #cf222e; --warn: #9a6700; --track: #e7eaee;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #15171a; --card: #1f2226; --text: #e6e8eb; --muted: #9aa3ad;
    --border: #3a3f45; --accent: #64b5f6; --accent-soft: #1d3247;
    --ok: #57c26b; --err: #ff7b72; --warn: #d4a72c; --track: #2c3036;
  }
}
* { box-sizing: border-box; }
[hidden] { display: none !important; }
body {
  margin: 0; background: var(--bg); color: var(--text);
  font: 14px/1.5 Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
}
main { max-width: 820px; margin: 24px auto; padding: 0 12px; }
.card {
  background: var(--card); border: 1px solid var(--border);
  border-radius: 8px; padding: 20px;
}
h1 { font-size: 20px; font-weight: 600; margin: 0 0 4px; }
.dest { color: var(--muted); margin: 0 0 16px; word-break: break-all; }
.dest code { color: var(--text); font-family: "Roboto Mono", monospace; }
.drop {
  border: 2px dashed var(--border); border-radius: 8px; padding: 28px 16px;
  text-align: center; transition: background .15s;
}
.drop.over { background: var(--accent-soft); border-color: var(--accent); }
.drop p { margin: 0 0 12px; color: var(--muted); }
.btns { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
button, a.btn {
  font: inherit; font-weight: 600; border: 1px solid transparent;
  border-radius: 6px; padding: 9px 16px; cursor: pointer;
  background: var(--accent); color: #fff; text-decoration: none;
  display: inline-block; min-height: 40px;
}
@media (prefers-color-scheme: dark) { button, a.btn { color: #0d1117; } }
button.ghost, a.btn.ghost {
  background: transparent; color: var(--accent); border-color: var(--border);
}
button:disabled { opacity: .5; cursor: default; }
.row {
  display: flex; flex-wrap: wrap; gap: 12px; align-items: center;
  justify-content: space-between; margin-top: 16px;
}
.opts { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; }
label.opt { display: flex; gap: 6px; align-items: center; cursor: pointer; }
select {
  font: inherit; color: var(--text); background: var(--card);
  border: 1px solid var(--border); border-radius: 6px; padding: 6px 8px;
}
.total { margin-top: 16px; display: none; }
.total .line {
  display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap;
  color: var(--muted);
}
.total .line strong { color: var(--text); }
.bar {
  height: 6px; background: var(--track); border-radius: 3px;
  margin-top: 6px; overflow: hidden;
}
.bar > div { height: 100%; width: 0; background: var(--accent); }
ul { list-style: none; margin: 16px 0 0; padding: 0; }
li { padding: 9px 0; border-top: 1px solid var(--border); }
li .bar { height: 4px; }
.name {
  display: flex; justify-content: space-between; gap: 12px;
  word-break: break-all;
}
.state { color: var(--muted); white-space: nowrap; }
.state.ok { color: var(--ok); } .state.err { color: var(--err); }
.state.skip { color: var(--warn); }
.msg { color: var(--err); font-size: 13px; }
.more { color: var(--muted); padding: 9px 0; border-top: 1px solid var(--border); }
.hint { color: var(--muted); font-size: 13px; margin-top: 14px; }
.error {
  color: var(--err); background: var(--accent-soft); border-radius: 6px;
  padding: 12px;
}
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
<main>
  <div class="card">
    <h1>Upload files</h1>
<?php if (!is_null($error)): ?>
    <p class="error"><?= $h($error) ?></p>
    <p class="hint">You are signed out. <a href="./#/login">Sign in</a> and open the upload again.</p>
<?php if ($fmxWho === null) { ?><script>
/* opened without a valid sign-in: sign in quietly if this browser stays signed in, else go to the sign-in page and come back */
(function () { try { var k = "fmx.opened", t = Number(sessionStorage.getItem(k) || 0); if (Date.now() - t < 15000) { return; } sessionStorage.setItem(k, String(Date.now())); window.fmxSession.opened(); } catch (e) {} })();
</script><?php } ?>
<?php else: ?>
    <p class="dest">To <code><?= $h($location['sharename']) ?>:<?=
      $h($location['location']) ?></code></p>
    <div class="drop" id="drop">
      <p>Drop files or folders here, paste from the clipboard, or choose:</p>
      <div class="btns">
        <button type="button" id="pickFiles">Choose files</button>
        <button type="button" id="pickFolder" class="ghost">Choose a folder</button>
      </div>
      <input type="file" id="inputFiles" multiple hidden>
      <input type="file" id="inputFolder" webkitdirectory hidden>
    </div>
    <div class="row">
      <div class="opts">
        <label class="opt">If a file already exists
          <select id="policy">
            <option value="rename">keep both</option>
            <option value="skip">skip it</option>
            <option value="overwrite">replace it</option>
          </select>
        </label>
        <label class="opt"><input type="checkbox" id="auto" checked>
          Start right away</label>
      </div>
      <div class="btns">
        <button type="button" id="start" disabled>Upload</button>
        <button type="button" id="stop" class="ghost" hidden>Stop</button>
      </div>
    </div>
    <div class="total" id="total">
      <div class="line"><strong id="tCount"></strong><span id="tSpeed"></span></div>
      <div class="bar"><div id="tBar"></div></div>
    </div>
    <ul id="list"></ul>
    <div class="row">
      <span class="hint" style="margin:0">Keep this tab open until the
        upload is done. The file list in the other tab shows the new files
        after a reload.</span>
      <div class="btns">
        <button type="button" id="clear" class="ghost" hidden>Clear finished</button>
        <a class="btn ghost" id="back" href="#">Open the folder</a>
      </div>
    </div>
<?php endif; ?>
  </div>
</main>
<?php if (is_null($error)): ?>
<script>
(function () {
  "use strict";
  var CHUNK = 8 * 1024 * 1024;
  var MAX_ROWS = 200;
  var RETRIES = 5;
  var target = { uuid: <?= json_encode($uuid) ?>, path: <?= json_encode($path) ?> };
  var $ = function (id) { return document.getElementById(id); };
  var drop = $("drop"), list = $("list"), start = $("start"), stop = $("stop");
  var policy = $("policy"), auto = $("auto"), clear = $("clear");
  var queue = [];          // {file, dir, name, li, state, sent}
  var busy = false, stopping = false, xhrNow = null;
  var madeDirs = {};       // relative folders known to exist
  var rate = { t: 0, bytes: 0, speed: 0 };

  // ---- path tokens (base64url of the path relative to the shared folder)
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
  var baseRel = target.path === "root" ? "" : b64urlDecode(target.path);
  function tokenOf(dir) {
    var rel = [baseRel, dir].filter(function (p) { return p !== ""; }).join("/");
    return rel === "" ? "root" : b64urlEncode(rel);
  }
  $("back").href = "./#/services/filemanager/browse/" + target.uuid + "/" + target.path;

  function fmtSize(n) {
    var u = ["B", "KiB", "MiB", "GiB", "TiB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (i ? n.toFixed(1) : n) + " " + u[i];
  }
  function fmtTime(s) {
    if (!isFinite(s) || s < 0) { return ""; }
    if (s < 60) { return Math.ceil(s) + " s"; }
    if (s < 3600) { return Math.ceil(s / 60) + " min"; }
    return Math.floor(s / 3600) + " h " + Math.ceil((s % 3600) / 60) + " min";
  }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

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

  // ---- queue and list
  function isJunk(name) {
    return name === ".DS_Store" || name === "Thumbs.db" || name === "desktop.ini";
  }
  function add(file, dir) {
    if (isJunk(file.name)) { return; }
    var item = { file: file, dir: dir || "", name: file.name, li: null,
      state: "wait", sent: 0 };
    queue.push(item);
    if (list.querySelectorAll("li").length < MAX_ROWS) {
      var li = document.createElement("li");
      li.innerHTML = '<div class="name"><span></span>' +
        '<span class="state"></span></div>' +
        '<div class="bar"><div></div></div><div class="msg"></div>';
      li.querySelector(".name span").textContent =
        (item.dir ? item.dir + "/" : "") + item.name;
      li.querySelector(".state").textContent = fmtSize(file.size);
      list.appendChild(li);
      item.li = li;
    }
  }
  function added() {
    var hidden = queue.filter(function (q) { return !q.li; }).length;
    var more = $("more");
    if (hidden) {
      if (!more) {
        more = document.createElement("div");
        more.id = "more"; more.className = "more";
        list.parentNode.insertBefore(more, list.nextSibling);
      }
      more.textContent = "… and " + hidden + " more";
    } else if (more) { more.remove(); }
    refresh();
    if (auto.checked && !busy && pending().length) { run(); }
  }
  function pending() {
    return queue.filter(function (q) { return q.state === "wait" || q.state === "err"; });
  }
  function setState(item, text, cls, msg) {
    if (!item.li) { return; }
    var el = item.li.querySelector(".state");
    el.textContent = text;
    el.className = "state" + (cls ? " " + cls : "");
    item.li.querySelector(".msg").textContent = msg || "";
  }
  function setBar(item, ratio) {
    if (item.li) {
      item.li.querySelector(".bar > div").style.width =
        Math.min(100, ratio * 100).toFixed(1) + "%";
    }
  }
  function refresh() {
    var total = 0, sent = 0, done = 0, failed = 0, skipped = 0;
    queue.forEach(function (q) {
      total += q.file.size;
      sent += (q.state === "ok" || q.state === "skip") ? q.file.size : q.sent;
      if (q.state === "ok") { done++; }
      if (q.state === "err") { failed++; }
      if (q.state === "skip") { skipped++; }
    });
    $("total").style.display = queue.length ? "block" : "none";
    var text = done + " of " + queue.length + " uploaded (" + fmtSize(sent) +
      " of " + fmtSize(total) + ")";
    if (skipped) { text += ", " + skipped + " skipped"; }
    if (failed) { text += ", " + failed + " failed"; }
    $("tCount").textContent = text;
    $("tBar").style.width = (total ? Math.min(100, sent * 100 / total) :
      (queue.length ? 100 : 0)).toFixed(1) + "%";
    $("tSpeed").textContent = (busy && rate.speed > 0) ?
      fmtSize(rate.speed) + "/s, about " + fmtTime((total - sent) / rate.speed) +
      " left" : "";
    start.disabled = busy || !pending().length;
    start.textContent = queue.some(function (q) { return q.state === "err"; }) &&
      !busy ? "Retry failed" : "Upload";
    stop.hidden = !busy;
    clear.hidden = busy || !queue.some(function (q) {
      return q.state === "ok" || q.state === "skip"; });
    document.title = busy ? "Uploading … " + $("tBar").style.width :
      (queue.length && !pending().length ? "Upload done" : "Upload files");
  }
  function measure(bytes) {
    var now = Date.now();
    if (!rate.t) { rate.t = now; rate.bytes = 0; }
    rate.bytes += bytes;
    if (now - rate.t >= 1000) {
      var cur = rate.bytes * 1000 / (now - rate.t);
      rate.speed = rate.speed ? rate.speed * 0.7 + cur * 0.3 : cur;
      rate.t = now; rate.bytes = 0;
    }
  }

  // ---- sending
  async function ensureDir(dir) {
    if (dir === "" || madeDirs[dir]) { return; }
    var parts = dir.split("/"), cur = "";
    for (var i = 0; i < parts.length; i++) {
      var parent = cur;
      cur = cur ? cur + "/" + parts[i] : parts[i];
      if (madeDirs[cur]) { continue; }
      try {
        await rpc("mkDir", { uuid: target.uuid, path: tokenOf(parent), name: parts[i] });
      } catch (e) {
        if (!/already exists/.test(e.message)) { throw e; }
      }
      madeDirs[cur] = true;
    }
  }
  function sendChunk(item, name, offset, overwrite) {
    return new Promise(function (resolve, reject) {
      var file = item.file;
      var end = Math.min(offset + CHUNK, file.size);
      var form = new FormData();
      form.append("uuid", target.uuid);
      form.append("path", tokenOf(item.dir));
      form.append("name", name);
      form.append("offset", String(offset));
      form.append("final", end >= file.size ? "1" : "0");
      form.append("overwrite", overwrite ? "1" : "0");
      form.append("chunk", file.slice(offset, end), "chunk");
      var xhr = new XMLHttpRequest(), last = 0;
      xhrNow = xhr;
      xhr.open("POST", "filemanager-upload.php");
      xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
      xhr.upload.onprogress = function (e) {
        if (!e.lengthComputable) { return; }
        var now = e.loaded * (end - offset) / (e.total || 1);
        measure(Math.max(0, now - last));
        last = now;
        item.sent = offset + now;
        setBar(item, file.size ? item.sent / file.size : 1);
        refresh();
      };
      xhr.onload = function () {
        var body = null;
        try { body = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 200) { resolve(end); return; }
        var err = new Error(body && body.error ? body.error.message :
          "HTTP " + xhr.status + " " + xhr.statusText);
        // The server answered: do not blindly repeat the request.
        err.fatal = xhr.status >= 400 && xhr.status < 500 || !!(body && body.error);
        reject(err);
      };
      xhr.onerror = function () { reject(new Error("The connection was lost.")); };
      xhr.onabort = function () { var e = new Error("Stopped."); e.stopped = true; reject(e); };
      xhr.send(form);
    });
  }
  function altName(name, n) {
    var dot = name.lastIndexOf(".");
    return dot > 0 ? name.slice(0, dot) + " (" + n + ")" + name.slice(dot) :
      name + " (" + n + ")";
  }
  async function sendFile(item) {
    await ensureDir(item.dir);
    var name = item.name, overwrite = policy.value === "overwrite", copy = 1;
    if (item.file.size === 0) {
      // Nothing to send in chunks; just create the file.
      try {
        await rpc("mkFile", { uuid: target.uuid, path: tokenOf(item.dir), name: name });
      } catch (e) {
        if (!/already exists/.test(e.message)) { throw e; }
        if (policy.value === "skip") { return "skip"; }
      }
      return "ok";
    }
    var offset = 0, tries = 0;
    while (offset < item.file.size) {
      if (stopping) { var s = new Error("Stopped."); s.stopped = true; throw s; }
      try {
        offset = await sendChunk(item, name, offset, overwrite);
        tries = 0;
      } catch (e) {
        if (e.stopped) { throw e; }
        if (/already exists/.test(e.message)) {
          if (policy.value === "skip") { return "skip"; }
          if (policy.value === "rename" && copy < 100) {
            copy++; name = altName(item.name, copy); offset = 0; item.sent = 0;
            continue;
          }
          throw e;
        }
        if (/out of sync/.test(e.message)) {
          // Start this file again; the server drops the partial upload.
          if (++tries > RETRIES) { throw e; }
          offset = 0; item.sent = 0;
          continue;
        }
        if (e.fatal || ++tries > RETRIES) { throw e; }
        setState(item, "Retrying …", "", e.message);
        await sleep(Math.min(30000, 1000 * Math.pow(2, tries)));
        setState(item, "Uploading …");
      }
    }
    item.finalName = name;
    return "ok";
  }
  async function run() {
    if (busy) { return; }
    busy = true; stopping = false; rate = { t: 0, bytes: 0, speed: 0 };
    refresh();
    for (var i = 0; i < queue.length; i++) {
      var item = queue[i];
      if (item.state !== "wait" && item.state !== "err") { continue; }
      if (stopping) { break; }
      item.sent = 0;
      setState(item, "Uploading …");
      try {
        var res = await sendFile(item);
        item.state = res;
        setBar(item, 1);
        if (res === "skip") {
          setState(item, "Skipped", "skip");
        } else {
          setState(item, "Done", "ok");
          if (item.finalName && item.finalName !== item.name && item.li) {
            item.li.querySelector(".name span").textContent =
              (item.dir ? item.dir + "/" : "") + item.finalName;
          }
        }
      } catch (e) {
        item.state = "err";
        setState(item, e.stopped ? "Stopped" : "Failed", "err",
          e.stopped ? "" : e.message);
        if (e.stopped) { break; }
      }
      refresh();
    }
    busy = false; xhrNow = null;
    refresh();
    // Files added while uploading.
    if (!stopping && auto.checked && queue.some(function (q) { return q.state === "wait"; })) {
      run();
    }
  }

  // ---- adding files
  function addList(files) {
    Array.prototype.forEach.call(files, function (file) {
      var rel = file.webkitRelativePath || "";
      var dir = rel.indexOf("/") >= 0 ? rel.slice(0, rel.lastIndexOf("/")) : "";
      add(file, dir);
    });
    added();
  }
  function readEntries(reader) {
    return new Promise(function (resolve, reject) {
      var all = [];
      (function next() {
        reader.readEntries(function (batch) {
          if (!batch.length) { resolve(all); return; }
          all = all.concat(Array.prototype.slice.call(batch));
          next();
        }, reject);
      })();
    });
  }
  async function walk(entry, dir) {
    if (entry.isFile) {
      var file = await new Promise(function (res, rej) { entry.file(res, rej); });
      add(file, dir);
    } else if (entry.isDirectory) {
      var sub = dir ? dir + "/" + entry.name : entry.name;
      var entries = await readEntries(entry.createReader());
      if (!entries.length) {
        // Keep empty folders.
        try { await ensureDir(sub); } catch (e) {}
      }
      for (var i = 0; i < entries.length; i++) { await walk(entries[i], sub); }
    }
  }
  async function onDrop(e) {
    var items = e.dataTransfer.items, entries = [];
    if (items && items.length && items[0].webkitGetAsEntry) {
      for (var i = 0; i < items.length; i++) {
        var entry = items[i].webkitGetAsEntry();
        if (entry) { entries.push(entry); }
      }
    }
    if (!entries.length) { addList(e.dataTransfer.files); return; }
    for (var j = 0; j < entries.length; j++) {
      try { await walk(entries[j], ""); } catch (err) {}
    }
    added();
  }

  $("pickFiles").addEventListener("click", function () { $("inputFiles").click(); });
  $("pickFolder").addEventListener("click", function () { $("inputFolder").click(); });
  /* iPhone: a photo picked from the library is a temporary copy that Safari deletes as soon as the
     picker's field is emptied, so the upload then has nothing to read. Leave the used field alone,
     with its files, and put a fresh one in its place for the next pick. */
  var heldPickers = [];
  function renewPicker(inp) {
    var fresh = document.createElement("input");   /* not a copy: a copy would carry the files along */
    Array.prototype.forEach.call(inp.attributes, function (a) { fresh.setAttribute(a.name, a.value); });
    fresh.onchange = inp.onchange; inp.onchange = null; inp.removeAttribute("id");
    inp.parentNode.insertBefore(fresh, inp); heldPickers.push(inp);
  }
  $("inputFiles").onchange = function () { var f = this.files; renewPicker(this); addList(f); };
  $("inputFolder").onchange = function () { var f = this.files; renewPicker(this); addList(f); };
  ["dragenter", "dragover"].forEach(function (t) {
    document.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add("over"); });
  });
  ["dragleave", "drop"].forEach(function (t) {
    document.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove("over"); });
  });
  document.addEventListener("drop", onDrop);
  document.addEventListener("paste", function (e) {
    var files = e.clipboardData && e.clipboardData.files;
    if (files && files.length) { e.preventDefault(); addList(files); }
  });
  start.addEventListener("click", run);
  stop.addEventListener("click", function () {
    stopping = true;
    if (xhrNow) { xhrNow.abort(); }
  });
  clear.addEventListener("click", function () {
    queue = queue.filter(function (q) {
      var gone = q.state === "ok" || q.state === "skip";
      if (gone && q.li) { q.li.remove(); }
      return !gone;
    });
    added();
  });
  window.addEventListener("beforeunload", function (e) {
    if (busy) { e.preventDefault(); e.returnValue = ""; }
  });
  if (!("webkitdirectory" in $("inputFolder"))) { $("pickFolder").hidden = true; }
})();
</script>
<?php endif; ?>
</body>
</html>
