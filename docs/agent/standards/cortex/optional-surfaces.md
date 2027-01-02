---
description: "Cortex's optional surfaces and their strict enabled flags: cortex.mcp.web.enabled, cortex.mcp.local.enabled and cortex.mcp.virtual.enabled; a surface with empty middleware is never registered; new surfaces use cortex.<surface>.enabled. Cortex has no UI surface."
tags: [cortex, config, service-providers, mcp]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "build.md Group 6 Files: registerServeRoute() registers only when enabled === true and middleware non-empty; SERVE_ROUTE name has no cortex. prefix so Scramble leaves it out"
  - "build.md Group 6 deviations: class route action required so route:cache works; route-disabled warning noise left to reviewers"
  - "config/cortex.php lines 323-327 ('virtual' => enabled/route/middleware)"
  - "docs/agent/standards/cortex/optional-surfaces.md (no virtual row)"
---
# Cortex Optional Surfaces

Complements [[service-providers]]: these are the surfaces Cortex can switch off and the config keys that drive them.

## Surfaces

| Surface | Flag | Wiring from config |
|---|---|---|
| MCP web transport | `cortex.mcp.web.enabled` | `cortex.mcp.web.route`, `cortex.mcp.web.middleware` |
| MCP local transport | `cortex.mcp.local.enabled` | `cortex.mcp.local.handle` |
| Virtual MCP servers | `cortex.mcp.virtual.enabled` (default `false`) | `cortex.mcp.virtual.route` (default `mcp/virtual`), `cortex.mcp.virtual.middleware` |

Cortex has no UI surface: a UI is another package that calls the JSON API.

The history route and tool are Keen's, served where Cortex opts in: `cortex.keen.history.routes` and `cortex.keen.history.mcp` (strict booleans, on by default), while `cortex.audit.enabled` is on and Keen's `keen.history.enabled` kill switch allows. Auditing is not optional either: Keen is always installed, and `cortex.audit.enabled` only decides whether Cortex is recorded. Never guard a Keen class with `class_exists()`.

Each suite package's own `cortex` feature (not Cortex's) decides whether Cortex offers that package's server and tools to agents: its `{key}.cortex` flag with Pennant, its `{key}.cortex.enabled` config without it or when the package declares no such feature. Cortex never declares a feature for another package.

## Adding one

- A new optional surface gets a `cortex.<surface>.enabled` flag with the same strict check (`=== true`) and config-driven wiring.
- A surface that serves callers over HTTP is registered only when its middleware list is a non-empty array, so it never runs unauthenticated. The README and the config banner say the middleware must authenticate.
- Its route action is a controller class, never a closure, so `route:cache` works, and registration is skipped while routes are cached.
- A serving route that is not part of the JSON API is named outside `cortex.` (`cortex-mcp.virtual-servers.serve`), so the OpenAPI export leaves it out.

```php
if (config('cortex.mcp.virtual.enabled') !== true || ! is_array($middleware) || $middleware === []) {
    return; // not registered
}
```
