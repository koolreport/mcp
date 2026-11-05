<?php
/**
 * Sets up a project for AI coding assistants (vendor/bin/koolreport ai install): the KoolReport guidance
 * and the MCP server config for the agents the project uses, from the same build as llms.txt.
 *
 * Guidance goes between markers in AGENTS.md, CLAUDE.md and .github/copilot-instructions.md; only that
 * text is ever replaced. Files the installer owns (the skill, the Cursor rule) are replaced only when
 * they are still the installer's. MCP config files get one "koolreport" server entry; other servers and
 * keys are kept, and a file that is not valid JSON is left alone.
 */

// A block is found by the start of its first marker, so blocks written with older marker text are replaced too.
const KOOLREPORT_BLOCK_OPEN = "<!-- koolreport-guidelines:start";
const KOOLREPORT_BLOCK_START = "<!-- koolreport-guidelines:start (written by vendor/bin/koolreport ai install; text between these markers is replaced on update) -->";
const KOOLREPORT_BLOCK_END = "<!-- koolreport-guidelines:end -->";

/**
 * The texts to install, from the koolreport/mcp package (resources/) or the tools/llms build
 *
 * @param string $base The directory holding lib/ (tools/llms or the package root)
 *
 * @return array|null body, skill, reference, cursor; null if a file is missing
 */
function koolreport_install_sources($base)
{
    $files = is_dir("$base/resources/assistant")
        ? array("body" => "resources/assistant/AGENTS.md", "skill" => "resources/assistant/SKILL.md",
            "cursor" => "resources/assistant/koolreport.mdc", "reference" => "resources/reference.md")
        : array("body" => "build/AGENTS.koolreport.md", "skill" => "build/skill/koolreport/SKILL.md",
            "cursor" => "build/cursor/koolreport.mdc", "reference" => "build/llms-full.txt");
    $sources = array();
    foreach ($files as $key => $file) {
        if (!is_file("$base/$file")) {
            return null;
        }
        $sources[$key] = file_get_contents("$base/$file");
    }
    return $sources;
}

/**
 * The agents to set up: those named, or AGENTS.md plus the ones the project already uses
 *
 * @return array Agent keys: agents, claude, cursor, copilot
 */
function koolreport_install_agents($project, $named = null)
{
    $known = array("agents", "claude", "cursor", "copilot");
    if ($named !== null) {
        return array_values(array_intersect($known, $named));
    }
    $agents = array("agents");   // AGENTS.md: read by Codex, Cursor, Copilot, Gemini CLI (if set), Zed, ...
    if (is_file("$project/CLAUDE.md") || is_dir("$project/.claude") || is_file("$project/.mcp.json")) {
        $agents[] = "claude";
    }
    if (is_dir("$project/.cursor")) {
        $agents[] = "cursor";
    }
    if (is_file("$project/.github/copilot-instructions.md") || is_dir("$project/.vscode")) {
        $agents[] = "copilot";
    }
    return $agents;
}

/**
 * Text with the KoolReport block added or replaced
 */
function koolreport_install_block($existing, $body)
{
    $block = KOOLREPORT_BLOCK_START . "\n" . rtrim($body) . "\n" . KOOLREPORT_BLOCK_END;
    if ($existing === null || trim($existing) === "") {
        return $block . "\n";
    }
    $start = strpos($existing, KOOLREPORT_BLOCK_OPEN);
    $end = strpos($existing, KOOLREPORT_BLOCK_END);
    if ($start !== false && $end !== false && $end > $start) {
        return substr($existing, 0, $start) . $block . substr($existing, $end + strlen(KOOLREPORT_BLOCK_END));
    }
    return rtrim($existing) . "\n\n" . $block . "\n";
}

/**
 * A JSON config with the koolreport MCP server added; null if the file is not a JSON object
 */
function koolreport_install_mcp_json($existing, $key)
{
    $config = $existing === null || trim($existing) === "" ? array() : json_decode($existing, true);
    if (!is_array($config) || ($config && array_keys($config) === range(0, count($config) - 1))) {
        return null;
    }
    if (!isset($config[$key]) || !is_array($config[$key])) {
        $config[$key] = array();
    }
    $server = array("command" => "php", "args" => array("vendor/bin/koolreport", "mcp"));
    if (isset($config[$key]["koolreport"]) && $config[$key]["koolreport"] == $server) {
        return $existing;
    }
    $config[$key]["koolreport"] = $server;
    return json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

/**
 * What installing would do, file by file
 *
 * @return array List of [path (relative), action: create|update|same|skip, content (null for skip), note]
 */
function koolreport_install_plan($project, $agents, $sources)
{
    $boost = is_dir("$project/vendor/laravel/boost");
    $read = function ($rel) use ($project) {
        return is_file("$project/$rel") ? file_get_contents("$project/$rel") : null;
    };
    $actions = array();
    $add = function ($rel, $content, $note) use (&$actions, $read) {
        $old = $read($rel);
        if ($content === null) {
            $actions[] = array($rel, "skip", null, $note);
        } else {
            $actions[] = array($rel, $old === null ? "create" : ($old === $content ? "same" : "update"), $content, $note);
        }
    };
    // A file the installer owns is replaced only while it is still the installer's (or absent).
    $owned = function ($rel, $content, $note, $mark) use ($add, $read) {
        $old = $read($rel);
        if ($old !== null && $old !== $content && strpos($old, $mark) === false) {
            $add($rel, null, "exists and was not written by this installer: left alone");
            return;
        }
        $add($rel, $content, $note);
    };
    $block = function ($rel) use ($add, $read, $sources, $boost) {
        if ($boost) {
            $add($rel, null, "Laravel Boost writes the guidance here: run php artisan boost:install and select koolreport/pro or koolreport/laravel");
            return;
        }
        $add($rel, koolreport_install_block($read($rel), $sources["body"]), "KoolReport guidance block (the rest of the file is kept)");
    };
    $mcp = function ($rel, $key) use ($add, $read) {
        $content = koolreport_install_mcp_json($read($rel), $key);
        $add($rel, $content, $content === null ? "not a JSON object: left alone, add the server by hand" : "MCP server \"koolreport\" (other servers kept)");
    };

    if (in_array("agents", $agents, true)) {
        $block("AGENTS.md");
    }
    if (in_array("claude", $agents, true)) {
        $block("CLAUDE.md");
        if (!$boost) {
            $owned(".claude/skills/koolreport/SKILL.md", $sources["skill"], "Claude Code skill", "name: koolreport");
            $owned(".claude/skills/koolreport/reference.md", $sources["reference"], "the full reference, read by the skill", "# KoolReport");
        }
        $mcp(".mcp.json", "mcpServers");
    }
    if (in_array("cursor", $agents, true)) {
        if (!$boost) {
            $owned(".cursor/rules/koolreport.mdc", $sources["cursor"], "Cursor rule", "KoolReport");
        }
        $mcp(".cursor/mcp.json", "mcpServers");
    }
    if (in_array("copilot", $agents, true)) {
        $block(".github/copilot-instructions.md");
        $mcp(".vscode/mcp.json", "servers");
    }
    return $actions;
}

/**
 * Write the planned files
 */
function koolreport_install_apply($project, $actions)
{
    foreach ($actions as $a) {
        if ($a[1] === "create" || $a[1] === "update") {
            $path = "$project/{$a[0]}";
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }
            file_put_contents($path, $a[2]);
        }
    }
}
