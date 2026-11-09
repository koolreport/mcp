<?php
/**
 * Set up this project for AI coding assistants: KoolReport guidance and the KoolReport MCP server.
 *
 *   koolreport ai install [--agents=agents,claude,cursor,copilot] [--write] [--project dir]
 *
 * Without --write it only shows what it would change. Without --agents it sets up AGENTS.md plus the
 * agents the project already uses (CLAUDE.md / .claude, .cursor, .vscode / copilot instructions).
 * Running it again after an update replaces only its own text. In a Laravel app with Laravel Boost, the
 * guidance comes from `php artisan boost:install`; this adds only the MCP config.
 */

// Command line only: when vendor/ is under a web root, a request for this file gets an empty 404
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require __DIR__ . "/../lib/Installer.php";

$args = array_slice($argv, 1);
$command = array_shift($args);
$write = false;
$named = null;
$project = getcwd();
for ($i = 0; $i < count($args); $i++) {
    if ($args[$i] === "--write") {
        $write = true;
    } elseif (strpos($args[$i], "--agents=") === 0) {
        $named = array_filter(explode(",", substr($args[$i], 9)));
    } elseif ($args[$i] === "--project" && isset($args[$i + 1])) {
        $project = $args[++$i];
    } else {
        $command = null;
    }
}
if ($command !== "install" || !is_dir($project)) {
    fwrite(STDERR, "usage: koolreport ai install [--agents=agents,claude,cursor,copilot] [--write] [--project dir]\n");
    exit(2);
}
if ($named !== null && !array_intersect($named, array("agents", "claude", "cursor", "copilot"))) {
    fwrite(STDERR, "--agents takes one or more of: agents, claude, cursor, copilot\n");
    exit(2);
}
$project = realpath($project);
if (!is_file("$project/composer.json")) {
    fwrite(STDERR, "$project has no composer.json: run this from the project root (where vendor/ is), or pass --project\n");
    exit(2);
}
$sources = koolreport_install_sources();
if ($sources === null) {
    fwrite(STDERR, "The assistant files are missing from this installation (resources/assistant).\n");
    exit(1);
}
$agents = koolreport_install_agents($project, $named);
$actions = koolreport_install_plan($project, $agents, $sources);

echo "KoolReport assistant setup for $project (" . implode(", ", $agents) . ")\n";
$changes = 0;
foreach ($actions as $a) {
    printf("  %-7s %-40s %s\n", $a[1], $a[0], $a[3]);
    $changes += in_array($a[1], array("create", "update"), true) ? 1 : 0;
}
if ($write) {
    koolreport_install_apply($project, $actions);
    echo $changes ? "Written: $changes file(s).\n" : "Nothing to change.\n";
} else {
    echo $changes ? "Nothing written yet: run again with --write to apply.\n" : "Nothing to change.\n";
}
echo "\nOther assistants (configured per user, not in the project):\n"
    . "  Codex CLI, ~/.codex/config.toml:   [mcp_servers.koolreport] command = \"php\", args = [\"vendor/bin/koolreport\", \"mcp\"]\n"
    . "  Gemini CLI, ~/.gemini/settings.json: {\"mcpServers\": {\"koolreport\": {\"command\": \"php\", \"args\": [\"vendor/bin/koolreport\", \"mcp\"]}}}\n"
    . "  Both read AGENTS.md (Gemini CLI when \"contextFileName\" includes it).\n";
