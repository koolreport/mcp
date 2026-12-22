# Change Log

## Version 0.2.0
1. `koolreport check` names the spec node or step (its `"id"`, koolreport/spec 1.0) an error is in
2. The reference lists the spec 1.0 steps `columnsSort`, `jsonSpread`, `shuffle`, `transpose` and `typeAssure`
3. `koolreport spec import` (koolreport/spec 1.0) reads the spec back from an ejected report
4. `koolreport spec convert` and the MCP tool `koolreport_spec_convert` (koolreport/spec 1.0, with nikic/php-parser 5) turn a report written in PHP into a spec, with the list of what was not converted (file, line, code); data source settings are never returned
5. The reference says `{param}` works in widget titles too (koolreport/spec 1.0)
6. The reference lists `{"from": "store"}` data stores; `koolreport_spec_check` passes on the spec's new column warnings (koolreport/spec 1.0)
7. The reference and the tools cover the spec's `"exports"`: PDFs, pictures, Excel, OpenDocument, CSV and JSON files, several of each; `koolreport_spec_convert` takes a report's PDF and Excel views and its export script (koolreport/spec 1.0)

## Version 0.1.0
1. First release: an MCP server that helps AI coding assistants write KoolReport code (class and option lookup, the reference, code checks)
2. `vendor/bin/koolreport`: `mcp`, `check`, `run`, `ai install`, and `spec explain|inputs|eject|check` with koolreport/spec
3. `koolreport check` reports unknown widget and process options, values of the wrong kind and common mistakes before running
4. `koolreport run` runs a report and reports errors, data stores and rendered widgets
5. `koolreport ai install` sets up AGENTS.md, CLAUDE.md, the Claude Code skill, the Cursor rule, Copilot instructions and MCP configs
6. Laravel Boost guideline and skill in `resources/boost`
7. Requires PHP >= 7.0
