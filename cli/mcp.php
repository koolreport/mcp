<?php
/**
 * KoolReport MCP server (stdio, JSON-RPC 2.0, no dependencies).
 *
 * Gives an AI coding assistant the tools defined in lib/Commands.php: check, run, reference, find class, and the
 * spec tools (explain, inputs, eject, check) when koolreport/spec is installed.
 *
 * koolreport_run executes the project's code against its databases, in a child process with a time
 * limit (30 s, or KOOLREPORT_RUN_TIMEOUT), and only for files inside the project (the working directory, or
 * KOOLREPORT_PROJECT). KOOLREPORT_MCP_RUN=0 turns it off (not listed, not callable).
 *
 * And one prompt, koolreport_plan_report: asks a person only what a report spec cannot default (measure,
 * grain, scope, comparison, audience) and records the answers in the spec's "about".
 *
 * Classes are indexed from the project's vendor/koolreport (found from the working directory,
 * or KOOLREPORT_ROOT), so answers match the installed version.
 *
 * koolreport_check_spec, the 0.1.0 name of koolreport_spec_check, is still answered (not listed).
 *
 * Register it, e.g. for Claude Code:
 *   claude mcp add koolreport -- php vendor/bin/koolreport mcp
 */

// Command line only: when vendor/ is under a web root, a request for this file gets an empty 404
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require __DIR__ . "/../lib/Checker.php";
require __DIR__ . "/../lib/Runner.php";
require_once __DIR__ . "/../lib/Commands.php";

list($root, $classes, $namespaces) = koolreport_index(getcwd(), getenv("KOOLREPORT_ROOT") ?: null);
list($rules, $reference) = koolreport_resources();
$project = realpath(getenv("KOOLREPORT_PROJECT") ?: getcwd());

$prompts = array(
    array(
        "name" => "koolreport_plan_report",
        "title" => "Plan a report",
        "description" => "Turn a person's request into a KoolReport report spec: ask only what cannot be defaulted (measure, grain, scope, comparison, audience), record the answers in the spec, check it and explain it back.",
        "arguments" => array(array("name" => "request", "description" => "What the person asked for, in their words", "required" => true)),
    ),
);

function mcp_plan_prompt($request)
{
    return "Plan a KoolReport report spec (koolreport/spec, JSON) for this request:\n\n\"" . trim($request) . "\"\n\n"
        . "1. Before writing anything, find what the request leaves open among these five, and ask the person only about those, in one short message, each with the answer you would assume:\n"
        . "   - Measure: what is counted or summed, with its exact definition (e.g. revenue = quantity x unit price; which statuses count).\n"
        . "   - Grain: per day, week, month, quarter or year, or per customer, product, region, ...\n"
        . "   - Scope: the default period, the filters the reader should be able to change (they become inputs), what is left out.\n"
        . "   - Comparison: none, the previous period, the same period last year, or a target.\n"
        . "   - Audience: who reads it and what they decide with it (this sets the detail and the charts).\n"
        . "   Skip what the request already answers. Do not ask what the data can tell you: look at the tables instead.\n"
        . "2. Write the spec. Put the person's own words in \"about\": {\"request\": ...} and record the answers there: \"purpose\" (who uses it for what, one sentence), \"definitions\" (each measure and term), \"assumptions\" (each default you chose that they did not state). Add a \"note\" to any step or input whose reason is not obvious. Make every filter they may change an input with a \"label\" (it gets a form control).\n"
        . "3. Call koolreport_spec_check and fix every error; consider each warning.\n"
        . "4. Call koolreport_spec_explain and show the person the explanation, asking them to confirm the definitions before they rely on the numbers.\n"
        . "5. If people will set the inputs through an assistant, koolreport_spec_inputs gives them as JSON Schema.\n"
        . "For the spec format, call koolreport_reference with the topic \"spec\".";
}

// A spec tool: the spec argument (a JSON object or a JSON string) checked, and an invalid spec answered with its problems
$specTool = function ($tool) {
    return function ($args) use ($tool) {
        if (!class_exists("koolreport\\spec\\Explainer")) {
            return array("koolreport/spec is not installed in this project (composer require koolreport/spec).", true);
        }
        $spec = isset($args["spec"]) ? $args["spec"] : null;
        $spec = is_string($spec) ? json_decode($spec, true) : $spec;
        if (!is_array($spec)) {
            return array("Pass \"spec\": the spec as a JSON object or a JSON string.", true);
        }
        try {
            return array($tool($spec, $args), false);
        } catch (\koolreport\spec\SpecException $e) {
            return array("The spec is not valid (koolreport_spec_check lists every problem):\n" . $e->getMessage(), true);
        }
    };
};

