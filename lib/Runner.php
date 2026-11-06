<?php
/**
 * Runtime checks for the MCP tool koolreport_run: run a report in a child process (run.php /
 * cli/run.php in the package) with a time limit, or fetch a page from a local dev server, and describe the
 * result for an assistant.
 */

/**
 * Run run.php in a child process (the server never loads project code itself)
 *
 * @param string $runner  Path of run.php
 * @param string $project The project directory
 * @param array  $args    Arguments for run.php
 * @param int    $timeout Seconds of wall-clock time (max_execution_time ignores time spent waiting on a database)
 *
 * @return array The decoded result, or array("timeout" => true) / array("crash" => stderr)
 */
function koolreport_run_report($runner, $project, $args, $timeout = 30)
{
    $command = "exec " . escapeshellarg(PHP_BINARY) . " -d display_errors=stderr -d memory_limit=512M " . escapeshellarg($runner);
    foreach ($args as $arg) {
        $command .= " " . escapeshellarg($arg);
    }
    // Its own input, closed at once: inheriting the server's would hand it the JSON-RPC stream
    $proc = proc_open($command, array(0 => array("pipe", "r"), 1 => array("pipe", "w"), 2 => array("pipe", "w")), $pipes, $project);
    if (!is_resource($proc)) {
        return array("crash" => "could not start PHP");
    }
    fclose($pipes[0]);
    $out = $err = "";
    $deadline = microtime(true) + $timeout;
    $open = array(1 => $pipes[1], 2 => $pipes[2]);
    while ($open && microtime(true) < $deadline) {
        $read = array_values($open);
        $write = $except = null;
        if (stream_select($read, $write, $except, 0, 200000) === false) {
            break;
        }
        foreach ($read as $stream) {
            $chunk = fread($stream, 65536);
            $key = array_search($stream, $open, true);
            if ($chunk === "" || $chunk === false) {
                if (feof($stream)) {
                    unset($open[$key]);
                }
                continue;
            }
            if ($key === 1) {
                $out .= $chunk;
            } else {
                $err .= $chunk;
            }
        }
    }
    if ($open) {
        proc_terminate($proc, 9);
        proc_close($proc);
        return array("timeout" => true, "seconds" => $timeout);
    }
    proc_close($proc);
    $result = json_decode(trim($out), true);
    return is_array($result) ? $result : array("crash" => trim($err . "\n" . $out));
}

/**
 * Fetch a page from a local dev server, as a browser would but without running JavaScript
 *
 * @param string $url     http(s) URL on localhost, 127.0.0.1 or [::1]
 * @param string $project The project directory (its Laravel log explains a 500)
 *
 * @return array status, PHP errors in the page, widgets, escaped report markup, the Laravel error
 */
function koolreport_fetch_page($url, $project, $timeout = 30)
{
    $parts = parse_url($url);
    $host = isset($parts["host"]) ? strtolower(trim($parts["host"], "[]")) : "";
    if (!isset($parts["scheme"]) || !in_array($parts["scheme"], array("http", "https"), true) || !in_array($host, array("localhost", "127.0.0.1", "::1"), true)) {
        return array("refused" => "Only pages on localhost, 127.0.0.1 or [::1] can be fetched.");
    }
    $log = "$project/storage/logs/laravel.log";
    $logSize = is_file($log) ? filesize($log) : 0;
    $context = stream_context_create(array("http" => array("method" => "GET", "timeout" => $timeout, "ignore_errors" => true, "follow_location" => 0)));
    $html = @file_get_contents($url, false, $context);
    if ($html === false) {
        return array("unreachable" => "No answer from $url: is the dev server running?");
    }
    // PHP 8.4+: http_get_last_response_headers(); before: the $http_response_header local (named
    // indirectly, as PHP 8.5 deprecates writing it in code).
    $vars = get_defined_vars();
    $headers = function_exists("http_get_last_response_headers") ? (array) http_get_last_response_headers()
        : (isset($vars["http_response_header"]) ? $vars["http_response_header"] : array());
    $status = isset($headers[0]) && preg_match('/\s(\d{3})\b/', $headers[0], $m) ? (int) $m[1] : 0;
    $result = array("status" => $status, "bytes" => strlen($html), "phpErrors" => array());
    foreach ($headers as $h) {
        if (stripos($h, "Location:") === 0) {
            $result["redirect"] = trim(substr($h, 9));
        }
    }
    preg_match_all('#<b>(Fatal error|Warning|Notice|Deprecated|Parse error)</b>:\s*(.*?) in <b>(.*?)</b> on line <b>(\d+)</b>#s', $html, $m, PREG_SET_ORDER);
    foreach (array_slice($m, 0, 10) as $e) {
        $result["phpErrors"][] = strtolower($e[1]) . ": " . trim(strip_tags($e[2])) . " in {$e[3]}:{$e[4]}";
    }
    preg_match_all('/<krwidget\b[^>]*\bwidget-type=[\'"]([^\'"]+)/', $html, $m);
    $result["widgets"] = array_values(array_unique(array_map(function ($t) { return str_replace("/", "\\", $t); }, $m[1])));
    $result["escaped"] = (bool) preg_match('/&lt;krwidget/', $html);
    if ($status >= 500 && is_file($log)) {
        clearstatcache();
        $new = (string) file_get_contents($log, false, null, $logSize);
        if (preg_match('/\.ERROR: ([^\n]{0,300})/', $new, $m)) {
            $result["laravelError"] = preg_replace('/ \{"exception".*$/', "", $m[1]);
        }
    }
    if (preg_match('#<title>(.*?)</title>#s', $html, $m)) {
        $result["title"] = trim(html_entity_decode(strip_tags($m[1])));
    }
    return $result;
}

