# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Domains/RedirectDomain/Http/Requests/RedirectDomainRequest.php`, `Mcp/Requests/RedirectDomainMcpRequest.php` (`ownerRules()`, `owner()`) | Existing owner input on HTTP and MCP | Owner pair validation and resolution; extract into the shared owner layer (D-007) |
| `src/Domains/RedirectDomain/Services/RedirectDomains.php::owner()` | Resolves `owner_type` + `owner_id` to a model | Morph-map aware owner lookup |
| `src/Domains/RedirectDomain/Policies/RedirectDomainPolicy.php::allowsFor()` | v3 owner authorization: scoped ability OR `update` on owner | Base for the hybrid rule (D-003), adding `view` on owner for read/run |
| `src/Domains/RedirectDomain/Models/RedirectDomainModel.php::owner()` | `MorphTo` owner relation | Owner relation on `VirtualAgentModel` |
| `atrium/src/pages/redirect-domains.vue` (owner cell) | Owner rendered in an Atrium table | Owner column on virtual-agent index/detail |
| `../Cortex--2026-11-23-2050-owned-virtual-agents/docs/agent/specs/2026-11-23-2050-owned-virtual-agents/spec.md` | Prior 15-AC spec on v2.0.0 | ACs for schema, API/MCP, sub-agents, cache, facade; build notes on pitfalls |
| `/private/tmp/claude-501/s/948460074844/scratchpad/owned-virtual-agents.patch` (from that worktree) | Prior implementation: `Support/Owners.php`, `Concerns/DescribesOwner.php`, migration `2026_11_23_000001_add_owner_to_cortex_virtual_agents.php`, `tests/Feature/OwnedVirtualAgentsTest.php` | Shapes of the owner layer, migration and tests; rebuild on v3 rather than apply |
| Atrium v3.1.1 (`../Atrium`, `ui/sdk`, `db2d983`) | Latest SDK | Pin target for `atrium/package.json`; `shared_api` stays `2.0` |
