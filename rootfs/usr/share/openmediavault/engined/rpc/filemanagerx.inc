<?php

/**
 * FileManagerX - add-on to the openmediavault-filemanager plugin.
 *
 * Issues single-use download tickets for fmx-get.php. A ticket names the
 * exact file (or the items of a ZIP download) the caller was authorised
 * for; the root helper `fmx-send` streams only what a ticket names, so
 * files never have to be staged in /tmp and can be sent with HTTP ranges.
 * Also measures folders for the Explorer's size column (dirSizes).
 *
 * Authorisation and path validation are delegated to the stock plugin
 * (FileManager.getLocation), so its settings and rules stay in force.
 */

namespace Engined\Rpc;

require_once("openmediavault/functions.inc");

class FileManagerX extends \OMV\Rpc\ServiceAbstract
{
    const TICKET_DIR = "/run/omv-fmx";
    const TICKET_TTL = 120;
    const MAX_ITEMS = 500;
    const SIZE_DIRS = 400;      // folders measured in one request
    const SIZE_SECONDS = 15;    // time one request may spend measuring

    public function getName()
    {
        return "FileManagerX";
    }

    public function initialize()
    {
        $this->registerMethod("openTicket");
        $this->registerMethod("dirSizes");
    }

    private function isAdmin($context)
    {
        return OMV_ROLE_ADMINISTRATOR === ($context['role'] &
            OMV_ROLE_ADMINISTRATOR);
    }

    /**
     * @return array [rootReal, relPath, absPath, shareName]
     */
    private function resolve($uuid, $token, $context)
    {
        // Throws unless the caller may read this shared folder and the
        // token is a valid path inside it.
        $location = \OMV\Rpc\Rpc::call("FileManager", "getLocation", [
            "uuid" => $uuid,
            "path" => $token
        ], $context);
        $rootPath = \OMV\Rpc\Rpc::call("ShareMgmt", "getPath", [
            "uuid" => $uuid
        ], $this->getAdminContext());
        $rootReal = realpath($rootPath);
        if (false === $rootReal) {
            throw new \OMV\Exception("The shared folder does not exist.");
        }
        $rel = trim(strval($location['location']), "/");
        $abs = ($rel === "") ? $rootReal : realpath($rootReal . "/" . $rel);
        if (false === $abs) {
            throw new \OMV\Exception("'%s' does not exist.", $rel);
        }
        $prefix = rtrim($rootReal, "/") . "/";
        if (($abs !== $rootReal) && (0 !== strpos($abs, $prefix))) {
            throw new \OMV\Exception(
                "The resolved path escapes the shared folder root.");
        }
        return [$rootReal, $rel, $abs, strval($location['sharename'])];
    }

    private function audit($context, $share, $rel)
    {
        try {
            $settings = \OMV\Config\Database::getInstance()->getAssoc(
                "conf.service.filemanager");
            if (!boolvalEx(array_value($settings, "auditlog", true))) {
                return;
            }
        } catch (\Exception $e) {
            // Log if the setting cannot be read.
        }
        $message = sprintf("[%s] download: %s:/%s", $context['username'],
            $share, $rel);
        $message = preg_replace('/[\x00-\x1f\x7f]/', "?", $message);
        openlog("omv-filemanager", LOG_PID, LOG_USER);
        syslog(LOG_NOTICE, $message);
        closelog();
    }

    private function writeTicket(array $ticket)
    {
        if (!is_dir(self::TICKET_DIR)) {
            @mkdir(self::TICKET_DIR, 0700);
        }
        @chown(self::TICKET_DIR, 0);
        @chmod(self::TICKET_DIR, 0700);
        if (is_link(self::TICKET_DIR) || !is_dir(self::TICKET_DIR)) {
            throw new \OMV\Exception("The ticket directory is not usable.");
        }
        foreach (new \DirectoryIterator(self::TICKET_DIR) as $item) {
            if (!$item->isDot() && ($item->getMTime() < (time() -
                self::TICKET_TTL))) {
                @unlink($item->getPathname());
            }
        }
        $id = bin2hex(random_bytes(16));
        $file = self::TICKET_DIR . "/" . $id . ".json";
        $old = umask(0077);
        $fh = @fopen($file, "x");
        umask($old);
        if (false === $fh) {
            throw new \OMV\Exception("Failed to create the download ticket.");
        }
        fwrite($fh, json_encode($ticket));
        fclose($fh);
        return $id;
    }

