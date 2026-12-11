Risk: high

## What changed
- Schema: a new migration adds `owner_type`, `owner_id` and `owner_key` to the virtual agents table. It replaces the unique index on `slug` with one on (`owner_key`, `slug`).
- Shared owner layer: `Support\Owners`, the `ResolvesOwner` concern on both request bases, and the `AllowsForOwner` policy helper. Redirect domains now use it.
- Virtual agents: every route and MCP tool takes an optional owner pair as a lookup key. The `{agent}` route parameter is now a string that the request resolves, no longer a bound model.
- List endpoints: they gain `all_owners`, and settings-summary gains `can_list_all_owners`.
- Authorization: new `*Owned` policy abilities. Sub-agent resolution is owner-aware, the publication cache key includes `owner_key`, the `Cortex` facade gains `owner:`, and Keen entries carry the owner.
- New command `cortex:virtual-agents:orphans`, with a reassign action.
- Atrium: SDK bumped to v3.1.1, with an owner column, filter, search and picker support. `dist/atrium`, `openapi.json` and `client/src/schema.d.ts` are regenerated.
- Docs: CHANGELOG, README, UPGRADE and policies docs.

## Why
NEX-11: Troupe needs per-workspace private virtual agents. Calls that name no owner behave as in v3.0.2. The shared owner layer is built so NEX-12 (owned servers) can reuse it (D-010).

Decisions that shaped it:
- D-003: hybrid authorization.
- D-011: `all_owners` is a separate boolean, not a sentinel value.
- D-012: redirect domains answer 422 for a half-named owner.
- D-014 and D-020: new `*Owned` abilities, so host policies fail closed.
- D-015: a global ability is a superset of the scoped one.
- D-016: cleanup is an explicit command, with no cascade.
- D-017: unowned agents cannot reference owned agents.
- D-018 and D-025: history gating.
- D-021: 403 for an inaccessible or nonexistent owner, so owner ids cannot be probed.
- D-023: length limits.

## Look at
- `database/migrations/2026_12_11_000001_add_owner_to_cortex_virtual_agents.php:33`: the index swap, `down()` data loss, and idempotence under renamed tables.
- `src/Domains/VirtualAgent/Policies/VirtualAgentPolicy.php:81`: the `*Owned` abilities and the hybrid rule. Check that a host policy fails closed and that global abilities act as a superset.
- `src/Support/Concerns/ResolvesOwner.php:46`: the order of syntax, authorization and existence checks. A missing owner must be indistinguishable from an unauthorized caller.
- `src/Domains/VirtualAgent/Concerns/ResolvesOwnedVirtualAgent.php:40`: every slug lookup is scoped by owner. A miss here leaks or mis-resolves agents.
- `src/Domains/VirtualAgent/Console/OrphanedVirtualAgentsCommand.php`: a destructive command, with unmapped types and `--include-unmapped`.

## Tested
Gate round 2 passed: phpstan, pint, pest (1343 tests, 100% coverage) and `ringside check`.

| AC | Tests |
|---|---|
| 1 | `OwnerMigrationTest`, `OwnedVirtualAgentsRenamedTablesTest` |
| 2 | `OwnedVirtualAgentModelTest` |
| 3 | `OwnerLayerTest`, `RedirectDomainOwnerTest` |
| 4 | `OwnedRedirectDomainPolicyTest`, `ArchTest` |
| 5-7, 9, 10 | `OwnedVirtualAgentsTest`, `OwnedVirtualAgentsParityTest` |
| 8 | `OwnedVirtualAgentRoutesEnumerationTest` |
| 11 | `OwnedSubAgentsTest` |
| 12 | `SettingsSummaryTest`, `ShowSettingsSummaryActionsTest` |
| 13-15, 17 | `OwnedVirtualAgentPolicyTest` |
| 16 | `OwnedAuthorizationCountTest` |
| 18 | `RuntimeTest` |
| 19 | `PublicationCacheTest`, `PublicationCacheKeyTest` |
| 20 | `AgentRunAuditTest`, `AuditLabelsTest`, `HistoryTest` |
| 21 | `OrphanedVirtualAgentsCommandTest` |
| 22-24 | `atrium-pin`, `virtual-agents`, `virtual-agent`, `search` and `run` vitest suites, plus `AtriumModuleTest` |
| 25 | `OpenApiTest` |
| 26 | `DocsTest` |
| 27 | `ArchTest`, `OwnedVirtualAgentsParityTest` |

## Risks
- Rolling deploys: old and new code are incompatible once the unique index and cache keys change. Run the migration first, expect a cold publication cache, and keep old processes off. The MySQL index requirement is in the upgrade notes.
- Breaking changes for hosts:
  - Host policies need the `*Owned` abilities to allow owned agents. Without them, owned agents are refused.
  - The `{agent}` route parameter is now a string, so middleware that reads it as a model must resolve it itself.
  - Redirect-domain `owner_type` and `owner_id` maximums drop from 255 to 64 and 128, and a half-named owner answers 422 instead of 404.
- Consumers (Troupe and others) are not tested here. This job did not check whether Impex, PennantPlus, Polycart, Roster, Showroom or Troupe use the `{agent}` model binding.
- Owner id reuse: a new owner with a dead owner's id inherits that owner's agents. Documented, and the orphans command is the mitigation.
- A morph-map change leaves stale `owner_key` values. Writes that bypass the model do not recompute `owner_key`. Both are documented.
- Atrium SDK bump: the pin is a commit hash, and the build output is large generated code in `dist/atrium`.
- Nits: 0. No open findings in the round 2 gate.
