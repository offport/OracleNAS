/* fmx-session.js - what the File Explorer pages do when the sign-in has run out (added 2026-12-17).
   1. If this browser chose "Stay signed in", get a new session quietly and carry on.
   2. Otherwise show a bar with "Sign in again"; after signing in, the sign-in page brings the
      browser back to the very page (and folder) it was on. */
(function () {
  "use strict";
  var asking = null;
  function resume() {
    if (asking) { return asking; }
    asking = fetch("oracle-keep.php", { method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-Requested-With": "XMLHttpRequest" }, body: JSON.stringify({ action: "resume" }) })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || !j.ok) { return false; }
        try { sessionStorage.setItem("username", j.username); sessionStorage.setItem("permissions", JSON.stringify(j.permissions)); } catch (e) {}
        return true;
      }).catch(function () { return false; });
    asking.then(function () { setTimeout(function () { asking = null; }, 3000); });
    return asking;
  }
  function here() { return location.pathname.split("/").pop() + location.search + location.hash; }
  function toLogin() {
    try { localStorage.setItem("oracle.return", JSON.stringify({ to: here(), at: Date.now() })); } catch (e) {}
    location.href = "./#/login";
  }
  function bar() {
    if (document.getElementById("fmxSignedOut")) { return; }
    var b = document.createElement("div"); b.id = "fmxSignedOut"; b.setAttribute("role", "alert");
    b.style.cssText = "position:fixed;left:0;right:0;top:0;z-index:10000;display:flex;flex-wrap:wrap;gap:10px 14px;align-items:center;justify-content:center;" +
      "padding:12px 16px;padding-top:calc(12px + env(safe-area-inset-top));background:var(--card,#1b1f25);color:var(--text,#e6e8eb);border-bottom:2px solid var(--err,#ff7b72);font:600 15px/1.4 system-ui,sans-serif";
    var t = document.createElement("span"); t.textContent = "You are signed out. Sign in again to carry on where you were.";
    var go = document.createElement("button"); go.type = "button"; go.textContent = "Sign in again";
    go.style.cssText = "min-height:40px;padding:0 16px;border:1px solid var(--accent,#64b5f6);background:var(--accent,#64b5f6);color:var(--on-accent,#0d1117);font:inherit;cursor:pointer;border-radius:0";
    go.onclick = toLogin;
    b.appendChild(t); b.appendChild(go); document.body.appendChild(b); go.focus();
  }
  /* Working in the File Explorer counts as activity for the main interface too: an idle tab of it
     would otherwise sign this browser out after the set time, File Explorer included. */
  var marked = 0;
  function mark() {
    var n = Date.now(); if (n - marked < 30000) { return; } marked = n;
    try { var u = sessionStorage.getItem("username"); if (u) { localStorage.setItem(u + "@lastActivity", String(n)); } } catch (e) {}
  }
  ["pointerdown", "keydown", "touchstart", "wheel"].forEach(function (ev) { window.addEventListener(ev, mark, { capture: true, passive: true }); });
  window.fmxSession = {
    resume: resume, toLogin: toLogin,
    /* a request was refused as signed out: run it again after a quiet sign-in, or show the bar */
    lost: function (again) {
      return resume().then(function (ok) {
        if (ok) { var b = document.getElementById("fmxSignedOut"); if (b) { b.remove(); } return again(); }
        bar(); throw new Error("You are signed out. Sign in again to carry on.");
      });
    },
    /* the page itself was opened without a session: sign in quietly and reload, or go to the sign-in page */
    opened: function () { resume().then(function (ok) { if (ok) { location.reload(); } else { toLogin(); } }); }
  };
})();
