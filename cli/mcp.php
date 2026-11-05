<?php
/**
 * KoolReport MCP server (stdio, JSON-RPC 2.0, no dependencies).
 *
 * Gives an AI coding assistant these tools:
 *   koolreport_check       check report code before running it (unknown classes with
 *                          suggestions, wrong parameter shapes, version pitfalls)
 *   koolreport_spec_check    validate a koolreport/spec report spec
 *   koolreport_spec_explain  what a spec does, in plain language (for the person who will rely on it)
 *   koolreport_spec_inputs   a spec's inputs as JSON Schema (to turn a person's words into URL values)
 *   koolreport_spec_eject    a spec as ordinary KoolReport PHP (also for Laravel)
 *   koolreport_reference   read a section of the KoolReport reference (llms-full.txt)
 *   koolreport_find_class  does a class exist; if not, what was probably meant
 *   koolreport_run         run a report of this project (or fetch a local page) and say what happened:
 *                          errors, data stores with row counts and columns, widgets rendered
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
 * Each tool is named after its command (koolreport check -> koolreport_check, koolreport spec explain ->
 * koolreport_spec_explain). koolreport_check_spec, its name in 0.1.0, is still answered (not listed).
 *
 * Register it, e.g. for Claude Code:
 *   claude mcp add koolreport -- php vendor/bin/koolreport mcp      (the koolreport/mcp package)
 *   claude mcp add koolreport -- php /path/to/tools/llms/mcp-server.php
 */

// Runs from tools/llms (lib/ beside it) or from the koolreport/mcp package (cli/, lib/ one level up).
$base = is_dir(__DIR__ . "/lib") ? __DIR__ : dirname(__DIR__);
require "$base/lib/Checker.php";
require "$base/lib/Runner.php";

$root = getenv("KOOLREPORT_ROOT") ? koolreport_root(getenv("KOOLREPORT_ROOT")) : koolreport_find_install(getcwd());
list($classes, $namespaces) = koolreport_class_index(koolreport_package_dirs($root));
list($rules, $reference) = koolreport_resources($base);
$facts = array("lint" => $rules);
$project = realpath(getenv("KOOLREPORT_PROJECT") ?: getcwd());
$runner = is_file("$base/run.php") ? "$base/run.php" : "$base/cli/run.php";
$runEnabled = getenv("KOOLREPORT_MCP_RUN") !== "0";
// The spec tools use koolreport/spec and the KoolReport classes it builds on, loaded from the installed
// packages through the class index (library code only, never the project's own).
spl_autoload_register(function ($class) use ($classes) {
    $key = strtolower(ltrim($class, "\\"));
    if (isset($classes[$key]["file"]) && is_file($classes[$key]["file"])) {
        require_once $classes[$key]["file"];
    }
});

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

// A spec given as a JSON object or a JSON string
function mcp_spec_arg($args)
{
    $spec = isset($args["spec"]) ? $args["spec"] : null;
    if (is_string($spec)) {
        $spec = json_decode($spec, true);
    }
    return is_array($spec) ? $spec : null;
}

