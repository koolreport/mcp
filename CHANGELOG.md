# Change Log

## Unreleased
1. `koolreport_check_spec` and `koolreport-check` also report warnings from koolreport/spec 0.2 (things that run but are probably not meant, e.g. an "All" choice that matches nothing).
2. Laravel: rules for a report with no data sources (add `koolreport\laravel\Friendship`), `{{ $report->render(true) }}`
   in Blade (escapes the report) and `render()` echoed before returning a view; the reference has a Laravel section.
   `--root` and `KOOLREPORT_ROOT` accept the project directory as well as `vendor/koolreport`. A warning for
   `"assets"` set next to Friendship (fails in a fresh app).
3. An unknown trait (`use X;` inside a class) is an error, not an "imported but not used" warning.
4. `koolreport_run` (and `vendor/bin/koolreport-run`): runs a report of the project in a child process and reports
   errors and exceptions (with the line in the project's code), data stores (rows, columns, optional samples),
   data stores the view uses that setup never fills, and the widgets rendered; boots a Laravel app first; or
   fetches a localhost page. `KOOLREPORT_MCP_RUN=0` turns it off, `KOOLREPORT_RUN_TIMEOUT` sets the limit.
5. `vendor/bin/koolreport-ai install [--write]`: writes the KoolReport guidance (AGENTS.md, CLAUDE.md, Copilot
   instructions, between markers), the Claude Code skill, the Cursor rule and the MCP config (.mcp.json,
   .cursor/mcp.json, .vscode/mcp.json) for the assistants a project uses; with Laravel Boost, only the MCP config.
6. Spec tools `koolreport_spec_explain`, `koolreport_spec_inputs` (JSON Schema), `koolreport_spec_eject` (also
   Laravel) and the prompt `koolreport_plan_report`. A tool that throws answers with the error instead of stopping
   the server (koolreport_check_spec stopped it on a spec with a join feeding a drill level).
7. `koolreport_check_spec` takes `"extensions"`: the names a project registers in PHP (steps, functions, layout),
   so a spec using them is checked as valid.

## Version 0.1.0
1. First release: the MCP server (`koolreport_check`, `koolreport_check_spec`, `koolreport_find_class`, `koolreport_reference`) and the `koolreport-check` command.
