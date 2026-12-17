<?php

/**
 * OracleStatus - the dashboard's services, connections, storage and security
 * panels (added 2026-12-17, not part of openmediavault). Administrators only,
 * read-only: it changes nothing on the NAS.
 *   live      running services with what each one is doing, and who is connected now
 *   storage   size of each shared folder and the volume's use over time
 *             (read from the file /usr/local/lib/oracle/storage-sample writes once an hour)
 *   security  failed sign-ins, locked accounts, certificate, firewall and access settings
 */

namespace Engined\Rpc;

require_once("openmediavault/functions.inc");
require_once(__DIR__ . "/oraclelogs.inc");

class OracleStatus extends OracleLogs
{
    const STORAGE = "/var/lib/oracle/storage.jsonl";
    const SVCLOG = "/run/oracle-stats/svc.log";
    const STATS = "/run/oracle-stats/log.csv";
    const SESSIONS = "/run/openmediavault/sessions";
    const TSCONF = "/etc/oracle/tailscale.json";
    private $tsJson = null;
    private $zone = null;

    public function getName()
    {
        return "OracleStatus";
    }

    public function initialize()
    {
        $this->registerMethod("live");
        $this->registerMethod("storage");
        $this->registerMethod("security");
    }

    private function run($cmd, $timeout = 8)
    {
        $out = [];
        exec("timeout " . intval($timeout) . " " . $cmd . " 2>/dev/null", $out);
        return $out;
    }

    private function zone()
    {
        if ($this->zone === null) {
            $name = trim(strval(@file_get_contents("/etc/timezone")));
            try {
                $this->zone = new \DateTimeZone($name !== "" ? $name : date_default_timezone_get());
            } catch (\Exception $e) {
                $this->zone = new \DateTimeZone("UTC");
            }
        }
        return $this->zone;
    }

    /** A time of day as this NAS counts it, whatever zone the service itself runs in. */
    private function local($format, $ts)
    {
        $d = new \DateTime("@" . intval($ts));
        $d->setTimezone($this->zone());
        return $d->format($format);
    }

