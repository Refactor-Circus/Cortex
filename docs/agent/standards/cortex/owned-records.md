---
description: "Owned records (owner_type, owner_id, owner_key): limits, owner resolution order, hybrid *Owned policy rule, owner-scoped cache keys, orphans handling and test fixtures"
tags: [cortex, owners]
kind: architectural
status: proposed
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
evidence:
  - "decisions.md D-010 (NEX-12 reuses Support\\Owners, ResolvesOwner and the policy helper), D-012, D-015, D-016, D-017, D-021, D-022, D-023"
  - "round-1/gate.md: OwnerLayerTest and RedirectDomainsTest got 422 'owner type must not be greater than 64 characters' because fixtures used VirtualAgentModel as owner"
  - "build.md 'Group 2 (retry)' and 'Rework round 1': fixtures switched to the workbench Organization or a morph alias"
  - "/Users/jay/Projects/packages/Cortex--2026-12-11-0457-cortex-owned-virtual-agents-record/src/Support/Owners.php, src/Support/Concerns/ResolvesOwner.php, src/Support/Policies/AllowsForOwner.php"
---

# Owned Records

A Cortex record that can belong to a host model goes through one shared owner layer; no domain writes its own owner code.

## Columns

- `owner_type` (max 64): a morph alias or an Eloquent model class name, never containing `:`. `owner_id` (max 128): the owner's route key, or else its key. Both or neither.
- `owner_key` string(255), `''` for no owner and `{owner_type}:{owner_id}` otherwise, recomputed by the model on `saving` and never fillable. Uniques are scoped by it: `unique(owner_key, slug)`.
- Limits live in `Support\Owners` (`TYPE_LENGTH`, `ID_LENGTH`, `KEY_LENGTH`) and keep the index within MySQL's utf8mb4 budget.

## Requests

- HTTP and MCP request bases use `Support\Concerns\ResolvesOwner`: `ownerRules()` in `rules()`, `owner()` from `authorize()`.
- A malformed pair answers 422. An owner the caller cannot reach and an owner that does not exist answer alike, 403 (MCP `Unauthorized.`), so ids cannot be probed. An accessible owner without that slug answers 404.
- Without a pair, a slug resolves among unowned records only; it never falls back across owners.

## Policies

- Bundled policies ask `AllowsForOwner::allowsForOwner()`: the ability globally without an owner; with one, the ability in the owner's scope, or the owner's own Gate ability (`view`/`update`). A global grant counts for every owner. Guests are refused for an owner.
- Owned records are asked through `*Owned` abilities, so an owner-unaware host policy fails closed ([[authorization]]). An orphaned or unmapped owner is refused for everyone.

## Around the record

- Cache keys include the owner key ([[publication-cache]]); audit context carries `owner_type`/`owner_id`.
- An unowned record never references an owned one (422).
- Deleting an owner does not cascade; `cortex:virtual-agents:orphans` deletes or reassigns.

## Tests

Owner fixtures are the workbench `Organization` or `User`, or a model named by a morph alias. Never a Cortex model by class name: `VirtualAgentModel`'s is over the 64-character limit.

```php
$agent = VirtualAgentModel::factory()->ownedBy($organization)->create();

return $this->allowsForOwner($user, 'cortex.virtual-agents.view', $agent->owner, 'view');
```
