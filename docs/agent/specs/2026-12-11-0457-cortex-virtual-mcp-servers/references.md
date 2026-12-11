# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `docs/agent/specs/2026-10-23-1917-virtual-and-concrete-mcp-servers/spec-review.md` ("Carried to the follow-up spec") | Former virtual-server ACs and design | Domain, tables, actions, routes, tools, serving and error rules |
| `docs/agent/specs/2026-10-23-1917-virtual-and-concrete-mcp-servers/decisions.md` (D-002, D-007, D-008, D-010, D-014, D-015, D-016) | Carried decisions | As listed in shape.md |
| NEX-11 spec `2026-12-11-0457-cortex-owned-virtual-agents` (`spec.md`, `decisions.md`) | Owner layer, hybrid policy, `*Owned` abilities, Atrium owner UI | Reuse unchanged |
| `src/Domains/VirtualAgent` | Versioned, published model with policies, actions, HTTP/MCP parity | Shape of `VirtualServer` domain |
| `src/Domains/ConcreteServer` | Server instruction and tool overrides, publication cache | Instruction caching, tool list handling |
| `src/Mcp/CortexServer.php`, Keystone `Mcp\Server` | MCP server base | Base for `VirtualMcpServer` |
| `src/Support/AiToolAsMcpTool.php` | Wrapping AI tools for MCP | Pattern for `AgentAsMcpTool` |
| `atrium/src/pages/virtual-agents/*`, `atrium/src/pages/servers/*` | Existing screens | Index, create, edit, versions with publish |
