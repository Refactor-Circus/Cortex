---
description: "Cortex's domains (VirtualAgent, ConcreteAgent, Tool, ConcreteServer, VirtualServer, RedirectDomain, Integration), its Mcp/{Tools,Requests} domain subdirectory, top-level package-wide classes, and the stored names it must keep."
tags: [cortex, domains, layout, mcp]
kind: architectural
---
# Cortex Domains

Complements [[domain-modules]]: this is the list of Cortex's domains and the Cortex-only additions to the layout.

## Domains

- `VirtualAgent`: virtual agents, their versions, runtime and providers, and the package-wide reads a UI needs: agent search (`search.index`), runnable agents (`runnable-agents.index`) and the settings summary (`settings-summary.show`), beside `providers.index`.
- `ConcreteAgent`: class-based agents, their registry and overrides.
- `Tool`: the tool registry, tool description overrides, and agent tool calls (`Services\AgentToolCalls`, which enters the `cortex` surface for a call to a registered tool, and `RecordAgentToolCallAction`, which audits it through Keen).
- `ConcreteServer`: class-based (concrete) MCP servers, their registry, instruction overrides and tool overrides. It was called `McpServer`; its class stems (`McpInstruction*`, `McpServer*`) keep that name, and only the namespace and `ConcreteServerServiceProvider` changed.
- `VirtualServer`: database-defined (virtual) MCP servers, optionally owned, their instruction versions, their tool and agent lists, and serving them. `Services\VirtualServerFactory` builds a server's instructions (through `PublicationCache`) and its tools per request; `Support\VirtualMcpServer` (on `Laravel\Mcp\Server`) is the served server, resolved by ULID on the serve route `mcp/virtual/{server}` and checking `connect` on every request; `Http\Controllers\ServeVirtualServerController` is that route's action. The management routes and tools address servers by slug plus owner, never by id; only the serve URL carries the ULID (spec D-101, logged in `standards-feedback.md`).
- `RedirectDomain`: stored OAuth redirect domains and the dynamic client registration controller that accepts them.
- `Integration`: the suite packages Cortex pulls from Keystone's `PackageRegistry`. `Services\PackageIntegrations` (the singleton behind `Cortex::packages()`) holds them and feeds the server and tool registries; `Support\PackageIntegration` reads one package's `{key}.cortex.*`; `IntegrationServiceProvider` adds every package and registers the `McpHooks` instructions and description callbacks. It has no models, routes or MCP tools.

## Extra domain subdirectory

- `Mcp/{Tools,Requests}/` holds a domain's MCP tools and their request classes; see [[mcp-model-binding]] and [[mcp-responses]].
- MCP tools are named `{Verb}{Entity}Tool` (`CreateVirtualAgentTool`).

## Top level

- Package-wide: `Cortex`, `CortexServiceProvider`, `Facades\Cortex`, the base `Http\Request` and `Mcp\Request`, `Mcp\CortexServer`, `Http\Resources\AgentRunResource`, and `Support\` (`PublicationCache`, `WarningLimiter`, `AiToolAsMcpTool`, `AgentAsMcpTool`, `Policies\Policy`). `AgentAsMcpTool` wraps a virtual or concrete agent as an MCP tool taking one `prompt`, capped by its `MAX_PROMPT_LENGTH`; it sits beside `AiToolAsMcpTool` because any domain may serve agents as tools.
- `CortexServiceProvider` also keeps the `Cortex` singleton, the translations, the Cortex MCP server, Cortex's history rule (`Keen::authorizeHistory('cortex', ...)`) and the audit labels of its models (Keen's `AuditHooks::label()`). Cortex opts in to Keen's history route (`Keen::historyRoutes('cortex')`, from the provider) and tool (`Keen::historyTools('cortex')`, in `CortexServer::createContext()`), behind `cortex.keen.history.{routes,mcp}`.
- Cortex has no UI layer: no views, screens or UI controllers. What a UI needs is an endpoint with an MCP tool in a domain, as the three `VirtualAgent` reads above are, never a top-level UI folder.

## Stored names

- The two `ConcreteServer` models keep their pre-rename class names (`RefactorCircus\Cortex\Domains\McpServer\Models\{Entity}`) as their morph aliases through `keepMorphAliases()` in `ConcreteServerServiceProvider`, so stored rows stay uniform. The other models are stored under their own class names.
- The pre-rename names of `Support\Server`, `Concerns\HasVersionedInstructions`, the two models and their two policies stay loadable through the lazy `ConcreteServer/shims.php` autoload fallback until the next major release. No other old name is aliased.
- Tools, servers and agents are stored by their registered names, never their class names.