/**
 * The result of koolreport_run_report or koolreport_fetch_page as text for an assistant
 *
 * @return array array(text, isError)
 */
function koolreport_run_text($r, $project)
{
    // Paths relative to the project; anything in a vendor/ directory (also through a symlink) as vendor/...
    $rel = function ($path) use ($project) {
        if ($path === null) {
            return $path;
        }
        if (($at = strrpos($path, "/vendor/")) !== false) {
            return substr($path, $at + 1);
        }
        return strpos($path, "$project/") === 0 ? substr($path, strlen($project) + 1) : $path;
    };
    if (isset($r["refused"]) || isset($r["unreachable"])) {
        return array(isset($r["refused"]) ? $r["refused"] : $r["unreachable"], true);
    }
    if (isset($r["timeout"])) {
        return array("The report did not finish within {$r["seconds"]} seconds (a slow query, or a loop). Nothing was returned.", true);
    }
    if (isset($r["crash"])) {
        return array("PHP stopped without a result:\n" . substr($r["crash"], 0, 2000), true);
    }
    $lines = array();
    if (isset($r["status"])) {   // a fetched page
        $ok = $r["status"] === 200 && !$r["phpErrors"] && !$r["escaped"];
        $lines[] = "HTTP {$r["status"]}" . (isset($r["title"]) ? " \"{$r["title"]}\"" : "") . ", {$r["bytes"]} bytes: " . ($ok ? "OK" : "PROBLEMS");
        if (isset($r["redirect"])) {
            $lines[] = "Redirects to {$r["redirect"]} (not followed).";
        }
        if (isset($r["laravelError"])) {
            $lines[] = "Laravel logged: {$r["laravelError"]}";
        }
        foreach ($r["phpErrors"] as $e) {
            $lines[] = "PHP $e";
        }
        if ($r["escaped"]) {
            $lines[] = "The report's HTML is escaped, so the page shows it as text: print it with {!! \$report->render(true) !!}, not {{ }}.";
        }
        $lines[] = "Widgets in the page: " . ($r["widgets"] ? implode(", ", $r["widgets"]) : "none");
        $lines[] = "(JavaScript is not run: chart errors in the browser are not seen here.)";
        return array(implode("\n", $lines), false);
    }
    $lines[] = "Ran " . ($r["class"] ?: $rel($r["file"])) . ($r["framework"] === "laravel" ? " (Laravel app booted)" : "") . " in {$r["ms"]} ms: " . ($r["ok"] && !$r["errors"] && !$r["missingDataStores"] ? "OK" : "PROBLEMS");
    if ($r["exception"]) {
        $e = $r["exception"];
        $lines[] = "Exception {$e["class"]}: {$e["message"]}" . ($e["file"] ? " at " . $rel($e["file"]) . ":{$e["line"]}" : "")
            . (isset($e["from"]) ? ", reached from " . $rel($e["from"]["file"]) . ":{$e["from"]["line"]}" : "");
    }
    foreach ($r["errors"] as $e) {
        $lines[] = "PHP {$e["level"]}: {$e["message"]} at " . $rel($e["file"]) . ":{$e["line"]}";
    }
    if ($r["dataStores"]) {
        $lines[] = "Data stores:";
        foreach ($r["dataStores"] as $name => $s) {
            $columns = array();
            foreach ($s["columns"] as $c => $type) {
                $columns[] = "$c ($type)";
            }
            $note = in_array($name, $r["missingDataStores"], true) ? " (the view uses it, but setup() never pipes into it: check the name)"
                : ($s["rows"] === 0 ? " (empty: check the query, its params and the filters)" : "");
            $lines[] = "  $name: {$s["rows"]} rows" . ($columns ? "; " . implode(", ", $columns) : "") . $note;
            foreach (isset($s["sample"]) ? $s["sample"] : array() as $row) {
                $lines[] = "    " . json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
    }
    if ($r["ok"]) {
        $lines[] = "Widgets rendered: " . ($r["widgets"] ? implode(", ", $r["widgets"]) : "none");
    }
    return array(implode("\n", $lines), false);
}
