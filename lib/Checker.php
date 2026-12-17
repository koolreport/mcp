<?php
/**
 * Static checks for KoolReport report code and report specs: classes that do not exist (with suggestions),
 * export targets that are not data stores, the lint rules (resources/rules.json), and koolreport/spec's
 * validation. Used by cli/check.php (koolreport check) and cli/mcp.php (assistants).
 */

require_once __DIR__ . "/ClassIndex.php";
require_once __DIR__ . "/Options.php";

/**
 * Check a set of PHP files
 *
 * @param array $files      file name => contents
 * @param array $classes    Class index from koolreport_class_index()
 * @param array $namespaces Namespace index from koolreport_class_index()
 * @param array $lint       The "lint" rules from facts.php
 *
 * @return array Findings: [file, line, level (error|warning), rule, message], errors first
 */
function koolreport_check_sources($files, $classes, $namespaces, $lint)
{
    $findings = array();
    $all = implode("\n", $files);
    $lineOf = function ($source, $offset) {
        return substr_count(substr($source, 0, $offset), "\n") + 1;
    };

    // Data stores the report fills or reads, for the export-target check.
    preg_match_all('/dataStore\s*\(\s*["\']([^"\']+)["\']/', $all, $m);
    $stores = array_unique($m[1]);

    foreach ($files as $name => $source) {
        // Every fully qualified koolreport\... name in use statements, new, ::, and "class" strings.
        $patterns = array(
            '/^\s*use\s+\\\\?(koolreport\\\\[\w\\\\]+)\s*(?:as\s+\w+\s*)?;/mi',
            '/new\s+\\\\?(koolreport\\\\[\w\\\\]+)/i',
            '/\\\\?(koolreport\\\\[\w\\\\]+)\s*::/i',
            '/["\']\\\\{0,2}(koolreport(?:\\\\{1,2}\w+)+)["\']/i',
        );
        $seen = array();
        // A use statement after the class declaration is a trait use: an unknown trait is fatal when the class loads.
        $classAt = preg_match('/^\s*(?:abstract\s+|final\s+)?class\s+\w+/mi', $source, $cm, PREG_OFFSET_CAPTURE) ? $cm[0][1] : null;
        // Class names in strings, in a file that probes with class_exists(): guesses, of which the existing one is used.
        $probes = preg_match('/\bclass_exists\s*\(/i', $source) === 1;
        foreach ($patterns as $pattern) {
            if (!preg_match_all($pattern, $source, $mm, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($mm[1] as $hit) {
                $fq = str_replace("\\\\", "\\", $hit[0]);
                $lower = strtolower($fq);
                if (isset($seen[$lower]) || isset($classes[$lower]) || isset($namespaces[$lower])) {
                    continue;
                }
                $seen[$lower] = true;
                $suggestions = koolreport_suggest($classes, $fq);
                // A use statement whose short name is never used again fails nothing at runtime.
                $short = substr($fq, strrpos($fq, "\\") + 1);
                $unused = $pattern === $patterns[0] && ($classAt === null || $hit[1] < $classAt)
                    && preg_match_all('/\\b' . preg_quote($short, "/") . '\\b/', $all) <= 1;
                $probed = $pattern === $patterns[3] && $probes;
                $findings[] = array(
                    "file" => $name, "line" => $lineOf($source, $hit[1]), "level" => $unused || $probed ? "warning" : "error",
                    "rule" => $unused ? "unknown-class-unused" : ($probed ? "unknown-class-probed" : "unknown-class"),
                    "message" => "$fq does not exist" . ($unused ? " (imported but not used)" : "")
                        . ($probed ? " (a name in a string, in a file that tests names with class_exists())" : "")
                        . ($suggestions ? ". Did you mean " . implode(" or ", $suggestions) . "?" : "."),
                );
            }
        }

        // Report classes are not widgets: new MyReport, ->run()->render(); ::create() does not exist on them.
        if (preg_match_all('/class\s+(\w+)\s+extends\s+\\\\?koolreport\\\\KoolReport\b/i', $all, $rm)) {
            foreach (array_unique($rm[1]) as $reportClass) {
                if (preg_match('/\b' . preg_quote($reportClass, "/") . '::create\s*\(/', $source, $hit, PREG_OFFSET_CAPTURE)) {
                    $findings[] = array(
                        "file" => $name, "line" => $lineOf($source, $hit[0][1]), "level" => "error",
                        "rule" => "report-create",
                        "message" => "$reportClass is a report, not a widget: use \$report = new $reportClass(...); \$report->run()->render(); ::create() exists only on widgets.",
                    );
                }
            }
        }

        // exportToCSV("x") / exportToJSON("x") must name a data store.
        if (preg_match_all('/->exportTo(CSV|JSON)\(\s*["\']([^"\']+)["\']/', $source, $mm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($mm as $hit) {
                if (!in_array($hit[2][0], $stores, true)) {
                    $findings[] = array(
                        "file" => $name, "line" => $lineOf($source, $hit[0][1]), "level" => "error",
                        "rule" => "export-unknown-store",
                        "message" => "exportTo{$hit[1][0]}(\"{$hit[2][0]}\") names no data store of the report"
                            . ($stores ? " (it has: " . implode(", ", $stores) . ")" : "")
                            . "; before excel 12.0.2 this exports an empty file without an error.",
                    );
                }
            }
        }

        foreach ($lint as $rule) {
            if ((isset($rule["requires"]) && !preg_match($rule["requires"], $all))
                || (isset($rule["unless"]) && preg_match($rule["unless"], $all))
                || !preg_match($rule["pattern"], $source, $hit, PREG_OFFSET_CAPTURE)
            ) {
                continue;
            }
            $findings[] = array(
                "file" => $name, "line" => $lineOf($source, $hit[0][1]), "level" => $rule["level"],
                "rule" => $rule["id"], "message" => $rule["message"],
            );
        }
    }
    usort($findings, function ($a, $b) {
        return array($a["level"] !== "error", $a["file"], $a["line"]) <=> array($b["level"] !== "error", $b["file"], $b["line"]);
    });
    return $findings;
}

/**
 * The directory holding KoolReport package folders for a root given by the user: that directory
 * itself (vendor/koolreport or the dev tree) or the project above it (e.g. a Laravel app).
 *
 * @param string $dir
 *
 * @return string
 */
function koolreport_root($dir)
{
    return is_file("$dir/core/composer.json") ? realpath($dir) : koolreport_find_install($dir);
}

/**
 * Where to index KoolReport from: the nearest vendor/koolreport above $path, else the packages next to
 * this one (vendor/koolreport/ when installed, the dev tree's package folders when not).
 *
 * @param string $path A file or directory being checked
 *
 * @return string Directory holding KoolReport package folders
 */
function koolreport_find_install($path)
{
    for ($dir = realpath(is_dir($path) ? $path : dirname($path)); $dir && $dir !== "/"; $dir = dirname($dir)) {
        if (is_dir("$dir/vendor/koolreport/core")) {
            return realpath("$dir/vendor/koolreport");
        }
    }
    return realpath(dirname(dirname(__DIR__)));
}

/**
 * The lint rules and the reference text (resources/, built by tools/llms)
 *
 * @return array array($rules, $referenceText)
 */
function koolreport_resources()
{
    $dir = dirname(__DIR__) . "/resources";
    return array(json_decode(file_get_contents("$dir/rules.json"), true),
        is_file("$dir/reference.md") ? file_get_contents("$dir/reference.md") : "");
}

/**
 * Validate a report spec with the installed koolreport/spec, using the static class index for
 * widget and process lookups (nothing is autoloaded).
 *
 * @param array|string $spec       The spec (decoded, or JSON text)
 * @param string       $root       Directory holding KoolReport packages (has spec/ when installed)
 * @param array        $classes    Class index from koolreport_class_index()
 * @param bool         $strict     Validate for strict mode
 *
 * @return array|null List of "path: message" strings; null when koolreport/spec is not installed
 */
function koolreport_check_spec($spec, $root, $classes, $strict = false, &$warnings = null, $extensions = array())
{
    $warnings = array();
    if (!isset($classes["koolreport\\spec\\validator"])) {
        return null;
    }
    if (!class_exists("koolreport\\spec\\Validator")) {
        koolreport_autoload($classes);
    }
    if (is_string($spec)) {
        $decoded = json_decode($spec, true);
        if (!is_array($decoded)) {
            return array("the spec is not valid JSON: " . json_last_error_msg());
        }
        $spec = $decoded;
    }
    $classExists = function ($class, $base = null) use ($classes) {
        $lower = strtolower(ltrim($class, "\\"));
        return isset($classes[$lower]) && ($base === null || isA($classes, $lower, strtolower($base)));
    };
    $format = function ($e) {
        // spec 1.0 names the node or step (its "id") an entry is in
        $where = $e["path"] . (isset($e["id"]) ? " (id " . $e["id"] . ")" : "");
        return ($where !== "" ? $where . ": " : "") . $e["message"];
    };
    // Names registered in PHP (steps, functions, layout sections), as {"steps": [names], ...}: the checker cannot
    // see the registrations, so each name stands for a registered callable.
    $options = array("strict" => $strict);
    foreach (is_array($extensions) ? $extensions : array() as $kind => $names) {
        foreach (in_array($kind, array("steps", "functions", "layout"), true) && is_array($names) ? $names : array() as $extension) {
            if (is_string($extension)) {
                $options["extensions"][$kind][$extension] = function () {};
            }
        }
    }
    // The options each widget reads, from the installed packages' koolreport-options.json (the classes are not loaded)
    $sets = koolreport_option_sets($root);
    $widgetOptions = function ($class) use ($sets) {
        $resolved = koolreport_class_options($sets, $class);
        if ($resolved === null) {
            return null;
        }
        $types = array();
        foreach ($resolved["options"] as $name => $o) {
            if (isset($o["verifiedType"])) {
                $types[$name] = array($o["verifiedType"], isset($o["typeNote"]) ? $o["typeNote"] : null);
            }
        }
        return array(array_keys($resolved["options"]), $resolved["open"], $types);
    };
    if (method_exists("koolreport\\spec\\Validator", "check")) {
        $result = \koolreport\spec\Validator::check($spec, $options, $classExists, $widgetOptions);
        $warnings = array_map($format, $result["warnings"]);
        return array_map($format, $result["errors"]);
    }
    return array_map($format, \koolreport\spec\Validator::validate($spec, $options, $classExists));
}

/**
 * The class index for checking files under $start (or for the KoolReport packages in $root), with the
 * index's classes autoloadable (for the spec checks and tools)
 *
 * @return array array($root, $classes, $namespaces)
 */
function koolreport_index($start, $root = null)
{
    $root = $root !== null ? koolreport_root($root) : koolreport_find_install($start);
    list($classes, $namespaces) = koolreport_class_index(koolreport_package_dirs($root));
    koolreport_autoload($classes);
    return array($root, $classes, $namespaces);
}

/**
 * Check a report's files: PHP sources, and .json files that are report specs (they have a "layout")
 *
 * @param array $files file name => contents
 *
 * @return array Findings (see koolreport_check_sources()): the specs' first, then the PHP files'
 */
function koolreport_check_files($files, $root, $classes, $namespaces, $rules)
{
    $php = array();
    $findings = array();
    foreach ($files as $name => $source) {
        if (substr($name, -5) !== ".json") {
            $php[$name] = $source;
            continue;
        }
        $spec = json_decode($source, true);
        if (!is_array($spec) || !isset($spec["layout"])) {
            continue;
        }
        $problems = koolreport_check_spec($spec, $root, $classes, false, $warnings);
        foreach (array("error" => $problems === null ? array("koolreport/spec is not installed") : $problems, "warning" => $warnings) as $level => $texts) {
            foreach ($texts as $text) {
                $findings[] = array("file" => $name, "line" => 1, "level" => $level, "rule" => "spec", "message" => $text);
            }
        }
    }
    return array_merge($findings, koolreport_check_sources($php, $classes, $namespaces, $rules),
        koolreport_check_options($php, koolreport_option_sets($root)));
}

/**
 * One finding as a line: "file:line: level [rule] message"
 */
function koolreport_finding_text($f)
{
    return "{$f["file"]}:{$f["line"]}: {$f["level"]} [{$f["rule"]}] {$f["message"]}";
}

