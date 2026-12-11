---
key: cortex/owned-records
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
rationale: "Group 2's ResolvesOwnedVirtualServer declared server(), which collides with Illuminate Request::server(). The HTTP base could not use the trait and copied the lookup instead, and the all_owners list scope was also copied into two requests. Both were flagged and left as they are. One shared concern per entity, with lookups named after the entity, would have prevented both. The orphans command also gained --servers/--agents."
evidence:
  - "build.md Group 4 deviations: trait's protected server() collides with public Illuminate\\Http\\Request::server(); VirtualServerRequest repeats the lookup as virtualServer()"
  - "build.md Group 4 and Group 5 deviations: listing scope repeated in IndexVirtualServersRequest and ListVirtualServersMcpRequest"
  - "build.md Group 7: analyse reports trait.unused for ResolvesOwnedVirtualServer"
  - "build.md Group 8: orphans command --servers and --agents, ReassignVirtualServersAction"
  - "src/Domains/VirtualServer/Concerns/ResolvesOwnedVirtualServer.php line 53 (server()) vs Http/Requests/VirtualServerRequest.php line 47 (virtualServer())"
---

# Owned Records

A Cortex record that can belong to a host model goes through one shared owner layer; no domain writes its own owner code.

## Columns

- `owner_type` (max 64): a morph alias or an Eloquent model class name, never containing `:`. `owner_id` (max 128): the owner's route key, or else its key. Both or neither.
- `owner_key` string(255), `''` for no owner and `{owner_type}:{owner_id}` otherwise, recomputed by the model on `saving` and never fillable. Uniques are scoped by it: `unique(owner_key, slug)`.
- Limits live in `Support\Owners` (`TYPE_LENGTH`, `ID_LENGTH`, `KEY_LENGTH`) and keep the index within MySQL's utf8mb4 budget.

## Requests

- HTTP and MCP request bases use `Support\Concerns\ResolvesOwner`: `ownerRules()` in `rules()`, `owner()` from `authorize()`.
- Each owned entity has one `Concerns\ResolvesOwned{Entity}` that both its HTTP and its MCP request base use, and one `Concerns\List{Entities}ByOwner` for the `all_owners` / owner-pair list scope. Never copy that logic into a second request.
- The concern's lookup is named after the entity (`agent()`, `virtualServer()`, `allowsOnVirtualServer()`), never a name `Illuminate\Http\Request` already declares (`server()`, `user()`, `route()`, `input()`, `query()`, `header()`): PHP refuses a request class whose trait redeclares one with another signature.
- A malformed pair answers 422. An owner the caller cannot reach and an owner that does not exist answer alike, 403 (MCP `Unauthorized.`), so ids cannot be probed. An accessible owner without that slug answers 404.
- Without a pair, a slug resolves among unowned records only; it never falls back across owners.

```php
trait ResolvesOwnedVirtualServer
{
    protected function virtualServer(): VirtualServerModel { ... } // not server()
}
```

## Policies

- Bundled policies ask `AllowsForOwner::allowsForOwner()`: the ability globally without an owner; with one, the ability in the owner's scope, or the owner's own Gate ability (`view`/`update`). A global grant counts for every owner. Guests are refused for an owner.
- Owned records are asked through `*Owned` abilities, so an owner-unaware host policy fails closed ([[authorization]]). An orphaned or unmapped owner is refused for everyone.

## Around the record

- Cache keys follow [[publication-cache]]; audit context carries `owner_type`/`owner_id`.
- An unowned record never references an owned one, and an owned one never references another owner's (422).
- Deleting an owner does not cascade; `cortex:virtual-agents:orphans` (`--agents`, `--servers`) deletes or reassigns through each entity's `Reassign{Entities}Action`, agents first.

## Tests

Owner fixtures are the workbench `Organization` or `User`, or a model named by a morph alias. Never a Cortex model by class name: `VirtualAgentModel`'s is over the 64-character limit.

```php
$agent = VirtualAgentModel::factory()->ownedBy($organization)->create();

return $this->allowsForOwner($user, 'cortex.virtual-agents.view', $agent->owner, 'view');
```
