<?php
/**
 * fmx-get.php - streaming downloads and previews for the file manager.
 *
 *   fmx-get.php?uuid=<shared folder>&paths=<token>[,<token>...][&inline=1]
 *
 * One file is sent as is, with HTTP range support (resume, seeking in
 * audio and video) and without a size limit. A folder or several items
 * are sent as a ZIP archive that is created while it is downloaded.
 * The request is authorised by the FileManagerX RPC; the data is read by
 * the `fmx-send` helper, see there.
 */

const FMX_HELPER = "/usr/local/lib/omv-fmx/fmx-send";

function fmx_fail($status, $message, array $headers = [])
{
    if (!headers_sent()) {
        http_response_code($status);
        header("Content-Type: text/plain; charset=utf-8");
        header("Cache-Control: no-store");
        header("X-Content-Type-Options: nosniff");
        foreach ($headers as $name => $value) {
            header($name . ": " . $value);
        }
        print $message . "\n";
    }
    exit(0);
}

function fmx_disposition($type, $name)
{
    // An ASCII fallback plus the real name for current browsers (RFC 6266).
    $ascii = preg_replace('/[^\x20-\x7e]/', "_", $name);
    $ascii = str_replace(["\"", "\\", "%"], "_", $ascii);
    return sprintf("%s; filename=\"%s\"; filename*=UTF-8''%s", $type,
        $ascii, rawurlencode($name));
}