// Each tool's handler, returning array(text, isError); names, descriptions and input schemas are in lib/Commands.php
$handlers = array(
    "koolreport_check" => function ($args) use ($root, $classes, $namespaces, $rules) {
        $files = isset($args["files"]) && is_array($args["files"]) ? $args["files"] : array();
        if (!$files) {
            return array("Pass the report's files as {\"files\": {\"name.php\": \"source\"}}.", true);
        }
        $findings = koolreport_check_files($files, $root, $classes, $namespaces, $rules);
        return array($findings ? implode("\n", array_map("koolreport_finding_text", $findings)) : "No problems found.", false);
    },
    "koolreport_reference" => function ($args) use ($root, $reference) {
        if ($reference === "") {
            return array("The KoolReport reference is not available in this installation.", true);
        }
        $topic = isset($args["topic"]) ? trim(strtolower($args["topic"])) : "";
        if ($topic !== "" && preg_match('/\bspec\b|declarative|json report/', $topic) && is_file("$root/spec/docs/SPEC.md")) {
            return array(file_get_contents("$root/spec/docs/SPEC.md"), false);
        }
        $sections = preg_split('/^(?=## )/m', $reference);
        if ($topic === "") {
            $titles = array();
            foreach ($sections as $s) {
                if (preg_match('/^## (.+)$/m', $s, $m)) {
                    $titles[] = "- " . $m[1];
                }
            }
            return array("Sections (pass one as topic):\n" . implode("\n", $titles), false);
        }
        $hits = array();
        foreach ($sections as $s) {
            $title = strtolower(strtok($s, "\n"));
            $score = 0;
            foreach (preg_split('/\s+/', $topic) as $w) {
                $score += (strpos($title, $w) !== false ? 3 : 0) + (stripos($s, $w) !== false ? 1 : 0);
            }
            if ($score >= 3) {
                $hits[$score * 100000 - strlen($s)] = $s;
            }
        }
        krsort($hits);
        return $hits ? array(implode("\n", array_slice($hits, 0, 2)), false)
            : array("No section matches \"$topic\"; call without a topic to list them.", false);
    },
    "koolreport_spec_check" => function ($args) use ($root, $classes) {
        $problems = koolreport_check_spec(isset($args["spec"]) ? $args["spec"] : null, $root, $classes, !empty($args["strict"]), $warnings,
            isset($args["extensions"]) && is_array($args["extensions"]) ? $args["extensions"] : array());
        if ($problems === null) {
            return array("koolreport/spec is not installed in this project (composer require koolreport/spec).", true);
        }
        $text = $problems ? "Problems:\n- " . implode("\n- ", $problems) : "The spec is valid.";
        if ($warnings) {
            $text .= "\nWarnings (it runs, but probably not as meant):\n- " . implode("\n- ", $warnings);
        }
        return array($text, false);
    },
    "koolreport_run" => function ($args) use ($project) {
        $timeout = (int) getenv("KOOLREPORT_RUN_TIMEOUT") ?: 30;
        if (!empty($args["url"])) {
            return koolreport_run_text(koolreport_fetch_page((string) $args["url"], $project, $timeout), $project);
        }
        $file = isset($args["file"]) ? (string) $args["file"] : "";
        $path = $file === "" ? false : realpath($file[0] === "/" ? $file : "$project/$file");
        if ($path === false || !is_file($path)) {
            return array("Give \"file\": the report class file, relative to the project root $project (or \"url\" for a local page).", true);
        }
        if (strpos($path, "$project/") !== 0 || strpos($path, "$project/vendor/") === 0) {
            return array("Only report files of this project ($project) can be run.", true);
        }
        $cli = array($path, "--project", $project, "--params", json_encode(isset($args["params"]) && is_array($args["params"]) ? $args["params"] : new stdClass()));
        foreach (array("view", "class", "samples") as $opt) {
            if (isset($args[$opt]) && $args[$opt] !== "") {
                $cli[] = "--$opt";
                $cli[] = (string) $args[$opt];
            }
        }
        return koolreport_run_text(koolreport_run_report(__DIR__ . "/run.php", $project, $cli, $timeout), $project);
    },
    "koolreport_spec_explain" => $specTool(function ($spec, $args) {
        return \koolreport\spec\Explainer::explain($spec, isset($args["format"]) && $args["format"] === "html" ? "html" : "markdown");
    }),
    "koolreport_spec_inputs" => $specTool(function ($spec) {
        return json_encode(\koolreport\spec\Params::schema($spec), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }),
    "koolreport_spec_eject" => $specTool(function ($spec, $args) {
        $options = array();
        foreach (array("framework", "namespace") as $opt) {
            if (isset($args[$opt]) && $args[$opt] !== "") {
                $options[$opt] = (string) $args[$opt];
            }
        }
        $text = array();
        foreach (\koolreport\spec\Ejector::eject($spec, isset($args["class"]) ? (string) $args["class"] : "", $options) as $file => $code) {
            $text[] = $file === "routes" ? "Add to routes/web.php:\n$code" : "File: $file\n```" . (substr($file, -4) === ".php" ? "php" : "") . "\n" . rtrim($code) . "\n```";
        }
        $text[] = "Data source credentials are not written: fill them in" . (isset($options["framework"]) ? " (with Laravel, Friendship uses the app's database connections)." : ".");
        return implode("\n\n", $text);
    }),
    "koolreport_spec_convert" => function ($args) use ($root, $project) {
        if (!class_exists("koolreport\\spec\\Converter")) {
            return array("Converting needs koolreport/spec 1.0 or later (composer require koolreport/spec).", true);
        }
        if (PHP_VERSION_ID < 70400) {
            return array("Converting needs PHP 7.4 or later (nikic/php-parser 5); this server runs PHP " . PHP_VERSION . ".", true);
        }
        // The parser only, not the project's whole autoloader (this server loads no project code)
        if (!class_exists("PhpParser\\ParserFactory")) {
            $specDir = koolreport_spec_dir($root);
            foreach (array("$project/vendor", $specDir ? dirname(dirname($specDir)) : null, $specDir ? "$specDir/vendor" : null) as $vendor) {
                $lib = $vendor ? "$vendor/nikic/php-parser/lib/PhpParser" : null;
                if ($lib && is_file("$lib/ParserFactory.php")) {
                    spl_autoload_register(function ($class) use ($lib) {
                        if (strpos($class, "PhpParser\\") === 0 && is_file($file = $lib . "/" . str_replace("\\", "/", substr($class, 10)) . ".php")) {
                            require $file;
                        }
                    });
                    break;
                }
            }
        }
        $files = array();
        foreach (isset($args["files"]) && is_array($args["files"]) ? $args["files"] : array() as $name => $code) {
            if (is_string($name) && is_string($code)) {
                $files[basename($name)] = $code;
            }
        }
        if (!$files) {
            return array("Pass the report's files as {\"files\": {\"ReportName.php\": \"source\", \"ReportName.view.php\": \"source\"}}, with its PDF and Excel views and export script when it has them.", true);
        }
        try {
            $r = \koolreport\spec\Converter::convert($files);   // parsed, never run
        } catch (\koolreport\spec\SpecException $e) {
            return array(implode("\n", array_column($e->getErrors(), "message")), true);   // the parser is missing
        }
        $text = array("```json\n" . json_encode($r["spec"], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n```");
        $lists = array("content" => array(), "context" => array());
        foreach ($r["skipped"] as $s) {
            if (!isset($lists[$s["kind"]])) {
                continue;   // data source settings (they may hold passwords): the spec names the sources
            }
            $code = strlen($s["code"]) > 4000 ? substr($s["code"], 0, 4000) . "\n…(cut)" : $s["code"];
            $lists[$s["kind"]][] = "- " . $s["file"] . ($s["line"] ? ":" . $s["line"] : "") . ": " . $s["reason"]
                . ($code !== "" ? "\n  ```php\n  " . str_replace("\n", "\n  ", $code) . "\n  ```" : "");
        }
        $text[] = $lists["content"] ? "Not converted:\n" . implode("\n", $lists["content"]) : "Everything the report shows was converted.";
        if ($lists["context"]) {
            $text[] = "PHP behind those (variables and code they use):\n" . implode("\n", $lists["context"]);
        }
        if ($r["sources"]) {
            $text[] = "Data sources the spec reads by name (their settings are not copied; the project's dataSources setting must define them): " . implode(", ", array_keys($r["sources"]));
        }
        $text[] = "Translate what the spec can express from the list above, tell the person what it cannot, then call koolreport_spec_check.";
        return array(implode("\n\n", $text), false);
    },
    "koolreport_find_class" => function ($args) use ($classes, $namespaces) {
        $fq = ltrim(str_replace("\\\\", "\\", isset($args["name"]) ? $args["name"] : ""), "\\");
        $lower = strtolower($fq);
        if (isset($classes[$lower])) {
            $c = $classes[$lower];
            return array("{$c["name"]} exists ({$c["kind"]} in package koolreport/{$c["package"]}).", false);
        }
        if (isset($namespaces[$lower])) {
            $members = array();
            foreach ($classes as $k => $c) {
                if (strpos($k, $lower . "\\") === 0 && strpos(substr($k, strlen($lower) + 1), "\\") === false) {
                    $members[] = substr($c["name"], strlen($fq) + 1);
                }
            }
            sort($members);
            return array("$fq is a namespace. Classes: " . implode(", ", $members), false);
        }
        $s = koolreport_suggest($classes, $fq);
        return array("$fq does not exist." . ($s ? " Did you mean " . implode(" or ", $s) . "?" : ""), false);
    },
);
// koolreport_run executes project code: KOOLREPORT_MCP_RUN=0 takes it away (not listed, not callable)
if (getenv("KOOLREPORT_MCP_RUN") === "0") {
    unset($handlers["koolreport_run"]);
}
// The spec tools are listed when koolreport/spec is installed (their definitions are in its commands.php)
$listed = array_values(array_filter(koolreport_tool_list(koolreport_commands(koolreport_spec_dir($root))), function ($t) use ($handlers) {
    return isset($handlers[$t["name"]]);
}));
$handlers["koolreport_check_spec"] = $handlers["koolreport_spec_check"];   // its name in 0.1.0, not listed

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === "") {
        continue;
    }
    $msg = json_decode($line, true);
    if (!is_array($msg) || !isset($msg["method"])) {
        continue;
    }
    if (!isset($msg["id"])) {
        continue;   // a notification, e.g. notifications/initialized
    }
    $result = null;
    $error = null;
    switch ($msg["method"]) {
    case "initialize":
        $result = array(
            "protocolVersion" => isset($msg["params"]["protocolVersion"]) ? $msg["params"]["protocolVersion"] : "2025-06-18",
            "capabilities" => array("tools" => new stdClass(), "prompts" => new stdClass()),
            "serverInfo" => array("name" => "koolreport", "version" => "0.2.0"),
            "instructions" => "Before running KoolReport report code you wrote, call koolreport_check with its files, then koolreport_run to see its errors and data. Use koolreport_find_class when unsure of a namespace, and koolreport_reference for recipes.",
        );
        break;
    case "ping":
        $result = new stdClass();
        break;
    case "tools/list":
        $result = array("tools" => $listed);
        break;
    // This server has only tools, but some clients list resources and prompts at startup
    // and report "method not found" as a failure, so answer with empty lists.
    case "resources/list":
        $result = array("resources" => array());
        break;
    case "resources/templates/list":
        $result = array("resourceTemplates" => array());
        break;
    case "prompts/list":
        $result = array("prompts" => $prompts);
        break;
    case "prompts/get":
        $name = isset($msg["params"]["name"]) ? $msg["params"]["name"] : "";
        $request = isset($msg["params"]["arguments"]["request"]) ? (string) $msg["params"]["arguments"]["request"] : "";
        if ($name !== "koolreport_plan_report") {
            $error = array("code" => -32602, "message" => "Unknown prompt: $name");
        } elseif (trim($request) === "") {
            $error = array("code" => -32602, "message" => "The prompt needs the argument \"request\"");
        } else {
            $result = array("description" => $prompts[0]["description"],
                "messages" => array(array("role" => "user", "content" => array("type" => "text", "text" => mcp_plan_prompt($request)))));
        }
        break;
    case "tools/call":
        $name = isset($msg["params"]["name"]) ? $msg["params"]["name"] : "";
        $args = isset($msg["params"]["arguments"]) ? $msg["params"]["arguments"] : array();
        // A tool that throws answers with the error; the server keeps running.
        try {
            list($text, $isError) = isset($handlers[$name]) ? $handlers[$name]($args)
                : ($name === "koolreport_run" ? array("koolreport_run is turned off for this server (KOOLREPORT_MCP_RUN=0).", true) : array("Unknown tool $name", true));
        } catch (\Throwable $e) {
            list($text, $isError) = array("The tool failed: " . get_class($e) . ": " . $e->getMessage(), true);
        }
        // Optional call log (KOOLREPORT_MCP_LOG=<file>), used by the eval to see which tools ran.
        if (getenv("KOOLREPORT_MCP_LOG")) {
            file_put_contents(getenv("KOOLREPORT_MCP_LOG"), json_encode(array(
                "tool" => $name, "error" => $isError, "problems" => $name === "koolreport_check" ? preg_match_all('/^\S+:\d+: error \[/m', $text)
                    : ($name === "koolreport_run" ? (int) ($isError || strpos($text, ": PROBLEMS") !== false) : null),
            )) . "\n", FILE_APPEND);
        }
        $result = array("content" => array(array("type" => "text", "text" => $text)), "isError" => $isError);
        break;
    default:
        $error = array("code" => -32601, "message" => "Method not found: " . $msg["method"]);
    }
    $response = array("jsonrpc" => "2.0", "id" => $msg["id"]);
    if ($error) {
        $response["error"] = $error;
    } else {
        $response["result"] = $result;
    }
    fwrite(STDOUT, json_encode($response, JSON_UNESCAPED_SLASHES) . "\n");
    fflush(STDOUT);
}
