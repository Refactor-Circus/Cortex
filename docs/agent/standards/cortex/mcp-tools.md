---
description: "Cortex MCP tools are declarative shells on Keystone's Mcp\\Tool that delegate to a {Verb}{Entity}McpRequest; every tool is listed in CortexServer::TOOLS; outputSchema() only on tools that answer structured content; schema() and rules() describe the same fields, with rules from {Action}Data::rules()."
tags: [cortex, mcp, tools, requests]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "decisions.md D-112"
  - "build.md Group 5 deviations: delete-virtual-server-tool declares no outputSchema(); HistoryTest pins TOOLS at 33, now 42; plural list tool names"
  - "build.md Group 10 deviations: AGENTS.md still says TOOLS (33)"
  - "CLAUDE.md still says 'TOOLS (33)'"
---
# MCP Tools

Cortex's MCP surface mirrors its HTTP requests: the tool is a shell, the MCP request does the work. Complements [[data-objects]], [[mcp-model-binding]], [[mcp-schemas]] and [[mcp-responses]].

## Tool shells

- A tool declares only its `#[Description]`, `schema()`, `outputSchema()` when it has one, and a one-line `handle()` that returns `$request->persist()`. No queries, validation or action calls in a tool.

```php
#[Description('Create a Cortex virtual agent. ...')]
final class CreateVirtualAgentTool extends Tool
{
    public function handle(CreateVirtualAgentMcpRequest $request): Response|ResponseFactory
    {
        return $request->persist();
    }

    public function schema(JsonSchema $schema): array { ... }
}
```

## Output schemas

- A tool that answers structured content declares `outputSchema()`: `XResource::structuredSchema($schema)`, or `collectionSchema($schema, ListXData::pagination())` for a paginated list.
- A tool that answers text declares none. Delete tools answer text (`Virtual agent deleted.`), as their HTTP route answers 204 with no body, so they have no output schema.
- `tests/Feature/Mcp/OutputSchemaTest.php` counts the structured tools; a new structured tool raises the count.

## Naming

- Tool names are `{verb}-{entity}-tool`, with a plural entity for lists: `list-virtual-servers-tool`, `list-virtual-server-versions-tool`.

## Base classes

- Cortex's own tools extend `RefactorCircus\Keystone\Mcp\Tool`, not Laravel's `Tool` directly: it carries the versioned description support through Cortex's overrides.
- Application tools extend `RefactorCircus\Cortex\Domains\Tool\Support\Tool` instead, since Keystone's base only serves suite packages.
- MCP requests extend `RefactorCircus\Cortex\Mcp\Request` (on Keystone's `Mcp\Requests\Request`), whose final `persist()` runs authorize, validate and not-found handling; never re-implement it in a tool or request.

## Requests

- `rules()` returns the action input's `{Action}Data::rules()` (plus identifier rules from the per-model base), never inline rules, as [[data-objects]] requires; `handle(array $validated)` builds the input with `fromValidated()` and calls the action.

## Registration

- List every tool in `CortexServer::TOOLS`; the server offers them behind ToolSearch. A change to `TOOLS` also updates every place that states its count (README, UPGRADE, the Boost skill, `AGENTS.md`/`CLAUDE.md`), and tests read the count from `count(CortexServer::TOOLS)`, never a literal.
- Declare no history tool in `TOOLS`: `CortexServer::createContext()` adds Keen's history tool for `cortex` to the ToolSearch group with `Keen::historyTools('cortex')`, while `cortex.keen.history.mcp` is on and Cortex audits.
- `CortexServer::TOOLS` are never offered to agents: the `Integration` domain skips Cortex's own package.

## Schema and rules in step

- `schema()` and `rules()` describe the same fields: the schema is what the calling model sees, the rules are what is enforced. Change both together or they drift.
