# KoolReport with AI assistants

AI coding assistants (Claude Code, Cursor, GitHub Copilot, Codex and others) can write KoolReport reports. Left
alone they guess: class names that do not exist, settings in the wrong shape, a chart that renders empty. KoolReport
gives them what they need to get it right, and gives you ways to check and understand what they wrote.

## What you get

- **Guidance for the assistant**: the KoolReport reference, the mistakes assistants commonly make, and how a
  report is put together, as the files each assistant reads (AGENTS.md, CLAUDE.md, a Claude Code skill, a Cursor
  rule, Copilot instructions; in Laravel, the Laravel Boost guideline and skill).
- **Tools the assistant calls** (an MCP server that runs on your machine): check report code before running it,
  run a report and see its errors and row counts, look up a class, read the reference.
- **Reports as JSON specs** (koolreport/spec): a report described as data instead of code. A spec is validated
  before it runs and cannot run code, so it is a safe thing for an assistant to write, and it explains itself in
  plain language for the person who asked for the report. When a report outgrows the spec, it turns into ordinary
  KoolReport PHP.
- **One command**, `vendor/bin/koolreport`, that does all of this from the terminal too, for you and for CI.

## Set it up in two minutes

KoolReport Pro 7.0 includes it. Otherwise:

```bash
composer require --dev koolreport/mcp
```

Then, in your project root:

```bash
vendor/bin/koolreport ai install            # shows what it would change
vendor/bin/koolreport ai install --write    # writes it
```

It writes the guidance and the MCP server configuration for the assistants your project already uses. Your own text
in those files is never changed. Then ask your assistant for a report, for example "monthly revenue for 2024 by
product line, as a stacked column chart with a table". [Setup](setup.md) has the details for each assistant.

## Without installing anything

Give the assistant the reference written for it: [llms-full.txt](https://www.koolreport.com/llms-full.txt) (the
whole reference) or [llms.txt](https://www.koolreport.com/llms.txt) (a short index). This works in web chat apps too.

## Does it help?

We measure it. Each version is tested on report requests the assistants have not seen, with every page opened in a
real browser and its numbers checked against the database. See [Measured results](measured.md).

## More

- [Setup](setup.md): each assistant, Laravel Boost, Codex and Gemini CLI.
- [Commands and tools](commands.md): what each command and MCP tool does.
- [Privacy and safety](privacy.md): what runs on your machine and what reaches the model.
- [Laravel](laravel.md): Laravel Boost, reports as Laravel pages.
- [Report specs](https://github.com/koolreport/spec): reports as JSON.
