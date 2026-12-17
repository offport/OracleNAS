<?php
/**
 * fmx-browse.php - explorer of the file manager (FileManagerX).
 *
 * One page to browse the shared folders as a list, as tiles or with a
 * folder tree; select many items; drag files and folders in to upload
 * them; drag items onto folders to move them; download a selection as it
 * is, as one ZIP archive or as a passphrase protected ZIP archive.
 *
 * It only arranges things: every listing and change goes through the RPCs
 * of the file manager, every download through fmx-get.php and every upload
 * through filemanager-upload.php, which authorise each request.
 */

$error = null;
$fmxWho = null;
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
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Files</title>
<link rel="icon" href="favicon.svg">
<style>
:root {
  --bg: #f4f5f7; --card: #ffffff; --bar: #ffffff; --text: #1f2328;
  --muted: #656d76; --border: #d0d7de; --accent: #1976d2; --on-accent: #fff;
  --sel: #dbeafc; --hover: #eef1f4; --ok: #1a7f37; --err: #cf222e;
  --warn: #9a6700; --track: #e7eaee; --folder: #e2a52b;
}
@media (prefers-color-scheme: dark) {
  :root {
    --bg: #12151a; --card: #1b1f25; --bar: #1b1f25; --text: #e6e8eb;
    --muted: #9aa3ad; --border: #333941; --accent: #64b5f6; --on-accent: #0d1117;
    --sel: #1d3a57; --hover: #242a31; --ok: #57c26b; --err: #ff7b72;
    --warn: #d4a72c; --track: #2c3036; --folder: #e9b949;
  }
}
* { box-sizing: border-box; }
[hidden] { display: none !important; }
html, body { height: 100%; }
body {
  margin: 0; background: var(--bg); color: var(--text); display: flex;
  flex-direction: column; overflow: hidden;
  font: 14px/1.45 Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
}
button, select, input { font: inherit; color: inherit; }
button, a.btn {
  background: transparent; border: 1px solid var(--border); border-radius: 6px;
  min-height: 36px; padding: 0 12px; cursor: pointer; font-weight: 600;
  display: inline-flex; align-items: center; gap: 6px; text-decoration: none;
  color: var(--text); white-space: nowrap;
}
button:hover:not(:disabled), a.btn:hover { border-color: var(--accent); color: var(--accent); }
button:disabled { opacity: .4; cursor: default; }
button.primary { background: var(--accent); color: var(--on-accent); border-color: var(--accent); }
button.primary:hover:not(:disabled) { color: var(--on-accent); filter: brightness(1.08); }
button.on { background: var(--sel); border-color: var(--accent); }
button.danger:hover:not(:disabled) { border-color: var(--err); color: var(--err); }
select, input[type=text], input[type=password], input[type=search] {
  background: var(--card); border: 1px solid var(--border); border-radius: 6px;
  min-height: 36px; padding: 0 10px;
}
:focus-visible { outline: 2px solid var(--accent); outline-offset: 1px; }

header { background: var(--bar); border-bottom: 1px solid var(--border); }
.row1, .row2 { display: flex; align-items: center; gap: 8px; padding: 8px 12px; flex-wrap: wrap; }
.row2 { padding-top: 0; }
#crumbs { flex: 1; min-width: 160px; display: flex; flex-wrap: wrap; align-items: center; gap: 2px; font-size: 15px; }
#crumbs a { color: var(--text); text-decoration: none; padding: 4px 6px; border-radius: 5px; font-weight: 600; }
#crumbs a:hover, #crumbs a.drop { background: var(--sel); }
#crumbs span { color: var(--muted); }
.group { display: inline-flex; }
.group button { border-radius: 0; margin-left: -1px; padding: 0 10px; }
.group button:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
.group button:last-child { border-radius: 0 6px 6px 0; }
.spacer { flex: 1; }
#filter { width: 180px; }
.menu { position: relative; }
.menu > div {
  position: absolute; top: calc(100% + 4px); left: 0; z-index: 20; min-width: 230px;
  background: var(--card); border: 1px solid var(--border); border-radius: 8px;
  padding: 4px; box-shadow: 0 8px 24px rgba(0, 0, 0, .25);
}
.menu > div button { width: 100%; border: 0; justify-content: flex-start; font-weight: 500; }
.menu > div button:hover:not(:disabled) { background: var(--hover); color: var(--text); }

.body { flex: 1; min-height: 0; display: flex; }
#tree {
  width: 260px; flex: none; overflow: auto; border-right: 1px solid var(--border);
  background: var(--bar); padding: 8px 4px;
}
.node { display: flex; align-items: center; gap: 2px; border-radius: 5px; cursor: pointer; padding-right: 6px; white-space: nowrap; }
.node:hover { background: var(--hover); }
.node.cur { background: var(--sel); font-weight: 600; }
.node.drop { outline: 2px solid var(--accent); outline-offset: -2px; }
.node .tw { width: 22px; height: 28px; display: inline-flex; align-items: center; justify-content: center; color: var(--muted); flex: none; }
.node .tw.open { transform: rotate(90deg); }
.node svg { width: 18px; height: 18px; flex: none; margin-right: 6px; }
.node span.nm { overflow: hidden; text-overflow: ellipsis; }
.node.leaf { color: var(--muted); }
#stars:not(:empty) { border-bottom: 1px solid var(--border); margin-bottom: 6px; padding-bottom: 6px; }
#treeFoot { border-top: 1px solid var(--border); margin: 6px 0 0; padding: 6px 0 0; }
.node .glyph { width: 22px; text-align: center; flex: none; margin-right: 4px; color: var(--folder); }
.star { color: var(--folder); margin-right: 4px; }
.it.cutting { opacity: .5; }
#space { margin-left: 14px; }
#crumbs .q { color: var(--text); padding: 4px 6px; }
.node.leaf:hover { color: var(--text); }
.node.more { color: var(--muted); font-style: italic; cursor: default; }
#ctx {
  position: fixed; z-index: 70; min-width: 230px; max-width: 320px; background: var(--card);
  border: 1px solid var(--border); border-radius: 8px; padding: 4px;
  box-shadow: 0 8px 24px rgba(0, 0, 0, .3);
}
#ctx button { width: 100%; border: 0; justify-content: flex-start; font-weight: 500; min-height: 34px; }
#ctx button:hover:not(:disabled) { background: var(--hover); color: var(--text); }
#ctx button.danger:hover:not(:disabled) { color: var(--err); }
#ctx hr { border: 0; border-top: 1px solid var(--border); margin: 4px 0; }
#ctx .cap { color: var(--muted); font-size: 12px; padding: 4px 12px 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#pane { flex: 1; min-width: 0; overflow: auto; position: relative; padding: 8px 12px 80px; }
#pane.dropping { outline: 3px dashed var(--accent); outline-offset: -6px; }
.note { color: var(--muted); text-align: center; padding: 48px 16px; }
.note.err { color: var(--err); }

