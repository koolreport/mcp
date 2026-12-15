# Change Log

## Version 0.1.0
1. First release: an MCP server that helps AI coding assistants write KoolReport code (class and option lookup, the reference, code checks)
2. `vendor/bin/koolreport`: `mcp`, `check`, `run`, `ai install`, and `spec explain|inputs|eject|check` with koolreport/spec
3. `koolreport check` reports unknown widget and process options, values of the wrong kind and common mistakes before running
4. `koolreport run` runs a report and reports errors, data stores and rendered widgets
5. `koolreport ai install` sets up AGENTS.md, CLAUDE.md, the Claude Code skill, the Cursor rule, Copilot instructions and MCP configs
6. Laravel Boost guideline and skill in `resources/boost`
7. Requires PHP >= 7.0
