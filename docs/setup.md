# Setup

KoolReport Pro 7.0 includes koolreport/mcp. In a project without Pro, or to add it on its own:

```bash
composer require --dev koolreport/mcp
```

It needs PHP 7.0 or newer and nothing else. Run the commands below from your project root, where `vendor/` is.

## One step for every assistant

```bash
vendor/bin/koolreport ai install            # shows what it would change
vendor/bin/koolreport ai install --write    # writes it
```

It sets up the assistants your project uses:

| assistant | guidance | MCP server config |
|---|---|---|
| any (Codex, Cursor, Copilot, Gemini CLI and others read it) | `AGENTS.md` | |
| Claude Code | `CLAUDE.md`, the skill in `.claude/skills/koolreport` | `.mcp.json` |
| Cursor | `.cursor/rules/koolreport.mdc` | `.cursor/mcp.json` |
| GitHub Copilot (VS Code) | `.github/copilot-instructions.md` | `.vscode/mcp.json` |

`AGENTS.md` is always set up; the others when the project already has their files, or name them:
`--agents=agents,claude,cursor,copilot`.

- The guidance goes between `koolreport-guidelines` markers. Your own text in those files is never changed, and
  running the command again after an update replaces only that block.
- The skill and the Cursor rule are replaced only while they are still the installer's own; a file you wrote in
  their place is left alone.
- MCP config files get one `koolreport` server. Other servers are kept, and a file that is not valid JSON is left
  alone (add the server by hand).

After setting up, start a new session of your assistant. Claude Code asks once whether to use the `koolreport`
server from `.mcp.json`; in Cursor and VS Code, enable it in the MCP settings.

## Laravel

In a Laravel app with [Laravel Boost](https://laravel.com/docs/boost), Boost writes the guidance:

```bash
php artisan boost:install        # select koolreport/pro (or koolreport/laravel)
vendor/bin/koolreport ai install --write
```

`koolreport ai install` then adds only the MCP server config. See [Laravel](laravel.md).

## Each assistant by hand

The server speaks the open Model Context Protocol over stdio, so any assistant that can start a local MCP server
can use it. The command is `php vendor/bin/koolreport mcp`, run in the project root.

**Claude Code**

```bash
claude mcp add koolreport -- php vendor/bin/koolreport mcp
```

**Cursor**: `.cursor/mcp.json`

```json
{"mcpServers": {"koolreport": {"command": "php", "args": ["vendor/bin/koolreport", "mcp"]}}}
```

**VS Code (GitHub Copilot agent mode)**: `.vscode/mcp.json`

```json
{"servers": {"koolreport": {"command": "php", "args": ["vendor/bin/koolreport", "mcp"]}}}
```

**OpenAI Codex CLI**: `~/.codex/config.toml` (per user)

```toml
[mcp_servers.koolreport]
command = "php"
args = ["vendor/bin/koolreport", "mcp"]
```

**Gemini CLI**: `~/.gemini/settings.json` (per user)

```json
{"mcpServers": {"koolreport": {"command": "php", "args": ["vendor/bin/koolreport", "mcp"]}}}
```

**Windsurf, Cline, Continue, Zed, JetBrains AI Assistant**: add an MCP server in the tool's settings with command
`php` and arguments `vendor/bin/koolreport` and `mcp`.

These formats are the ones each tool documents at the time of writing; check its current docs if one does not load.
Codex CLI and Gemini CLI keep MCP servers in your user settings, so add the server while you work in a KoolReport
project. Both read `AGENTS.md` (Gemini CLI when its `contextFileName` includes it).

## Web chat apps

ChatGPT and Claude.ai in the browser connect only to hosted MCP servers, so they cannot use this local one. Give
them the reference instead: [llms-full.txt](https://www.koolreport.com/llms-full.txt). Check what they write with
`vendor/bin/koolreport check`.

## Updating

After `composer update`, run `vendor/bin/koolreport ai install --write` again: it replaces only its own text, so the
guidance matches the version you have. The MCP tools always answer for the installed version, since they read your
project's `vendor/koolreport`.
