<?php
/**
 * oracle-keep.php - "Stay signed in" for the Oracle web interface (added 2026-12-17).
 *
 * The stock interface signs a browser out after a time without use and has no way round it.
 * This page gives a browser that asked for it a long-lived key (a cookie the page's scripts
 * cannot read). When the session has run out, the browser shows the key and gets a new
 * session without typing the password again.
 *
 *   issue   needs a valid session: makes a key for this browser
 *   resume  needs a valid key: starts a new session for the key's user
 *   forget  ends the key of this browser (sign out)
 *   status  says whether this browser holds a valid key
 *
 * What is stored on the NAS is a fingerprint (SHA-256) of the key, never the key itself, one
 * small file per browser in /var/lib/oracle/keep. A key ends when it is not used for 90 days,
 * when the browser signs out, when the user no longer exists, or when its file is deleted.
 * Nothing of openmediavault is changed.
 */
require_once("openmediavault/autoloader.inc");
require_once("openmediavault/env.inc");
require_once("openmediavault/functions.inc");

const KEEP_DIR = "/var/lib/oracle/keep";
const KEEP_COOKIE = "ORACLE-KEEP";
const KEEP_LIFE = 90 * 86400;
const KEEP_PER_USER = 20;

header("Content-Type: application/json");
header("Cache-Control: no-store");

function keep_out($code, $data) { http_response_code($code); print json_encode($data); exit; }
function keep_log($level, $text) {
    openlog("openmediavault-webgui", LOG_PID, LOG_AUTH); syslog($level, $text); closelog();
}
function keep_cookie($value, $expires) {
    setcookie(KEEP_COOKIE, $value, ["expires" => $expires, "path" => "/", "secure" => true,
        "httponly" => true, "samesite" => "Strict"]);
}
function keep_agent() { return hash("sha256", strval($_SERVER["HTTP_USER_AGENT"] ?? "")); }
function keep_file($selector) { return KEEP_DIR . "/" . $selector . ".json"; }
function keep_records() {
    $all = [];
    foreach (glob(KEEP_DIR . "/*.json") ?: [] as $f) {
        $r = json_decode(strval(@file_get_contents($f)), true);
        if (!is_array($r) || (time() - intval($r["used"] ?? 0)) > KEEP_LIFE) { @unlink($f); continue; }
        $all[$f] = $r;
    }
    return $all;
}
/** The record of the key this browser shows, or null. */
function keep_read(&$selector = null) {
    $c = strval($_COOKIE[KEEP_COOKIE] ?? "");
    if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $c, $m)) { return null; }
    $selector = $m[1];
    $r = json_decode(strval(@file_get_contents(keep_file($m[1]))), true);
    if (!is_array($r) || !isset($r["hash"], $r["user"], $r["used"], $r["agent"])) { return null; }
    if (!hash_equals(strval($r["hash"]), hash("sha256", $m[2]))) { return null; }
    if ((time() - intval($r["used"])) > KEEP_LIFE) { @unlink(keep_file($m[1])); return null; }
    if (!hash_equals(strval($r["agent"]), keep_agent())) { return null; }
    return $r;
}
function keep_write($selector, $r) {
    $tmp = keep_file($selector) . "." . bin2hex(random_bytes(4));
    if (false === @file_put_contents($tmp, json_encode($r), LOCK_EX)) { return false; }
    @chmod($tmp, 0600);
    return @rename($tmp, keep_file($selector));
}
/** "admin", "user" or null when this account may not use the web interface (as UserMgmt.authUser decides). */
function keep_role($name) {
    if (false === posix_getpwnam($name)) { return null; }
    $user = new \OMV\System\User($name);
    if (!$user->exists()) { return null; }
    if (in_array(\OMV\Environment::get("OMV_WEBGUI_ADMINGROUP_NAME"), $user->getGroups())) { return "admin"; }
    if (true === $user->isSystemAccount()) { return null; }
    return "user";
}

