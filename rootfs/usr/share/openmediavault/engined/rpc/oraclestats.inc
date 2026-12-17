<?php

/**
 * OracleStats - history of processor, memory, network and temperature
 * readings for the dashboard (added 2026-12-16, not part of openmediavault).
 * Read-only: it reads the file the recorder /usr/local/lib/oracle/stats-sample
 * writes once a minute and returns averages per time step.
 */

namespace Engined\Rpc;

require_once("openmediavault/functions.inc");

class OracleStats extends \OMV\Rpc\ServiceAbstract
{
    const FILE = "/run/oracle-stats/log.csv";

    public function getName()
    {
        return "OracleStats";
    }

    public function initialize()
    {
        $this->registerMethod("get");
    }

    public function get($params, $context)
    {
        $this->validateMethodContext($context, ["role" => OMV_ROLE_EVERYONE]);
        $this->validateMethodParams($params, "rpc.oraclestats.get");
        $range = intval($params["range"]);
        if (!in_array($range, [3600, 21600, 86400, 604800], true)) {
            $range = 3600;
        }
        $n = ($range === 3600) ? 60 : (($range === 604800) ? 168 : 144);
        $now = time();
        $from = $now - $range;
        $step = $range / $n;
        // column in the file => [name, divisor]
        $cols = [1 => ["cpu", 10], 2 => ["mem", 10], 3 => ["rx", 1],
            4 => ["tx", 1], 5 => ["soc", 10], 6 => ["disk", 1]];
        $sum = [];
        $cnt = [];
        foreach ($cols as $c => $d) {
            $sum[$c] = array_fill(0, $n, 0);
            $cnt[$c] = array_fill(0, $n, 0);
        }
        $last = null;
        if (is_readable(self::FILE)) {
            $fh = fopen(self::FILE, "r");
            while (($line = fgets($fh, 256)) !== false) {
                $f = explode(",", trim($line));
                if (count($f) < 7 || !ctype_digit($f[0])) {
                    continue;
                }
                $ts = intval($f[0]);
                if ($ts < $from || $ts > $now) {
                    continue;
                }
                $b = min($n - 1, intval(floor(($ts - $from) / $step)));
                foreach ($cols as $c => $d) {
                    if ($f[$c] !== "" && is_numeric($f[$c])) {
                        $sum[$c][$b] += floatval($f[$c]);
                        $cnt[$c][$b]++;
                    }
                }
                $last = $f;
            }
            fclose($fh);
        }
        $series = [];
        $latest = [];
        foreach ($cols as $c => $d) {
            $out = [];
            for ($i = 0; $i < $n; $i++) {
                $out[] = $cnt[$c][$i] ? round($sum[$c][$i] / $cnt[$c][$i] / $d[1], 1) : null;
            }
            $series[$d[0]] = $out;
            $latest[$d[0]] = ($last !== null && $last[$c] !== "" && is_numeric($last[$c]))
                ? round(floatval($last[$c]) / $d[1], 1) : null;
        }
        return ["from" => $from, "to" => $now, "step" => $step,
            "series" => $series, "latest" => $latest,
            "latesttime" => ($last !== null) ? intval($last[0]) : 0];
    }
}
