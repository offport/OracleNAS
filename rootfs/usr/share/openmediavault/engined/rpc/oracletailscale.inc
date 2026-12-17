<?php

/**
 * OracleTailscale - settings and status of Tailscale on this NAS, for the
 * "Tailscale" page under Services (added 2026-12-16, not part of
 * openmediavault).
 *
 * Administrators only. The settings are kept in /etc/oracle/tailscale.json.
 * Saving them runs the tailscale command with fixed arguments (no user text
 * reaches a shell un-escaped) and rewrites one nftables table that decides
 * which services answer on the Tailscale interface.
 */

namespace Engined\Rpc;

require_once("openmediavault/functions.inc");

class OracleTailscale extends \OMV\Rpc\ServiceAbstract
{
    const FILE = "/etc/oracle/tailscale.json";
    const NFT = "/etc/oracle/tailscale.nft";
    const DEFAULTS = [
        "enable" => false, "hostname" => "oracle", "acceptdns" => false,
        "acceptroutes" => false, "exitnode" => false, "ssh" => false,
        "allowweb" => true, "allowsmb" => true, "allowssh" => false,
        "trustedcert" => true
    ];

    public function getName()
    {
        return "OracleTailscale";
    }

    public function initialize()
    {
        $this->registerMethod("getSettings");
        $this->registerMethod("setSettings");
        $this->registerMethod("logout");
    }

    private function run(array $args, $timeout = 20)
    {
        $cmd = "timeout " . intval($timeout);
        foreach ($args as $a) {
            $cmd .= " " . escapeshellarg($a);
        }
        $out = [];
        $rc = 0;
        exec($cmd . " 2>&1", $out, $rc);
        return [$rc, implode("\n", $out)];
    }

    private function load()
    {
        $s = self::DEFAULTS;
        if (is_readable(self::FILE)) {
            $j = json_decode(file_get_contents(self::FILE), true);
            if (is_array($j)) {
                foreach ($s as $k => $v) {
                    if (array_key_exists($k, $j) && gettype($j[$k]) === gettype($v)) {
                        $s[$k] = $j[$k];
                    }
                }
            }
        }
        return $s;
    }

    private function status()
    {
        $st = ["state" => "Not installed", "ip" => "", "dnsname" => "", "weburl" => "",
            "authurl" => "", "version" => ""];
        if (!is_executable("/usr/bin/tailscale")) {
            return $st;
        }
        [$rc, $out] = $this->run(["tailscale", "status", "--json"], 8);
        $j = json_decode($out, true);
        if (!is_array($j)) {
            $st["state"] = "The Tailscale service is not answering";
            return $st;
        }
        $names = ["Running" => "Connected", "NeedsLogin" => "Waiting for you to sign in",
            "Stopped" => "Switched off", "Starting" => "Starting",
            "NoState" => "Starting", "NeedsMachineAuth" => "Waiting for approval in the Tailscale admin console"];
        $bs = strval($j["BackendState"] ?? "");
        $st["state"] = $names[$bs] ?? $bs;
        $st["version"] = strval($j["Version"] ?? "");
        $st["authurl"] = strval($j["AuthURL"] ?? "");
        $ips = $j["TailscaleIPs"] ?? ($j["Self"]["TailscaleIPs"] ?? []);
        if (is_array($ips) && count($ips)) {
            $st["ip"] = strval($ips[0]);
        }
        $st["dnsname"] = rtrim(strval($j["Self"]["DNSName"] ?? ""), ".");
        if ($bs === "Running" && $st["dnsname"] !== "") {
            [$rc, $sv] = $this->run(["tailscale", "serve", "status", "--json"], 8);
            $svj = json_decode($sv, true);
            if (is_array($svj) && !empty($svj["TCP"]["443"]["HTTPS"])) {
                $st["weburl"] = "https://" . $st["dnsname"] . "/";
            }
        }
        if ($bs !== "Running") {
            // an address from an earlier sign-in is not reachable now
            $st["ip"] = ($bs === "Stopped") ? $st["ip"] : "";
        }
        return $st;
    }