try {
    if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") { keep_out(405, ["ok" => false]); }
    /* only this interface's own pages may ask: a header other sites cannot send, and the same host */
    if (($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") !== "XMLHttpRequest") { keep_out(403, ["ok" => false]); }
    $origin = strval($_SERVER["HTTP_ORIGIN"] ?? "");
    if ($origin !== "" && parse_url($origin, PHP_URL_HOST) !== preg_replace('/:\d+$/', "", strval($_SERVER["HTTP_HOST"] ?? ""))) {
        keep_out(403, ["ok" => false]);
    }
    $in = json_decode(strval(file_get_contents("php://input")), true);
    $action = is_array($in) ? strval($in["action"] ?? "") : "";
    $server = new \OMV\SuperGlobalServer();
    $ip = $server->getClientIP();
    if (!is_dir(KEEP_DIR)) { keep_out(503, ["ok" => false, "message" => "Stay signed in is not set up on this NAS."]); }

    if ($action === "status") {
        keep_out(200, ["ok" => true, "keep" => keep_read() !== null]);
    }

    if ($action === "forget") {
        $sel = null; $r = keep_read($sel);
        if ($r !== null) { @unlink(keep_file($sel)); keep_log(LOG_NOTICE, sprintf("Stay signed in ended for %s from %s", $r["user"], $ip)); }
        keep_cookie("", time() - 86400);
        keep_out(200, ["ok" => true]);
    }

    if ($action === "issue") {
        $session = &\OMV\Session::getInstance();
        $session->start();
        try { $session->validate(); } catch (\Exception $e) { keep_out(401, ["ok" => false]); }
        $name = strval($session->getUsername());
        $session->commit();
        /* this browser's earlier key, if any, is replaced */
        $old = null; if (keep_read($old) !== null) { @unlink(keep_file($old)); }
        $mine = [];
        foreach (keep_records() as $f => $r) { if (($r["user"] ?? "") === $name) { $mine[$f] = intval($r["used"]); } }
        asort($mine);
        while (count($mine) >= KEEP_PER_USER) { @unlink(array_key_first($mine)); array_shift($mine); }
        $selector = bin2hex(random_bytes(12)); $secret = bin2hex(random_bytes(32));
        $ok = keep_write($selector, ["hash" => hash("sha256", $secret), "user" => $name, "agent" => keep_agent(),
            "made" => time(), "used" => time(), "ip" => $ip, "program" => substr(strval($server->getUserAgent()), 0, 300)]);
        if (!$ok) { keep_out(500, ["ok" => false, "message" => "The key could not be saved."]); }
        keep_cookie($selector . "." . $secret, time() + KEEP_LIFE);
        keep_log(LOG_NOTICE, sprintf("Stay signed in switched on for %s from %s", $name, $ip));
        keep_out(200, ["ok" => true]);
    }

    if ($action === "resume") {
        $sel = null; $r = keep_read($sel);
        if ($r === null) {
            if (isset($_COOKIE[KEEP_COOKIE])) { keep_cookie("", time() - 86400); }
            keep_out(401, ["ok" => false]);
        }
        $name = strval($r["user"]);
        $role = keep_role($name);
        if ($role === null) {
            @unlink(keep_file($sel)); keep_cookie("", time() - 86400);
            keep_log(LOG_ALERT, sprintf("Stay signed in refused for %s from %s: the account may no longer sign in", $name, $ip));
            keep_out(401, ["ok" => false]);
        }
        $session = &\OMV\Session::getInstance();
        $session->start();
        $live = $session->isAuthenticated() && !$session->isTimeout() && ($session->getUsername() === $name);
        if (!$live) {
            $session->initialize($name, ($role === "admin") ? OMV_ROLE_ADMINISTRATOR : OMV_ROLE_USER);
            keep_log(LOG_ALERT, sprintf("Resumed login from %s (username=%s, user-agent=%s)", $ip, $name, $server->getUserAgent()));
        }
        $session->commit();
        $r["used"] = time(); $r["ip"] = $ip;
        keep_write($sel, $r);
        keep_cookie($_COOKIE[KEEP_COOKIE], time() + KEEP_LIFE);
        keep_out(200, ["ok" => true, "username" => $name, "permissions" => ["role" => $role]]);
    }

    keep_out(400, ["ok" => false]);
} catch (\Throwable $e) {
    keep_out(500, ["ok" => false, "message" => "The request could not be handled."]);
}