try {
    require_once("openmediavault/autoloader.inc");
    require_once("openmediavault/env.inc");
    require_once("openmediavault/functions.inc");

    $method = $_SERVER['REQUEST_METHOD'] ?? "GET";
    if (!in_array($method, ["GET", "HEAD", "POST"], true)) {
        fmx_fail(405, "Method not allowed.", ["Allow" => "GET, HEAD, POST"]);
    }
    // POST is the form of the explorer: many items, and a passphrase that
    // must not end up in a URL. Only this site may send it.
    $isPost = ($method === "POST");
    if ($isPost) {
        $origin = strval($_SERVER['HTTP_ORIGIN'] ?? "");
        $site = strval($_SERVER['HTTP_SEC_FETCH_SITE'] ?? "");
        if ((($origin !== "") && (parse_url($origin, PHP_URL_HOST) !==
            parse_url("http://" . strval($_SERVER['HTTP_HOST'] ?? ""),
            PHP_URL_HOST))) || (($site !== "") && !in_array($site,
            ["same-origin", "none"], true))) {
            fmx_fail(403, "Cross-site request refused.");
        }
    }
    $in = $isPost ? $_POST : $_GET;
    $session = &\OMV\Session::getInstance();
    $session->start();
    $session->validate();
    $session->updateLastAccess();
    $context = \OMV\Rpc\Rpc::createContext($session->getUsername(),
        $session->getRole());
    // Release the session lock, a download can take long.
    $session->commit();

    $uuid = $in['uuid'] ?? "";
    $paths = $in['paths'] ?? "";
    if (!is_string($uuid) || (1 !== preg_match("/^[a-f0-9]{8}-[a-f0-9]{4}-" .
        "4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i", $uuid)) ||
        !is_string($paths) ||
        (1 !== preg_match("/^[A-Za-z0-9_,-]{1,60000}$/", $paths))) {
        fmx_fail(400, "Invalid parameters.");
    }
    $inline = !$isPost && (($_GET['inline'] ?? "") === "1");
    $asZip = $isPost && (($in['zip'] ?? "") === "1");
    $passphrase = $isPost ? ($in['passphrase'] ?? "") : "";
    if (!is_string($passphrase) || (strlen($passphrase) > 128)) {
        fmx_fail(400, "Invalid parameters.");
    }

    // A single byte range, e.g. `bytes=100-199`, `bytes=100-`, `bytes=-50`.
    $range = null;
    if (1 === preg_match('/^bytes=(\d{0,18})-(\d{0,18})$/',
        $isPost ? "" : trim(strval($_SERVER['HTTP_RANGE'] ?? "")), $m)) {
        if (($m[1] !== "") || ($m[2] !== "")) {
            $range = [$m[1], $m[2]];
        }
    }
    $continuation = !is_null($range) && ($range[0] !== "") &&
        (intval($range[0]) > 0);

    $ticketParams = [
        "uuid" => $uuid,
        "paths" => $paths,
        // One log entry per download, not one per seek.
        "audit" => !$continuation && ($method !== "HEAD")
    ];
    if ($asZip || ($passphrase !== "")) {
        $ticketParams['zip'] = true;
    }
    if ($passphrase !== "") {
        $ticketParams['passphrase'] = $passphrase;
    }
    $info = \OMV\Rpc\Rpc::call("FileManagerX", "openTicket", $ticketParams,
        $context, \OMV\Rpc\Rpc::MODE_REMOTE);

    $status = 200;
    $headers = [
        "X-Content-Type-Options" => "nosniff",
        "Cache-Control" => "private, no-store",
        // Do not let nginx spool the response to disk.
        "X-Accel-Buffering" => "no"
    ];
    $start = 0;
    $length = -1;
    if ($info['mode'] === "file") {
        $size = intval($info['size']);
        $etag = sprintf('"%x-%x"', intval($info['mtime']), $size);
        $ifRange = trim(strval($_SERVER['HTTP_IF_RANGE'] ?? ""));
        if (($ifRange !== "") && ($ifRange !== $etag)) {
            $range = null;
        }
        $length = $size;
        if (!is_null($range)) {
            if ($range[0] === "") {
                $start = max(0, $size - intval($range[1]));
                $end = $size - 1;
            } else {
                $start = intval($range[0]);
                $end = ($range[1] === "") ? $size - 1 :
                    min(intval($range[1]), $size - 1);
            }
            if (($start >= $size) || ($end < $start)) {
                fmx_fail(416, "The requested range cannot be served.",
                    ["Content-Range" => "bytes */" . $size]);
            }
            $status = 206;
            $length = $end - $start + 1;
            $headers['Content-Range'] = sprintf("bytes %d-%d/%d", $start,
                $end, $size);
        }
        $mime = strval($info['mime']);
        $disposition = "attachment";
        $contentType = "application/octet-stream";
        if ($inline) {
            // Only types that cannot run script in this origin are shown
            // as is; text of any kind (HTML and SVG included) is shown as
            // plain text; everything else is downloaded.
            $safe = ["image/png", "image/jpeg", "image/gif", "image/webp",
                "image/bmp", "image/avif", "image/x-icon",
                "image/vnd.microsoft.icon", "application/pdf"];
            if (in_array($mime, $safe, true) || (1 === preg_match(
                "#^(video|audio)/[\w.+-]+$#", $mime))) {
                $contentType = $mime;
                $disposition = "inline";
            } elseif ((0 === strpos($mime, "text/")) || in_array($mime,
                ["application/json", "application/xml", "image/svg+xml",
                "application/x-empty", "inode/x-empty"], true)) {
                $contentType = "text/plain; charset=utf-8";
                $disposition = "inline";
            }
            if ($contentType !== "application/pdf") {
                $headers['Content-Security-Policy'] = "sandbox";
            }
        }
        $headers += [
            "Content-Type" => $contentType,
            "Content-Length" => $length,
            "Accept-Ranges" => "bytes",
            "ETag" => $etag,
            "Last-Modified" => gmdate("D, d M Y H:i:s", intval(
                $info['mtime'])) . " GMT"
        ];
    } else {
        $disposition = "attachment";
        $headers['Content-Type'] = "application/zip";
    }
    $headers['Content-Disposition'] = fmx_disposition($disposition,
        strval($info['name']));

    $send = function () use ($status, $headers) {
        http_response_code($status);
        foreach ($headers as $name => $value) {
            header($name . ": " . $value);
        }
    };
    if (($method === "HEAD") || (0 === $length)) {
        $send();
        exit(0);
    }

    @set_time_limit(0);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $proc = proc_open(["/usr/bin/sudo", "-n", FMX_HELPER, $info['ticket'],
        strval($start), strval($length)], [
        0 => ["file", "/dev/null", "r"],
        1 => ["pipe", "w"],
        2 => ["file", "/dev/null", "w"]
    ], $pipes);
    if (!is_resource($proc)) {
        fmx_fail(500, "Failed to start the download.");
    }
    stream_set_chunk_size($pipes[1], 1048576);
    $buf = fread($pipes[1], 1048576);
    if ((false === $buf) || ($buf === "")) {
        fclose($pipes[1]);
        proc_close($proc);
        fmx_fail(500, "Failed to read the file.");
    }
    $send();
    do {
        print $buf;
        flush();
        if (connection_aborted()) {
            break;
        }
        $buf = fread($pipes[1], 1048576);
    } while ((false !== $buf) && ($buf !== ""));
    fclose($pipes[1]);
    @proc_terminate($proc);
    proc_close($proc);
} catch (\Exception $e) {
    fmx_fail(($e instanceof \OMV\BaseException) ? $e->getHttpStatusCode() :
        500, $e->getMessage());
}
