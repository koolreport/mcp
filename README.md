# KoolReport MCP

Helps AI coding assistants (Claude Code, Cursor, and others that speak the Model Context Protocol) write
KoolReport reports that work the first time. Install it in a project that uses KoolReport:

```bash
composer require --dev koolreport/mcp
```

## Set up your assistants in one step

```bash
vendor/bin/koolreport ai install            # shows what it would change
vendor/bin/koolreport ai install --write    # writes it
```

It writes the KoolReport guidance and this MCP server's config for the assistants your project uses:
AGENTS.md (read by Codex, Cursor, Copilot and others), CLAUDE.md, the Claude Code skill (`.claude/skills/koolreport`)
and `.mcp.json`, the Cursor rule and `.cursor/mcp.json`, Copilot's `.github/copilot-instructions.md` and
`.vscode/mcp.json`. Which ones: AGENTS.md always, the others when the project already has their files, or name
them with `--agents=agents,claude,cursor,copilot`.

- Guidance goes between `koolreport-guidelines` markers; your own text in those files is never changed, and
  running it again after an update replaces only that block.
- MCP config files get one `koolreport` server; other servers are kept, and a file that is not valid JSON is
  left alone.
- In a Laravel app with Laravel Boost, run `php artisan boost:install` and select koolreport/pro (or
  koolreport/laravel) for the guidance; `koolreport ai install` then adds only the MCP config.
- Codex CLI and Gemini CLI keep MCP servers in your user config: the command prints the lines to add.

## Use it with an assistant

The server speaks the open Model Context Protocol over stdio, so it works with any assistant that can run a
local MCP server. Run the commands from your project root (where `vendor/` is).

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

**OpenAI Codex CLI**: `~/.codex/config.toml`

```toml
[mcp_servers.koolreport]
command = "php"
args = ["vendor/bin/koolreport", "mcp"]
```

**Gemini CLI**: `~/.gemini/settings.json`

```json
{"mcpServers": {"koolreport": {"command": "php", "args": ["vendor/bin/koolreport", "mcp"]}}}
```

**Windsurf, Cline, Continue, Zed, JetBrains AI Assistant**: add an MCP server in the tool's settings with
command `php` and arguments `vendor/bin/koolreport` and `mcp`.

These formats are the ones each tool documents at the time of writing; check its current docs if one does
not load. Web chat apps (ChatGPT, Claude.ai in the browser) connect to hosted MCP servers only, so they
cannot use this local server. Use `koolreport check` there or point them at the reference below.

The server gives the assistant these tools, each named after the command that does the same on the command
line (`koolreport check` is `koolreport_check`, `koolreport spec explain` is `koolreport_spec_explain`):

| tool | what it does |
|---|---|
| `koolreport_check` | Checks report code without running it. It flags classes that do not exist (with the class that was meant), wrong parameter shapes, export calls that name no data store, and pitfalls of specific KoolReport versions |
| `koolreport_find_class` | Says whether a class exists in your installed version; if not, what was probably meant |
| `koolreport_spec_check` | Validates a declarative report spec ([koolreport/spec](https://github.com/koolreport/spec)) before it runs, every problem with its path; pass `extensions` with the names your project registers in PHP |
| `koolreport_spec_explain` | Says what a spec does in plain language (inputs, where each number comes from, what each chart shows), to show the person who will rely on it |
| `koolreport_spec_inputs` | A spec's inputs as JSON Schema, with a URL example per input, so an assistant can turn "France, last quarter" into the report's URL |
| `koolreport_spec_eject` | Turns a spec into ordinary KoolReport PHP (also a Laravel report, controller, Blade view and route) |
| `koolreport_reference` | Returns sections of the KoolReport reference (data sources, processes, widgets, pivot, inputs, Excel export, ...) |
| `koolreport_run` | Runs a report of your project and says what happened: PHP errors and exceptions with the line in your code, each data store's row count and columns, data stores the view uses that `setup()` never fills, the widgets rendered. Or fetches a page from your local dev server (`url`, localhost only). A Laravel app is booted first |

And one prompt, `koolreport_plan_report`: from a person's request it asks only what a report spec cannot default
(measure, grain, scope, comparison, audience), writes the spec with the answers recorded in it, checks it and
explains it back.

Classes are read from your project's `vendor/koolreport`, so the answers match the version you have
installed, Pro packages included. The server runs locally over stdio and sends nothing anywhere itself; what a
tool returns goes to your assistant (and so to its model provider).

**About `koolreport_run`:** it executes your project's code against your databases, like opening the page. It
runs in a separate PHP process with a 30-second limit (`KOOLREPORT_RUN_TIMEOUT`), only for files inside the
project, and returns row counts and column names; data rows only when the assistant asks for samples (up to 20
per data store). Use it on your own development machine. To turn it off, start the server with
`KOOLREPORT_MCP_RUN=0`.

## The koolreport command

Everything above is one command, `vendor/bin/koolreport`, for people, for assistants without MCP, and for CI:

```bash
vendor/bin/koolreport help                       # the commands; koolreport help <command> for its arguments
vendor/bin/koolreport check src/Reports          # check code and specs without running them (exit 1 on an error)
vendor/bin/koolreport run app/Reports/SalesReport.php --params '{"year": 2024}' --samples 3   # JSON out
vendor/bin/koolreport ai install --write         # set up assistants (above)
vendor/bin/koolreport mcp                        # the MCP server (assistants start it)
vendor/bin/koolreport spec explain sales.json    # also: spec inputs, spec eject, spec check (koolreport/spec)
```

`check` also validates report specs (`.json` files with a `layout`) when koolreport/spec is installed.
`vendor/bin/koolreport-mcp` and `vendor/bin/koolreport-check`, the commands of 0.1.0, still work.

## Without MCP

The same reference is published for any assistant at https://www.koolreport.com/llms.txt and
https://www.koolreport.com/llms-full.txt.

## Requirements

PHP 7.0 or newer. No other dependencies.