    /**
     * Authorise a download and create its ticket.
     * @param params uuid: shared folder, paths: comma separated path
     *   tokens, audit: write an audit log entry (default TRUE).
     * @return array ticket, mode (file|zip), name, and for files size,
     *   mtime and mime.
     */
    public function openTicket($params, $context)
    {
        $this->validateMethodContext($context, [
            "role" => OMV_ROLE_EVERYONE
        ]);
        $this->validateMethodParams($params, "rpc.filemanagerx.openticket");
        $tokens = array_values(array_filter(array_map("trim",
            explode(",", strval($params['paths']))), "strlen"));
        if (empty($tokens)) {
            throw new \OMV\Exception("No items selected.");
        }
        if (count($tokens) > self::MAX_ITEMS) {
            throw new \OMV\Exception("Too many items selected.");
        }
        $items = [];
        foreach ($tokens as $token) {
            $items[] = $this->resolve($params['uuid'], $token, $context);
        }
        $ticket = [
            "created" => time(),
            "uid" => 0,
            "gid" => 0,
            "user" => "root"
        ];
        if (!$this->isAdmin($context)) {
            // The helper sends the data as the calling user, so the file
            // system permissions and ACLs apply like they do via SMB.
            $info = posix_getpwnam($context['username']);
            if ((false === $info) || (0 === $info['uid'])) {
                throw new \OMV\Exception("The user '%s' does not exist.",
                    $context['username']);
            }
            $ticket['uid'] = $info['uid'];
            $ticket['gid'] = $info['gid'];
            $ticket['user'] = $info['name'];
        }
        $doAudit = boolvalEx(array_value($params, "audit", true));
        // A passphrase always means a ZIP archive, even for one file.
        $passphrase = strval(array_value($params, "passphrase", ""));
        if (($passphrase !== "") && ((strlen($passphrase) < 4) ||
            (1 === preg_match('/[\x00-\x1f\x7f]/', $passphrase)))) {
            throw new \OMV\Exception("The passphrase must have at least " .
                "4 characters and no control characters.");
        }
        $forceZip = boolvalEx(array_value($params, "zip", false)) ||
            ($passphrase !== "");
        list($rootReal, $rel, $abs, $share) = $items[0];
        if (!$forceZip && (count($items) === 1) && is_file($abs)) {
            if (0 !== $ticket['uid']) {
                $cmd = new \OMV\System\Process("setpriv", [
                    sprintf("--reuid=%d", $ticket['uid']),
                    sprintf("--regid=%d", $ticket['gid']),
                    "--init-groups", "--", "test", "-r",
                    escapeshellarg($abs)]);
                $cmd->setQuiet(true);
                $cmd->execute($output, $exitStatus);
                if (0 !== $exitStatus) {
                    throw new \OMV\Exception("Permission denied: '/%s'.",
                        $rel);
                }
            }
            clearstatcache(true, $abs);
            $stat = stat($abs);
            $ticket += [
                "mode" => "file",
                "path" => $abs,
                "dev" => $stat['dev'],
                "ino" => $stat['ino']
            ];
            $result = [
                "mode" => "file",
                "name" => basename($abs),
                "size" => $stat['size'],
                "mtime" => $stat['mtime'],
                "mime" => strval(@mime_content_type($abs))
            ];
        } else {
            $entries = [];
            foreach ($items as $item) {
                if (!file_exists($item[2])) {
                    throw new \OMV\Exception("'%s' does not exist.",
                        $item[1]);
                }
                $entries[] = [
                    "parent" => dirname($item[2]),
                    "name" => basename($item[2])
                ];
            }
            $ticket += [
                "mode" => "zip",
                "entries" => $entries
            ];
            if ($passphrase !== "") {
                $ticket['passphrase'] = $passphrase;
            }
            $result = [
                "mode" => "zip",
                "name" => ((count($items) === 1) ? (($rel === "") ? $share :
                    basename($abs)) : "download") .
                    (($passphrase !== "") ? "-encrypted" : "") . ".zip",
                "encrypted" => ($passphrase !== "")
            ];
        }
        $result['ticket'] = $this->writeTicket($ticket);
        if ($doAudit) {
            foreach ($items as $item) {
                $this->audit($context, $item[3], $item[1]);
            }
        }
        return $result;
    }

