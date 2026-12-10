---
description: "Cortex's optional surfaces and their strict enabled flags: cortex.mcp.web.enabled and cortex.mcp.local.enabled; new surfaces use cortex.<surface>.enabled. Cortex has no UI surface."
tags: [cortex, config, service-providers, mcp]
kind: convention
---
# Cortex Optional Surfaces

Complements [[service-providers]]: these are the surfaces Cortex can switch off and the config keys that drive them.

## Surfaces

| Surface | Flag | Wiring from config |
|---|---|---|
| MCP web transport | `cortex.mcp.web.enabled` | `cortex.mcp.web.route`, `cortex.mcp.web.middleware` |
| MCP local transport | `cortex.mcp.local.enabled` | `cortex.mcp.local.handle` |

Cortex has no UI surface: a UI is another package that calls the JSON API.

The history route and tool are not Cortex surfaces: Keen serves them, while `cortex.audit.enabled` is on and under Keen's `keen.history.*` switches. Auditing is not optional either: Keen is always installed, and `cortex.audit.enabled` only decides whether Cortex is recorded. Never guard a Keen class with `class_exists()`.

Each suite package's own `{key}.cortex.enabled` (not a Cortex key) decides whether Cortex offers that package's server and tools to agents; it is read with Keystone's `Package::flag()`, like a surface flag.

## Adding one

- A new optional surface gets a `cortex.<surface>.enabled` flag with the same strict check and config-driven wiring.