    /** smbstatus writes local times with a wrong zone offset: read the clock part as local time. */
    private function smbTime($s)
    {
        if (!preg_match('/^(\d{4}-\d\d-\d\d)T(\d\d:\d\d:\d\d)/', strval($s), $x)) {
            return 0;
        }
        try {
            return (new \DateTime($x[1] . " " . $x[2], $this->zone()))->getTimestamp();
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function tailscale()
    {
        if ($this->tsJson === null) {
            $j = json_decode(implode("\n", $this->run("tailscale status --json", 6)), true);
            $this->tsJson = is_array($j) ? $j : [];
            // the same list names addresses in the other tables
            $this->tsPeers = [];
            $all = array_values(is_array($this->tsJson["Peer"] ?? null) ? $this->tsJson["Peer"] : []);
            if (isset($this->tsJson["Self"])) { $all[] = $this->tsJson["Self"]; }
            foreach ($all as $p) {
                foreach (($p["TailscaleIPs"] ?? []) as $a) {
                    $this->tsPeers[$a] = $this->tsName($p);
                }
            }
        }
        return $this->tsJson;
    }

    /** A device's own name; phones often report "localhost", then the name Tailscale gave it. */
    private function tsName($p)
    {
        $name = strval($p["HostName"] ?? "");
        if ($name === "" || strtolower($name) === "localhost") {
            $name = explode(".", strval($p["DNSName"] ?? ""))[0];
        }
        return $name;
    }

    /** A network name as a person would say it: an iPhone is listed as "iPhone.ts.net\032lan". */
    private function tidyName($name)
    {
        $name = preg_split('/\s+/', trim(preg_replace('/\\\\\\d{3}/', " ", strval($name))))[0];
        return preg_replace('/\.(ts\.net|local|lan)$/i', "", $name);
    }

    protected function host($ip)
    {
        return $this->tidyName(parent::host($ip));
    }

    private function tsSettings()
    {
        $j = json_decode(strval(@file_get_contents(self::TSCONF)), true);
        return is_array($j) ? $j : [];
    }

    /** Devices connected to a file share right now. */
    private function shareSessions()
    {
        $j = json_decode(implode("\n", $this->run("smbstatus --json")), true);
        $rows = [];
        if (!is_array($j)) {
            return $rows;
        }
        $tcons = is_array($j["tcons"] ?? null) ? $j["tcons"] : [];
        $files = is_array($j["open_files"] ?? null) ? $j["open_files"] : [];
        foreach ((is_array($j["sessions"] ?? null) ? $j["sessions"] : []) as $s) {
            if (!is_array($s)) { continue; }
            $sid = strval($s["session_id"] ?? "");
            $pid = strval($s["server_id"]["pid"] ?? "");
            $ip = "";
            if (preg_match('/^ipv[46]:(.+):\d+$/', strval($s["hostname"] ?? ""), $x)) { $ip = trim($x[1], "[]"); }
            $shares = [];
            $since = 0;
            foreach ($tcons as $t) {
                if (!is_array($t) || strval($t["session_id"] ?? "") !== $sid) { continue; }
                $name = strval($t["service"] ?? "");
                if ($name === "" || $name === "IPC$") { continue; }
                if (!in_array($name, $shares, true)) { $shares[] = $this->clean($name, 60); }
                $ts = $this->smbTime($t["connected_at"] ?? "");
                if ($ts && (!$since || $ts < $since)) { $since = $ts; }
            }
            if (!$since) { $since = $this->smbTime($s["creation_time"] ?? ""); }
            $open = 0;
            foreach ($files as $f) {
                foreach ((is_array($f["opens"] ?? null) ? $f["opens"] : []) as $o) {
                    if ($pid !== "" && strval($o["server_id"]["pid"] ?? "") === $pid) { $open++; }
                }
            }
            $user = strval($s["username"] ?? "");
            $machine = $this->tidyName($s["remote_machine"] ?? "");
            $cipher = strval($s["encryption"]["cipher"] ?? "");
            $rows[] = ["user" => ($user === "nobody" || $user === "") ? "guest" : $this->clean($user, 60),
                "device" => ($machine === $ip) ? "" : $this->clean($machine, 60), "ip" => $this->clean($ip, 60),
                "host" => $this->host($ip), "via" => $ip !== "" ? $this->via($ip) : "", "shares" => $shares,
                "since" => $since, "files" => $open, "encrypted" => ($cipher !== "" && $cipher !== "-"),
                "dialect" => $this->clean(str_replace("_", ".", preg_replace('/^SMB/', "SMB ", strval($s["session_dialect"] ?? ""))), 20)];
        }
        usort($rows, function ($a, $b) { return $b["since"] - $a["since"]; });
        return $rows;
    }

    /** People signed in to the web interface: the sign-ins the web server still holds as valid. */
    private function webSessions($now)
    {
        $minutes = 60;
        try {
            $minutes = intval(\OMV\Config\Database::getInstance()->get("conf.webadmin")->get("timeout"));
        } catch (\Exception $e) {
        }
        $oldest = $now - ($minutes > 0 ? $minutes * 60 : 86400);
        $seen = [];
        foreach ((glob(self::SESSIONS . "/sess_*") ?: []) as $file) {
            if (@filesize($file) < 150 || @filemtime($file) < $oldest - 60) { continue; }
            $s = strval(@file_get_contents($file));
            if (strpos($s, "authenticated|b:1;") === false) { continue; }
            if (!preg_match('/lastaccess\|i:(\d+);/', $s, $la) || intval($la[1]) < $oldest) { continue; }
            $get = function ($k) use ($s) { return preg_match('/(?:^|;)' . $k . '\|s:\d+:"(.*?)";(?:\w+\||$)/s', $s, $x) ? $x[1] : ""; };
            $user = $get("username");
            $ip = preg_replace('/^::ffff:/', "", $get("ipaddress"));
            $ua = $get("useragent");
            $key = $user . "|" . $ip . "|" . $ua;
            $last = intval($la[1]);
            if (isset($seen[$key]) && $seen[$key]["last"] >= $last) { continue; }
            $seen[$key] = ["user" => $this->clean($user, 60), "role" => preg_match('/role\|i:1;/', $s) ? "administrator" : "user",
                "ip" => $this->clean($ip, 60), "host" => $this->host($ip), "via" => $ip !== "" ? $this->via($ip) : "",
                "device" => $this->device($ua), "last" => $last];
        }
        $rows = array_values($seen);
        usort($rows, function ($a, $b) { return $b["last"] - $a["last"]; });
        return $rows;
    }

    private function sshSessions()
    {
        $rows = [];
        foreach ($this->run("who") as $line) {
            if (!preg_match('/^(\S+)\s+(\S+)\s+(\d{4}-\d\d-\d\d \d\d:\d\d)(?:\s+\((.*?)\))?/', $line, $x)) { continue; }
            $ip = strval($x[4] ?? "");
            $ts = 0;
            try { $ts = (new \DateTime($x[3], $this->zone()))->getTimestamp(); } catch (\Exception $e) { }
            $known = filter_var($ip, FILTER_VALIDATE_IP) !== false;
            $rows[] = ["user" => $this->clean($x[1], 60), "line" => $this->clean($x[2], 20), "ip" => $this->clean($ip, 60),
                "host" => $known ? $this->host($ip) : "", "via" => $known ? $this->via($ip) : ($ip === "" ? "Console" : ""), "since" => $ts];
        }
        return $rows;
    }

    private function tailscaleDevices()
    {
        $os = ["windows" => "Windows", "macOS" => "Mac", "iOS" => "iPhone or iPad", "android" => "Android", "linux" => "Linux", "tvOS" => "Apple TV"];
        $rows = [];
        $j = $this->tailscale();
        foreach ((is_array($j["Peer"] ?? null) ? $j["Peer"] : []) as $p) {
            if (!is_array($p)) { continue; }
            $seen = strtotime(strval($p["LastSeen"] ?? ""));
            $online = !empty($p["Online"]);
            $rows[] = ["name" => $this->clean($this->tsName($p), 60), "os" => $os[strval($p["OS"] ?? "")] ?? $this->clean($p["OS"] ?? "", 20),
                "ip" => $this->clean(($p["TailscaleIPs"] ?? [""])[0], 60), "online" => $online,
                "active" => !empty($p["Active"]), "direct" => strval($p["CurAddr"] ?? "") !== "",
                "seen" => ($seen && $seen > 86400) ? $seen : 0];
        }
        usort($rows, function ($a, $b) {
            if ($a["online"] !== $b["online"]) { return $a["online"] ? -1 : 1; }
            return ($b["seen"] - $a["seen"]) ?: strcmp($a["name"], $b["name"]);
        });
        return $rows;
    }

    /** Requests the web server answered in the last hour, its own health checks left out. */
    private function requestsLastHour($now)
    {
        if (!is_readable(self::ACCESS)) { return null; }
        $size = filesize(self::ACCESS);
        $fh = fopen(self::ACCESS, "r");
        $chunk = 600000;
        if ($size > $chunk) { fseek($fh, $size - $chunk); fgets($fh); }
        $lines = [];
        while (($line = fgets($fh)) !== false) { $lines[] = $line; }
        fclose($fh);
        $n = 0;
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $f = explode("\t", $lines[$i]);
            if (count($f) < 8) { continue; }
            $t = strtotime($f[0]);
            if ($t === false) { continue; }
            if ($t < $now - 3600) { break; }
            if (strpos($f[7], "Monit/") !== 0) { $n++; }
        }
        return $n;
    }

    private function units(array $names)
    {
        $out = [];
        $cur = [];
        $props = "Id,LoadState,ActiveState,SubState,UnitFileState,ActiveEnterTimestampMonotonic,MemoryCurrent,NRestarts";
        $lines = $this->run("systemctl show -p " . $props . " " . implode(" ", array_map("escapeshellarg", $names)));
        $lines[] = "";
        foreach ($lines as $line) {
            if (trim($line) === "") {
                if (isset($cur["Id"])) { $out[preg_replace('/\.service$/', "", $cur["Id"])] = $cur; }
                $cur = [];
                continue;
            }
            $kv = explode("=", $line, 2);
            if (count($kv) === 2) { $cur[$kv[0]] = $kv[1]; }
        }
        return $out;
    }

    /** Per unit, the last day's states as the recorder noted them: [[time, [unit => letter]], ...]. */
    private function serviceLog($now)
    {
        $rows = [];
        if (!is_readable(self::SVCLOG)) { return $rows; }
        foreach (file(self::SVCLOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $f = explode(" ", $line);
            $t = intval($f[0]);
            if ($t < $now - 86400 || $t > $now) { continue; }
            $st = [];
            for ($i = 1; $i < count($f); $i++) {
                $kv = explode("=", $f[$i], 2);
                if (count($kv) === 2) { $st[$kv[0]] = $kv[1]; }
            }
            $rows[] = [$t, $st];
        }
        return $rows;
    }

    private function services($now, $context, array $shares, array $web, array $ssh, array $devices)
    {
        $fpm = array_map(function ($f) { return basename($f, ".service"); }, glob("/lib/systemd/system/php*-fpm.service") ?: []);
        $groups = [
            ["key" => "smb", "name" => "File sharing", "what" => "Shared folders for PCs, Macs and phones (SMB)", "units" => ["smbd"], "ports" => "139, 445"],
            ["key" => "web", "name" => "Web interface", "what" => "This interface and the File Explorer", "units" => array_merge(["nginx"], $fpm, ["openmediavault-engined"]), "ports" => "80, 443"],
            ["key" => "ts", "name" => "Tailscale", "what" => "Private access from outside the home", "units" => ["tailscaled"], "ports" => ""],
            ["key" => "ssh", "name" => "SSH", "what" => "Command line access for maintenance", "units" => ["ssh"], "ports" => "22"],
            ["key" => "time", "name" => "Clock", "what" => "Keeps the time right", "units" => ["chrony"], "ports" => ""],
            ["key" => "find", "name" => "Network discovery", "what" => "Shows this NAS in Finder and in Windows Network", "units" => ["avahi-daemon", "wsdd-server"], "ports" => ""],
            ["key" => "docker", "name" => "Containers", "what" => "Docker, for add-on apps", "units" => ["docker", "containerd"], "ports" => ""],
            ["key" => "watch", "name" => "Health watch", "what" => "Checks the main parts and restarts one that stops answering", "units" => ["monit"], "ports" => ""],
            ["key" => "rec", "name" => "History recorder", "what" => "Takes the readings behind the charts on this page", "units" => ["oracle-stats.timer", "oracle-storage.timer"], "ports" => ""],
        ];
        $all = [];
        foreach ($groups as $g) { $all = array_merge($all, $g["units"]); }
        $info = $this->units($all);
        $up = floatval(explode(" ", strval(@file_get_contents("/proc/uptime")))[0]);
        $log = $this->serviceLog($now);
        $ts = $this->tailscale();
        $tsSet = $this->tsSettings();
        $out = [];
        foreach ($groups as $g) {
            $found = [];
            foreach ($g["units"] as $u) {
                $i = $info[$u] ?? null;
                if ($i !== null && ($i["LoadState"] ?? "") === "loaded") { $found[$u] = $i; }
            }
            if (!count($found)) { continue; }
            $active = 0; $wanted = 0; $failed = 0; $mem = 0; $restarts = 0; $since = 0; $stopped = [];
            foreach ($found as $u => $i) {
                $on = ($i["ActiveState"] ?? "") === "active";
                $want = in_array($i["UnitFileState"] ?? "", ["enabled", "enabled-runtime", "static", "generated", "alias", "indirect"], true);
                if ($on) { $active++; } else { $stopped[] = $u; }
                if ($want) { $wanted++; }
                if (($i["ActiveState"] ?? "") === "failed") { $failed++; }
                if ($on && ctype_digit(strval($i["MemoryCurrent"] ?? ""))) { $mem += intval($i["MemoryCurrent"]); }
                if (ctype_digit(strval($i["NRestarts"] ?? ""))) { $restarts += intval($i["NRestarts"]); }
                $mono = floatval($i["ActiveEnterTimestampMonotonic"] ?? 0) / 1000000;
                if ($on && $mono > 0) { $since = max($since, intval($now - ($up - $mono))); }
            }
            $state = ($active === count($found)) ? "running" : (($failed || $wanted) ? "down" : "off");
            if ($state === "off") { continue; }
            $detail = "";
            switch ($g["key"]) {
                case "smb":
                    $open = 0;
                    foreach ($shares as $r) { $open += $r["files"]; }
                    $n = 0;
                    try {
                        foreach (\OMV\Config\Database::getInstance()->get("conf.service.smb.share") as $o) { if ($o->get("enable")) { $n++; } }
                    } catch (\Exception $e) { }
                    $detail = count($shares) . (count($shares) === 1 ? " device" : " devices") . " connected  ·  " . $open . ($open === 1 ? " file" : " files") . " open  ·  " . $n . ($n === 1 ? " share" : " shares");
                    break;
                case "web":
                    $r = $this->requestsLastHour($now);
                    $detail = count($web) . " signed in" . ($r === null ? "" : "  ·  " . $r . ($r === 1 ? " request" : " requests") . " in the last hour");
                    break;
                case "ts":
                    $on = 0;
                    foreach ($devices as $d) { if ($d["online"]) { $on++; } }
                    $state2 = strval($ts["BackendState"] ?? "");
                    $detail = ($state2 === "Running" ? "Signed in" : ($state2 === "" ? "No answer" : $this->clean($state2, 30))) . "  ·  " . $on . " of " . count($devices) . " devices online"
                        . (!empty($tsSet["trustedcert"]) ? "  ·  trusted certificate on" : "");
                    if ($state === "running" && $state2 !== "Running") { $state = "down"; }
                    break;
                case "ssh":
                    $pw = "";
                    foreach ($this->run("sshd -T") as $l) { if (stripos($l, "passwordauthentication ") === 0) { $pw = trim(substr($l, 23)); } }
                    $detail = count($ssh) . (count($ssh) === 1 ? " open session" : " open sessions") . ($pw === "" ? "" : "  ·  password sign-in " . ($pw === "yes" ? "allowed" : "off"));
                    break;
                case "time":
                    $f = explode(",", strval($this->run("chronyc -c tracking", 4)[0] ?? ""));
                    if (count($f) >= 14) {
                        $ms = abs(floatval($f[4])) * 1000;
                        $detail = ($f[13] === "Normal" && $f[1] !== "") ? "In step with " . $this->clean($f[1], 40) . "  ·  off by " . ($ms < 10 ? number_format($ms, 1) : number_format($ms, 0)) . " ms" : "Not in step with a time server yet";
                    }
                    break;
                case "find":
                    $detail = "Announced as " . gethostname() . ".local";
                    break;
                case "docker":
                    $c = $this->run("docker ps -a --format '{{.State}}'", 6);
                    $run = count(array_filter($c, function ($x) { return trim($x) === "running"; }));
                    $detail = count($c) ? $run . " of " . count($c) . " containers running" : "No containers set up";
                    break;
                case "watch":
                    $tot = 0; $ok = 0; $bad = [];
                    foreach ($this->run("monit summary -B", 5) as $l) {
                        if (!preg_match('/^\s*(\S.*?)\s{2,}(\S.*?)\s{2,}(System|Process|Filesystem|Program|File|Directory|Host|Network|Remote Host|Fifo)\s*$/', $l, $x)) { continue; }
                        $tot++;
                        if ($x[2] === "OK") { $ok++; } else { $bad[] = $this->clean($x[1], 30); }
                    }
                    $detail = $tot ? ($ok === $tot ? $tot . " checks, all fine" : ($tot - $ok) . " of " . $tot . " checks need a look: " . implode(", ", array_slice($bad, 0, 3))) : "";
                    break;
                case "rec":
                    $age = is_readable(self::STATS) ? $now - filemtime(self::STATS) : null;
                    $sage = is_readable(self::STORAGE) ? $now - filemtime(self::STORAGE) : null;
                    $detail = ($age === null ? "No reading yet" : "Last reading " . ($age < 90 ? $age . " s ago" : intval($age / 60) . " min ago"))
                        . ($sage === null ? "" : "  ·  storage measured " . ($sage < 5400 ? intval($sage / 60) . " min ago" : intval($sage / 3600) . " h ago"));
                    if ($state === "running" && ($age === null || $age > 600)) { $state = "down"; }
                    break;
            }
            // the last 24 hours in 48 half-hour steps: u running, d not running at some reading, - no reading
            $slots = array_fill(0, 48, "-"); $samples = 0; $good = 0;
            foreach ($log as $row) {
                $known = 0; $okAll = true;
                foreach (array_keys($found) as $u) {
                    if (!isset($row[1][$u])) { continue; }
                    $known++;
                    if ($row[1][$u] !== "a") { $okAll = false; }
                }
                if (!$known) { continue; }
                $samples++;
                if ($okAll) { $good++; }
                $b = min(47, intval(floor(($row[0] - ($now - 86400)) / 1800)));
                if (!$okAll) { $slots[$b] = "d"; } elseif ($slots[$b] === "-") { $slots[$b] = "u"; }
            }
            $out[] = ["key" => $g["key"], "name" => $g["name"], "what" => $g["what"], "state" => $state, "detail" => $detail,
                "since" => $state === "running" ? $since : 0, "mem" => $mem, "ports" => $g["ports"], "restarts" => $restarts,
                "stopped" => $state === "down" ? array_values($stopped) : [],
                "strip" => implode("", $slots), "avail" => $samples ? round(100 * $good / $samples, 1) : null];
        }
        $off = [];
        try {
            $st = \OMV\Rpc\Rpc::call("Services", "getStatus", ["start" => 0, "limit" => -1], $context);
            foreach (($st["data"] ?? []) as $s) { if (empty($s["enabled"])) { $off[] = $this->clean($s["title"] ?? "", 40); } }
        } catch (\Exception $e) { }
        return [$out, $off];
    }

    /** Addresses and links of this NAS: the wired network, Tailscale, and how to reach it. */
    private function network()
    {
        $host = gethostname();
        $ifaces = [];
        $lan = "";
        $links = json_decode(implode("", $this->run("ip -j addr")), true);
        foreach ((is_array($links) ? $links : []) as $l) {
            $name = strval($l["ifname"] ?? "");
            if ($name === "" || $name === "lo" || preg_match('/^(docker|br-|veth|podman|dummy|tailscale|virbr|cni)/', $name)) { continue; }
            $v4 = []; $v6 = []; $dhcp = false;
            foreach (($l["addr_info"] ?? []) as $a) {
                if (($a["family"] ?? "") === "inet") {
                    $v4[] = $this->clean($a["local"] ?? "", 60) . "/" . intval($a["prefixlen"] ?? 0);
                    if (!empty($a["dynamic"])) { $dhcp = true; }
                    if ($lan === "") { $lan = strval($a["local"] ?? ""); }
                } elseif (($a["family"] ?? "") === "inet6") {
                    $v6[] = $this->clean($a["local"] ?? "", 60) . (($a["scope"] ?? "") === "link" ? " (this network only)" : "");
                }
            }
            $speed = intval(trim(strval(@file_get_contents("/sys/class/net/" . $name . "/speed"))));
            $duplex = trim(strval(@file_get_contents("/sys/class/net/" . $name . "/duplex")));
            $ifaces[] = ["name" => $this->clean($name, 20), "up" => in_array($l["operstate"] ?? "", ["UP", "UNKNOWN"], true) && count($v4) + count($v6) > 0,
                "mac" => $this->clean($l["address"] ?? "", 20), "mtu" => intval($l["mtu"] ?? 0), "v4" => $v4, "v6" => $v6, "dhcp" => $dhcp,
                "speed" => $speed > 0 ? $speed : 0, "duplex" => $this->clean($duplex, 10),
                "rx" => intval(trim(strval(@file_get_contents("/sys/class/net/" . $name . "/statistics/rx_bytes")))),
                "tx" => intval(trim(strval(@file_get_contents("/sys/class/net/" . $name . "/statistics/tx_bytes"))))];
        }
        $gw = ""; $gwdev = "";
        $r = json_decode(implode("", $this->run("ip -j route show default")), true);
        if (is_array($r) && isset($r[0])) { $gw = $this->clean($r[0]["gateway"] ?? "", 60); $gwdev = $this->clean($r[0]["dev"] ?? "", 20); }
        $dns = []; $search = [];
        $conf = is_readable("/run/systemd/resolve/resolv.conf") ? "/run/systemd/resolve/resolv.conf" : "/etc/resolv.conf";
        foreach (explode("\n", strval(@file_get_contents($conf))) as $line) {
            if (preg_match('/^nameserver\s+(\S+)/', $line, $x)) { $dns[] = $this->clean($x[1], 60); }
            if (preg_match('/^search\s+(.+)$/', $line, $x)) { foreach (preg_split('/\s+/', trim($x[1])) as $d) { if ($d !== "." && $d !== "") { $search[] = $this->clean($d, 60); } } }
        }
        $j = $this->tailscale();
        $set = $this->tsSettings();
        $self = is_array($j["Self"] ?? null) ? $j["Self"] : [];
        $ts = null;
        if (count($self)) {
            $ip4 = ""; $ip6 = "";
            foreach (($self["TailscaleIPs"] ?? []) as $a) { if (strpos($a, ":") === false) { $ip4 = $a; } else { $ip6 = $a; } }
            $exp = strtotime(strval($self["KeyExpiry"] ?? ""));
            $ts = ["state" => $this->clean($j["BackendState"] ?? "", 30), "ip4" => $this->clean($ip4, 60), "ip6" => $this->clean($ip6, 60),
                "name" => $this->clean(rtrim(strval($self["DNSName"] ?? ""), "."), 120), "tailnet" => $this->clean($j["MagicDNSSuffix"] ?? "", 80),
                "relay" => $this->clean($self["Relay"] ?? "", 20), "expires" => ($exp && $exp > 86400) ? $exp : 0,
                "web" => !empty($set["allowweb"]), "smb" => !empty($set["allowsmb"]), "ssh" => !empty($set["allowssh"]), "cert" => !empty($set["trustedcert"])];
        }
        // ways to open this NAS
        $reach = [];
        if ($lan !== "") { $reach[] = ["where" => "At home, web", "value" => "https://" . $lan]; }
        $reach[] = ["where" => "At home, by name", "value" => "https://" . $host . ".local"];
        if ($lan !== "") { $reach[] = ["where" => "At home, shares", "value" => "\\\\" . $host . "  or  \\\\" . $lan . "  (Mac: smb://" . $host . ".local)"]; }
        if ($ts !== null && $ts["state"] === "Running") {
            if ($ts["web"] && $ts["name"] !== "") { $reach[] = ["where" => "Tailscale, web", "value" => "https://" . $ts["name"]]; }
            if ($ts["smb"] && $ts["ip4"] !== "") { $reach[] = ["where" => "Tailscale, shares", "value" => "\\\\" . $ts["ip4"] . "  (Mac: smb://" . $ts["ip4"] . ")"]; }
        }
        return ["host" => $host, "ifaces" => $ifaces, "gateway" => $gw, "gwdev" => $gwdev, "dns" => $dns, "search" => $search, "tailscale" => $ts, "reach" => $reach];
    }

    public function live($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $now = time();
        $this->tailscale();
        $shares = $this->shareSessions();
        $web = $this->webSessions($now);
        $ssh = $this->sshSessions();
        $devices = $this->tailscaleDevices();
        list($services, $off) = $this->services($now, $context, $shares, $web, $ssh, $devices);
        $this->saveHosts();
        return ["now" => $now, "services" => $services, "off" => $off,
            "network" => $this->network(),
            "connected" => ["shares" => $shares, "web" => $web, "ssh" => $ssh, "tailscale" => $devices]];
    }

    public function storage($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $this->validateMethodParams($params, "rpc.oraclestatus.storage");
        $range = intval($params["range"]);
        if (!in_array($range, [604800, 2592000, 7776000], true)) { $range = 604800; }
        $n = ($range === 604800) ? 84 : (($range === 2592000) ? 120 : 90);
        $now = time();
        $from = $now - $range;
        $step = $range / $n;
        $series = array_fill(0, $n, null);
        $first = null;
        $last = null;
        if (is_readable(self::STORAGE)) {
            foreach (file(self::STORAGE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $r = json_decode($line, true);
                if (!is_array($r) || !isset($r["t"], $r["used"])) { continue; }
                $last = $r;
                if ($r["t"] < $from || $r["t"] > $now) { continue; }
                if ($first === null) { $first = $r; }
                $series[min($n - 1, intval(floor(($r["t"] - $from) / $step)))] = $r["used"];
            }
        }
        $shares = [];
        if ($last !== null) {
            foreach ((is_array($last["shares"] ?? null) ? $last["shares"] : []) as $name => $v) {
                $was = ($first !== null && isset($first["shares"][$name])) ? intval($first["shares"][$name][0]) : null;
                $shares[] = ["name" => $this->clean($name, 80), "bytes" => intval($v[0]), "trash" => intval($v[1] ?? 0),
                    "grown" => $was === null ? null : intval($v[0]) - $was];
            }
            usort($shares, function ($a, $b) { return ($b["bytes"] <=> $a["bytes"]) ?: strcmp($a["name"], $b["name"]); });
        }
        return ["now" => $now, "from" => $from, "to" => $now, "step" => $step, "series" => ["used" => $series],
            "size" => $last["size"] ?? null, "used" => $last["used"] ?? null,
            "updated" => $last["t"] ?? 0, "measured" => $last["full"] ?? 0,
            "since" => $first["t"] ?? 0, "grown" => ($first !== null && $last !== null) ? $last["used"] - $first["used"] : null,
            "shares" => $shares];
    }

    public function security($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $now = time();
        $this->tailscale();
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $k = $this->local("Y-m-d", $now - $i * 86400);
            $days[$k] = ["day" => $k, "label" => $i === 0 ? "Today" : $this->local("D", $now - $i * 86400), "failed" => 0, "ok" => 0];
        }
        $fail24 = 0; $fail7 = 0; $ok24 = 0; $lastOk = null; $src = [];
        foreach ($this->logins(40000, "-8days", 40000) as $r) {
            $k = $this->local("Y-m-d", $r["time"]);
            if (!isset($days[$k])) { continue; }
            if ($r["event"] === "Failed login") {
                $days[$k]["failed"]++; $fail7++;
                if ($r["time"] >= $now - 86400) { $fail24++; }
                $ip = $r["ip"];
                if (!isset($src[$ip])) {
                    $src[$ip] = ["ip" => $ip, "host" => $r["host"], "via" => $r["via"], "tries" => 0, "last" => $r["time"], "users" => [], "services" => []];
                }
                $src[$ip]["tries"]++;
                if ($r["user"] !== "" && count($src[$ip]["users"]) < 4 && !in_array($r["user"], $src[$ip]["users"], true)) { $src[$ip]["users"][] = $r["user"]; }
                $svc = preg_replace('/ \(.*$/', "", $r["service"]);
                if (!in_array($svc, $src[$ip]["services"], true)) { $src[$ip]["services"][] = $svc; }
            } elseif ($r["event"] === "Logged in") {
                $days[$k]["ok"]++;
                if ($r["time"] >= $now - 86400) { $ok24++; }
                if ($lastOk === null) { $lastOk = $r; }
            }
        }
        $sources = array_values($src);
        usort($sources, function ($a, $b) { return ($b["tries"] - $a["tries"]) ?: ($b["last"] - $a["last"]); });
        $sources = array_slice($sources, 0, 20);

        $checks = [];
        $checks[] = ["key" => "failed", "label" => "Failed sign-ins", "state" => $fail24 >= 10 ? "bad" : ($fail24 > 0 ? "warn" : "ok"),
            "value" => $fail24 . " in the last 24 h", "note" => $fail7 . " in the last 7 days  ·  " . $ok24 . " successful in the last 24 h"];

        // accounts the web sign-in has locked after wrong passwords
        $deny = 3; $unlock = 600;
        $pam = strval(@file_get_contents("/etc/pam.d/openmediavault-common-auth"));
        if (preg_match('/pam_faillock\.so[^\n]*\bdeny=(\d+)/', $pam, $x)) { $deny = intval($x[1]); }
        if (preg_match('/pam_faillock\.so[^\n]*\bunlock_time=(\d+)/', $pam, $x)) { $unlock = intval($x[1]); }
        $fl = []; $u = null;
        foreach ($this->run("faillock") as $line) {
            if (preg_match('/^(\S+):$/', $line, $x)) { $u = $x[1]; $fl[$u] = []; }
            elseif ($u !== null && preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\s.*\sV\s*$/', $line, $x)) {
                try { $fl[$u][] = (new \DateTime($x[1], $this->zone()))->getTimestamp(); } catch (\Exception $e) { }
            }
        }
        $locked = []; $counting = [];
        foreach ($fl as $name => $times) {
            if (!count($times)) { continue; }
            $newest = max($times);
            if (count($times) >= $deny && ($unlock === 0 || $newest + $unlock > $now)) {
                $locked[] = $this->clean($name, 40) . ($unlock === 0 ? "" : " (until " . $this->local("H:i", $newest + $unlock) . ")");
            } else { $counting[] = $this->clean($name, 40) . " " . count($times) . "/" . $deny; }
        }
        $rule = "Locks after " . $deny . " wrong passwords" . ($unlock ? " for " . intval($unlock / 60) . " min" : " until unlocked by hand");
        $checks[] = ["key" => "locked", "label" => "Locked accounts", "state" => count($locked) ? "bad" : "ok",
            "value" => count($locked) ? implode(", ", $locked) : "None",
            "note" => $rule . (count($counting) ? "  ·  wrong tries counted: " . implode(", ", $counting) : "")];

        if ($lastOk !== null) {
            $checks[] = ["key" => "last", "label" => "Last sign-in", "state" => "info",
                "value" => $lastOk["user"] . ", " . $lastOk["service"],
                "note" => trim(($lastOk["host"] !== "" ? $lastOk["host"] : $lastOk["ip"]) . "  ·  " . $lastOk["via"]), "time" => $lastOk["time"]];
        }

        // certificate of the web interface
        $site = strval(@file_get_contents("/etc/nginx/sites-available/openmediavault-webgui"));
        $ts = $this->tsSettings();
        if (preg_match('/^\s*ssl_certificate\s+(\S+);/m', $site, $x) && is_readable($x[1]) && function_exists("openssl_x509_parse")) {
            $c = @openssl_x509_parse(strval(file_get_contents($x[1])));
            $end = is_array($c) ? intval($c["validTo_time_t"] ?? 0) : 0;
            if ($end) {
                $left = intval(floor(($end - $now) / 86400));
                $checks[] = ["key" => "cert", "label" => "Web certificate", "state" => $left < 7 ? "bad" : ($left < 30 ? "warn" : "ok"),
                    "value" => $left < 0 ? "Expired " . (-$left) . " days ago" : "Valid for " . $left . " more days",
                    "note" => "Until " . $this->local("j M Y", $end) . ", made on this NAS"
                        . (!empty($ts["trustedcert"]) ? "  ·  the Tailscale address has its own, renewed by Tailscale" : "")];
            }
        } elseif ($site !== "" && strpos($site, "ssl_certificate") === false) {
            $checks[] = ["key" => "cert", "label" => "Web certificate", "state" => "bad", "value" => "None: the interface is not encrypted", "note" => ""];
        }

        // firewall, as it is loaded right now
        $rules = implode("\n", $this->run("nft list ruleset", 6));
        $drop = preg_match('/hook input[^\n]*policy drop/', $rules) === 1;
        $lan = ""; $tsPorts = "";
        foreach (explode("\n", $rules) as $l) {
            if (!preg_match('/tcp dport (?:\{ ?([^}]*?) ?\}|(\d+)) accept/', $l, $x)) { continue; }
            $ports = trim(($x[1] ?? "") !== "" ? $x[1] : ($x[2] ?? ""));
            if (strpos($l, "tailscale0") !== false) { if ($tsPorts === "") { $tsPorts = $ports; } }
            elseif (strpos($l, "iifname") === false && $lan === "") { $lan = $ports; }
        }
        $checks[] = ["key" => "firewall", "label" => "Firewall", "state" => $drop ? "ok" : "bad",
            "value" => $drop ? "On, closed except what is listed" : "Not blocking incoming connections",
            "note" => ($lan !== "" ? "Home network: ports " . $lan : "") . ($tsPorts !== "" ? "  ·  Tailscale: ports " . $tsPorts : "")];

        // from outside the home
        $inet = false;
        foreach ($sources as $s) { if ($s["via"] === "Internet") { $inet = true; } }
        $checks[] = ["key" => "outside", "label" => "Reach from outside", "state" => $inet ? "bad" : "ok",
            "value" => empty($ts["enable"]) ? "None" : "Through Tailscale only",
            "note" => $inet ? "A failed sign-in came from an internet address: this NAS can be reached from the internet"
                : (empty($ts["enable"]) ? "Home network only" : "Your own signed-in devices; nothing is open to the internet from this NAS")];

        // SSH
        $pw = ""; $root = "";
        foreach ($this->run("sshd -T") as $l) {
            if (stripos($l, "passwordauthentication ") === 0) { $pw = trim(substr($l, 23)); }
            if (stripos($l, "permitrootlogin ") === 0) { $root = trim(substr($l, 16)); }
        }
        if ($pw !== "") {
            $risky = ($pw === "yes" && $root === "yes");
            $checks[] = ["key" => "ssh", "label" => "SSH sign-in", "state" => $risky ? "warn" : "ok",
                "value" => $pw === "yes" ? "Password or key" : "Key only",
                "note" => $risky ? "root can sign in with a password; key only is safer" . (empty($ts["allowssh"]) ? "  ·  not reachable through Tailscale" : "")
                    : ($root === "yes" ? "root may sign in" : "root: " . $root)];
        }

        // shares open without a password
        $guest = [];
        try {
            $db = \OMV\Config\Database::getInstance();
            foreach ($db->get("conf.service.smb.share") as $o) {
                if (!$o->get("enable") || $o->get("guest") === "no") { continue; }
                try { $guest[] = $this->clean($db->get("conf.system.sharedfolder", $o->get("sharedfolderref"))->get("name"), 60); } catch (\Exception $e) { }
            }
        } catch (\Exception $e) { }
        $checks[] = ["key" => "guest", "label" => "Shares without a password", "state" => "info",
            "value" => count($guest) ? implode(", ", $guest) : "None",
            "note" => count($guest) ? "Open to every device that can reach this NAS" : "Every share asks for an account"];

        $attention = 0;
        foreach ($checks as $c) { if ($c["state"] === "warn" || $c["state"] === "bad") { $attention++; } }
        $this->saveHosts();
        return ["now" => $now, "checks" => $checks, "attention" => $attention, "days" => array_values($days),
            "sources" => $sources, "failed24" => $fail24, "failed7" => $fail7];
    }
}
