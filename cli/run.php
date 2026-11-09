<?php
/**
 * Run a KoolReport report in its project and tell what happened, as JSON.
 *
 *   koolreport run <report class file> [--class Name] [--params JSON] [--view name] [--samples N] [--project dir]
 *
 * Loads the project's vendor/autoload.php (a Laravel app is bootstrapped first, so Friendship,
 * config() and url() work), creates the report with the params (also put in $_GET for input
 * bindings), runs it and renders it to a string. Prints one JSON object: errors and the exception
 * (message, file, line), per data store the row count, columns with types and, if asked, sample
 * rows; data stores the view uses that setup never filled; the widgets rendered.
 *
 * It executes the project's code against its databases: meant for the user's own local project.
 * The MCP tool koolreport_run calls it in a child process with a time limit (this file directly, not the
 * koolreport command, so it is cli/run.php in the package).
 */

// Command line only: when vendor/ is under a web root, a request for this file gets an empty 404
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

$started = microtime(true);
$args = array_slice($argv, 1);
$opts = array("class" => null, "params" => "{}", "view" => null, "samples" => 0, "project" => null);
$file = null;
for ($i = 0; $i < count($args); $i++) {
    if (strpos($args[$i], "--") === 0 && array_key_exists(substr($args[$i], 2), $opts)) {
        $opts[substr($args[$i], 2)] = isset($args[$i + 1]) ? $args[++$i] : null;
    } else {
        $file = $args[$i];
    }
}

$out = array("ok" => false, "file" => $file, "class" => null, "framework" => "php", "errors" => array(),
    "exception" => null, "dataStores" => array(), "missingDataStores" => array(), "widgets" => array());
$done = false;
$emit = function () use (&$out, &$done, $started) {
    if ($done) {
        return;
    }
    $done = true;
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $out["ms"] = (int) round((microtime(true) - $started) * 1000);
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined("JSON_PARTIAL_OUTPUT_ON_ERROR") ? JSON_PARTIAL_OUTPUT_ON_ERROR : 0)), "\n";
};
$fail = function ($message) use (&$out, $emit) {
    $out["exception"] = array("class" => "usage", "message" => $message, "file" => null, "line" => null);
    $emit();
    exit(0);
};

