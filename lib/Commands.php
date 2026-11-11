<?php
/**
 * The koolreport commands and the MCP tools, defined once. The help and usage errors (bin/koolreport, cli/*.php),
 * the server's tools/list (cli/mcp.php) and, through those two, the generated docs (tools/site-docs) all read
 * these definitions. A command and its tool share one summary; each adds its own note. The `spec` commands
 * are koolreport/spec's, defined in its commands.php.
 *
 * Each tool is named after its command words: check -> koolreport_check, spec explain -> koolreport_spec_explain.
 * Tool-only entries (reference, find class) have no usage.
 */

/**
 * koolreport/spec's directory (it has commands.php): next to this package, under $root, or in the project's vendor
 *
 * @param string|null $root The vendor/koolreport (or dev tree) the classes are indexed from
 *
 * @return string|null
 */
function koolreport_spec_dir($root = null)
{
    foreach (array($root ? "$root/spec" : null, dirname(dirname(__DIR__)) . "/spec", getcwd() . "/vendor/koolreport/spec") as $dir) {
        if ($dir && is_file("$dir/commands.php")) {
            return realpath($dir);
        }
    }
    return null;
}

/**
 * The commands and tools, in help order
 *
 * @param string|null $specDir koolreport/spec's directory; without it the spec commands are left out
 *
 * @return array words => [usage (string|null), summary, cli (note for the help), tool (null, or [note, inputSchema])]
 */
function koolreport_commands($specDir = null)
{
    $commands = array(
        "mcp" => array(
            "usage" => "koolreport mcp",
            "summary" => "Start the KoolReport MCP server (stdio) for an AI assistant.",
            "cli" => "Register it with the assistant (`claude mcp add koolreport -- php vendor/bin/koolreport mcp`), or let `koolreport ai install` write the configuration.",
        ),
        "check" => array(
            "usage" => "koolreport check [--root <dir>] [--json] <file or dir>...",
            "summary" => "Check KoolReport report code (.php) and report specs (.json) without running them: classes that do not exist (with the class probably meant), wrong parameter shapes, version pitfalls, spec problems with their path.",
            "cli" => "Exit code 1 on an error.",
            "tool" => array(
                "note" => "Pass every PHP file of the report.",
                "inputSchema" => array(
                    "type" => "object",
                    "properties" => array(
                        "files" => array(
                            "type" => "object",
                            "description" => "File name => contents, e.g. {\"MyReport.php\": \"<?php ...\", \"MyReport.view.php\": \"...\"}",
                            "additionalProperties" => array("type" => "string"),
                        ),
                    ),
                    "required" => array("files"),
                ),
            ),
        ),
        "run" => array(
            "usage" => "koolreport run <report class file> [--params JSON] [--class Name] [--view name] [--samples N] [--project dir]",
            "summary" => "Run a KoolReport report of this project and see what it does: PHP errors and exceptions (with the line in your code), each data store's row count and columns, data stores the view uses that setup() never fills, and the widgets rendered. It executes your local code against your databases.",
            "cli" => "Prints the result as JSON.",
            "tool" => array(
                "note" => "Give \"file\" (the report class file) with the \"params\" the page passes to the report; or \"url\" (a page on localhost) to fetch it from your dev server (no JavaScript). Use it after koolreport_check, and to compare numbers with what was asked.",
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
        ),
        "ai install" => array(
            "usage" => "koolreport ai install [--agents=agents,claude,cursor,copilot] [--write] [--project dir]",
            "summary" => "Set up this project for AI coding assistants: KoolReport guidance (AGENTS.md, CLAUDE.md, the Claude Code skill, the Cursor rule, Copilot instructions) and the MCP server configuration.",
            "cli" => "Without --write it only shows what it would change.",
        ),
    );
    $spec = $specDir && is_file("$specDir/commands.php") ? require "$specDir/commands.php" : array();
    foreach ($spec as $words => $command) {
        $command["usage"] = str_replace("{name}", "koolreport spec", $command["usage"]);
        $commands["spec $words"] = $command;
    }
    if ($spec) {
        $commands["spec check"] = array(
            "usage" => "koolreport spec check <spec.json>...",
            "summary" => "Validate a KoolReport report spec (JSON, koolreport/spec) before running it: every problem with its path in the spec, and warnings for things that run but are probably not meant.",
            "cli" => "Same as koolreport check on the spec.",
            "tool" => array(
                "note" => "Call koolreport_reference with topic \"spec\" for the format.",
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
        );
    }
    $commands["reference"] = array(
        "summary" => "Read the KoolReport reference.",
        "tool" => array(
            "note" => "Without a topic, lists the sections; with a topic (e.g. \"pivot\", \"data sources\", \"excel\"), returns the matching sections.",
            "inputSchema" => array("type" => "object", "properties" => array("topic" => array("type" => "string"))),
        ),
    );
    $commands["find class"] = array(
        "summary" => "Check whether a KoolReport class exists in the installed version, e.g. koolreport\\widgets\\google\\PieChart; if not, suggests the classes that were probably meant.",
        "tool" => array(
            "note" => "",
            "inputSchema" => array("type" => "object", "properties" => array("name" => array("type" => "string")), "required" => array("name")),
        ),
    );
    return $commands;
}

/**
 * The tools/list entries: name (koolreport_<words>), description (summary + note), inputSchema
 */
function koolreport_tool_list($commands)
{
    $tools = array();
    foreach ($commands as $words => $c) {
        if (!empty($c["tool"])) {
            $tools[] = array("name" => "koolreport_" . str_replace(" ", "_", $words),
                "description" => trim($c["summary"] . " " . $c["tool"]["note"]), "inputSchema" => $c["tool"]["inputSchema"]);
        }
    }
    return $tools;
}

/**
 * Help: the command list, or one command group's usage and description (wrapped at 110 columns)
 *
 * @param string|null $group First command word (mcp, check, run, ai, spec)
 *
 * @return string|null null for an unknown group
 */
function koolreport_command_help($commands, $group = null)
{
    $groups = array();
    foreach ($commands as $words => $c) {
        if (isset($c["usage"])) {
            $groups[strtok($words, " ")][$words] = $c;
        }
    }
    if ($group === null) {
        $text = "usage: koolreport <command> [arguments]\n\nCommands:\n";
        foreach ($groups as $name => $members) {
            $first = reset($members);
            // One line per group: its command's summary; the spec group lists its subcommands
            $line = $name === "spec"
                ? "Report specs (koolreport/spec): " . implode(", ", array_map(function ($w) { return substr($w, strpos($w, " ") + 1); }, array_keys($members)))
                : preg_replace('/[:.]\s.*$/s', '', $first["summary"] . " ");   // its first clause
            $text .= sprintf("  %-7s %s\n", $name, $line);
        }
        return $text . "\nkoolreport help <command> shows a command's arguments.\n";
    }
    if (!isset($groups[$group])) {
        return null;
    }
    $usages = array();
    $about = array();
    foreach ($groups[$group] as $words => $c) {
        $usages[] = $c["usage"];
        $about[] = (count($groups[$group]) > 1 ? substr($words, strlen($group) + 1) . ": " : "") . trim($c["summary"] . " " . (isset($c["cli"]) ? $c["cli"] : ""));
    }
    return "usage: " . implode("\n       ", $usages) . "\n\n" . wordwrap(implode("\n\n", $about), 110) . "\n";
}

/**
 * One command's usage line, for usage errors
 */
function koolreport_command_usage($words)
{
    $commands = koolreport_commands();
    return "usage: " . $commands[$words]["usage"] . "\n";
}
