<?php

/**
 * OracleLogs - access, login and file-activity records for the dashboard
 * (added 2026-12-16, not part of openmediavault). Administrators only,
 * read-only. Sources: the web server's own request log
 * (/var/log/nginx/oracle_access.log), and the system journal entries of the
 * web login, SSH, the file manager audit and the share audit.
 */

namespace Engined\Rpc;

require_once("openmediavault/functions.inc");

class OracleLogs extends \OMV\Rpc\ServiceAbstract
{
    const ACCESS = "/var/log/nginx/oracle_access.log";
    const HOSTS = "/run/oracle-logs-hosts.json";
    protected $hostCache = null;
    protected $hostDirty = false;
    protected $lookups = 0;
    protected $tsPeers = null;

    public function getName()
    {
        return "OracleLogs";
    }

    public function initialize()
    {
        $this->registerMethod("get");
    }

    protected function journal(array $tags, $max, $since = "-30days")
    {
        $cmd = "timeout 20 journalctl --no-pager -o json --since=" . escapeshellarg($since) . " -n " . intval($max);
        foreach ($tags as $t) {
            $cmd .= " -t " . escapeshellarg($t);
        }
        $out = [];
        exec($cmd . " 2>/dev/null", $out);
        $rows = [];
        foreach ($out as $line) {
            $j = json_decode($line, true);
            if (!is_array($j) || !isset($j["MESSAGE"]) || !is_string($j["MESSAGE"])) {
                continue;
            }
            $rows[] = ["t" => intval(intval($j["__REALTIME_TIMESTAMP"] ?? 0) / 1000000),
                "tag" => strval($j["SYSLOG_IDENTIFIER"] ?? ""), "m" => $j["MESSAGE"]];
        }
        return $rows;
    }

    protected function clean($s, $max = 300)
    {
        return mb_substr(preg_replace('/[\x00-\x1f\x7f]/', " ", strval($s)), 0, $max);
    }

    /** Device and program from a browser's user agent text. */
    protected function device($ua)
    {
        if ($ua === "" || $ua === "-") {
            return "";
        }
        $os = "";
        if (preg_match('/iPhone/', $ua)) { $os = "iPhone"; }
        elseif (preg_match('/iPad/', $ua)) { $os = "iPad"; }
        elseif (preg_match('/Android/', $ua)) { $os = "Android"; }
        elseif (preg_match('/Windows/', $ua)) { $os = "Windows PC"; }
        elseif (preg_match('/Macintosh|Mac OS X/', $ua)) { $os = "Mac"; }
        elseif (preg_match('/CrOS/', $ua)) { $os = "Chromebook"; }
        elseif (preg_match('/Linux|X11/', $ua)) { $os = "Linux"; }
        $app = "";
        foreach (["HeadlessChrome" => "Chrome (automated)", "Edg" => "Edge", "OPR" => "Opera",
            "Firefox" => "Firefox", "FxiOS" => "Firefox", "CriOS" => "Chrome", "Chrome" => "Chrome",
            "Safari" => "Safari", "python-requests" => "Python script", "curl" => "curl",
            "Monit" => "Monit", "PhotoSync" => "PhotoSync", "Go-http-client" => "Go program",
            "Tailscale" => "Tailscale"] as $k => $v) {
            if (stripos($ua, $k) !== false) { $app = $v; break; }
        }
        if ($app === "") {
            $app = $this->clean(preg_replace('/[\/ ].*$/', "", $ua), 30);
        }
        return trim($os . ($os !== "" && $app !== "" ? " · " : "") . $app);
    }

