---
description: "Cortex's runtime failures and their typed exceptions (VirtualAgentNotPublished, VirtualServerNotPublished, CircularAgentReference, AgentNotFound, ToolNotFound, McpServerNotFound), thrown by AgentFactory, VirtualServerFactory and the registries for callers and host apps to catch."
tags: [cortex, errors, exceptions, runtime]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "build.md Group 3 deviations: 'cortex/runtime-exceptions asks for a row for each new runtime exception... No group owns that file'"
  - "build.md Group 10 deviations: runtime-exceptions.md still has no row for VirtualServerNotPublishedException"
  - "post-mortem human_review_delta: runtime-exceptions.md has no row for VirtualServerNotPublishedException"
  - "docs/agent/standards/cortex/runtime-exceptions.md (no row on main)"
  - "src/Domains/VirtualServer/Exceptions/VirtualServerNotPublishedException.php"
---
# Runtime Exceptions

Complements [[exceptions]]: the runtime failures Cortex has and where they come from.

Every one extends the abstract `RefactorCircus\Cortex\Exceptions\CortexException` (on Keystone's `PackageException`), per [[exceptions]]. The not-found exceptions answer 404; the rest answer 409, except `UnexpectedResultException` (a Cortex bug), which answers 500. `tests/ArchTest.php` checks the base.

## Failures

| Condition | Exception | Thrown by |
|---|---|---|
| Virtual agent has no published version | `VirtualAgentNotPublishedException` | `AgentFactory` ([[instruction-resolution]]) |
| Virtual MCP server has no published version | `VirtualServerNotPublishedException` | `VirtualServerFactory::instructions()`, answered by `VirtualMcpServer` ([[mcp-responses]]) |
| Sub-agent cycle found at runtime | `CircularAgentReferenceException` | `AgentFactory` ([[sub-agents]]) |
| Unregistered concrete agent name | `AgentNotFoundException` | `AgentRegistry` |
| Unregistered tool name | `ToolNotFoundException` | `ToolRegistry` |
| Unregistered MCP server name | `McpServerNotFoundException` | `McpServerRegistry` |

## Rules

- These are for system state found mid-execution, where there is no input field to key a 422 on. Input checks in the actions stay field-keyed `ValidationException` guards ([[domain-guards]]).
- Callers catch them by type: the run actions, the virtual MCP server, and host apps that embed `AgentFactory` or the registries directly.
- A new runtime failure gets its own exception in its domain's `Exceptions/` and a row here, in the same change that adds the exception. A spec that adds one lists this file in the task that adds the exception.
- The message comes from a `cortex::` translation and differs from `Unauthorized.` and `Not found.`; `context()` names the record by id, never by content.

```php
throw VirtualServerNotPublishedException::forServer($server); // cortex::virtual-servers.not-published, context ['server_id' => ...]
```