    /**
     * Sizes of the folders inside a folder, or of the folder itself.
     * Read-only. Measured as the calling user (so only what that user may
     * read is counted), at idle priority, on one file system, and for at
     * most SIZE_SECONDS: folders that were not finished in time are left
     * out and "complete" is FALSE. Asking again goes faster, because the
     * system remembers what it has already read.
     * @param params uuid: shared folder, path: token of a folder,
     *   self: measure the folder itself instead of its subfolders.
     * @return array sizes: {name: bytes} ("." with self), complete: bool
     */
    public function dirSizes($params, $context)
    {
        $this->validateMethodContext($context, [
            "role" => OMV_ROLE_EVERYONE
        ]);
        $this->validateMethodParams($params, "rpc.filemanagerx.dirsizes");
        list($rootReal, $rel, $abs, $share) = $this->resolve(
            $params['uuid'], $params['path'], $context);
        if (!is_dir($abs)) {
            throw new \OMV\Exception("'/%s' is not a folder.", $rel);
        }
        $complete = true;
        $targets = [];
        if (boolvalEx(array_value($params, "self", false))) {
            $targets[$abs] = ".";
        } else {
            $names = @scandir($abs);
            foreach ((false === $names) ? [] : $names as $name) {
                if (($name === ".") || ($name === "..")) {
                    continue;
                }
                $path = $abs . "/" . $name;
                // A link is not followed: what it points to belongs elsewhere.
                if (is_link($path) || !is_dir($path)) {
                    continue;
                }
                if (count($targets) >= self::SIZE_DIRS) {
                    $complete = false;
                    break;
                }
                $targets[$path] = $name;
            }
        }
        if (empty($targets)) {
            return ["sizes" => new \stdClass(), "complete" => $complete];
        }
        $cmd = ["nice", "-n", "19", "ionice", "-c", "3"];
        if (!$this->isAdmin($context)) {
            $info = posix_getpwnam($context['username']);
            if ((false === $info) || (0 === $info['uid'])) {
                throw new \OMV\Exception("The user '%s' does not exist.",
                    $context['username']);
            }
            array_push($cmd, "setpriv", sprintf("--reuid=%d", $info['uid']),
                sprintf("--regid=%d", $info['gid']), "--init-groups", "--");
        }
        array_push($cmd, "timeout", "-k", "2", strval(self::SIZE_SECONDS),
            "du", "-s", "-x", "-0", "-B1", "--apparent-size", "--");
        foreach (array_keys($targets) as $path) {
            $cmd[] = $path;
        }
        // Run without a shell, so no file name can be read as a command.
        $proc = proc_open($cmd, [0 => ["file", "/dev/null", "r"],
            1 => ["pipe", "w"], 2 => ["file", "/dev/null", "w"]], $pipes,
            "/", ["LC_ALL" => "C", "PATH" => "/usr/sbin:/usr/bin:/sbin:/bin"]);
        if (!is_resource($proc)) {
            throw new \OMV\Exception("The folders could not be measured.");
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($proc);
        $sizes = [];
        foreach (explode("\0", strval($out)) as $record) {
            $cut = strpos($record, "\t");
            if (false === $cut) {
                continue;
            }
            $path = substr($record, $cut + 1);
            if (isset($targets[$path]) && ctype_digit(substr($record, 0, $cut))) {
                $sizes[$targets[$path]] = floatval(substr($record, 0, $cut));
            }
        }
        if (count($sizes) < count($targets)) {
            $complete = false;
        }
        return ["sizes" => empty($sizes) ? new \stdClass() : $sizes,
            "complete" => $complete];
    }
}