    protected function via($ip)
    {
        if ($ip === "127.0.0.1" || $ip === "::1") { return "This NAS"; }
        if (preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip) || stripos($ip, "fd7a:115c:a1e0:") === 0) { return "Tailscale"; }
        if (preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|fe80:|f[cd])/i', $ip)) { return "Local network"; }
        return "Internet";
    }

    /** Name of an address: Tailscale device name, else a cached reverse lookup. */
    protected function host($ip)
    {
        if ($ip === "" || !filter_var($ip, FILTER_VALIDATE_IP)) { return ""; }
        if ($ip === "127.0.0.1" || $ip === "::1") { return gethostname(); }
        if ($this->tsPeers === null) {
            $this->tsPeers = [];
            $out = [];
            exec("timeout 6 tailscale status --json 2>/dev/null", $out);
            $j = json_decode(implode("\n", $out), true);
            if (is_array($j)) {
                $all = array_values($j["Peer"] ?? []);
                if (isset($j["Self"])) { $all[] = $j["Self"]; }
                foreach ($all as $p) {
                    foreach (($p["TailscaleIPs"] ?? []) as $a) {
                        $this->tsPeers[$a] = strval($p["HostName"] ?? "");
                    }
                }
            }
        }
        if (isset($this->tsPeers[$ip]) && $this->tsPeers[$ip] !== "") { return $this->clean($this->tsPeers[$ip], 60); }
        if ($this->hostCache === null) {
            $this->hostCache = [];
            if (is_readable(self::HOSTS)) {
                $j = json_decode(file_get_contents(self::HOSTS), true);
                if (is_array($j)) { $this->hostCache = $j; }
            }
        }
        $now = time();
        if (isset($this->hostCache[$ip]) && $now - intval($this->hostCache[$ip][1]) < 3600) {
            return strval($this->hostCache[$ip][0]);
        }
        if ($this->lookups >= 4) { return isset($this->hostCache[$ip]) ? strval($this->hostCache[$ip][0]) : ""; }
        $this->lookups++;
        $out = [];
        exec("timeout 2 getent hosts " . escapeshellarg($ip) . " 2>/dev/null", $out);
        $name = "";
        if (count($out)) {
            $f = preg_split('/\s+/', trim($out[0]));
            $name = isset($f[1]) ? $this->clean($f[1], 60) : "";
        }
        $this->hostCache[$ip] = [$name, $now];
        $this->hostDirty = true;
        return $name;
    }

    protected function saveHosts()
    {
        if ($this->hostDirty) {
            @file_put_contents(self::HOSTS, json_encode($this->hostCache));
            @chmod(self::HOSTS, 0600);
        }
    }

    protected function page($uri)
    {
        if ($uri === "/" || $uri === "/index.html") { return "Web interface"; }
        if (strpos($uri, "fmx-browse") !== false) { return "File Explorer"; }
        if (strpos($uri, "fmx-view") !== false) { return "File preview"; }
        if (strpos($uri, "fmx-get") !== false || strpos($uri, "download.php") !== false) { return "Download"; }
        if (strpos($uri, "upload") !== false) { return "Upload"; }
        return "";
    }

    /** Visits to the web interface: requests of one device grouped until it is quiet for 15 minutes. */
    protected function access($limit)
    {
        $rows = [];
        if (is_readable(self::ACCESS)) {
            $size = filesize(self::ACCESS);
            $fh = fopen(self::ACCESS, "r");
            $chunk = 1500000;
            if ($size > $chunk) { fseek($fh, $size - $chunk); fgets($fh); }
            $open = [];
            while (($line = fgets($fh)) !== false) {
                $f = explode("\t", rtrim($line, "\n"));
                if (count($f) < 8) { continue; }
                $ua = $f[7];
                if (strpos($ua, "Monit/") === 0) { continue; }
                $t = strtotime($f[0]);
                if ($t === false) { continue; }
                $key = $f[1] . "|" . $ua;
                if (!isset($open[$key]) || $t - $rows[$open[$key]]["last"] > 900) {
                    $rows[] = ["first" => $t, "last" => $t, "ip" => $f[1], "agent" => $ua, "n" => 0,
                        "errors" => 0, "pages" => [], "user" => $f[8] ?? ""];
                    $open[$key] = count($rows) - 1;
                }
                $r = &$rows[$open[$key]];
                $r["last"] = $t; $r["n"]++;
                if (intval($f[5]) >= 400) { $r["errors"]++; }
                $p = $this->page($f[4]);
                if ($p !== "" && !in_array($p, $r["pages"], true)) { $r["pages"][] = $p; }
                unset($r);
            }
            fclose($fh);
        }
        usort($rows, function ($a, $b) { return $b["last"] - $a["last"]; });
        $rows = array_slice($rows, 0, $limit);
        $out = [];
        foreach ($rows as $r) {
            $out[] = ["time" => $r["last"], "first" => $r["first"], "ip" => $r["ip"], "host" => $this->host($r["ip"]),
                "via" => $this->via($r["ip"]), "device" => $this->device($r["agent"]),
                "used" => implode(", ", $r["pages"]), "requests" => $r["n"], "errors" => $r["errors"],
                "agent" => $this->clean($r["agent"]), "tsuser" => $this->clean($r["user"] === "-" ? "" : $r["user"], 80)];
        }
        return $out;
    }

    protected function logins($limit, $since = "-30days", $max = 8000)
    {
        $out = [];
        $seen = [];
        foreach (array_reverse($this->journal(["openmediavault-webgui", "sshd-session", "sshd", "smbd"], $max, $since)) as $e) {
            $m = $e["m"]; $row = null;
            if ($e["tag"] === "smbd") {
                // sign-in to a file share, as the share service records it
                if (!preg_match('/Auth: \[\w+,.*?\] user \[(.*?)\]\\\\\[(.*?)\] at \[.*?\] with \[.*?\] status \[(\w+)\] workstation \[(.*?)\] remote host \[ipv[46]:(.+?):\d+\]/s', $m, $x)) { continue; }
                $ok = $x[3] === "NT_STATUS_OK";
                $why = ["NT_STATUS_WRONG_PASSWORD" => "wrong password", "NT_STATUS_NO_SUCH_USER" => "unknown user",
                    "NT_STATUS_ACCOUNT_LOCKED_OUT" => "account locked", "NT_STATUS_LOGON_FAILURE" => "refused"];
                $row = ["event" => $ok ? "Logged in" : "Failed login", "service" => "File share" . ($ok ? "" : " (" . ($why[$x[3]] ?? strtolower(str_replace("_", " ", substr($x[3], 10)))) . ")"),
                    "user" => $x[2] === "" ? "guest" : $x[2], "ip" => $x[5], "agent" => "", "station" => $x[4]];
                // a phone reconnects often: one line a minute per user, address and result is enough
                $k = $row["event"] . "|" . $row["user"] . "|" . $row["ip"] . "|" . intval($e["t"] / 60);
                if (isset($seen[$k])) { continue; }
                $seen[$k] = true;
            } elseif (preg_match('/^(Authorized login|Resumed login|Unauthorized login attempt) from (\S+) \(username=(.*?), user-agent=(.*)\)$/s', $m, $x)) {
                $ip = preg_replace('/^::ffff:/', "", $x[2]);
                $row = ["event" => $x[1] === "Authorized login" ? "Logged in" : ($x[1] === "Resumed login" ? "Signed back in (stay signed in)" : "Failed login"), "service" => "Web interface",
                    "user" => $x[3], "ip" => $ip, "agent" => $x[4]];
            } elseif (preg_match('/^Accepted (\S+) for (\S+) from (\S+) port/', $m, $x)) {
                $row = ["event" => "Logged in", "service" => "SSH (" . ($x[1] === "publickey" ? "key" : $x[1]) . ")", "user" => $x[2], "ip" => $x[3], "agent" => ""];
            } elseif (preg_match('/^Failed (\S+) for (?:invalid user )?(\S+) from (\S+) port/', $m, $x)) {
                $row = ["event" => "Failed login", "service" => "SSH (" . $x[1] . ")", "user" => $x[2], "ip" => $x[3], "agent" => ""];
            } elseif (preg_match('/^Invalid user (\S*) from (\S+)/', $m, $x)) {
                $row = ["event" => "Failed login", "service" => "SSH (unknown user)", "user" => $x[1], "ip" => $x[2], "agent" => ""];
            } elseif (preg_match('/^Disconnected from user (\S+) (\S+) port/', $m, $x)) {
                $row = ["event" => "Logged out", "service" => "SSH", "user" => $x[1], "ip" => $x[2], "agent" => ""];
            }
            if ($row === null) { continue; }
            $out[] = ["time" => $e["t"], "event" => $row["event"], "user" => $this->clean($row["user"], 60),
                "service" => $row["service"], "ip" => $this->clean($row["ip"], 60), "host" => $this->host($row["ip"]),
                "via" => $this->via($row["ip"]), "device" => isset($row["station"]) ? $this->clean($row["station"], 60) : $this->device($row["agent"]),
                "agent" => $this->clean($row["agent"])];
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    protected function activity($limit)
    {
        $web = ["upload" => "Uploaded", "download" => "Downloaded", "downloadzip" => "Downloaded as ZIP", "trash" => "Moved to trash",
            "delete" => "Deleted for good", "rename" => "Renamed", "mkdir" => "Created folder", "mkfile" => "Created file",
            "restore" => "Restored from trash", "emptytrash" => "Emptied the trash", "move" => "Moved", "copy" => "Copied",
            "edit" => "Edited", "save" => "Edited", "extract" => "Extracted archive", "compress" => "Made archive",
            "chmod" => "Changed permissions", "view" => "Opened", "open" => "Opened", "share" => "Made share link"];
        $smb = ["mkdirat" => "Created folder", "renameat" => "Renamed or moved", "unlinkat" => "Deleted",
            "pwrite" => "Uploaded or changed", "connect" => "Could not connect"];
        $out = []; $lastWrite = "";
        foreach (array_reverse($this->journal(["omv-filemanager", "smbd_audit"], 20000)) as $e) {
            $row = null;
            if ($e["tag"] === "omv-filemanager" && preg_match('/^\[(.*?)\] ([\w-]+): (.*)$/s', $e["m"], $x)) {
                $op = strtolower($x[2]);
                $row = ["user" => $x[1], "action" => $web[$op] ?? ucfirst($x[2]), "item" => $x[3], "via" => "Web", "ip" => ""];
            } elseif ($e["tag"] === "smbd_audit") {
                // user|address|machine|path|share|operation|result|file[|second file]
                $f = explode("|", $e["m"]);
                if (count($f) < 7) { continue; }
                $op = ($f[5] === "pwrite_recv" || $f[5] === "pwrite_send") ? "pwrite" : $f[5]; $file = $f[7] ?? "";
                if ($op === "pwrite") {
                    // one upload is many writes: keep one line per file
                    $k = $f[0] . "|" . $f[4] . "|" . $file;
                    if ($k === $lastWrite) { continue; }
                    $lastWrite = $k;
                } else { $lastWrite = ""; }
                if ($f[6] !== "ok" && $op !== "connect") { continue; }
                $rel = (strpos($file, $f[3]) === 0) ? substr($file, strlen($f[3])) : "/" . ltrim($file, "/");
                $item = $f[4] . ":" . ($rel === "" ? "/" : $rel);
                if (isset($f[8]) && $f[8] !== "") {
                    $to = (strpos($f[8], $f[3]) === 0) ? substr($f[8], strlen($f[3])) : "/" . ltrim($f[8], "/");
                    $item .= " -> " . $to;
                }
                $row = ["user" => $f[0], "action" => $smb[$op] ?? $op, "item" => $item, "via" => "Share", "ip" => $f[1]];
            }
            if ($row === null) { continue; }
            $out[] = ["time" => $e["t"], "user" => $this->clean($row["user"], 60), "action" => $row["action"],
                "item" => $this->clean($row["item"], 400), "via" => $row["via"], "ip" => $this->clean($row["ip"], 60),
                "host" => $row["ip"] !== "" ? $this->host($row["ip"]) : ""];
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    public function get($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $this->validateMethodParams($params, "rpc.oraclelogs.get");
        $limit = max(1, min(2000, intval($params["limit"] ?? 200)));
        $kind = strval($params["kind"]);
        $rows = ($kind === "access") ? $this->access($limit) : (($kind === "logins") ? $this->logins($limit) : $this->activity($limit));
        $this->saveHosts();
        return ["kind" => $kind, "now" => time(), "rows" => $rows];
    }
}
