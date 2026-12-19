# Privacy and safety

## What runs where

- The MCP server and the `koolreport` command run on your machine, in your project. They send nothing anywhere
  themselves and need no account or key.
- What a tool returns goes to your assistant, and so to the assistant's model provider, like any file the assistant
  reads. The guidance files are plain text in your project, read the same way.

## What each tool can see and do

| tool | reads | runs your code | what it returns |
|---|---|---|---|
| `koolreport_check`, `koolreport_spec_check` | the code or spec the assistant passes, the KoolReport classes in `vendor/koolreport` | no | problems with their line or path |
| `koolreport_find_class`, `koolreport_reference` | the KoolReport classes and the reference | no | class names, reference text |
| `koolreport_spec_explain`, `koolreport_spec_inputs`, `koolreport_spec_eject` | the spec the assistant passes | no | text, a JSON Schema, PHP files (credentials are never written) |
| `koolreport_spec_convert` | the report files the assistant passes (parsed, never run) | no | a spec and what was not converted; data source settings are never returned |
| `koolreport_run` | a report file of your project | **yes** | errors, row counts, column names and types, widgets rendered; data rows only when asked |

## koolreport_run

It runs your report like opening its page: your code, against your databases.

- In a separate PHP process with a time limit of 30 seconds (`KOOLREPORT_RUN_TIMEOUT` changes it).
- Only for files inside the project (the directory the server started in, or `KOOLREPORT_PROJECT`), never in
  `vendor/`.
- It returns row counts and column names. Data rows go to the model only when the assistant asks for samples (up to
  20 per data store); the tool's description tells it that rows are your data.
- With `url` it fetches a page from your local development server (localhost or 127.0.0.1 only).
- Use it on your own development machine, with development data. To turn it off, start the server with
  `KOOLREPORT_MCP_RUN=0`: the tool is then neither listed nor callable.

## Reports as specs

A report spec (koolreport/spec) is data, not code, so a spec written by an assistant, or by an end user, cannot run
code:

- It is validated before anything runs; a spec with any problem does not run.
- It reaches data only through the data sources you configure in PHP; it holds no credentials.
- Values from the URL and the input form go into SQL only as bound parameters.
- Expressions are evaluated by a small interpreter, never with `eval()`, and can call only their own functions and
  the ones you register.
- Strict mode, for specs written by end users: no SQL and no JavaScript, only the datasets you provide.
- Anything a spec cannot say is written in PHP by a developer and registered under a name; a name that is not
  registered is an error.

See [Report specs](https://github.com/koolreport/spec) for the format.