/* list */
.list .head, .list .it {
  display: grid; grid-template-columns: 34px 34px minmax(140px, 1fr) 100px 170px 90px;
  align-items: center; gap: 0 16px;
}
.list .head { position: sticky; top: -8px; background: var(--bg); z-index: 2; color: var(--muted); font-weight: 600; border-bottom: 1px solid var(--border); padding: 6px 4px; }
.list .head span { cursor: pointer; user-select: none; }
.list .head span:hover { color: var(--text); }
.list .it { padding: 4px; border-bottom: 1px solid var(--border); min-height: 40px; }
.list .it .ico { width: 28px; height: 28px; }
.list .it .nm { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.list .r { text-align: right; }
.list .muted { color: var(--muted); font-size: 13px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
/* tiles */
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(128px, 1fr)); gap: 8px; }
.grid.large { grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); }
.grid .it { position: relative; border: 1px solid transparent; border-radius: 8px; padding: 8px; text-align: center; }
.grid .it .ico { width: 100%; height: 84px; }
.grid.large .it .ico { height: 164px; }
.grid .it .nm { display: block; margin-top: 6px; font-size: 13px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; word-break: break-word; }
.grid .it .sub { color: var(--muted); font-size: 12px; }
.grid .it input { position: absolute; top: 8px; left: 8px; z-index: 1; opacity: 0; }
.grid .it:hover input, .grid .it.sel input, .touch .grid .it input { opacity: 1; }
.it { cursor: default; user-select: none; }
.it:hover { background: var(--hover); }
.it.sel { background: var(--sel); }
.grid .it.sel { border-color: var(--accent); }
.it.drop { outline: 2px solid var(--accent); outline-offset: -2px; }
.it a.nm { color: var(--text); text-decoration: none; }
.it a.nm:hover { color: var(--accent); text-decoration: underline; }
.it input[type=checkbox] { width: 18px; height: 18px; margin: 0 8px; accent-color: var(--accent); }
.ico { display: flex; align-items: center; justify-content: center; }
.ico svg { height: 100%; max-width: 100%; }
.ico img { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 4px; }
.fi { height: 100%; aspect-ratio: 3 / 4; max-height: 120px; border-radius: 4px 12px 4px 4px; background: var(--track); border: 1px solid var(--border); display: flex; align-items: flex-end; justify-content: center; overflow: hidden; }
.fi b { font-size: 10px; letter-spacing: .3px; width: 100%; text-align: center; padding: 1px 0; color: #fff; background: #6b7280; text-transform: uppercase; }
.list .fi b { font-size: 7px; }
.fi.image b { background: #2a9d8f; } .fi.video b { background: #c0392b; } .fi.audio b { background: #8e44ad; }
.fi.pdf b { background: #d63031; } .fi.doc b { background: #2b6cb0; } .fi.sheet b { background: #1e8449; }
.fi.slides b { background: #d35400; } .fi.archive b { background: #7f6a00; } .fi.code b { background: #34495e; }

footer { background: var(--bar); border-top: 1px solid var(--border); padding: 6px 12px; color: var(--muted); font-size: 13px; display: flex; gap: 12px; justify-content: space-between; }
#uploads {
  position: fixed; right: 16px; bottom: 44px; width: min(380px, calc(100vw - 32px)); z-index: 30;
  background: var(--card); border: 1px solid var(--border); border-radius: 10px; padding: 12px;
  box-shadow: 0 8px 24px rgba(0, 0, 0, .3);
}
#uploads h2 { font-size: 14px; margin: 0 0 6px; display: flex; justify-content: space-between; align-items: center; }
#uploads .line { color: var(--muted); font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.barp { height: 6px; background: var(--track); border-radius: 3px; margin: 8px 0; overflow: hidden; }
.barp > div { height: 100%; width: 0; background: var(--accent); }
#upFail { color: var(--err); font-size: 12px; max-height: 90px; overflow: auto; }
#uploads .ctl { display: flex; gap: 8px; align-items: center; justify-content: space-between; flex-wrap: wrap; margin-top: 6px; }
#uploads select, #uploads button { min-height: 30px; }
#toasts { position: fixed; left: 50%; transform: translateX(-50%); bottom: 52px; z-index: 60; display: flex; flex-direction: column; gap: 6px; align-items: center; }
.toast { background: #24292f; color: #fff; padding: 9px 14px; border-radius: 8px; max-width: min(560px, 92vw); box-shadow: 0 6px 18px rgba(0, 0, 0, .35); }
.toast.err { background: #a40e26; }
#viewer { position: fixed; inset: 0; z-index: 50; background: rgba(0, 0, 0, .8); display: flex; flex-direction: column; }
#viewer iframe { flex: 1; border: 0; width: 100%; }
dialog { background: var(--card); color: var(--text); border: 1px solid var(--border); border-radius: 10px; padding: 18px; width: min(440px, 92vw); }
dialog::backdrop { background: rgba(0, 0, 0, .55); }
dialog h2 { margin: 0 0 10px; font-size: 17px; }
dialog p { margin: 0 0 10px; color: var(--muted); }
#daText { white-space: pre-line; color: var(--text); }
dialog label { display: block; margin: 10px 0 4px; font-weight: 600; }
dialog input[type=text], dialog input[type=password] { width: 100%; }
dialog .acts { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
.pm { display: grid; grid-template-columns: minmax(90px, 1fr) auto auto auto; gap: 6px 14px; align-items: center; padding: 8px 0; border-top: 1px solid var(--border); }
.pm b { overflow: hidden; text-overflow: ellipsis; }
.pm label { display: inline-flex; gap: 5px; align-items: center; margin: 0; font-weight: 400; white-space: nowrap; }
@media (max-width: 560px) { .pm { grid-template-columns: 1fr; gap: 2px; } }
dialog .msg { color: var(--err); min-height: 1.3em; margin-top: 6px; font-size: 13px; }
@media (max-width: 760px) {
  #tree { position: absolute; z-index: 10; top: 0; bottom: 0; left: 0; box-shadow: 4px 0 16px rgba(0, 0, 0, .3); }
  .body { position: relative; }
  .list .head, .list .it { grid-template-columns: 34px 34px minmax(100px, 1fr) 80px; }
  .list .c5, .list .c6 { display: none; }
  .lbl { display: none; }
  #filter { width: 120px; }
}

/* ---- phone layout (html.m is set while the window is phone sized) ---- */
.it .msub, .it .more, #mTop, #mFab, #mPaste, #mTabs, #mSelBar, #mShade { display: none; }
html.m body { font-size: 16px; }
html.m header { border-bottom: 0; padding-top: env(safe-area-inset-top); }
html.m #mTop { display: flex; align-items: center; gap: 2px; padding: 6px 6px 0 4px; min-height: 52px; }
html.m #mTop button { border: 0; background: transparent; color: var(--accent); min-width: 44px; min-height: 44px; padding: 0 8px; font-size: 17px; font-weight: 500; display: inline-flex; align-items: center; justify-content: center; }
html.m #mTop #mMore { font-size: 26px; line-height: 1; padding-bottom: 6px; }
html.m #mTitle { flex: 1; min-width: 0; margin: 0; font-size: 24px; font-weight: 700; letter-spacing: -.01em; color: var(--text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
html.m header .row2, html.m header .row1 > :not(#filter), html.m footer, html.m #tree, html.m .list .head { display: none !important; }
html.m header .row1 { padding: 6px 14px 10px; }
html.m #filter { width: 100%; height: 40px; font-size: 16px; border: 0; background: var(--hover); border-radius: var(--fmx-r, 10px); padding: 0 12px; }
html.m #pane { padding: 0 0 calc(150px + env(safe-area-inset-bottom)); }
html.m .list .it { display: grid; grid-template-columns: auto 60px minmax(0, 1fr) 48px; grid-template-rows: auto auto; align-items: center; column-gap: 0; min-height: 64px; padding: 6px 0 6px 6px; border-bottom: 0; position: relative; }
html.m .list .it::after { content: ""; position: absolute; left: 66px; right: 0; bottom: 0; border-bottom: 1px solid var(--border); }
html.m .list .it > input { display: none; grid-column: 1; grid-row: 1 / 3; width: 24px; height: 24px; margin: 0 4px 0 10px; }
html.m.m-select .it > input { display: block; }
html.m .list .it .ico { grid-column: 2; grid-row: 1 / 3; width: 42px; height: 42px; justify-self: center; }
html.m .list .it .nm { grid-column: 3; grid-row: 1; align-self: end; font-size: 16.5px; font-weight: 500; color: var(--text); text-decoration: none; line-height: 1.25; }
html.m .list .it .msub { display: block; grid-column: 3; grid-row: 2; align-self: start; font-size: 13.5px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
html.m .list .it .r, html.m .list .it .c5, html.m .list .it .c6 { display: none; }
html.m .it .more { display: inline-flex; align-items: center; justify-content: center; grid-column: 4; grid-row: 1 / 3; width: 48px; height: 48px; border: 0; background: transparent; color: var(--muted); font-size: 24px; line-height: 1; padding: 0 0 6px; }
html.m.m-select .it .more { visibility: hidden; }
html.m .grid { grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 6px; padding: 6px 10px; }
html.m .grid.large { grid-template-columns: repeat(2, minmax(0, 1fr)); }
html.m .grid .it > input { position: absolute; top: 6px; left: 6px; width: 22px; height: 22px; display: none; }
html.m.m-select .grid .it > input { display: block; }
html.m .grid .it .more { position: absolute; top: 0; right: 0; width: 40px; height: 40px; }
html.m .grid .it .nm { font-size: 14px; color: var(--text); text-decoration: none; }
html.m #mShade { display: block; position: fixed; inset: 0; z-index: 69; background: rgba(0, 0, 0, .45); }
html.m #mShade[hidden] { display: none; }
html.m #ctx.sheet { position: fixed; left: 0 !important; right: 0; top: auto !important; bottom: 0; width: auto; max-width: none; min-width: 0; max-height: 78vh; overflow-y: auto; z-index: 70; border: 0; border-top: 1px solid var(--border); border-radius: var(--fmx-r, 16px) var(--fmx-r, 16px) 0 0; padding: 8px 8px calc(12px + env(safe-area-inset-bottom)); box-shadow: 0 -8px 30px rgba(0, 0, 0, .35); overscroll-behavior: contain; }
html.m #ctx.sheet::before { content: ""; display: block; width: 38px; height: 5px; border-radius: 3px; background: var(--border); margin: 2px auto 8px; }
html.m #ctx.sheet .cap { font-size: 15px; font-weight: 700; color: var(--text); padding: 6px 14px 10px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
html.m #ctx.sheet button { display: block; min-height: 50px; font-size: 17px; font-weight: 400; padding: 0 14px; white-space: pre; overflow: hidden; text-overflow: ellipsis; text-align: left; }
html.m #ctx.sheet hr { margin: 6px 0; }
html.m #mTabs { display: flex; position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; background: var(--bar); border-top: 1px solid var(--border); padding-bottom: env(safe-area-inset-bottom); }
html.m #mTabs[hidden], html.m #mSelBar[hidden], html.m #mFab[hidden], html.m #mPaste[hidden] { display: none; }
html.m #mTabs button { flex: 1; border: 0; background: transparent; color: var(--muted); min-height: 56px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; font-size: 11.5px; font-weight: 500; padding: 4px 0; }
html.m #mTabs button.on { color: var(--accent); }
html.m #mSelBar { display: flex; position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; background: var(--bar); border-top: 1px solid var(--border); padding-bottom: env(safe-area-inset-bottom); }
html.m #mSelBar { padding-left: 6px; padding-right: 6px; }
html.m #mSelBar button { flex: 1 1 0; min-width: 0; border: 0; background: transparent; color: var(--accent); min-height: 56px; font-size: 14.5px; font-weight: 500; padding: 0 2px; }
html.m #mSelBar button.danger { color: var(--err); }
html.m #mSelBar button:disabled { color: var(--muted); opacity: .55; }
html.m #mSelBar button[hidden] { display: none; }
html.m #mFab { display: flex; align-items: center; justify-content: center; position: fixed; right: 18px; bottom: calc(74px + env(safe-area-inset-bottom)); z-index: 31; width: 58px; height: 58px; border-radius: var(--fmx-r, 50%); border: 0; background: var(--accent); color: var(--on-accent, #fff); box-shadow: 0 6px 18px rgba(0, 0, 0, .35); }
html.m #mPaste { display: block; position: fixed; left: 18px; bottom: calc(80px + env(safe-area-inset-bottom)); z-index: 31; min-height: 46px; padding: 0 18px; border-radius: var(--fmx-r, 23px); border: 0; background: var(--accent); color: var(--on-accent, #fff); font-size: 16px; font-weight: 600; box-shadow: 0 6px 18px rgba(0, 0, 0, .35); }
html.m #uploads { left: 8px; right: 8px; width: auto; bottom: calc(66px + env(safe-area-inset-bottom)); }
html.m #toasts { bottom: calc(140px + env(safe-area-inset-bottom)); width: 92vw; }
html.m dialog { width: min(560px, 94vw); }
html.m dialog button { min-height: 44px; }
html.m dialog input[type=text], html.m dialog input[type=password] { min-height: 44px; font-size: 16px; }
html.m .note { margin: 24px 16px; }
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
<script>try{if(window.matchMedia("(max-width: 700px)").matches){document.documentElement.classList.add("m");}}catch(e){}
try{var t=localStorage.getItem("fmx.theme");if(/^(signal|blood|neo|windows|ubuntu|mac)$/.test(t)){document.documentElement.setAttribute("data-fmx-theme",t);}}catch(e){}</script>
</head>
<body>
<?php if (!is_null($error)): ?>
<div class="note err"><?= $h($error) ?><br><br>You are signed out. <a href="./#/login">Sign in</a>, then open this page again.</div>
<?php if ($fmxWho === null) { ?><script>
/* opened without a valid sign-in: sign in quietly if this browser stays signed in, else go to the sign-in page and come back */
(function () { try { var k = "fmx.opened", t = Number(sessionStorage.getItem(k) || 0); if (Date.now() - t < 15000) { return; } sessionStorage.setItem(k, String(Date.now())); window.fmxSession.opened(); } catch (e) {} })();
</script><?php } ?>
<?php else: ?>
<header>
  <div class="row1">
    <button type="button" id="treeBtn" title="Show or hide the folder tree">&#9776;<span class="lbl">Tree</span></button>
    <nav id="crumbs" aria-label="Location"></nav>
    <input type="search" id="filter" placeholder="Filter, Enter searches subfolders" aria-label="Filter this folder; press Enter to search its subfolders too" title="Type to filter this folder. Press Enter to search its subfolders too.">
    <select id="themeSel" title="Theme of the file explorer" aria-label="Theme">
      <option value="">Graphite</option><option value="signal">Signal</option><option value="blood">Blood</option>
      <option value="neo">NEO</option><option value="windows">Windows</option><option value="ubuntu">Ubuntu</option>
      <option value="mac">Mac</option></select>
    <div class="group" role="group" aria-label="View">
      <button type="button" data-view="list" title="List with details">List</button>
      <button type="button" data-view="grid" title="Tiles with small pictures">Grid</button>
      <button type="button" data-view="large" title="Tiles with large pictures">Large</button>
    </div>
  </div>
  <div class="row2">
    <div class="menu">
      <button type="button" class="primary" id="upBtn" data-write>Upload &#9662;</button>
      <div id="upMenu" hidden>
        <button type="button" id="upFiles">Files …</button>
        <button type="button" id="upFolder">A folder with its contents …</button>
      </div>
    </div>
    <button type="button" id="newDir" data-write>New folder</button>
    <div class="menu">
      <button type="button" id="dlBtn" data-sel>Download &#9662;</button>
      <div id="dlMenu" hidden>
        <button type="button" id="dlAsIs">As they are (one download each)</button>
        <button type="button" id="dlZip">As one ZIP archive</button>
        <button type="button" id="dlEnc">As one ZIP archive with a passphrase …</button>
      </div>
    </div>
    <button type="button" id="rename" data-one data-write>Rename</button>
    <button type="button" id="del" class="danger" data-sel data-write>Delete</button>
    <button type="button" id="restore" class="primary" hidden>Restore</button>
    <button type="button" id="delForever" class="danger" hidden>Delete for good</button>
    <button type="button" id="emptyTrash" class="danger" hidden>Empty trash</button>
    <span class="spacer"></span>
    <label style="display:inline-flex;gap:6px;align-items:center;color:var(--muted)">
      <input type="checkbox" id="hiddenChk"> Hidden</label>
    <button type="button" id="reload" title="Reload this folder">&#8635;</button>
    <a class="btn" id="classic" href="./" title="The table view of the file manager, with permissions, archives, share links and the trash">Classic view</a>
  </div>
  <input type="file" id="inFiles" multiple hidden>
  <input type="file" id="inFolder" webkitdirectory hidden>
</header>
<div class="body">
  <aside id="tree" aria-label="Folders"><div id="stars"></div><div id="treeBody"></div><div id="treeFoot"></div></aside>
  <section id="pane"><div id="items"></div></section>
</div>
<footer><span><span id="status"></span><span id="space"></span></span><span id="hint">Right-click for actions. Drop files or folders anywhere to upload. Drag items onto a folder to move them (hold Ctrl to copy).</span></footer>

<div id="uploads" hidden>
  <h2><span id="upTitle">Uploading</span><button type="button" id="upClose" title="Close">&#10005;</button></h2>
  <div class="line" id="upNow"></div>
  <div class="barp"><div id="upBar"></div></div>
  <div class="line" id="upStat"></div>
  <div id="upFail"></div>
  <div class="ctl">
    <label>Existing files: <select id="upPolicy">
      <option value="rename">keep both</option>
      <option value="skip">skip</option>
      <option value="overwrite">replace</option></select></label>
    <span><button type="button" id="upRetry" hidden>Retry failed</button>
      <button type="button" id="upStop">Stop</button></span>
  </div>
</div>
<div id="ctx" role="menu" hidden></div>
<div id="toasts" aria-live="polite"></div>
<div id="viewer" hidden><iframe title="Preview"></iframe></div>
<iframe name="fmxdl" id="fmxdl" hidden title="download"></iframe>

<dialog id="dlgName"><form method="dialog">
  <h2 id="dnTitle"></h2>
  <input type="text" id="dnInput" maxlength="255" autocomplete="off" spellcheck="false">
  <div class="msg" id="dnMsg"></div>
  <div class="acts"><button type="button" value="cancel" id="dnCancel">Cancel</button>
    <button type="submit" class="primary" id="dnOk">OK</button></div>
</form></dialog>
<dialog id="dlgAsk"><form method="dialog">
  <h2 id="daTitle"></h2><p id="daText"></p>
  <div class="acts"><button type="button" id="daCancel">Cancel</button>
    <button type="submit" class="primary" id="daOk">OK</button></div>
</form></dialog>
<dialog id="dlgPerm" style="width:min(560px,94vw)"><form method="dialog">
  <h2 id="pmTitle"></h2>
  <p id="pmInfo"></p>
  <div id="pmRows"></div>
  <p id="pmNote" style="margin-top:12px"></p>
  <div class="msg" id="pmMsg"></div>
  <div class="acts"><button type="button" id="pmCancel">Close</button>
    <button type="submit" class="primary" id="pmSave">Save</button></div>
</form></dialog>
<dialog id="dlgInfo" style="width:min(620px,94vw)"><form method="dialog">
  <h2 id="diTitle"></h2>
  <pre id="diText" style="white-space:pre-wrap;word-break:break-word;margin:0;font:13px/1.6 'Roboto Mono',ui-monospace,Consolas,monospace;max-height:55vh;overflow:auto"></pre>
  <div class="acts"><button type="button" id="diSum">SHA-256 checksum</button>
    <button type="submit" class="primary">Close</button></div>
</form></dialog>
<dialog id="dlgEdit" style="width:min(980px,96vw)"><form method="dialog">
  <h2 id="deTitle"></h2>
  <textarea id="deText" spellcheck="false" style="width:100%;height:62vh;resize:vertical;background:var(--bg);color:var(--text);border:1px solid var(--border);border-radius:6px;padding:10px;font:13px/1.5 'Roboto Mono',ui-monospace,Consolas,monospace;tab-size:4"></textarea>
  <div class="msg" id="deMsg"></div>
  <div class="acts"><button type="button" id="deCancel">Close</button>
    <button type="submit" class="primary" id="deSave">Save</button></div>
</form></dialog>
<dialog id="dlgPass"><form method="dialog">
  <h2>ZIP archive with a passphrase</h2>
  <p>The contents are encrypted with AES-256. The file and folder names
    inside stay readable. Open it with 7-Zip, WinRAR, Keka or a similar
    program; the passphrase cannot be recovered if you forget it.</p>
  <label for="dpOne">Passphrase</label>
  <input type="password" id="dpOne" maxlength="128" autocomplete="new-password">
  <label for="dpTwo">Repeat it</label>
  <input type="password" id="dpTwo" maxlength="128" autocomplete="new-password">
  <label style="font-weight:400"><input type="checkbox" id="dpShow"> Show</label>
  <div class="msg" id="dpMsg"></div>
  <div class="acts"><button type="button" id="dpCancel">Cancel</button>
    <button type="submit" class="primary">Download</button></div>
</form></dialog>

<script>
(function () {
  "use strict";
  var $ = function (id) { return document.getElementById(id); };
  var CHUNK = 8 * 1024 * 1024, RETRIES = 5, THUMB_MAX = 25 * 1024 * 1024, TREE_FILES = 300;
  var SVG = {
    folder: '<svg viewBox="0 0 48 40" aria-hidden="true"><path fill="var(--folder)" d="M4 4h14l5 5h21a3 3 0 0 1 3 3v24a3 3 0 0 1-3 3H4a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3z"/><path fill="rgba(255,255,255,.28)" d="M1 15h46v3H1z"/></svg>',
    file: '<svg viewBox="0 0 40 48" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" d="M8 3h16l10 10v30a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" d="M24 3v10h10"/></svg>',
    share: '<svg viewBox="0 0 48 40" aria-hidden="true"><rect x="3" y="6" width="42" height="28" rx="4" fill="var(--accent)"/><rect x="8" y="24" width="32" height="5" rx="2" fill="rgba(255,255,255,.35)"/><circle cx="36" cy="14" r="2.5" fill="#fff"/></svg>'
  };
  var KINDS = {
    image: "png jpg jpeg jfif gif webp bmp avif ico svg heic heif tif tiff dng",
    video: "mp4 m4v webm ogv mov mkv avi wmv flv mpg mpeg",
    audio: "mp3 ogg oga opus wav flac m4a aac wma",
    pdf: "pdf", doc: "doc docx docm odt rtf pages",
    sheet: "xls xlsx xlsm ods csv tsv numbers", slides: "ppt pptx odp key",
    archive: "zip 7z rar tar gz tgz bz2 xz zst iso dmg",
    code: "html htm css js ts json xml yaml yml py php sh c cpp h go rs java md sql ini conf toml",
    text: "txt log nfo srt vtt"
  };
  var THUMBS = " png jpg jpeg jfif gif webp bmp avif ico ";
  var kindByExt = {};
  Object.keys(KINDS).forEach(function (k) {
    KINDS[k].split(" ").forEach(function (e) { kindByExt[e] = k; });
  });

  var shares = [], cur = null, rows = [], shown = [], sel = {}, anchor = -1;
  var view = localStorage.getItem("fmx.view") || "list";
  var sort = { field: localStorage.getItem("fmx.sort") || "name",
    dir: localStorage.getItem("fmx.dir") === "desc" ? -1 : 1 };
  var treeOn = localStorage.getItem("fmx.tree") !== "0" && window.innerWidth > 760;
  var showHidden = localStorage.getItem("fmx.hidden") === "1";
  var coarse = window.matchMedia("(pointer: coarse)").matches;
  // Phone layout (see "phone layout" below): set while the window is phone sized.
  var mq = window.matchMedia("(max-width: 700px)"), selMode = false, mSync = function () {};
  function isM() { return mq.matches; }
  var EDITABLE = /^[^.]+$|\.(txt|text|md|markdown|csv|tsv|json|xml|ya?ml|ini|conf|cfg|log|sh|bash|py|js|ts|css|html?|srt|vtt|php|sql|bat|cmd|ps1|toml|env|properties|gitignore|nfo)$/i;
  var loadSeq = 0, dragInternal = false, dialogClosed = 0;
  var special = null, searching = null, clip = null;
  if (coarse) { document.body.classList.add("touch"); }

  // ---- helpers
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
  function tokOf(rel) { return rel === "" ? "root" : b64urlEncode(rel); }
  function relOf(tok) { return tok === "root" ? "" : b64urlDecode(tok); }
  function join(a, b) { return a && b ? a + "/" + b : (a || b); }
  function extOf(name) { var d = name.lastIndexOf("."); return d > 0 ? name.slice(d + 1).toLowerCase() : ""; }
  function kindOf(row) { return row.type === "dir" ? "folder" : (kindByExt[extOf(row.name)] || "file"); }
  function fmtSize(n) {
    if (n < 0) { return ""; }
    var u = ["B", "KB", "MB", "GB", "TB"], i = 0;
    while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
    return (i ? n.toFixed(n < 10 ? 1 : 0) : n) + " " + u[i];
  }
  function fmtDate(t) {
    return t ? new Date(t * 1000).toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" }) : "";
  }
  function fmtTime(s) {
    if (!isFinite(s) || s < 0) { return ""; }
    if (s < 60) { return Math.ceil(s) + " s"; }
    if (s < 3600) { return Math.ceil(s / 60) + " min"; }
    return Math.floor(s / 3600) + " h " + Math.ceil((s % 3600) / 60) + " min";
  }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) { e.className = cls; }
    if (text !== undefined) { e.textContent = text; }
    return e;
  }
  function toast(text, isError) {
    var t = el("div", "toast" + (isError ? " err" : ""), text);
    $("toasts").appendChild(t);
    setTimeout(function () { t.remove(); }, isError ? 9000 : 4000);
  }
  function rpc(method, params, service, again) {
    return fetch("rpc.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ service: service || "FileManager", method: method,
        params: params, options: null })
    }).then(function (r) {
      if (r.status === 401) {
        if (!again && window.fmxSession) { return { signedOut: true }; }
        throw new Error("You are signed out. Sign in again to carry on.");
      }
      return r.json().catch(function () {
        throw new Error("The NAS did not answer properly (HTTP " + r.status + "). Try again in a moment.");
      });
    }).then(function (body) {
      if (body && body.signedOut) { return window.fmxSession.lost(function () { return rpc(method, params, service, true); }); }
      if (body && body.error) { throw new Error(body.error.message || "Request failed."); }
      return body ? body.response : null;
    });
  }
  // Run a background job of the file manager and wait for its end.
  async function job(method, params, service) {
    var file = await rpc(method, params, service), pos = 0, out = "";
    for (;;) {
      var st = await rpc("getOutput", { filename: file, pos: pos }, "Exec");
      out += st.output || ""; pos = st.pos;
      if (!st.running) { return out; }
      await sleep(400);
    }
  }
  function list(uuid, tok) {
    return rpc("getList", { uuid: uuid, path: tok, start: 0, limit: -1,
      sortfield: "name", sortdir: "asc" }).then(function (res) {
      return (res && res.data ? res.data : []).filter(function (r) { return r.type !== "parentdir"; });
    });
  }
  function shareOf(uuid) {
    for (var i = 0; i < shares.length; i++) { if (shares[i].uuid === uuid) { return shares[i]; } }
    return null;
  }
  function canWrite() { return !!cur && (shareOf(cur.uuid) || {}).access !== "ro"; }

  // ---- folder sizes
  // Measuring a folder means reading everything in it, so the list is shown first and the sizes
  // are filled in when the NAS has them. Known sizes are kept and shown at once on the next visit.
  var dsize = {}, dwait = {}, sizeSeq = 0;
  function dkey(row) { return row.uuid + "|" + (row.share ? "" : relOf(row.path)); }
  function dirSize(row) { var e = dsize[dkey(row)]; return e ? e.size : -1; }
  function sizeText(row) {
    if (row.type !== "dir") { return fmtSize(row.size); }
    if (row.trash) { return ""; }
    var n = dirSize(row);
    return n >= 0 ? fmtSize(n) : (dwait[dkey(row)] ? "…" : "");
  }
  function subText(row, where) {
    if (row.share) { var n = sizeText(row); return (row.comment || "") + (n && row.comment ? " · " : "") + n; }
    if (where) { return where; }
    if (row.type !== "dir") { return fmtSize(row.size); }
    var t = sizeText(row);
    return "Folder" + (t ? " · " + t : "");
  }
  function msubText(row, where) {
    var t = sizeText(row);
    if (row.share) { return (row.comment || "Shared folder") + (t ? " · " + t : ""); }
    if (where) { return where; }
    var date = row.mtime ? new Date(row.mtime * 1000).toLocaleDateString(undefined, { dateStyle: "medium" }) : "";
    return (date + (t ? (date ? " · " : "") + t : "")) || "Folder";
  }
  function whereOf(row) {
    return row.trash ? "from " + row.from : (searching && row.location ? "in " + row.location : "");
  }
  // Put the sizes into the rows that are on screen, without drawing the list again.
  function paintSizes() {
    if (cur && !special && sort.field === "size") { render(); return; }
    Array.prototype.forEach.call($("items").querySelectorAll(".it"), function (it) {
      var row = shown[+it.dataset.i];
      if (!row || row.type !== "dir" || row.trash) { return; }
      var where = whereOf(row), r = it.querySelector(".r"), sub = it.querySelector(".sub"), m = it.querySelector(".msub");
      if (r) { r.textContent = sizeText(row); }
      if (sub) { sub.textContent = subText(row, where); }
      if (m) { m.textContent = msubText(row, where); }
    });
    status();
  }
  async function askSizes() {
    var seq = ++sizeSeq, here = cur, tries = 0;
    dwait = {};
    if (special || searching) { return; }
    if (!here) {
      // start page: each shared folder as a whole, one after the other
      shares.forEach(function (s) { dwait[s.uuid + "|"] = true; });
      paintSizes();
      for (var i = 0; i < shares.length; i++) {
        var key = shares[i].uuid + "|";
        try {
          var one = await rpc("dirSizes", { uuid: shares[i].uuid, path: "root", self: true }, "FileManagerX");
          if (one && one.sizes && one.sizes["."] !== undefined && one.complete) { dsize[key] = { size: +one.sizes["."] }; }
        } catch (e) {}
        if (seq !== sizeSeq) { return; }
        delete dwait[key];
        paintSizes();
      }
      return;
    }
    var dirs = rows.filter(function (r) { return r.type === "dir"; });
    if (!dirs.length) { return; }
    dirs.forEach(function (r) { dwait[dkey(r)] = true; });
    paintSizes();
    for (;;) {
      var res = null;
      try { res = await rpc("dirSizes", { uuid: here.uuid, path: here.tok }, "FileManagerX"); } catch (e) {}
      if (seq !== sizeSeq) { return; }
      var got = (res && res.sizes) || {};
      dirs.forEach(function (r) {
        if (got[r.name] !== undefined) { dsize[dkey(r)] = { size: +got[r.name] }; delete dwait[dkey(r)]; }
      });
      // Not finished in time: ask again, the NAS goes on from what it has already read.
      if (!res || res.complete || ++tries >= 4 || !Object.keys(dwait).length) { break; }
      paintSizes();
    }
    dwait = {};
    paintSizes();
  }

  // ---- dialogs
  function askName(title, value, okLabel) {
    return new Promise(function (resolve) {
      var d = $("dlgName");
      $("dnTitle").textContent = title; $("dnInput").value = value || "";
      $("dnOk").textContent = okLabel || "OK"; $("dnMsg").textContent = "";
      var done = function (v) { d.onclose = null; d.close(); resolve(v); };
      $("dnCancel").onclick = function () { done(null); };
      d.onclose = function () { resolve(null); };
      d.querySelector("form").onsubmit = function (e) {
        e.preventDefault();
        var v = $("dnInput").value.trim();
        if (!v || /[\/\\]/.test(v) || v === "." || v === "..") {
          $("dnMsg").textContent = "Enter a name without / or \\."; return;
        }
        done(v);
      };
      d.showModal();
      var dot = (value || "").lastIndexOf(".");
      $("dnInput").focus();
      $("dnInput").setSelectionRange(0, dot > 0 ? dot : (value || "").length);
    });
  }
  function ask(title, text, okLabel) {
    return new Promise(function (resolve) {
      var d = $("dlgAsk");
      $("daTitle").textContent = title; $("daText").textContent = text;
      $("daOk").textContent = okLabel || "OK";
      var done = function (v) { d.onclose = null; d.close(); resolve(v); };
      $("daCancel").onclick = function () { done(false); };
      d.onclose = function () { resolve(false); };
      d.querySelector("form").onsubmit = function (e) { e.preventDefault(); done(true); };
      d.showModal();
    });
  }
  function askPass() {
    return new Promise(function (resolve) {
      var d = $("dlgPass");
      $("dpOne").value = $("dpTwo").value = ""; $("dpMsg").textContent = "";
      $("dpShow").checked = false; $("dpOne").type = $("dpTwo").type = "password";
      $("dpShow").onchange = function () {
        $("dpOne").type = $("dpTwo").type = this.checked ? "text" : "password";
      };
      var done = function (v) { d.onclose = null; d.close(); $("dpOne").value = $("dpTwo").value = ""; resolve(v); };
      $("dpCancel").onclick = function () { done(null); };
      d.onclose = function () { resolve(null); };
      d.querySelector("form").onsubmit = function (e) {
        e.preventDefault();
        var a = $("dpOne").value, b = $("dpTwo").value;
        if (a.length < 4) { $("dpMsg").textContent = "Use at least 4 characters; longer is safer."; return; }
        if (a !== b) { $("dpMsg").textContent = "The two entries differ."; return; }
        done(a);
      };
      d.showModal(); $("dpOne").focus();
    });
  }

  // ---- location
  function parseHash() {
    var m = /^#([a-f0-9-]{36})\/([A-Za-z0-9_-]+)$/i.exec(location.hash);
    return m ? { uuid: m[1].toLowerCase(), tok: m[2] } : null;
  }
  function go(uuid, tok) {
    var h = uuid ? "#" + uuid + "/" + (tok || "root") : "#";
    if (location.hash === h || (!uuid && !location.hash)) { load(); } else { location.hash = h; }
  }
  async function load() {
    var seq = ++loadSeq, at = parseHash();
    sel = {}; anchor = -1;
    $("filter").value = "";
    special = null; searching = null;
    sizeSeq++; dwait = {};
    if (location.hash === "#trash") {
      special = "trash"; cur = null; rows = [];
      crumbs();
      $("items").textContent = "";
      $("items").appendChild(el("div", "note", "Loading …"));
      try {
        var tr = await rpc("getTrashList", { start: 0, limit: -1, sortfield: "name", sortdir: "asc" });
        if (seq !== loadSeq) { return; }
        rows = ((tr && tr.data) || []).map(function (r) {
          return { trash: true, type: r.type === "dir" ? "dir" : "file", name: r.name, uuid: r.uuid,
            path: r.uuid + "/" + r.path, tpath: r.path, size: r.size, mtime: r.deleted,
            from: r.sharename + ":" + r.location };
        });
        render();
      } catch (e) {
        if (seq !== loadSeq) { return; }
        $("items").textContent = "";
        $("items").appendChild(el("div", "note err", e.message));
        status();
      }
      treeMark();
      return;
    }
    if (!at) {
      cur = null; rows = [];
      render(); crumbs(); treeMark();
      askSizes();
      return;
    }
    var rel;
    try { rel = relOf(at.tok); } catch (e) { rel = ""; at.tok = "root"; }
    cur = { uuid: at.uuid, tok: at.tok, rel: rel };
    crumbs();
    $("items").textContent = "";
    $("items").appendChild(el("div", "note", "Loading …"));
    try {
      var data = await list(at.uuid, at.tok);
      if (seq !== loadSeq) { return; }
      rows = data;
      render();
      askSizes();
    } catch (e) {
      if (seq !== loadSeq) { return; }
      rows = [];
      $("items").textContent = "";
      $("items").appendChild(el("div", "note err", e.message));
      status();
    }
    treeMark();
  }
  function crumbs() {
    var c = $("crumbs");
    c.textContent = "";
    var home = el("a", "", "Files"); home.href = "#"; c.appendChild(home);
    if (special === "trash") {
      c.appendChild(el("span", "", "›")); c.appendChild(el("span", "q", "Trash"));
      document.title = "Trash - Files"; return;
    }
    if (!cur) { document.title = "Files"; return; }
    var share = shareOf(cur.uuid), acc = "";
    var add = function (label, rel) {
      c.appendChild(el("span", "", "›"));
      var a = el("a", "", label);
      a.href = "#" + cur.uuid + "/" + tokOf(rel);
      a.dataset.dropUuid = cur.uuid; a.dataset.dropRel = rel;
      c.appendChild(a);
    };
    add(share ? share.name : "Shared folder", "");
    (cur.rel ? cur.rel.split("/") : []).forEach(function (part) {
      acc = join(acc, part); add(part, acc);
    });
    if (searching) {
      c.appendChild(el("span", "", "›"));
      c.appendChild(el("span", "q", "Search: “" + searching + "”"));
      var end = el("a", "", "✕ end search"); end.href = location.hash;
      end.onclick = function (e) { e.preventDefault(); load(); };
      c.appendChild(end);
    }
    document.title = (cur.rel ? cur.rel.split("/").pop() : (share ? share.name : "Files")) + " - Files";
    $("classic").href = "./#/services/filemanager/browse/" + cur.uuid + "/" + cur.tok;
  }

  // ---- drawing
  function iconFor(row, big) {
    var box = el("span", "ico"), kind = kindOf(row), ext = extOf(row.name);
    if (row.share) { box.innerHTML = SVG.share; return box; }
    if (kind === "folder") { box.innerHTML = SVG.folder; return box; }
    if (big && THUMBS.indexOf(" " + ext + " ") >= 0 && row.size > 0 && row.size <= THUMB_MAX) {
      var img = el("img");
      img.loading = "lazy"; img.decoding = "async"; img.alt = ""; img.draggable = false;
      img.src = "fmx-get.php?inline=1&uuid=" + row.uuid + "&paths=" + row.path;
      img.onerror = function () { box.textContent = ""; box.appendChild(fileIcon(kind, ext)); };
      box.appendChild(img);
      return box;
    }
    box.appendChild(fileIcon(kind, ext));
    return box;
  }
  function fileIcon(kind, ext) {
    var f = el("span", "fi " + kind);
    f.appendChild(el("b", "", (ext || "file").slice(0, 5)));
    return f;
  }
  function visibleRows() {
    var q = $("filter").value.trim().toLowerCase();
    var out = rows.filter(function (r) {
      if (!showHidden && r.name.charAt(0) === ".") { return false; }
      return !q || r.name.toLowerCase().indexOf(q) >= 0;
    });
    var f = sort.field, d = sort.dir;
    out.sort(function (a, b) {
      var ad = a.type === "dir", bd = b.type === "dir";
      if (ad !== bd) { return ad ? -1 : 1; }
      var r = 0;
      if (f === "size") { r = (ad ? dirSize(a) : a.size) - (bd ? dirSize(b) : b.size); }
      else if (f === "mtime") { r = a.mtime - b.mtime; }
      else if (f === "kind") { r = extOf(a.name).localeCompare(extOf(b.name)); }
      return (r || a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: "base" })) * d;
    });
    return out;
  }
  function render() {
    var box = $("items");
    box.textContent = "";
    document.querySelectorAll("[data-view]").forEach(function (b) {
      b.classList.toggle("on", b.dataset.view === view);
    });
    $("tree").hidden = !treeOn;
    $("treeBtn").classList.toggle("on", treeOn);
    $("hiddenChk").checked = showHidden;
    if (special === "trash") {
      shown = rows.slice();
      if (!shown.length) { box.appendChild(el("div", "note", "The trash is empty.")); }
    } else if (!cur) {
      shown = shares.map(function (s) {
        return { share: true, type: "dir", name: s.name, uuid: s.uuid, path: "root",
          size: -1, mtime: 0, comment: s.comment || "", access: s.access };
      });
      if (!shown.length) { box.appendChild(el("div", "note", "No shared folders.")); }
    } else {
      shown = visibleRows();
      if (!shown.length) {
        box.appendChild(el("div", "note", searching ? "Nothing found in this folder or its subfolders." :
          (rows.length ? "Nothing matches. Press Enter to search the subfolders too." :
          "This folder is empty. Drop files or folders here to upload them.")));
      }
    }
    var starKey = {};
    stars().forEach(function (s) { starKey[s.uuid + "|" + s.path] = true; });
    var big = view !== "list";
    box.className = big ? "grid" + (view === "large" ? " large" : "") : "list";
    if (!big && shown.length) {
      var head = el("div", "head");
      head.appendChild(el("span")); head.appendChild(el("span"));
      [["name", "Name", ""], ["size", "Size", "r"], ["mtime", "Modified", "c5"], ["kind", "Type", "c6"]]
        .forEach(function (c) {
          var s = el("span", c[2], c[1] + (sort.field === c[0] ? (sort.dir > 0 ? " ▲" : " ▼") : ""));
          s.onclick = function () {
            if (sort.field === c[0]) { sort.dir = -sort.dir; } else { sort.field = c[0]; sort.dir = 1; }
            localStorage.setItem("fmx.sort", sort.field);
            localStorage.setItem("fmx.dir", sort.dir > 0 ? "asc" : "desc");
            render();
          };
          head.appendChild(s);
        });
      box.appendChild(head);
    }
    var frag = document.createDocumentFragment();
    shown.forEach(function (row, i) {
      var it = el("div", "it" + (sel[row.path] && !row.share ? " sel" : ""));
      it.dataset.i = i;
      if (!row.share && !row.trash) { it.draggable = true; }
      if (clip && clip.cut && clip.items.some(function (c) { return c.uuid === row.uuid && c.path === row.path; })) {
        it.classList.add("cutting");
      }
      if (row.type === "dir" && !row.trash) {
        it.dataset.dropUuid = row.uuid; it.dataset.dropRel = row.share ? "" : relOf(row.path);
      }
      var cb = el("input"); cb.type = "checkbox"; cb.checked = !!sel[row.path];
      cb.setAttribute("aria-label", "Select " + row.name);
      if (row.share) { cb.style.visibility = "hidden"; }
      var name = el("a", "nm", row.name);
      name.href = row.type === "dir" ? "#" + row.uuid + "/" + row.path :
        "fmx-view.php?uuid=" + row.uuid + "&path=" + row.path;
      name.title = row.name; name.draggable = false;
      if (row.trash) { name.href = "#trash"; }
      else if (starKey[row.uuid + "|" + row.path]) { name.insertBefore(el("span", "star", "★"), name.firstChild); }
      var where = whereOf(row);
      it.appendChild(cb);
      it.appendChild(iconFor(row, big));
      it.appendChild(name);
      if (big) {
        it.appendChild(el("span", "sub", subText(row, where)));
      } else {
        it.appendChild(el("span", "muted r", sizeText(row)));
        it.appendChild(el("span", "muted c5", row.share ? row.comment : fmtDate(row.mtime)));
        var last = el("span", "muted c6", row.share ? "Shared folder" : (where ||
          (row.type === "dir" ? "Folder" : (extOf(row.name).toUpperCase() || "File"))));
        last.title = where;
        it.appendChild(last);
      }
      it.appendChild(el("span", "msub", msubText(row, where)));
      var more = el("button", "more", "⋯"); more.type = "button";
      more.setAttribute("aria-label", "Actions for " + row.name);
      it.appendChild(more);
      frag.appendChild(it);
    });
    box.appendChild(frag);
    status();
  }
  function selected() {
    return (cur || special) ? shown.filter(function (r) { return sel[r.path]; }) : [];
  }
  function status() {
    var s = selected(), n = s.length, write = canWrite();
    var size = s.reduce(function (a, r) { return a + (r.type === "dir" ? Math.max(0, dirSize(r)) : r.size); }, 0);
    $("status").textContent = special === "trash" ? shown.length + " items in the trash" + (n ? ", " + n + " selected" : "") :
      !cur ? shares.length + " shared folders" :
      shown.length + " items" + (n ? ", " + n + " selected" + (size ? " (" + fmtSize(size) + ")" : "") : "") +
      (write ? "" : " · read only");
    document.querySelectorAll("header .row2 button[id]").forEach(function (b) {
      var off = !cur;
      if (b.hasAttribute("data-write") && !write) { off = true; }
      if (b.hasAttribute("data-sel") && !n) { off = true; }
      if (b.hasAttribute("data-one") && n !== 1) { off = true; }
      if (b.closest(".menu > div")) { off = false; }
      b.disabled = off;
    });
    $("restore").hidden = special !== "trash";
    $("restore").disabled = !n;
    $("delForever").hidden = $("emptyTrash").hidden = special !== "trash";
    $("delForever").disabled = !n;
    $("emptyTrash").disabled = special !== "trash" || !rows.length;
    $("dlAsIs").textContent = n > 1 ? "As they are (" + n + " downloads)" : "As it is";
    document.querySelectorAll("#items .it").forEach(function (it) {
      var row = shown[+it.dataset.i], on = !!(row && sel[row.path] && !row.share);
      it.classList.toggle("sel", on);
      it.querySelector("input").checked = on;
    });
    mSync();
  }

  // ---- opening and selecting
  function openRow(row) {
    if (row.trash) { toast("Restore it first to open it."); return; }
    if (row.type === "dir") { go(row.uuid, row.path); return; }
    if (row.type !== "file") { toast("This link points to nothing.", true); return; }
    $("viewer").querySelector("iframe").src =
      "fmx-view.php?embed=1&uuid=" + row.uuid + "&path=" + row.path;
    $("viewer").hidden = false;
    $("viewer").querySelector("iframe").focus();
  }
  function closeViewer() {
    if ($("viewer").hidden) { return; }
    $("viewer").hidden = true;
    $("viewer").querySelector("iframe").src = "about:blank";
  }
  window.addEventListener("message", function (e) {
    if (e.origin === location.origin && e.data === "fmx-close") { closeViewer(); }
  });
  var lastDown = { x: -99, y: -99 }, closedAt = lastDown;
  document.addEventListener("mousedown", function (e) { lastDown = { x: e.clientX, y: e.clientY }; }, true);
  function afterDialog(e) {
    return Date.now() - dialogClosed < 600 && Math.abs(e.clientX - closedAt.x) < 15 && Math.abs(e.clientY - closedAt.y) < 15;
  }
  document.querySelectorAll("dialog").forEach(function (d) {
    // A double click on a dialog button must not also hit the item behind it.
    var shut = d.close.bind(d);
    d.close = function (v) { dialogClosed = Date.now(); closedAt = lastDown; shut(v); };
  });
  $("items").addEventListener("click", function (e) {
    if (afterDialog(e)) { e.preventDefault(); return; }
    var it = e.target.closest(".it");
    if (!it) { if (!e.ctrlKey && !e.shiftKey) { sel = {}; status(); } return; }
    var i = +it.dataset.i, row = shown[i];
    if (e.target.closest(".more")) {
      e.preventDefault(); e.stopPropagation();
      var mm = menuFor(it);
      if (mm) { var mb = e.target.getBoundingClientRect(); showMenu(mb.left, mb.bottom, mm); }
      return;
    }
    var onName = !!e.target.closest("a.nm"), onBox = e.target.tagName === "INPUT";
    if (onName) { e.preventDefault(); }
    if (isM() && selMode && !row.share) {
      if (sel[row.path]) { delete sel[row.path]; } else { sel[row.path] = true; }
      anchor = i; status(); return;
    }
    if (row.share) { openRow(row); return; }
    if (onBox || e.ctrlKey || e.metaKey) {
      if (sel[row.path]) { delete sel[row.path]; } else { sel[row.path] = true; }
      anchor = i;
    } else if (e.shiftKey && anchor >= 0) {
      sel = {};
      for (var k = Math.min(anchor, i); k <= Math.max(anchor, i); k++) { sel[shown[k].path] = true; }
    } else if (onName || coarse || isM()) {
      openRow(row); return;
    } else {
      sel = {}; sel[row.path] = true; anchor = i;
    }
    status();
  });
  $("items").addEventListener("dblclick", function (e) {
    var it = e.target.closest(".it");
    if (afterDialog(e)) { return; }
    if (it && e.target.tagName !== "INPUT" && !e.target.closest("a.nm")) { openRow(shown[+it.dataset.i]); }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") { closeViewer(); closeMenus(); }
    if (document.querySelector("dialog[open]") || !$("viewer").hidden) { return; }
    if (/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) { return; }
    var s = selected();
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "a" && cur) {
      e.preventDefault(); shown.forEach(function (r) { sel[r.path] = true; }); status();
    } else if ((e.ctrlKey || e.metaKey) && /^[cx]$/i.test(e.key) && s.length && cur && !String(window.getSelection())) {
      e.preventDefault(); clipSet(s, e.key.toLowerCase() === "x");
    } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "v" && clip && cur && canWrite()) {
      e.preventDefault(); paste({ uuid: cur.uuid, rel: cur.rel });
    } else if (e.key === "Escape") { sel = {}; status(); }
    else if (e.key === "Enter" && s.length === 1) { openRow(s[0]); }
    else if (e.key === "Delete" && s.length && canWrite()) { doDelete(); }
    else if (e.key === "ContextMenu" && s.length) {
      var box = (document.querySelector("#items .it.sel") || $("items")).getBoundingClientRect();
      e.preventDefault(); showMenu(box.left + 60, box.top + 20, itemMenu(s));
    }
    else if (e.key === "F2" && s.length === 1 && canWrite()) { e.preventDefault(); doRename(); }
    else if (e.key === "Backspace" && cur) {
      e.preventDefault();
      if (cur.rel) { go(cur.uuid, tokOf(cur.rel.split("/").slice(0, -1).join("/"))); } else { go(); }
    }
  });

  // ---- toolbar
  function closeMenus() { $("upMenu").hidden = true; $("dlMenu").hidden = true; hideMenu(); }
  [["upBtn", "upMenu"], ["dlBtn", "dlMenu"]].forEach(function (p) {
    $(p[0]).onclick = function (e) {
      e.stopPropagation();
      var was = $(p[1]).hidden; closeMenus(); $(p[1]).hidden = !was;
    };
  });
  document.addEventListener("click", closeMenus);
  document.querySelectorAll("[data-view]").forEach(function (b) {
    b.onclick = function () { view = b.dataset.view; localStorage.setItem("fmx.view", view); render(); };
  });
  $("themeSel").value = document.documentElement.getAttribute("data-fmx-theme") || "";
  $("themeSel").onchange = function () {
    if (this.value) { document.documentElement.setAttribute("data-fmx-theme", this.value); }
    else { document.documentElement.removeAttribute("data-fmx-theme"); }
    try { localStorage.setItem("fmx.theme", this.value); } catch (e) {}
  };
  $("treeBtn").onclick = function () {
    treeOn = !treeOn; localStorage.setItem("fmx.tree", treeOn ? "1" : "0");
    $("tree").hidden = !treeOn; this.classList.toggle("on", treeOn);
    if (treeOn) { treeMark(); }
  };
  $("hiddenChk").onchange = function () {
    showHidden = this.checked; localStorage.setItem("fmx.hidden", showHidden ? "1" : "0"); render(); buildTree(); treeMark();
  };
  $("filter").oninput = function () { render(); };
  async function deepSearch() {
    var q = $("filter").value.trim();
    if (!q || !cur) { return; }
    var seq = ++loadSeq;
    var at = cur;
    $("items").textContent = "";
    $("items").appendChild(el("div", "note", "Searching …"));
    try {
      var res = await rpc("search", { uuid: at.uuid, path: at.tok, query: q, start: 0, limit: 500,
        sortfield: "name", sortdir: "asc" });
      if (seq !== loadSeq) { return; }
      rows = ((res && res.data) || []).filter(function (r) { return r.type !== "parentdir"; });
      searching = q; sel = {}; anchor = -1;
      crumbs(); render();
      if (res && res.total > rows.length) { toast("Showing the first " + rows.length + " of " + res.total + " matches."); }
    } catch (e) {
      if (seq === loadSeq) { toast(e.message, true); load(); }
    }
  }
  $("filter").addEventListener("keydown", function (e) {
    if (e.key === "Enter") { e.preventDefault(); deepSearch(); }
  });
  $("reload").onclick = function () { load(); treeReload(cur); };
  function parentOf(row) {
    var rel = relOf(row.path), cut = rel.lastIndexOf("/");
    return { uuid: row.uuid, rel: cut < 0 ? "" : rel.slice(0, cut) };
  }
  // Redraw what a change touched: the open folder and the tree branch.
  async function changed(where) {
    if (cur) { await load(); }
    await treeReload(where);
    if (cur && !(where.uuid === cur.uuid && where.rel === cur.rel)) { treeReload(cur); }
  }
  async function newDirIn(where) {
    var name = await askName("New folder", "", "Create");
    if (!name) { return; }
    try {
      await rpc("mkDir", { uuid: where.uuid, path: tokOf(where.rel), name: name });
      await changed(where);
    } catch (e) { toast(e.message, true); }
  }
  $("newDir").onclick = function () { newDirIn({ uuid: cur.uuid, rel: cur.rel }); };
  async function doRename(row) {
    row = row || selected()[0];
    var name = await askName("Rename", row.name, "Rename");
    if (!name || name === row.name) { return; }
    try {
      await rpc("rename", { uuid: row.uuid, path: row.path, name: name });
      starsMoved(row.uuid, relOf(row.path), join(parentOf(row).rel, name));
      await changed(parentOf(row));
    } catch (e) { toast(e.message, true); }
  }
  $("rename").onclick = function () { doRename(); };
  async function doDelete(items) {
    var s = items || selected();
    if (!s.length) { return; }
    var what = s.length === 1 ? "“" + s[0].name + "”" : s.length + " items";
    if (!await ask("Delete " + what + "?", "They go to the trash of the file manager if the trash " +
      "is switched on there; otherwise they are deleted for good.", "Delete")) { return; }
    var failed = 0, last = "";
    for (var i = 0; i < s.length; i++) {
      try { await rpc("delete", { uuid: s[i].uuid, path: s[i].path }); starsMoved(s[i].uuid, relOf(s[i].path), null); }
      catch (e) { failed++; last = e.message; }
    }
    if (failed) { toast(failed + " could not be deleted: " + last, true); }
    else { toast("Deleted " + what + "."); }
    await changed(parentOf(s[0]));
  }
  $("del").onclick = function () { doDelete(); };

  // ---- downloads
  function frameGet(url) {
    var f = el("iframe"); f.hidden = true; f.src = url;
    document.body.appendChild(f);
    setTimeout(function () { f.remove(); }, 120000);
  }
  async function dlAsIs(items) {
    var s = items || selected();
    for (var i = 0; i < s.length; i++) {
      // A folder cannot travel as it is; it comes as its own ZIP archive.
      frameGet("fmx-get.php?uuid=" + s[i].uuid + "&paths=" + s[i].path);
      if (i < s.length - 1) { await sleep(700); }
    }
    if (s.length > 1) { toast("Started " + s.length + " downloads. Your browser may ask once to allow several downloads."); }
  }
  $("dlAsIs").onclick = function () { dlAsIs(); };
  function postZip(passphrase, items) {
    var s = items || selected();
    if (!s.length) { return; }
    var form = el("form"); form.method = "post"; form.action = "fmx-get.php";
    form.target = "fmxdl"; form.hidden = true;
    var add = function (k, v) { var i = el("input"); i.type = "hidden"; i.name = k; i.value = v; form.appendChild(i); };
    add("uuid", s[0].uuid);
    add("paths", s.map(function (r) { return r.path; }).join(","));
    add("zip", "1");
    if (passphrase) { add("passphrase", passphrase); }
    document.body.appendChild(form);
    form.submit();
    form.remove();
    toast(passphrase ? "Preparing the encrypted ZIP archive …" : "Preparing the ZIP archive …");
  }
  // A download never loads into the frame; if something does, it is an error text.
  $("fmxdl").addEventListener("load", function () {
    var text = "";
    try { text = (this.contentDocument.body.textContent || "").trim(); } catch (e) {}
    if (text) { toast(text.slice(0, 300), true); }
  });
  $("dlZip").onclick = function () { postZip(""); };
  async function zipEnc(items) {
    var pass = await askPass();
    if (pass) { postZip(pass, items); }
  }
  $("dlEnc").onclick = function () { zipEnc(); };

  // ---- access rights of a shared folder (administrator only)
  // Everything here goes through openmediavault's own administrator calls,
  // which refuse anyone else. Rules kept on purpose:
  //  * every account is written with an explicit right, "no access" as a
  //    denial, because an empty list would let every account in;
  //  * a folder that is open to guests cannot be changed here;
  //  * groups, ownership and guest access are never touched.
  var PERM_TEXT = { 7: "read and write", 5: "read only", 0: "no access" };
  async function editAccess(uuid) {
    var share = shareOf(uuid), d = $("dlgPerm"), privs, smb, guest = "no";
    try {
      privs = await rpc("getPrivileges", { uuid: uuid }, "ShareMgmt");
      smb = await rpc("getShareList", { start: 0, limit: null }, "SMB");
    } catch (e) {
      toast("Access rights can only be changed by the administrator. " + e.message, true);
      return;
    }
    ((smb && smb.data) || []).forEach(function (x) {
      if (x.sharedfolderref === uuid && x.guest !== "no") { guest = x.guest; }
    });
    var users = privs.filter(function (p) { return p.type === "user"; });
    var groups = privs.filter(function (p) { return p.type === "group" && p.perms !== null && p.perms !== undefined; });
    var name = share ? share.name : "this folder";
    $("pmTitle").textContent = "Who can open “" + name + "”";
    $("pmMsg").textContent = "";
    $("pmRows").textContent = "";
    var locked = guest !== "no";
    $("pmInfo").textContent = locked ?
      "This folder is open to everyone on the network without a password, so rights per account " +
      "do not apply. That can only be changed in openmediavault under Services, SMB/CIFS, Shares." :
      "Choose what each account may do when it connects from a computer or phone. " +
      "The administrator always has full access through this web interface.";
    users.forEach(function (u, i) {
      var row = el("div", "pm");
      row.appendChild(el("b", "", u.name));
      [7, 5, 0].forEach(function (v) {
        var lab = el("label"), r = el("input");
        r.type = "radio"; r.name = "pm" + i; r.value = String(v); r.disabled = locked;
        r.checked = (u.perms === 7 || u.perms === 5) ? u.perms === v : v === 0;
        lab.appendChild(r);
        lab.appendChild(document.createTextNode(v === 7 ? "Read and write" : (v === 5 ? "Read only" : "No access")));
        row.appendChild(lab);
      });
      $("pmRows").appendChild(row);
    });
    if (!users.length) { $("pmRows").appendChild(el("p", "", "There are no accounts yet. Create them in openmediavault under Users.")); }
    $("pmNote").textContent = groups.length ? "Also set in openmediavault and left as it is: group " +
      groups.map(function (g) { return g.name + " (" + (PERM_TEXT[g.perms] || g.perms) + ")"; }).join(", ") + "." : "";
    $("pmSave").hidden = locked || !users.length;
    $("pmSave").disabled = false;
    var close = function () { d.onclose = null; d.close(); };
    $("pmCancel").onclick = close;
    d.querySelector("form").onsubmit = async function (e) {
      e.preventDefault();
      var want = users.map(function (u, i) {
        var r = d.querySelector('input[name="pm' + i + '"]:checked');
        return { name: u.name, perms: r ? parseInt(r.value, 10) : 0, was: (u.perms === 7 || u.perms === 5) ? u.perms : 0 };
      });
      var diff = want.filter(function (w) { return w.perms !== w.was; });
      if (!diff.length) { close(); return; }
      var lines = diff.map(function (w) { return w.name + ": " + PERM_TEXT[w.was] + " → " + PERM_TEXT[w.perms]; });
      var gains = diff.filter(function (w) { return w.perms > w.was; });
      var nobody = !want.some(function (w) { return w.perms > 0; });
      var text = lines.join("\n") +
        (gains.length ? "\n\n" + gains.map(function (w) { return w.name; }).join(", ") +
          " will be able to " + (gains.some(function (w) { return w.perms === 7; }) ? "see and change" : "see") +
          " everything in “" + name + "”." : "") +
        (nobody ? "\n\nNo account will be able to open this folder from a computer or phone." : "") +
        "\n\nFile sharing restarts for a moment; open connections to the NAS are cut.";
      try {
        if (await rpc("isDirty", {}, "Config")) {
          $("pmMsg").style.color = "";
          $("pmMsg").textContent = "Other configuration changes are waiting in openmediavault. Saving here would apply " +
            "them as well. Apply or discard them there first (the yellow bar at the top), then come back.";
          return;
        }
      } catch (err) { $("pmMsg").style.color = ""; $("pmMsg").textContent = err.message; return; }
      if (!await ask("Change access to “" + name + "”?", text, "Change")) { return; }
      $("pmSave").disabled = true;
      var step = "saving the rights";
      try {
        $("pmMsg").style.color = "var(--muted)";
        $("pmMsg").textContent = "Saving …";
        await rpc("setPrivileges", { uuid: uuid, privileges: groups.map(function (g) {
          return { type: "group", name: g.name, perms: g.perms };
        }).concat(want.map(function (w) { return { type: "user", name: w.name, perms: w.perms }; })) }, "ShareMgmt");
        // The folder itself: only the named accounts change, nothing else.
        step = "setting the rights on the folder";
        var facl = await rpc("getFileACL", { uuid: uuid, file: "/" }, "ShareMgmt"), acl = facl.acl;
        await job("setFileACL", { uuid: uuid, file: "/", recursive: false, replace: true,
          userperms: acl.user, groupperms: acl.group, otherperms: acl.other,
          // The owner of the folder needs no entry of its own.
          users: want.filter(function (w) { return w.perms > 0 && w.name !== facl.owner; }).map(function (w) { return { name: w.name, perms: w.perms }; }),
          groups: (acl.groups || []).filter(function (g) { return g.perms !== null && g.perms !== undefined; })
            .map(function (g) { return { name: g.name, perms: g.perms }; }) }, "ShareMgmt");
        step = "applying the change to file sharing";
        $("pmMsg").textContent = "Applying … this takes up to a minute.";
        await job("applyChangesBg", { modules: [], force: false }, "Config");
        step = "checking the result";
        var now = await rpc("getPrivileges", { uuid: uuid }, "ShareMgmt"), bad = [];
        want.forEach(function (w) {
          var got = now.filter(function (p) { return p.type === "user" && p.name === w.name; })[0];
          if (!got || got.perms !== w.perms) { bad.push(w.name); }
        });
        if (bad.length) { throw new Error("the stored rights differ for " + bad.join(", ")); }
        close();
        toast("Access to “" + name + "” changed: " + lines.join("; ") + ".");
      } catch (err) {
        $("pmMsg").style.color = "";
        $("pmMsg").textContent = "Stopped while " + step + ": " + err.message +
          " The change may be only half done. Open this dialog again to see what is stored, and check " +
          "openmediavault for a pending-changes notice.";
        $("pmSave").disabled = false;
      }
    };
    d.showModal();
  }

  // ---- starred items (kept in this browser only)
  function stars() {
    try {
      var s = JSON.parse(localStorage.getItem("fmx.stars") || "[]");
      return (Array.isArray(s) ? s : []).filter(function (x) {
        return x && typeof x === "object" && /^[a-f0-9-]{36}$/i.test(x.uuid || "") &&
          /^[A-Za-z0-9_-]+$/.test(x.path || "") && typeof x.name === "string" && x.name;
      });
    } catch (e) { return []; }
  }
  function isStar(row) {
    return stars().some(function (s) { return s.uuid === row.uuid && s.path === row.path; });
  }
  function toggleStar(row) {
    var list = stars(), had = isStar(row);
    list = list.filter(function (s) { return !(s.uuid === row.uuid && s.path === row.path); });
    if (!had) { list.push({ uuid: row.uuid, path: row.path, name: row.name, type: row.type === "dir" ? "dir" : "file" }); }
    localStorage.setItem("fmx.stars", JSON.stringify(list.slice(-200)));
    drawStars(); render();
  }
  // Keep the stars in step with a rename (to) or a deletion (no to) of an item,
  // including the starred items inside a renamed or deleted folder.
  function starsMoved(uuid, fromRel, toRel) {
    var list = stars(), hit = false, out = [];
    list.forEach(function (s) {
      var rel;
      try { rel = relOf(s.path); } catch (e) { out.push(s); return; }
      var same = s.uuid === uuid && rel === fromRel, inside = s.uuid === uuid && rel.indexOf(fromRel + "/") === 0;
      if (!same && !inside) { out.push(s); return; }
      hit = true;
      if (toRel === null) { return; }
      var now = toRel + rel.slice(fromRel.length);
      out.push({ uuid: s.uuid, path: tokOf(now), name: now.split("/").pop(), type: s.type });
    });
    if (hit) { localStorage.setItem("fmx.stars", JSON.stringify(out)); drawStars(); }
  }
  function drawStars() {
    var box = $("stars");
    box.textContent = "";
    stars().forEach(function (s) {
      var line = el("div", "node");
      line.appendChild(el("span", "glyph", "★"));
      line.appendChild(el("span", "nm", s.name));
      var share = shareOf(s.uuid), rel = "";
      try { rel = relOf(s.path); } catch (e) {}
      line.title = (share ? share.name : "?") + ":/" + rel;
      line._row = s;
      line.onclick = function () { openRow(s); };
      box.appendChild(line);
    });
  }

  // ---- cut, copy, paste, make a copy
  function clipSet(items, cut) {
    clip = { items: items.slice(), cut: cut };
    toast((items.length === 1 ? "“" + items[0].name + "”" : items.length + " items") +
      (cut ? " ready to move" : " ready to copy") + ". Open the target folder and paste (Ctrl+V).");
    render();
  }
  async function paste(dest) {
    if (!clip) { return; }
    var c = clip;
    if (c.cut) { clip = null; }
    await transfer(c.items, dest.uuid, dest.rel, !c.cut);
  }
  async function duplicate(items) {
    try {
      await job("duplicate", { uuid: items[0].uuid, paths: items.map(function (r) { return r.path; }).join(",") });
      await changed(parentOf(items[0]));
    } catch (e) { toast(e.message, true); }
  }

  // ---- details
  async function details(row) {
    var d = $("dlgInfo");
    $("diTitle").textContent = row.name || "Details";
    $("diText").textContent = "Loading …";
    $("diSum").hidden = row.type === "dir";
    $("diSum").disabled = false;
    $("diSum").onclick = async function () {
      this.disabled = true;
      try {
        var out = await job("checksum", { uuid: row.uuid, paths: row.path, algorithm: "sha256" });
        $("diText").textContent += "\n" + out.trim();
      } catch (e) { $("diText").textContent += "\nChecksum: " + e.message; }
    };
    d.showModal();
    try { $("diText").textContent = (await job("getProperties", { uuid: row.uuid, path: row.path })).trim(); }
    catch (e) { $("diText").textContent = e.message; }
  }

  // ---- text editor
  async function editText(row) {
    var d = $("dlgEdit"), etag = "", start = "";
    $("deTitle").textContent = row.name;
    $("deText").value = ""; $("deText").disabled = true;
    $("deMsg").textContent = ""; $("deSave").disabled = true;
    var close = function () { d.oncancel = null; d.close(); };
    var leave = async function () {
      if ($("deText").value === start || await ask("Close without saving?", "Your changes to “" + row.name + "” will be lost.", "Close")) { close(); }
    };
    $("deCancel").onclick = leave;
    d.oncancel = function (e) { e.preventDefault(); leave(); };
    d.querySelector("form").onsubmit = async function (e) {
      e.preventDefault();
      $("deSave").disabled = true;
      try {
        var text = $("deText").value;
        await rpc("setFileContent", { uuid: row.uuid, path: row.path, content: text, etag: etag });
        start = text;
        close();
        toast("Saved “" + row.name + "”.");
        changed(parentOf(row));
      } catch (err) { $("deMsg").textContent = err.message; $("deSave").disabled = false; }
    };
    d.showModal();
    try {
      var res = await rpc("getFileContent", { uuid: row.uuid, path: row.path });
      etag = res.etag || ""; start = res.content || "";
      $("deText").value = start; $("deText").disabled = false; $("deSave").disabled = false;
      $("deText").focus(); $("deText").setSelectionRange(0, 0);
    } catch (err) { $("deMsg").textContent = err.message; }
  }
  $("deText").addEventListener("keydown", function (e) {
    if (e.key === "Tab") { e.preventDefault(); this.setRangeText("\t", this.selectionStart, this.selectionEnd, "end"); }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "s") { e.preventDefault(); $("deSave").click(); }
  });
  async function newTextFile(where) {
    var name = await askName("New text file", "notes.txt", "Create");
    if (!name) { return; }
    try {
      await rpc("mkFile", { uuid: where.uuid, path: tokOf(where.rel), name: name });
      await changed(where);
      editText({ uuid: where.uuid, path: tokOf(join(where.rel, name)), name: name, type: "file" });
    } catch (e) { toast(e.message, true); }
  }

  // ---- trash
  async function restore(items) {
    var failed = 0, last = "";
    for (var i = 0; i < items.length; i++) {
      try { await rpc("restore", { uuid: items[i].uuid, path: items[i].tpath }); }
      catch (e) { failed++; last = e.message; }
    }
    toast(failed ? failed + " could not be restored: " + last : "Restored " + items.length +
      (items.length === 1 ? " item" : " items") + " to where " + (items.length === 1 ? "it was." : "they were."), !!failed);
    buildTree();
    load();
  }
  $("restore").onclick = function () { restore(selected()); };
  // Deleting from the trash is final, so both ways ask first and say so.
  async function deleteForGood(items) {
    if (!items.length) { return; }
    var what = items.length === 1 ? "“" + items[0].name + "”" : items.length + " items";
    if (!await ask("Delete " + what + " for good?", "This removes " + (items.length === 1 ? "it" : "them") +
      " from the trash permanently. It cannot be undone.", "Delete for good")) { return; }
    var failed = 0, last = "";
    for (var i = 0; i < items.length; i++) {
      try { await rpc("delete", { uuid: items[i].uuid, path: items[i].tpath, permanent: true }); }
      catch (e) { failed++; last = e.message; }
    }
    toast(failed ? failed + " could not be deleted: " + last : "Deleted for good.", !!failed);
    selMode = false; load();
  }
  async function emptyTrash() {
    if (special !== "trash" || !rows.length) { return; }
    if (!await ask("Empty the trash?", "All " + rows.length + (rows.length === 1 ? " item" : " items") +
      " in the trash will be deleted permanently. This cannot be undone.", "Empty trash")) { return; }
    var uuids = {}, failed = 0, last = "";
    rows.forEach(function (r) { uuids[r.uuid] = true; });
    for (var u in uuids) {
      try { await rpc("emptyTrash", { uuid: u }); } catch (e) { failed++; last = e.message; }
    }
    toast(failed ? last : "The trash is empty.", !!failed);
    selMode = false; load();
  }
  $("delForever").onclick = function () { deleteForGood(selected()); };
  $("emptyTrash").onclick = function () { emptyTrash(); };
  function trashMenu(items) {
    return [{ cap: items.length === 1 ? items[0].name : items.length + " items" },
      { text: "Restore", run: function () { restore(items); } },
      { text: "Delete for good", danger: true, run: function () { deleteForGood(items); } },
      "-",
      { text: "Empty the trash …", danger: true, run: function () { emptyTrash(); } }];
  }

  // ---- free space
  async function drawSpace() {
    try {
      var fs = (await rpc("enumerateMountedFilesystems", { includeroot: false }, "FileSystemMgmt")) || [];
      fs = fs.filter(function (f) { return +f.size > 0; }).sort(function (a, b) { return b.size - a.size; });
      if (fs.length) { $("space").textContent = fmtSize(+fs[0].available) + " free of " + fmtSize(+fs[0].size); }
    } catch (e) {}
  }

  // ---- right-click menu
  var pickDest = null;
  function hideMenu() {
    var was = !$("ctx").hidden;
    $("ctx").hidden = true; if ($("mShade")) { $("mShade").hidden = true; }
    // On a phone, opening the actions of an item marks it; that mark must not stay behind as a selection.
    if (was && isM() && !selMode && Object.keys(sel).length) { sel = {}; status(); }
  }
  function showMenu(x, y, entries) {
    var box = $("ctx");
    box.textContent = "";
    entries.forEach(function (en) {
      if (en === "-") { box.appendChild(el("hr")); return; }
      if (en.cap) { box.appendChild(el("div", "cap", en.cap)); return; }
      var b = el("button", en.danger ? "danger" : "", en.text);
      b.type = "button"; b.setAttribute("role", "menuitem"); b.disabled = !!en.off;
      b.onclick = function (e) { e.stopPropagation(); hideMenu(); en.run(); };
      box.appendChild(b);
    });
    box.hidden = false;
    box.classList.toggle("sheet", isM());
    if (isM()) {
      // On a phone the menu is a sheet that comes up from the bottom edge.
      box.style.left = ""; box.style.top = ""; box.scrollTop = 0;
      if ($("mShade")) { $("mShade").hidden = false; }
      return;
    }
    var w = box.offsetWidth, h = box.offsetHeight;
    box.style.left = Math.max(4, Math.min(x, window.innerWidth - w - 4)) + "px";
    box.style.top = Math.max(4, Math.min(y, window.innerHeight - h - 4)) + "px";
    var first = box.querySelector("button:not(:disabled)");
    if (first) { first.focus({ preventScroll: true }); }
  }
  function writable(uuid) { return (shareOf(uuid) || {}).access !== "ro"; }
  function itemMenu(items) {
    var one = items.length === 1, row = items[0], write = writable(row.uuid);
    var root = one && row.path === "root", dir = one && row.type === "dir";
    var here = { uuid: row.uuid, rel: dir ? relOf(row.path) : "" };
    var m = [{ cap: one ? row.name : items.length + " items" }];
    if (one) {
      m.push({ text: dir ? "Open" : "Open (preview)", run: function () { openRow(row); } });
      m.push({ text: "Open in a new tab", run: function () {
        window.open(dir ? "fmx-browse.php#" + row.uuid + "/" + row.path :
          "fmx-view.php?uuid=" + row.uuid + "&path=" + row.path, "_blank", "noopener");
      } });
      if (!dir && row.editable !== false && EDITABLE.test(row.name) && row.size <= 2 * 1024 * 1024) { m.push({ text: "Edit text", off: !write, run: function () { editText(row); } }); }
      m.push("-");
    }
    m.push({ text: dir ? "Download as a ZIP archive" : (one ? "Download" : "Download as they are (" + items.length + ")"),
      run: function () { dlAsIs(items); } });
    if (!dir) { m.push({ text: "Download as one ZIP archive", run: function () { postZip("", items); } }); }
    m.push({ text: "Download as a ZIP archive with a passphrase …", run: function () { zipEnc(items); } });
    if (dir) {
      m.push("-");
      m.push({ text: "Upload files here …", off: !write, run: function () { pickDest = here; $("inFiles").click(); } });
      m.push({ text: "Upload a folder here …", off: !write, run: function () { pickDest = here; $("inFolder").click(); } });
      m.push({ text: "New folder inside …", off: !write, run: function () { newDirIn(here); } });
    }
    if (root) {
      m.push("-");
      m.push({ text: "Access rights …", run: function () { editAccess(row.uuid); } });
    } else {
      m.push("-");
      m.push({ text: "Cut", off: !write, run: function () { clipSet(items, true); } });
      m.push({ text: "Copy", run: function () { clipSet(items, false); } });
      m.push({ text: "Make a copy here", off: !write, run: function () { duplicate(items); } });
    }
    if (dir && clip) {
      m.push({ text: "Paste into this folder (" + clip.items.length + ")", off: !write, run: function () { paste(here); } });
    }
    if (one) {
      m.push("-");
      m.push({ text: isStar(row) ? "Remove star" : "Add star", run: function () {
        toggleStar({ uuid: row.uuid, path: row.path, name: row.name || (shareOf(row.uuid) || {}).name || "Folder", type: row.type });
      } });
      m.push({ text: "Details …", run: function () { details(row); } });
    }
    m.push("-");
    m.push({ text: "Rename …", off: !one || root || !write, run: function () { doRename(row); } });
    m.push({ text: one ? "Delete" : "Delete " + items.length + " items", danger: true, off: root || !write,
      run: function () { doDelete(items); } });
    return m;
  }
  function paneMenu() {
    var write = canWrite(), here = { uuid: cur.uuid, rel: cur.rel };
    return [
      { cap: cur.rel ? cur.rel.split("/").pop() : (shareOf(cur.uuid) || {}).name || "Folder" },
      { text: "Upload files …", off: !write, run: function () { pickDest = here; $("inFiles").click(); } },
      { text: "Upload a folder …", off: !write, run: function () { pickDest = here; $("inFolder").click(); } },
      { text: "New folder …", off: !write, run: function () { newDirIn(here); } },
      { text: "New text file …", off: !write, run: function () { newTextFile(here); } },
      { text: clip ? "Paste (" + clip.items.length + ")" : "Paste", off: !clip || !write, run: function () { paste(here); } },
      "-",
      { text: "Select all", off: !shown.length, run: function () { shown.forEach(function (r) { sel[r.path] = true; }); status(); } },
      { text: "Download this folder as a ZIP archive", run: function () {
        dlAsIs([{ uuid: cur.uuid, path: cur.tok, type: "dir", name: "" }]); } },
      { text: "Reload", run: function () { load(); treeReload(cur); } }
    ];
  }
  function menuFor(target) {
    if (!target.closest || target.closest("dialog, #viewer, #uploads, input, #ctx")) { return null; }
    var it = target.closest("#items .it");
    if (it) {
      var row = shown[+it.dataset.i];
      if (row.share) { return itemMenu([{ uuid: row.uuid, path: "root", type: "dir", name: row.name }]); }
      if (row.trash) {
        if (!sel[row.path]) { sel = {}; sel[row.path] = true; status(); }
        return trashMenu(selected());
      }
      if (!sel[row.path]) { sel = {}; sel[row.path] = true; anchor = +it.dataset.i; status(); }
      return itemMenu(selected());
    }
    var node = target.closest("#tree .node");
    if (node && node._row) { return itemMenu([node._row]); }
    if (target.closest("#pane") && cur) { return paneMenu(); }
    return null;
  }
  document.addEventListener("contextmenu", function (e) {
    var m = menuFor(e.target);
    if (!m) { return; }
    e.preventDefault();
    showMenu(e.clientX, e.clientY, m);
  });
  // A long press does the same on touch screens that send no such event.
  var press = null;
  document.addEventListener("touchstart", function (e) {
    clearTimeout(press);
    if (e.touches.length !== 1) { return; }
    var t = e.touches[0], target = e.target;
    press = setTimeout(function () {
      var m = menuFor(target);
      if (m && $("ctx").hidden) { showMenu(t.clientX, t.clientY, m); }
    }, 650);
  }, { passive: true });
  ["touchend", "touchmove", "touchcancel"].forEach(function (n) {
    document.addEventListener(n, function () { clearTimeout(press); }, { passive: true });
  });
  document.addEventListener("scroll", function (e) { if (e.target === $("ctx")) { return; } hideMenu(); }, true);
  window.addEventListener("resize", hideMenu);
  $("ctx").addEventListener("keydown", function (e) {
    var bs = Array.prototype.slice.call(this.querySelectorAll("button:not(:disabled)"));
    var i = bs.indexOf(document.activeElement);
    if (e.key === "ArrowDown") { e.preventDefault(); bs[(i + 1) % bs.length].focus(); }
    if (e.key === "ArrowUp") { e.preventDefault(); bs[(i - 1 + bs.length) % bs.length].focus(); }
  });

  // ---- folder tree
  var nodes = {};
  function nodeKey(uuid, rel) { return uuid + "|" + rel; }
  function makeNode(uuid, rel, label, depth, isShare) {
    var wrap = el("div"), line = el("div", "node"), tw = el("span", "tw", "▸");
    var kids = el("div"); kids.hidden = true;
    line.style.paddingLeft = (depth * 14) + "px";
    line.dataset.dropUuid = uuid; line.dataset.dropRel = rel;
    var ic = el("span"); ic.innerHTML = isShare ? SVG.share : SVG.folder; ic.style.display = "contents";
    line.appendChild(tw); line.appendChild(ic); line.appendChild(el("span", "nm", label));
    wrap.appendChild(line); wrap.appendChild(kids);
    line._row = { uuid: uuid, path: tokOf(rel), type: "dir", name: label };
    var node = { uuid: uuid, rel: rel, depth: depth, line: line, tw: tw, kids: kids, loaded: false, open: false };
    nodes[nodeKey(uuid, rel)] = node;
    tw.onclick = function (e) { e.stopPropagation(); toggleNode(node); };
    line.onclick = function () { go(uuid, tokOf(rel)); };
    return { wrap: wrap, node: node };
  }
  async function fillNode(node) {
    var data;
    try { data = await list(node.uuid, tokOf(node.rel)); } catch (e) { data = []; }
    if (nodes[nodeKey(node.uuid, node.rel)] !== node) { return; }
    // Rebuilding a branch must not fold the folders that were open in it.
    var wasOpen = [];
    Object.keys(nodes).forEach(function (k) {
      if (k.indexOf(nodeKey(node.uuid, node.rel ? node.rel + "/" : "")) === 0 && nodes[k] !== node) {
        if (nodes[k].open) { wasOpen.push(nodes[k].rel); }
        delete nodes[k];
      }
    });
    node.kids.textContent = "";
    var seen = data.filter(function (r) { return showHidden || r.name.charAt(0) !== "."; })
      .sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: "base" }); });
    seen.filter(function (r) { return r.type === "dir"; }).forEach(function (r) {
      node.kids.appendChild(makeNode(node.uuid, join(node.rel, r.name), r.name, node.depth + 1, false).wrap);
    });
    // Files come after the folders, as leaves.
    var files = seen.filter(function (r) { return r.type !== "dir"; });
    files.slice(0, TREE_FILES).forEach(function (r) {
      var leaf = el("div", "node leaf"), ic = el("span");
      leaf.style.paddingLeft = ((node.depth + 1) * 14 + 22) + "px";
      ic.innerHTML = SVG.file; ic.style.display = "contents";
      leaf.appendChild(ic); leaf.appendChild(el("span", "nm", r.name));
      leaf.title = r.name + (r.size >= 0 ? " (" + fmtSize(r.size) + ")" : "");
      leaf._row = r;
      leaf.onclick = function () { openRow(r); };
      node.kids.appendChild(leaf);
    });
    if (files.length > TREE_FILES) {
      var more = el("div", "node more", "… " + (files.length - TREE_FILES) + " more files");
      more.style.paddingLeft = ((node.depth + 1) * 14 + 22) + "px";
      more.onclick = function () { go(node.uuid, tokOf(node.rel)); };
      node.kids.appendChild(more);
    }
    node.loaded = true;
    node.tw.style.visibility = node.kids.childElementCount ? "" : "hidden";
    wasOpen.sort(function (a, b) { return a.length - b.length; });
    for (var i = 0; i < wasOpen.length; i++) {
      var again = nodes[nodeKey(node.uuid, wasOpen[i])];
      if (again && !again.open) { await toggleNode(again, true); }
    }
  }
  async function toggleNode(node, force) {
    var open = force === undefined ? !node.open : force;
    if (open && !node.loaded) { await fillNode(node); }
    node.open = open; node.kids.hidden = !open;
    node.tw.classList.toggle("open", open);
  }
  function buildTree() {
    nodes = {};
    $("treeBody").textContent = "";
    shares.forEach(function (s) {
      $("treeBody").appendChild(makeNode(s.uuid, "", s.name, 0, true).wrap);
    });
    $("treeFoot").textContent = "";
    var bin = el("div", "node" + (special === "trash" ? " cur" : ""));
    bin.id = "trashNode";
    bin.appendChild(el("span", "glyph", "🗑"));
    bin.appendChild(el("span", "nm", "Trash"));
    bin.onclick = function () { location.hash = "#trash"; };
    $("treeFoot").appendChild(bin);
    drawStars();
  }
  async function treeMark() {
    document.querySelectorAll(".node.cur").forEach(function (n) { n.classList.remove("cur"); });
    if (special === "trash" && $("trashNode")) { $("trashNode").classList.add("cur"); }
    if (!cur || !treeOn) { return; }
    var at = cur, acc = "", parts = cur.rel ? cur.rel.split("/") : [];
    var node = nodes[nodeKey(at.uuid, "")];
    for (var i = 0; node && i < parts.length; i++) {
      if (!node.open) { await toggleNode(node, true); }
      acc = join(acc, parts[i]);
      node = nodes[nodeKey(at.uuid, acc)];
    }
    if (cur !== at) { return; }
    if (node) {
      if (!node.open) { await toggleNode(node, true); }
      node.line.classList.add("cur");
      node.line.scrollIntoView({ block: "nearest" });
    }
  }
  async function treeReload(at) {
    if (!at || !treeOn) { return; }
    var node = nodes[nodeKey(at.uuid, at.rel)];
    if (node) { await fillNode(node); if (node.open) { node.kids.hidden = false; } }
    treeMark();
  }

  // ---- moving by drag and drop
  async function transfer(items, destUuid, destRel, copy) {
    var label = (copy ? "Copying " : "Moving ") + (items.length === 1 ? "“" + items[0].name + "”" : items.length + " items") + " …";
    toast(label);
    var from = cur;
    try {
      var out = await job("transfer", { uuid: items[0].uuid,
        paths: items.map(function (r) { return r.path; }).join(","),
        destuuid: destUuid, destpath: destRel, mode: copy ? "copy" : "move", overwrite: false });
      var bad = /(error|failed|exists|denied)/i.test(out) ? out.trim().split("\n").pop() : "";
      toast(bad ? bad.slice(0, 200) : (copy ? "Copied." : "Moved."), !!bad);
    } catch (e) { toast(e.message, true); }
    if (cur === from) { await load(); }
    treeReload(parentOf(items[0])); treeReload({ uuid: destUuid, rel: destRel });
  }
  function dropTarget(e) {
    var t = e.target.closest("[data-drop-uuid]");
    return t ? { el: t, uuid: t.dataset.dropUuid, rel: t.dataset.dropRel } : null;
  }
  function clearDrop() {
    document.querySelectorAll(".drop").forEach(function (n) { n.classList.remove("drop"); });
    $("pane").classList.remove("dropping");
  }
  $("items").addEventListener("dragstart", function (e) {
    var it = e.target.closest(".it");
    if (!it || !cur) { e.preventDefault(); return; }
    var row = shown[+it.dataset.i];
    if (!sel[row.path]) { sel = {}; sel[row.path] = true; anchor = +it.dataset.i; status(); }
    dragInternal = true;
    e.dataTransfer.effectAllowed = "copyMove";
    e.dataTransfer.setData("text/plain", selected().map(function (r) { return r.name; }).join("\n"));
  });
  document.addEventListener("dragend", function () { dragInternal = false; clearDrop(); });
  function isFiles(e) {
    return !dragInternal && e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], "Files") >= 0;
  }
  function validMove(t) {
    if (!t || !cur) { return false; }
    if (t.uuid === cur.uuid && t.rel === cur.rel) { return false; }
    return !selected().some(function (r) {
      var rel = relOf(r.path);
      return t.uuid === cur.uuid && (t.rel === rel || t.rel.indexOf(rel + "/") === 0);
    });
  }
  document.addEventListener("dragover", function (e) {
    var t = dropTarget(e);
    clearDrop();
    if (isFiles(e)) {
      if (!t && !cur) { return; }
      e.preventDefault(); e.dataTransfer.dropEffect = "copy";
      if (t) { t.el.classList.add("drop"); } else { $("pane").classList.add("dropping"); }
    } else if (dragInternal && validMove(t)) {
      e.preventDefault(); e.dataTransfer.dropEffect = e.ctrlKey ? "copy" : "move";
      t.el.classList.add("drop");
    }
  });
  document.addEventListener("dragleave", function (e) { if (!e.relatedTarget) { clearDrop(); } });
  document.addEventListener("drop", function (e) {
    var t = dropTarget(e);
    clearDrop();
    if (isFiles(e)) {
      e.preventDefault();
      var dest = t ? { uuid: t.uuid, rel: t.rel } : (cur ? { uuid: cur.uuid, rel: cur.rel } : null);
      if (!dest) { toast("Open a shared folder first, then drop the files into it.", true); return; }
      addDropped(e.dataTransfer, dest);
    } else if (dragInternal && validMove(t)) {
      e.preventDefault();
      transfer(selected(), t.uuid, t.rel, e.ctrlKey);
    }
    dragInternal = false;
  });

  // ---- uploads
  var up = { queue: [], busy: false, stop: false, xhr: null, made: {}, rate: { t: 0, bytes: 0, speed: 0 } };
  function upAdd(file, dest, dir) {
    if (file.name === ".DS_Store" || file.name === "Thumbs.db" || file.name === "desktop.ini") { return; }
    up.queue.push({ file: file, uuid: dest.uuid, base: dest.rel, dir: dir || "", name: file.name, state: "wait", sent: 0, msg: "" });
  }
  function upStart() {
    $("uploads").hidden = false;
    upDraw();
    if (!up.busy) { upRun(); }
  }
  function upDraw(now) {
    var total = 0, sent = 0, done = 0, skip = 0, fail = [];
    up.queue.forEach(function (q) {
      total += q.file.size;
      sent += (q.state === "ok" || q.state === "skip") ? q.file.size : q.sent;
      if (q.state === "ok") { done++; }
      if (q.state === "skip") { skip++; }
      if (q.state === "err") { fail.push(q); }
    });
    var pct = total ? Math.min(100, sent * 100 / total) : (up.queue.length ? 100 : 0);
    $("upBar").style.width = pct.toFixed(1) + "%";
    $("upTitle").textContent = up.busy ? "Uploading " + pct.toFixed(0) + "%" :
      (fail.length ? "Upload finished with errors" : "Upload finished");
    if (now !== undefined) { $("upNow").textContent = now; }
    $("upStat").textContent = done + " of " + up.queue.length + " files, " + fmtSize(sent) + " of " + fmtSize(total) +
      (skip ? ", " + skip + " skipped" : "") + (fail.length ? ", " + fail.length + " failed" : "") +
      (up.busy && up.rate.speed > 0 ? " · " + fmtSize(up.rate.speed) + "/s, " + fmtTime((total - sent) / up.rate.speed) + " left" : "");
    $("upFail").textContent = "";
    fail.slice(0, 20).forEach(function (q) {
      $("upFail").appendChild(el("div", "", join(q.dir, q.name) + ": " + q.msg));
    });
    $("upRetry").hidden = up.busy || !fail.length;
    $("upStop").hidden = !up.busy;
  }
  function upMeasure(bytes) {
    var now = Date.now(), r = up.rate;
    if (!r.t) { r.t = now; r.bytes = 0; }
    r.bytes += bytes;
    if (now - r.t >= 1000) {
      var c = r.bytes * 1000 / (now - r.t);
      r.speed = r.speed ? r.speed * 0.7 + c * 0.3 : c;
      r.t = now; r.bytes = 0;
    }
  }
  async function upEnsureDir(q) {
    if (!q.dir) { return; }
    var parts = q.dir.split("/"), acc = "";
    for (var i = 0; i < parts.length; i++) {
      var parent = acc;
      acc = join(acc, parts[i]);
      var key = q.uuid + "|" + join(q.base, acc);
      if (up.made[key]) { continue; }
      try { await rpc("mkDir", { uuid: q.uuid, path: tokOf(join(q.base, parent)), name: parts[i] }); }
      catch (e) { if (!/already exists/.test(e.message)) { throw e; } }
      up.made[key] = true;
    }
  }
  function upChunk(q, name, offset, overwrite) {
    return new Promise(function (resolve, reject) {
      var end = Math.min(offset + CHUNK, q.file.size), form = new FormData();
      form.append("uuid", q.uuid);
      form.append("path", tokOf(join(q.base, q.dir)));
      form.append("name", name);
      form.append("offset", String(offset));
      form.append("final", end >= q.file.size ? "1" : "0");
      form.append("overwrite", overwrite ? "1" : "0");
      form.append("chunk", q.file.slice(offset, end), "chunk");
      var xhr = new XMLHttpRequest(), last = 0;
      up.xhr = xhr;
      xhr.open("POST", "filemanager-upload.php");
      xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
      xhr.upload.onprogress = function (e) {
        if (!e.lengthComputable) { return; }
        var now = e.loaded * (end - offset) / (e.total || 1);
        upMeasure(Math.max(0, now - last)); last = now;
        q.sent = offset + now;
        upDraw();
      };
      xhr.onload = function () {
        var body = null;
        try { body = JSON.parse(xhr.responseText); } catch (e) {}
        if (xhr.status === 200) { resolve(end); return; }
        var err = new Error(body && body.error ? body.error.message : "HTTP " + xhr.status + " " + xhr.statusText);
        err.fatal = (xhr.status >= 400 && xhr.status < 500) || !!(body && body.error);
        reject(err);
      };
      xhr.onerror = function () { reject(new Error("The connection was lost.")); };
      xhr.onabort = function () { var e = new Error("Stopped."); e.stopped = true; reject(e); };
      xhr.send(form);
    });
  }
  function altName(name, n) {
    var dot = name.lastIndexOf(".");
    return dot > 0 ? name.slice(0, dot) + " (" + n + ")" + name.slice(dot) : name + " (" + n + ")";
  }
  async function upFile(q) {
    var policy = $("upPolicy").value, name = q.name, copy = 1, offset = 0, tries = 0;
    await upEnsureDir(q);
    if (q.file.size === 0) {
      try { await rpc("mkFile", { uuid: q.uuid, path: tokOf(join(q.base, q.dir)), name: name }); }
      catch (e) {
        if (!/already exists/.test(e.message)) { throw e; }
        if (policy === "skip") { return "skip"; }
      }
      return "ok";
    }
    while (offset < q.file.size) {
      if (up.stop) { var s = new Error("Stopped."); s.stopped = true; throw s; }
      try { offset = await upChunk(q, name, offset, policy === "overwrite"); tries = 0; }
      catch (e) {
        if (e.stopped) { throw e; }
        if (/already exists/.test(e.message)) {
          if (policy === "skip") { return "skip"; }
          if (policy === "rename" && copy < 100) { copy++; name = altName(q.name, copy); offset = 0; q.sent = 0; continue; }
          throw e;
        }
        if (/out of sync/.test(e.message)) {
          if (++tries > RETRIES) { throw e; }
          offset = 0; q.sent = 0; continue;
        }
        if (e.fatal || ++tries > RETRIES) { throw e; }
        upDraw("Retrying " + q.name + " …");
        await sleep(Math.min(30000, 1000 * Math.pow(2, tries)));
      }
    }
    return "ok";
  }
  async function upRun() {
    if (up.busy) { return; }
    up.busy = true; up.stop = false; up.rate = { t: 0, bytes: 0, speed: 0 };
    var touched = {};
    for (var i = 0; i < up.queue.length; i++) {
      var q = up.queue[i];
      if (q.state !== "wait") { continue; }
      if (up.stop) { break; }
      q.sent = 0;
      upDraw(join(q.dir, q.name));
      try { q.state = await upFile(q); touched[q.uuid + "|" + q.base] = { uuid: q.uuid, rel: q.base }; }
      catch (e) {
        q.state = "err"; q.msg = e.stopped ? "stopped" : e.message;
        if (e.stopped) { break; }
      }
    }
    up.busy = false; up.xhr = null;
    upDraw(up.stop ? "Stopped." : "");
    Object.keys(touched).forEach(function (k) { treeReload(touched[k]); });
    if (cur) { var keep = sel; await load(); sel = keep; status(); }
    if (!up.stop && up.queue.some(function (q) { return q.state === "wait"; })) { upRun(); } else { dropPickers(); }
  }
  $("upStop").onclick = function () { up.stop = true; if (up.xhr) { up.xhr.abort(); } };
  $("upRetry").onclick = function () {
    up.queue.forEach(function (q) { if (q.state === "err") { q.state = "wait"; q.msg = ""; } });
    upStart();
  };
  $("upClose").onclick = function () {
    if (up.busy) { toast("The upload continues. This panel comes back when it is done."); }
    else { up.queue = []; dropPickers(); }
    $("uploads").hidden = true;
  };
  function addPicked(files) {
    var dest = pickDest || (cur ? { uuid: cur.uuid, rel: cur.rel } : null);
    pickDest = null;
    if (!dest) { return; }
    Array.prototype.forEach.call(files, function (f) {
      var rel = f.webkitRelativePath || "";
      upAdd(f, dest, rel.indexOf("/") >= 0 ? rel.slice(0, rel.lastIndexOf("/")) : "");
    });
    if (up.queue.length) { upStart(); }
  }
  function readAll(reader) {
    return new Promise(function (resolve, reject) {
      var all = [];
      (function next() {
        reader.readEntries(function (batch) {
          if (!batch.length) { resolve(all); return; }
          all = all.concat(Array.prototype.slice.call(batch)); next();
        }, reject);
      })();
    });
  }
  async function walk(entry, dest, dir) {
    if (entry.isFile) {
      upAdd(await new Promise(function (res, rej) { entry.file(res, rej); }), dest, dir);
    } else if (entry.isDirectory) {
      var sub = join(dir, entry.name), entries = await readAll(entry.createReader());
      if (!entries.length) {
        // Keep empty folders too.
        try { await upEnsureDir({ uuid: dest.uuid, base: dest.rel, dir: sub }); } catch (e) {}
      }
      for (var i = 0; i < entries.length; i++) { await walk(entries[i], dest, sub); }
    }
  }
  async function addDropped(dt, dest) {
    var share = shareOf(dest.uuid);
    if (share && share.access === "ro") { toast("This shared folder is read only.", true); return; }
    var entries = [], items = dt.items;
    if (items && items.length && items[0].webkitGetAsEntry) {
      for (var i = 0; i < items.length; i++) {
        var en = items[i].webkitGetAsEntry();
        if (en) { entries.push(en); }
      }
    }
    if (!entries.length) {
      Array.prototype.forEach.call(dt.files, function (f) { upAdd(f, dest, ""); });
    } else {
      toast("Reading the dropped items …");
      for (var j = 0; j < entries.length; j++) {
        try { await walk(entries[j], dest, ""); } catch (e) { toast("Could not read “" + entries[j].name + "”.", true); }
      }
    }
    if (up.queue.some(function (q) { return q.state === "wait"; })) { upStart(); }
    else if (cur) { load(); treeReload(dest); }
  }
  $("upFiles").onclick = function () { pickDest = null; $("inFiles").click(); };
  $("upFolder").onclick = function () { pickDest = null; $("inFolder").click(); };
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
  function dropPickers() {
    if (up.busy || up.queue.some(function (q) { return q.state === "wait" || q.state === "err"; })) { return; }
    heldPickers.forEach(function (i) { i.remove(); }); heldPickers = [];
  }
  $("inFiles").onchange = function () { var f = this.files; renewPicker(this); addPicked(f); };
  $("inFolder").onchange = function () { var f = this.files; renewPicker(this); addPicked(f); };
  if (!("webkitdirectory" in $("inFolder"))) { $("upFolder").hidden = true; }
  document.addEventListener("paste", function (e) {
    if (/^(INPUT|TEXTAREA)$/.test(e.target.tagName)) { return; }
    var files = e.clipboardData && e.clipboardData.files;
    if (files && files.length && cur && canWrite()) { e.preventDefault(); addPicked(files); }
  });
  window.addEventListener("beforeunload", function (e) {
    if (up.busy) { e.preventDefault(); e.returnValue = ""; }
  });

  // ---- phone layout: a title bar, a search field, rows with an actions button, sheets from the
  //      bottom edge, a round "+" button and a tab bar, as in the file apps of phones
  (function () {
    var I = {
      back: '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>',
      browse: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M3 6.5A2.5 2.5 0 0 1 5.5 4h4l2 2.5h7A2.5 2.5 0 0 1 21 9v8.5a2.5 2.5 0 0 1-2.5 2.5h-13A2.5 2.5 0 0 1 3 17.5z"/></svg>',
      star: '<svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor"><path d="M12 3l2.7 5.6 6.1.8-4.5 4.3 1.1 6.1L12 16.9 6.6 19.8l1.1-6.1L3.2 9.4l6.1-.8z"/></svg>',
      trash: '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>',
      plus: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>'
    };
    var btn = function (id, cls, html, label) {
      var b = el("button", cls); b.type = "button"; b.id = id; b.innerHTML = html; if (label) { b.setAttribute("aria-label", label); } return b;
    };
    var top = el("div"); top.id = "mTop";
    var back = btn("mBack", "", I.back, "Back"), title = el("h1"); title.id = "mTitle";
    var selBtn = btn("mSelect", "", "Select"), moreBtn = btn("mMore", "", "⋯", "More");
    top.appendChild(back); top.appendChild(title); top.appendChild(selBtn); top.appendChild(moreBtn);
    var header = document.querySelector("header"); header.insertBefore(top, header.firstChild);
    var shade = el("div"); shade.id = "mShade"; shade.hidden = true; document.body.appendChild(shade);
    shade.onclick = function () { hideMenu(); };
    var fab = btn("mFab", "", I.plus, "Add: upload or new folder"); document.body.appendChild(fab);
    var pasteBtn = btn("mPaste", "", ""); pasteBtn.hidden = true; document.body.appendChild(pasteBtn);
    var tabs = el("nav"); tabs.id = "mTabs"; tabs.setAttribute("aria-label", "Sections");
    [["mTabBrowse", I.browse, "Browse"], ["mTabStar", I.star, "Starred"], ["mTabTrash", I.trash, "Trash"]].forEach(function (x) {
      var b = btn(x[0], "", x[1] + "<span>" + x[2] + "</span>"); tabs.appendChild(b);
    });
    document.body.appendChild(tabs);
    var bar = el("div"); bar.id = "mSelBar"; bar.hidden = true;
    [["mbDl", "Download"], ["mbCopy", "Copy"], ["mbMove", "Move"], ["mbDel", "Delete"], ["mbRestore", "Restore"], ["mbMore", "More"]].forEach(function (x) {
      bar.appendChild(btn(x[0], x[0] === "mbDel" ? "danger" : "", x[1]));
    });
    document.body.appendChild(bar);
    var sheetAt = function (entries) { showMenu(0, 0, entries); };
    function endSelect() { selMode = false; sel = {}; status(); }
    back.onclick = function () {
      if (special === "trash" || !cur) { go(); return; }
      if (cur.rel) { go(cur.uuid, tokOf(cur.rel.split("/").slice(0, -1).join("/"))); } else { go(); }
    };
    selBtn.onclick = function (e) {
      e.stopPropagation();
      if (selMode) { endSelect(); } else { selMode = true; sel = {}; status(); }
    };
    var tick = function (on, text) { return (on ? "✓  " : "     ") + text; };
    var sortTo = function (f) {
      if (sort.field === f) { sort.dir = -sort.dir; } else { sort.field = f; sort.dir = 1; }
      localStorage.setItem("fmx.sort", sort.field); localStorage.setItem("fmx.dir", sort.dir > 0 ? "asc" : "desc"); render();
    };
    var setView = function (v) { view = v; localStorage.setItem("fmx.view", v); render(); };
    moreBtn.onclick = function (e) {
      e.stopPropagation();
      var arrow = sort.dir > 0 ? " ↑" : " ↓", m = [];
      if (special === "trash") { m.push({ text: "Empty the trash …", danger: true, off: !rows.length, run: function () { emptyTrash(); } }); m.push("-"); }
      m = m.concat([{ cap: "View" },
        { text: tick(view === "list", "List"), run: function () { setView("list"); } },
        { text: tick(view === "grid", "Grid"), run: function () { setView("grid"); } },
        { text: tick(view === "large", "Large pictures"), run: function () { setView("large"); } },
        "-", { cap: "Sort by" }]);
      [["name", "Name"], ["mtime", "Date"], ["size", "Size"], ["kind", "Type"]].forEach(function (s) {
        m.push({ text: tick(sort.field === s[0], s[1] + (sort.field === s[0] ? arrow : "")), run: function () { sortTo(s[0]); } });
      });
      m.push("-");
      m.push({ text: tick(showHidden, "Show hidden files"), run: function () { $("hiddenChk").click(); } });
      m.push({ text: "     Select all", off: !cur || !shown.length, run: function () { selMode = true; shown.forEach(function (r) { sel[r.path] = true; }); status(); } });
      m.push({ text: "     Reload", run: function () { $("reload").click(); } });
      m.push({ text: "     Theme …", run: function () {
        var now = document.documentElement.getAttribute("data-fmx-theme") || "";
        sheetAt([{ cap: "Theme" }].concat(Array.prototype.map.call($("themeSel").options, function (o) {
          return { text: tick(o.value === now, o.textContent), run: function () { $("themeSel").value = o.value; $("themeSel").onchange(); } };
        })));
      } });
      m.push({ text: "     Classic view", run: function () { location.href = $("classic").href; } });
      sheetAt(m);
    };
    fab.onclick = function (e) { e.stopPropagation(); if (cur) { sheetAt(paneMenu().slice(0, 6)); } };
    pasteBtn.onclick = function () { if (cur && clip) { paste({ uuid: cur.uuid, rel: cur.rel }); } };
    $("mTabBrowse").onclick = function () { endSelect(); go(); };
    $("mTabTrash").onclick = function () { endSelect(); location.hash = "#trash"; };
    $("mTabStar").onclick = function (e) {
      e.stopPropagation();
      var list = stars(), m = [{ cap: "Starred" }];
      if (!list.length) { m.push({ text: "Nothing starred yet. Use ⋯ on an item, then “Add star”.", off: true, run: function () {} }); }
      list.forEach(function (s) {
        m.push({ text: (s.type === "dir" ? "📁  " : "📄  ") + s.name, run: function () {
          if (s.type === "dir") { go(s.uuid, s.path); } else { openRow({ uuid: s.uuid, path: s.path, name: s.name, type: "file" }); }
        } });
      });
      sheetAt(m);
    };
    $("mbDl").onclick = function () { var s = selected(); if (s.length) { dlAsIs(s); endSelect(); } };
    $("mbCopy").onclick = function () { var s = selected(); if (s.length) { clipSet(s, false); endSelect(); toast("Open the destination folder, then tap “Paste here”."); } };
    $("mbMove").onclick = function () { var s = selected(); if (s.length) { clipSet(s, true); endSelect(); toast("Open the destination folder, then tap “Paste here”."); } };
    $("mbDel").onclick = function () { var s = selected(); if (s.length) { if (special === "trash") { deleteForGood(s); } else { doDelete(s); } } };
    $("mbRestore").onclick = function () { $("restore").click(); };
    $("mbMore").onclick = function (e) { e.stopPropagation(); var s = selected(); if (s.length) { sheetAt(special === "trash" ? trashMenu(s) : itemMenu(s)); } };
    mSync = function () {
      var m = isM(), root = document.documentElement, n = selected().length, trash = special === "trash";
      root.classList.toggle("m", m);
      if (!m) { selMode = false; root.classList.remove("m-select"); return; }
      if (!cur && !trash) { selMode = false; }
      root.classList.toggle("m-select", selMode);
      title.textContent = selMode ? (n ? n + " selected" : "Select items") : trash ? "Trash" : !cur ? "Files" :
        (cur.rel ? cur.rel.split("/").pop() : ((shareOf(cur.uuid) || {}).name || "Folder"));
      back.style.visibility = (cur || trash) && !selMode ? "visible" : "hidden";
      selBtn.textContent = selMode ? "Done" : "Select";
      selBtn.hidden = !cur && !trash;
      moreBtn.hidden = selMode;
      var write = canWrite();
      fab.hidden = !cur || !write || selMode;
      pasteBtn.hidden = !clip || !cur || !write || selMode;
      if (clip) { pasteBtn.textContent = "Paste here (" + clip.items.length + ")"; }
      bar.hidden = !selMode; tabs.hidden = selMode;
      ["mbDl", "mbCopy", "mbMove", "mbDel", "mbRestore", "mbMore"].forEach(function (id) { $(id).disabled = !n; });
      $("mbDl").hidden = $("mbCopy").hidden = $("mbMove").hidden = trash;
      $("mbRestore").hidden = !trash;
      $("mbMove").disabled = !n || !write; $("mbDel").disabled = !n || (!trash && !write);
      $("mTabBrowse").classList.toggle("on", !trash); $("mTabTrash").classList.toggle("on", trash);
      $("filter").placeholder = "Search";
    };
    var onMq = function () { hideMenu(); if (!isM()) { $("filter").placeholder = "Filter, Enter searches subfolders"; } mSync(); };
    if (mq.addEventListener) { mq.addEventListener("change", onMq); } else if (mq.addListener) { mq.addListener(onMq); }
    mSync();
  })();

  // ---- start
  window.addEventListener("hashchange", load);
  // Test hooks.
  window.__fmx = { state: function () { return { cur: cur, shown: shown, sel: Object.keys(sel), up: up }; },
    transfer: transfer, addDropped: addDropped };
  (async function () {
    var q = new URLSearchParams(location.search);
    if (q.get("uuid") && !location.hash) {
      history.replaceState(null, "", "fmx-browse.php#" + q.get("uuid") + "/" + (q.get("path") || "root"));
    }
    try {
      var res = await rpc("getSharedFolderList", { start: 0, limit: -1, sortfield: "name", sortdir: "asc" });
      shares = res && res.data ? res.data : [];
    } catch (e) {
      $("items").appendChild(el("div", "note err", e.message));
      return;
    }
    buildTree();
    load();
    drawSpace();
  })();
})();
</script>
<?php endif; ?>
</body>
</html>