    /** The services that answer on the Tailscale interface. Everything else is dropped there. */
    private function firewall(array $s)
    {
        $ports = [];
        if ($s["allowweb"]) {
            $ports[] = "80";
            $ports[] = "443";
        }
        if ($s["allowsmb"]) {
            $ports[] = "445";
        }
        if ($s["allowssh"] || $s["ssh"]) {
            $ports[] = "22";
        }
        $rule = count($ports) ? "        iifname \"tailscale0\" tcp dport { " .
            implode(", ", $ports) . " } accept\n" : "";
        $text = "# Written by the Tailscale page of the NAS. Do not edit: saving the page rewrites it.\n" .
            "table inet oracle_ts\nflush table inet oracle_ts\n" .
            "table inet oracle_ts {\n    chain input {\n" .
            "        type filter hook input priority -5; policy accept;\n" .
            "        iifname != \"tailscale0\" accept\n" .
            "        ct state established,related accept\n" .
            "        ip protocol icmp accept\n        ip6 nexthdr icmpv6 accept\n" .
            $rule . "        drop\n    }\n}\n";
        if (!is_dir(dirname(self::NFT))) {
            mkdir(dirname(self::NFT), 0755, true);
        }
        file_put_contents(self::NFT . ".new", $text);
        [$rc, $out] = $this->run(["nft", "-c", "-f", self::NFT . ".new"], 10);
        if ($rc !== 0) {
            unlink(self::NFT . ".new");
            throw new \OMV\Exception("The firewall rules were refused: %s", $out);
        }
        rename(self::NFT . ".new", self::NFT);
        chmod(self::NFT, 0644);
        [$rc, $out] = $this->run(["nft", "-f", self::NFT], 10);
        if ($rc !== 0) {
            throw new \OMV\Exception("The firewall rules could not be loaded: %s", $out);
        }
    }

    public function getSettings($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        return array_merge($this->load(), $this->status());
    }

    public function setSettings($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $this->validateMethodParams($params, "rpc.oracletailscale.setsettings");
        if (!is_executable("/usr/bin/tailscale")) {
            throw new \OMV\Exception("Tailscale is not installed on this NAS.");
        }
        $s = self::DEFAULTS;
        foreach ($s as $k => $v) {
            if (array_key_exists($k, $params)) {
                $s[$k] = is_bool($v) ? boolval($params[$k]) : strval($params[$k]);
            }
        }
        if (!preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $s["hostname"])) {
            throw new \OMV\Exception("The name may hold small letters, digits and hyphens only.");
        }
        if (!is_dir(dirname(self::FILE))) {
            mkdir(dirname(self::FILE), 0755, true);
        }
        file_put_contents(self::FILE, json_encode($s, JSON_PRETTY_PRINT) . "\n");
        chmod(self::FILE, 0644);
        $this->firewall($s);
        $flag = function ($name, $on) {
            return "--" . $name . "=" . ($on ? "true" : "false");
        };
        if ($s["enable"]) {
            $this->run(["systemctl", "enable", "--now", "tailscaled"], 30);
        }
        // "set" changes the options without touching a sign-in in progress.
        $this->run(["tailscale", "set",
            "--hostname=" . $s["hostname"],
            $flag("accept-dns", $s["acceptdns"]),
            $flag("accept-routes", $s["acceptroutes"]),
            $flag("advertise-exit-node", $s["exitnode"]),
            $flag("ssh", $s["ssh"])], 15);
        if ($s["enable"]) {
            $now = $this->status();
            // While a sign-in address is waiting for the owner, leave it
            // alone: running "up" again would replace it with a new one and
            // the address already opened would no longer count.
            if (!($now["state"] === "Waiting for you to sign in" && $now["authurl"] !== "")) {
                // "up" waits for a sign-in when there is none yet: give it
                // a few seconds, the page then shows the sign-in address.
                $this->run(["tailscale", "up"], 8);
            }
        } else {
            $this->run(["tailscale", "down"], 15);
        }
        // Trusted certificate: Tailscale answers on the Tailscale name with
        // a certificate it obtains and renews itself (Let's Encrypt), and
        // hands the request to the web interface on this NAS. It answers
        // inside Tailscale, ahead of the firewall table above, so it is
        // switched off whenever the web interface must not answer there.
        if ($s["enable"] && $s["allowweb"] && $s["trustedcert"]) {
            $this->run(["tailscale", "serve", "--bg", "--https=443",
                "https+insecure://127.0.0.1:443"], 30);
        } else {
            $this->run(["tailscale", "serve", "--https=443", "off"], 15);
        }
        return array_merge($s, $this->status());
    }

    /** Sign this NAS out of the Tailscale account and switch it off. */
    public function logout($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_ADMINISTRATOR]);
        $s = $this->load();
        $s["enable"] = false;
        file_put_contents(self::FILE, json_encode($s, JSON_PRETTY_PRINT) . "\n");
        $this->run(["tailscale", "serve", "--https=443", "off"], 15);
        [$rc, $out] = $this->run(["tailscale", "logout"], 20);
        return array_merge($s, $this->status());
    }
}