$tools = array(
    array(
        "name" => "koolreport_check",
        "description" => "Check KoolReport report code without running it. Finds classes that do not exist (with the right class to use), wrong parameter shapes and version pitfalls. Pass every PHP file of the report.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array(
                "files" => array(
                    "type" => "object",
                    "description" => "File name => PHP source, e.g. {\"MyReport.php\": \"<?php ...\", \"MyReport.view.php\": \"...\"}",
                    "additionalProperties" => array("type" => "string"),
                ),
            ),
            "required" => array("files"),
        ),
    ),
    array(
        "name" => "koolreport_reference",
        "description" => "Read the KoolReport reference. Without a topic, lists the sections; with a topic (e.g. \"pivot\", \"data sources\", \"excel\"), returns the matching sections.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array("topic" => array("type" => "string")),
        ),
    ),
    array(
        "name" => "koolreport_spec_check",
        "description" => "Validate a KoolReport report spec (JSON, koolreport/spec) before running it. Returns every problem with its path in the spec, and warnings for things that run but are probably not meant. Call koolreport_reference with topic \"spec\" for the format.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array(
                "spec" => array("description" => "The spec, as a JSON object or a JSON string"),
                "strict" => array("type" => "boolean", "description" => "Validate for strict mode (datasets only, no JavaScript)"),
                "extensions" => array("type" => "object", "description" => "Names the project registers in PHP (SpecReport option \"extensions\"), e.g. {\"steps\": [\"overdue\"], \"functions\": [\"vat\"], \"layout\": [\"banner\"]}, so a spec using them is checked as valid",
                    "properties" => array("steps" => array("type" => "array", "items" => array("type" => "string")), "functions" => array("type" => "array", "items" => array("type" => "string")),
                        "layout" => array("type" => "array", "items" => array("type" => "string")))),
            ),
            "required" => array("spec"),
        ),
    ),
    array(
        "name" => "koolreport_run",
        "description" => "Run a KoolReport report of this project and see what it does: PHP errors and exceptions (with the line in your code), each data store's row count and columns, data stores the view uses that setup() never fills, and the widgets rendered. It executes your local code against your databases. Give \"file\" (the report class file) with the \"params\" the page passes to the report; or \"url\" (a page on localhost) to fetch it from your dev server (no JavaScript). Use it after koolreport_check, and to compare numbers with what was asked.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array(
                "file" => array("type" => "string", "description" => "The report class file, relative to the project root, e.g. app/Reports/SalesReport.php"),
                "params" => array("type" => "object", "description" => "The report's params, as the page passes them (also put in \$_GET for input bindings)"),
                "view" => array("type" => "string", "description" => "The view to render, if not ClassName.view.php"),
                "class" => array("type" => "string", "description" => "The report class, if the file has more than one"),
                "samples" => array("type" => "integer", "description" => "Sample rows per data store to include (0-20, default 0). Rows are your data and go to the model."),
                "url" => array("type" => "string", "description" => "Instead of file: a page on localhost / 127.0.0.1 to fetch"),
            ),
        ),
    ),
    array(
        "name" => "koolreport_spec_explain",
        "description" => "Explain a KoolReport report spec in plain language: what it is for, its inputs, where each number comes from (queries, filters, steps) and what each chart and table shows. Show it to the person who asked for the report so they can confirm the definitions before relying on the numbers.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array(
                "spec" => array("description" => "The spec, as a JSON object or a JSON string"),
                "format" => array("type" => "string", "enum" => array("markdown", "html"), "description" => "markdown (default) or html"),
            ),
            "required" => array("spec"),
        ),
    ),
    array(
        "name" => "koolreport_spec_inputs",
        "description" => "A spec's inputs as JSON Schema: names, labels, types, choices, defaults, limits, and how they go in the report's URL (lists as name[]=a, date ranges as START..END or \"last quarter\", \"all\" for All). Use it to turn a person's words (\"France, last quarter\") into the report's URL values. Choices taken from data are listed only by a running report (SpecReport::describeInputs()).",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array("spec" => array("description" => "The spec, as a JSON object or a JSON string")),
            "required" => array("spec"),
        ),
    ),
    array(
        "name" => "koolreport_spec_eject",
        "description" => "Turn a spec into ordinary KoolReport PHP that a developer keeps working on: the report class, its view and an index.php; with framework \"laravel\", a report under App\\Reports using koolreport\\laravel\\Friendship, a controller, a Blade view and the route to add. Credentials are never written. Returns the files; write them where they belong.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array(
                "spec" => array("description" => "The spec, as a JSON object or a JSON string"),
                "class" => array("type" => "string", "description" => "The report class name, e.g. SalesReport"),
                "framework" => array("type" => "string", "enum" => array("laravel"), "description" => "Optional: laravel"),
                "namespace" => array("type" => "string", "description" => "Optional, for Laravel: the report namespace (default App\\Reports)"),
            ),
            "required" => array("spec", "class"),
        ),
    ),
    array(
        "name" => "koolreport_find_class",
        "description" => "Check whether a KoolReport class exists in the installed version, e.g. koolreport\\widgets\\google\\PieChart; if not, suggests the classes that were probably meant.",
        "inputSchema" => array(
            "type" => "object",
            "properties" => array("name" => array("type" => "string")),
            "required" => array("name"),
        ),
    ),
);

