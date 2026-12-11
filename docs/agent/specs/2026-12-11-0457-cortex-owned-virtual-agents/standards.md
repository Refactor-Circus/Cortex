# Standards for Cortex: owned virtual agents

| Standard | File | Source | Why it applies |
| --- | --- | --- | --- |
| http/authorization | vendor/refactor-circus/standards/standards/http/authorization.md | refactor-circus/standards@dev-main | Owner-aware VirtualAgentPolicy (hybrid rule), requests authorize via the policy |
| http/routes | vendor/refactor-circus/standards/standards/http/routes.md | refactor-circus/standards@dev-main | Virtual-agent routes keep their group; owner is input, not a segment |
| http/resources | vendor/refactor-circus/standards/standards/http/resources.md | refactor-circus/standards@dev-main | VirtualAgentResource gains owner fields in schema() |
| models/migrations | vendor/refactor-circus/standards/standards/models/migrations.md | refactor-circus/standards@dev-main | New owner migration, table names from Support\Tables |
| models/stored-identifiers | vendor/refactor-circus/standards/standards/models/stored-identifiers.md | refactor-circus/standards@dev-main | Agents referenced by slug plus owner, never id |
| models/models | vendor/refactor-circus/standards/standards/models/models.md | refactor-circus/standards@dev-main | owner() relation, owner_key maintained by the model |
| data/data-objects | vendor/refactor-circus/standards/standards/data/data-objects.md | refactor-circus/standards@dev-main | Data objects gain ownerType/ownerId |
| actions/actions-events | vendor/refactor-circus/standards/standards/actions/actions-events.md | refactor-circus/standards@dev-main | Actions receive the resolved owner; events carry it |
| architecture/public-api | vendor/refactor-circus/standards/standards/architecture/public-api.md | refactor-circus/standards@dev-main | New owner: argument on the Cortex facade |
| architecture/dependencies | vendor/refactor-circus/standards/standards/architecture/dependencies.md | refactor-circus/standards@dev-main | Shared owner layer; no suite package named |
| testing/arch-tests | vendor/refactor-circus/standards/standards/testing/arch-tests.md | refactor-circus/standards@dev-main | ArchTest still passes (policies, naming) |
| cortex/actions | docs/agent/standards/cortex/actions.md | local | Cortex action conventions for changed actions |
| cortex/http-requests | docs/agent/standards/cortex/http-requests.md | local | One request per operation on the package Request |
| cortex/mcp-tools | docs/agent/standards/cortex/mcp-tools.md | local | Slug-taking tools gain the owner pair |
| cortex/mcp-schemas | docs/agent/standards/cortex/mcp-schemas.md | local | Owner fields described in tool schemas |
| cortex/mcp-http-parity | docs/agent/standards/cortex/mcp-http-parity.md | local | Owner filter parity between HTTP and MCP |
| cortex/mcp-model-binding | docs/agent/standards/cortex/mcp-model-binding.md | local | Slug resolved within the owner |
| cortex/models | docs/agent/standards/cortex/models.md | local | Final model, explicit fillable |
| cortex/sub-agents | docs/agent/standards/cortex/sub-agents.md | local | Owner rules for sub-agent references |
| cortex/publication-cache | docs/agent/standards/cortex/publication-cache.md | local | Cache key includes owner_key |
| cortex/instruction-resolution | docs/agent/standards/cortex/instruction-resolution.md | local | AgentFactory resolves within the owner |
| cortex/testbench-environment | docs/agent/standards/cortex/testbench-environment.md | local | Tests run in the pinned Testbench environment |
| cortex/atrium-screens | docs/agent/standards/cortex/atrium-screens.md | local | Owner column and filter (file missing on main; logged in standards-feedback.md) |
| testing/test-layers | docs/agent/standards/testing/test-layers.md | local | Behavior tested at the action, surfaces test wiring |