// Errors, warnings and notices are collected (not shown); a fatal error still produces the JSON.
set_error_handler(function ($level, $message, $errFile, $errLine) use (&$out) {
    if (!(error_reporting() & $level)) {
        return true;   // silenced with @
    }
    $names = array(E_WARNING => "warning", E_NOTICE => "notice", E_DEPRECATED => "deprecated", E_USER_ERROR => "error",
        E_USER_WARNING => "warning", E_USER_NOTICE => "notice", E_USER_DEPRECATED => "deprecated");
    $key = "$message@$errFile:$errLine";
    if (count($out["errors"]) < 20 && !isset($out["errors"][$key])) {
        $out["errors"][$key] = array("level" => isset($names[$level]) ? $names[$level] : "error", "message" => $message, "file" => $errFile, "line" => $errLine);
    }
    return true;
});
register_shutdown_function(function () use (&$out, $emit) {
    $e = error_get_last();
    if ($e && in_array($e["type"], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
        $out["exception"] = array("class" => "fatal error", "message" => $e["message"], "file" => $e["file"], "line" => $e["line"]);
    }
    $out["errors"] = array_values($out["errors"]);
    $emit();
});
ob_start();

if ($file === null || !is_file($file)) {
    $fail("Pass the report class file, e.g. app/Reports/SalesReport.php");
}
$file = $out["file"] = realpath($file);
$params = json_decode($opts["params"], true);
if (!is_array($params)) {
    $fail("--params must be a JSON object");
}

// The project: the nearest directory above the file with vendor/autoload.php.
$project = $opts["project"] ? realpath($opts["project"]) : null;
for ($dir = dirname($file); !$project && $dir && $dir !== dirname($dir); $dir = dirname($dir)) {
    if (is_file("$dir/vendor/autoload.php")) {
        $project = $dir;
    }
}
if (!$project || !is_file("$project/vendor/autoload.php")) {
    $fail("No vendor/autoload.php above $file: run it inside a Composer project, or pass --project");
}
$_GET = $_REQUEST = $params;
$_SERVER["REQUEST_METHOD"] = "GET";
// Plain PHP: serve from the project root, so asset URLs are computed and nothing is copied beside the report.
$_SERVER["DOCUMENT_ROOT"] = $project;
$_SERVER["SCRIPT_FILENAME"] = "$project/index.php";
$_SERVER["SCRIPT_NAME"] = $_SERVER["PHP_SELF"] = "/index.php";

// An exception, and where it came from in the project's own code (the first frame outside vendor/).
$describe = function ($e) use ($project) {
    $info = array("class" => get_class($e), "message" => $e->getMessage(), "file" => $e->getFile(), "line" => $e->getLine());
    $frames = array_merge(array(array("file" => $e->getFile(), "line" => $e->getLine())), $e->getTrace());
    foreach ($frames as $frame) {
        if (isset($frame["file"]) && strpos($frame["file"], "$project/") === 0 && strpos($frame["file"], "$project/vendor/") !== 0) {
            if ($frame["file"] !== $info["file"]) {
                $info["from"] = array("file" => $frame["file"], "line" => isset($frame["line"]) ? $frame["line"] : null);
            }
            break;
        }
    }
    return $info;
};

try {
    chdir($project);
    require "$project/vendor/autoload.php";
    if (is_file("$project/artisan") && is_file("$project/bootstrap/app.php")) {
        $out["framework"] = "laravel";
        $app = require "$project/bootstrap/app.php";
        $app->make("Illuminate\\Contracts\\Console\\Kernel")->bootstrap();
    }

    $before = get_declared_classes();
    require_once $file;
    $class = $opts["class"];
    if ($class === null) {
        // The class declared in the file that is a report.
        $source = file_get_contents($file);
        $namespace = preg_match('/^\s*namespace\s+([\w\\\\]+)\s*;/m', $source, $m) ? $m[1] . "\\" : "";
        preg_match_all('/^\s*(?:abstract\s+|final\s+)?class\s+(\w+)/m', $source, $m);
        $candidates = array_values(array_filter(array_map(function ($c) use ($namespace) { return $namespace . $c; }, $m[1]), function ($c) {
            return class_exists($c) && is_subclass_of($c, "koolreport\\KoolReport");
        }));
        if (count($candidates) !== 1) {
            $fail(count($candidates) ? "More than one report class in the file: pass --class" : "No class extending koolreport\\KoolReport in $file");
        }
        $class = $candidates[0];
    }
    $out["class"] = ltrim($class, "\\");

    $storesOf = function ($report) {
        return \Closure::bind(function () { return $this->dataStores; }, $report, "koolreport\\KoolReport")->__invoke();
    };
    $report = new $class($params);
    $report->run();
    $afterRun = array_keys($storesOf($report));
    $html = $opts["view"] !== null ? $report->render($opts["view"], true) : $report->render(true);

    $samples = min(20, max(0, (int) $opts["samples"]));
    foreach ($storesOf($report) as $name => $store) {
        $rows = $store->data();
        $meta = $store->meta();
        $columns = array();
        foreach (isset($meta["columns"]) ? $meta["columns"] : array() as $column => $info) {
            $columns[$column] = isset($info["type"]) ? $info["type"] : "unknown";
        }
        if (!$columns && $rows) {
            foreach (array_keys($rows[0]) as $column) {
                $columns[$column] = "unknown";
            }
        }
        $entry = array("rows" => count($rows), "columns" => $columns);
        if ($samples) {
            $entry["sample"] = array_map(function ($row) {
                return array_map(function ($v) { return is_string($v) && strlen($v) > 200 ? substr($v, 0, 200) . "…" : $v; }, $row);
            }, array_slice($rows, 0, $samples));
        }
        if (!in_array($name, $afterRun, true)) {
            $out["missingDataStores"][] = $name;   // first asked for by the view: setup never piped into it
        }
        $out["dataStores"][$name] = $entry;
    }
    preg_match_all('/<krwidget\b[^>]*\bwidget-type=[\'"]([^\'"]+)/', $html, $m);
    $out["widgets"] = array_values(array_unique(array_map(function ($t) { return str_replace("/", "\\", $t); }, $m[1])));
    $out["htmlBytes"] = strlen($html);
    $out["ok"] = true;
} catch (\Throwable $e) {
    $out["exception"] = $describe($e);
}
$out["ok"] = $out["ok"] && $out["exception"] === null;