function mcp_tool_call($name, $args, $classes, $namespaces, $facts, $reference)
{
    switch ($name) {
    case "koolreport_spec_explain":
    case "koolreport_spec_inputs":
    case "koolreport_spec_eject":
        if (!class_exists("koolreport\\spec\\Explainer")) {
            return array("koolreport/spec is not installed in this project (composer require koolreport/spec).", true);
        }
        $spec = mcp_spec_arg($args);
        if ($spec === null) {
            return array("Pass \"spec\": the spec as a JSON object or a JSON string.", true);
        }
        try {
            if ($name === "koolreport_spec_explain") {
                $format = isset($args["format"]) && $args["format"] === "html" ? "html" : "markdown";
                return array(\koolreport\spec\Explainer::explain($spec, $format), false);
            }
            if ($name === "koolreport_spec_inputs") {
                return array(json_encode(\koolreport\spec\Params::schema($spec), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), false);
            }
            $options = array();
            foreach (array("framework", "namespace") as $opt) {
                if (isset($args[$opt]) && $args[$opt] !== "") {
                    $options[$opt] = (string) $args[$opt];
                }
            }
            $files = \koolreport\spec\Ejector::eject($spec, isset($args["class"]) ? (string) $args["class"] : "", $options);
        } catch (\koolreport\spec\SpecException $e) {
            return array("The spec is not valid (koolreport_spec_check lists every problem):\n" . $e->getMessage(), true);
        }
        $text = array();
        foreach ($files as $file => $code) {
            $text[] = $file === "routes" ? "Add to routes/web.php:\n$code" : "File: $file\n```" . (substr($file, -4) === ".php" ? "php" : "") . "\n" . rtrim($code) . "\n```";
        }
        $text[] = "Data source credentials are not written: fill them in" . (isset($options["framework"]) ? " (with Laravel, Friendship uses the app's database connections)." : ".");
        return array(implode("\n\n", $text), false);
    case "koolreport_run":
        global $project, $runner, $runEnabled;
        if (!$runEnabled) {
            return array("koolreport_run is turned off for this server (KOOLREPORT_MCP_RUN=0).", true);
        }
        if (!empty($args["url"])) {
            return koolreport_run_text(koolreport_fetch_page((string) $args["url"], $project), $project);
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
        return koolreport_run_text(koolreport_run_report($runner, $project, $cli, (int) getenv("KOOLREPORT_RUN_TIMEOUT") ?: 30), $project);
    case "koolreport_check":
        $files = isset($args["files"]) && is_array($args["files"]) ? $args["files"] : array();
        if (!$files) {
            return array("Pass the report's PHP files as {\"files\": {\"name.php\": \"source\"}}.", true);
        }
        $findings = koolreport_check_sources($files, $classes, $namespaces, $facts["lint"]);
        if (!$findings) {
            return array("No problems found.", false);
        }
        $lines = array();
        foreach ($findings as $f) {
            $lines[] = "{$f["file"]}:{$f["line"]}: {$f["level"]}: {$f["message"]}";
        }
        return array(implode("\n", $lines), false);
    case "koolreport_reference":
        if ($reference === "") {
            return array("The KoolReport reference is not available in this installation.", true);
        }
        $sections = preg_split('/^(?=## )/m', $reference);
        $topic = isset($args["topic"]) ? trim(strtolower($args["topic"])) : "";
        global $root;
        if ($topic !== "" && preg_match('/\bspec\b|declarative|json report/', $topic) && is_file("$root/spec/docs/SPEC.md")) {
            return array(file_get_contents("$root/spec/docs/SPEC.md"), false);
        }
        if ($topic === "") {
            $titles = array();
            foreach ($sections as $s) {
                if (preg_match('/^## (.+)$/m', $s, $m)) {
                    $titles[] = "- " . $m[1];
                }
            }
            return array("Sections (pass one as topic):\n" . implode("\n", $titles), false);
        }
        $words = preg_split('/\s+/', $topic);
        $hits = array();
        foreach ($sections as $s) {
            $title = strtolower(strtok($s, "\n"));
            $score = 0;
            foreach ($words as $w) {
                $score += (strpos($title, $w) !== false ? 3 : 0) + (stripos($s, $w) !== false ? 1 : 0);
            }
            if ($score >= 3) {
                $hits[$score * 100000 - strlen($s)] = $s;
            }
        }
        krsort($hits);
        return $hits
            ? array(implode("\n", array_slice($hits, 0, 2)), false)
            : array("No section matches \"$topic\"; call without a topic to list them.", false);
    case "koolreport_spec_check":
    case "koolreport_check_spec":   // its name in 0.1.0
        global $root;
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
    case "koolreport_find_class":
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
    }
    return array("Unknown tool $name", true);
}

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
            "serverInfo" => array("name" => "koolreport", "version" => "0.1.0"),
            "instructions" => "Before running KoolReport report code you wrote, call koolreport_check with its files, then koolreport_run to see its errors and data. Use koolreport_find_class when unsure of a namespace, and koolreport_reference for recipes.",
        );
        break;
    case "ping":
        $result = new stdClass();
        break;
    case "tools/list":
        $result = array("tools" => array_values(array_filter($tools, function ($t) use ($runEnabled) {
            return $runEnabled || $t["name"] !== "koolreport_run";
        })));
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
            list($text, $isError) = mcp_tool_call($name, $args, $classes, $namespaces, $facts, $reference);
        } catch (\Throwable $e) {
            list($text, $isError) = array("The tool failed: " . get_class($e) . ": " . $e->getMessage(), true);
        }
        // Optional call log (KOOLREPORT_MCP_LOG=<file>), used by the eval to see which tools ran.
        if (getenv("KOOLREPORT_MCP_LOG")) {
            file_put_contents(getenv("KOOLREPORT_MCP_LOG"), json_encode(array(
                "tool" => $name, "error" => $isError, "problems" => $name === "koolreport_check" ? substr_count($text, ": error:")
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
