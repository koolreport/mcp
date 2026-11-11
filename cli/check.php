<?php
/**
 * Check KoolReport report code without running it.
 *
 *   koolreport check [--root <project or dir with koolreport packages>] [--json] <file or dir>...
 *
 * Finds classes that do not exist (with "did you mean" suggestions), export targets that are
 * not data stores, and the version pitfalls listed under "lint" in facts.php. Exit code 1 when
 * there is an error-level finding. Without --root, classes are indexed from the nearest
 * vendor/koolreport above the first path, else from the dev tree.
 */

// Command line only: when vendor/ is under a web root, a request for this file gets an empty 404
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require __DIR__ . "/../lib/Checker.php";
require_once __DIR__ . "/../lib/Commands.php";

$args = array_slice($argv, 1);
$json = false;
$root = null;
$paths = array();
for ($i = 0; $i < count($args); $i++) {
    if ($args[$i] === "--json") {
        $json = true;
    } elseif ($args[$i] === "--root" && isset($args[$i + 1])) {
        $root = $args[++$i];
    } else {
        $paths[] = $args[$i];
    }
}
if (!$paths) {
    fwrite(STDERR, koolreport_command_usage("check"));
    exit(2);
}
foreach ($paths as $path) {
    if (!file_exists($path)) {
        fwrite(STDERR, "$path: no such file or directory\n");
        exit(2);
    }
}

$files = array();
foreach ($paths as $path) {
    if (is_file($path)) {
        $files[$path] = file_get_contents($path);
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        function ($f) {
            return !$f->isLink() && !($f->isDir() && in_array($f->getFilename(), array("vendor", "node_modules", ".git")));
        }
    ));
    foreach ($it as $f) {
        if (substr($f->getFilename(), -4) === ".php" || substr($f->getFilename(), -5) === ".json") {
            $files[$f->getPathname()] = file_get_contents($f->getPathname());
        }
    }
}

list($root, $classes, $namespaces) = koolreport_index($paths[0], $root);
list($rules) = koolreport_resources();
$findings = koolreport_check_files($files, $root, $classes, $namespaces, $rules);

if ($json) {
    echo json_encode(array("root" => $root, "classes" => count($classes), "findings" => $findings), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
} else {
    foreach ($findings as $f) {
        echo koolreport_finding_text($f), "\n";
    }
    if (!$findings) {
        echo "No problems found (" . count($classes) . " classes indexed from $root).\n";
    }
}
foreach ($findings as $f) {
    if ($f["level"] === "error") {
        exit(1);
    }
}
exit(0);
