# Policies

Cortex registers a policy for each of its models from `cortex.policies`, and the JSON API and MCP tools check every call that touches a model through the Gate:

```php
'policies' => [
    VirtualAgentModel::class => \RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy::class,
    VirtualAgentVersionModel::class => \RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentVersionPolicy::class,
    ConcreteAgentOverrideModel::class => \RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverridePolicy::class,
    ConcreteAgentOverrideVersionModel::class => \RefactorCircus\Cortex\Domains\ConcreteAgent\Policies\ConcreteAgentOverrideVersionPolicy::class,
    ToolDescriptionModel::class => \RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionPolicy::class,
    ToolDescriptionVersionModel::class => \RefactorCircus\Cortex\Domains\Tool\Policies\ToolDescriptionVersionPolicy::class,
    McpInstructionModel::class => \RefactorCircus\Cortex\Domains\ConcreteServer\Policies\McpInstructionPolicy::class,
    McpInstructionVersionModel::class => \RefactorCircus\Cortex\Domains\ConcreteServer\Policies\McpInstructionVersionPolicy::class,
    RedirectDomainModel::class => \RefactorCircus\Cortex\Domains\RedirectDomain\Policies\RedirectDomainPolicy::class,
    VirtualServerModel::class => \RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerPolicy::class,
    VirtualServerVersionModel::class => \RefactorCircus\Cortex\Domains\VirtualServer\Policies\VirtualServerVersionPolicy::class,
],
```

A model your published `cortex.policies` leaves out keeps its bundled policy, so a config published before 3.2 still covers virtual servers.

## What the bundled policies allow

Most of Cortex's records have no owner: overrides and unowned agents are shared configuration, so there is no "owner may do anything" rule to apply. Virtual agents, virtual MCP servers and redirect domains may belong to an owner, any model of yours; those follow the hybrid rule in [Owned virtual agents](#owned-virtual-agents) and [Virtual MCP servers](#virtual-mcp-servers). Otherwise:

- **`VirtualAgentPolicy`, `ConcreteAgentOverridePolicy`, `ToolDescriptionPolicy`, `McpInstructionPolicy`, `VirtualServerPolicy`** ask a named ability globally through Keystone's `Permissions`: the role store when one is installed (Guardian), otherwise your Gate, so an ability you never define is refused. Guests are refused. The [README's Permissions table](../README.md#permissions) lists the abilities and the default roles they go to.

| Policy | `viewAny`, `view` | `create` | `update` | `delete` | Other |
| --- | --- | --- | --- | --- | --- |
| `VirtualAgentPolicy` | `cortex.virtual-agents.view` | `cortex.virtual-agents.create` | `cortex.virtual-agents.update` | `cortex.virtual-agents.delete` | `run`: `cortex.virtual-agents.run` |
| `ConcreteAgentOverridePolicy` | `cortex.concrete-agents.view` | `cortex.concrete-agents.update` | `cortex.concrete-agents.update` | `cortex.concrete-agents.delete` | `run`: `cortex.concrete-agents.run` |
| `ToolDescriptionPolicy` | `cortex.tools.view` | `cortex.tools.update` | `cortex.tools.update` | `cortex.tools.delete` | |
| `McpInstructionPolicy` | `cortex.servers.view` | `cortex.servers.update` | `cortex.servers.update` | `cortex.servers.delete` | `updateTools`: `cortex.servers.manage-tools` |
| `RedirectDomainPolicy` | `cortex.redirect-domains.view` | `cortex.redirect-domains.create` | | `cortex.redirect-domains.delete` | in the owner's scope for an owned domain, or whoever may `update` the owner |
| `VirtualServerPolicy` | `cortex.virtual-servers.view` | `cortex.virtual-servers.create` | `cortex.virtual-servers.update` | `cortex.virtual-servers.delete` | `connect`: `cortex.virtual-servers.connect` |

- **`VirtualAgentVersionPolicy`, `ConcreteAgentOverrideVersionPolicy`, `ToolDescriptionVersionPolicy`, `McpInstructionVersionPolicy`, `VirtualServerVersionPolicy`** ask the Gate about the parent virtual agent, virtual server or override. Listing or reading versions needs `view` on the parent. Adding or publishing a version needs `update` on the parent. Versions are immutable, so no ability changes or deletes one.

Because version policies go through the Gate, replacing the virtual agent policy also governs its prompt versions.

## What each endpoint checks

Calls are checked as the authenticated user, or as a guest when nobody is signed in (whom the bundled policies refuse). Every check here applies while `cortex.authorization.enabled` is on (the default); off, every signed-in caller passes them all, and guests are still refused.

| Endpoint | MCP tool | Ability | Subject |
| --- | --- | --- | --- |
| `GET /virtual-agents` | `list-virtual-agents-tool` | `viewAny` | `VirtualAgentModel::class` |
| `POST /virtual-agents` | `create-virtual-agent-tool` | `create` | `VirtualAgentModel::class` |
| `GET /virtual-agents/{slug}` | `show-virtual-agent-tool` | `view` | the agent |
| `PATCH /virtual-agents/{slug}` | `update-virtual-agent-tool` | `update` | the agent |
| `DELETE /virtual-agents/{slug}` | `delete-virtual-agent-tool` | `delete` | the agent |
| `POST /virtual-agents/{slug}/run` | `run-virtual-agent-tool` | `run` | the agent |
| `GET /virtual-agents/{slug}/versions` | `list-virtual-agent-versions-tool` | `viewAny` | `[VirtualAgentVersionModel::class, $agent]` |
| `POST /virtual-agents/{slug}/versions` | `create-virtual-agent-version-tool` | `create` | `[VirtualAgentVersionModel::class, $agent]` |
| `GET /virtual-agents/{slug}/versions/{version}` | `show-virtual-agent-version-tool` | `view` | the version |
| `POST /virtual-agents/{slug}/versions/{version}/publish` | `publish-virtual-agent-version-tool` | `publish` | the version |
| `GET /concrete-agents` | `list-concrete-agents-tool` | `viewAny` | `ConcreteAgentOverrideModel::class` |
| `GET /concrete-agents/{agent}` | `show-concrete-agent-tool` | `view` | the override |
| `POST /concrete-agents/{agent}/run` | `run-concrete-agent-tool` | `run` | the override |
| `PUT /concrete-agents/{agent}/tools` | `update-concrete-agent-tools-tool` | `update` | the override |
| `DELETE /concrete-agents/{agent}/override` | `delete-concrete-agent-override-tool` | `delete` | the override |
| `GET /concrete-agents/{agent}/versions` | `list-concrete-agent-versions-tool` | `viewAny` | `[ConcreteAgentOverrideVersionModel::class, $override]` |
| `POST /concrete-agents/{agent}/versions` | `create-concrete-agent-version-tool` | `create` | `[ConcreteAgentOverrideVersionModel::class, $override]` |
| `POST /concrete-agents/{agent}/versions/{version}/publish` | `publish-concrete-agent-version-tool` | `publish` | the version |
| `GET /tools/{tool}/description` | | `view` | the override |
| `DELETE /tools/{tool}/description` | | `delete` | the override |
| `GET /tools/{tool}/description/versions` | | `viewAny` | `[ToolDescriptionVersionModel::class, $description]` |
| `POST /tools/{tool}/description/versions` | | `create` | `[ToolDescriptionVersionModel::class, $description]` |
| `POST /tools/{tool}/description/versions/{version}/publish` | | `publish` | the version |
| `GET /servers/{server}/instructions` | `show-server-instructions-tool` | `view` | the override |
| `DELETE /servers/{server}/instructions` | `delete-server-instructions-tool` | `delete` | the override |
| `GET /servers/{server}/instructions/versions` | `list-server-instruction-versions-tool` | `viewAny` | `[McpInstructionVersionModel::class, $instruction]` |
| `POST /servers/{server}/instructions/versions` | `create-server-instruction-version-tool` | `create` | `[McpInstructionVersionModel::class, $instruction]` |
| `POST /servers/{server}/instructions/versions/{version}/publish` | `publish-server-instruction-version-tool` | `publish` | the version |
| `GET /virtual-servers` | `list-virtual-servers-tool` | `viewAny` | `VirtualServerModel::class` |
| `POST /virtual-servers` | `create-virtual-server-tool` | `create` | `VirtualServerModel::class` |
| `GET /virtual-servers/{server}` | `show-virtual-server-tool` | `view` | the server |
| `PATCH /virtual-servers/{server}` | `update-virtual-server-tool` | `update` | the server |
| `DELETE /virtual-servers/{server}` | `delete-virtual-server-tool` | `delete` | the server |
| `GET /virtual-servers/{server}/versions` | `list-virtual-server-versions-tool` | `viewAny` | `[VirtualServerVersionModel::class, $server]` |
| `POST /virtual-servers/{server}/versions` | `create-virtual-server-version-tool` | `create` | `[VirtualServerVersionModel::class, $server]` |
| `GET /virtual-servers/{server}/versions/{version}` | `show-virtual-server-version-tool` | `view` | the version |
| `POST /virtual-servers/{server}/versions/{version}/publish` | `publish-virtual-server-version-tool` | `publish` | the version |

Creating the first version of a tool description, server instruction or concrete agent override also creates the override. That call is checked against an unsaved override for that tool, server or agent, so your policy sees `$description->tool`, `$instruction->server` or `$override->agent` either way. Showing, running or setting the tools of a concrete agent with no override row is checked the same way.

`GET /tools` (`list-tools-tool`) checks `viewAny` on `ToolDescriptionModel::class`, `GET /servers` (`list-servers-tool`) `viewAny` on `McpInstructionModel::class`, and `GET /providers` `viewAny` on `VirtualAgentModel::class`. `GET /settings-summary` (`show-settings-summary-tool`) involves no model, so it asks the `cortex.settings.view` ability directly. The audit history (`GET /history` and Keen's history tool for `cortex`) needs `view` on the record it is asked about (`viewOwned` for an owned virtual agent; `viewAny` on its class once the record is gone, but `cortex.audit.view` for a virtual agent that is gone or whose owner is gone), or `cortex.audit.view` for the whole history.

The table above is for agents and servers without an owner. Asked with an owner pair, the virtual agent and virtual server endpoints check the owner-aware abilities instead: see [Owned virtual agents](#owned-virtual-agents) and [Virtual MCP servers](#virtual-mcp-servers). A version number that belongs to another server answers 404, before any check on the version.

An HTTP call that is refused returns `403`, or `401` when nobody is signed in. An MCP call that is refused returns the error `Unauthorized.`.

## Agent search and runnable agents

`GET /search` (`search-agents-tool`) and `GET /runnable-agents` (`list-runnable-agents-tool`) span both kinds of agent, so they check in two steps:

| Endpoint | MCP tool | Call allowed when | Each result kept when |
| --- | --- | --- | --- |
| `GET /search?q=` | `search-agents-tool` | `viewAny` on `VirtualAgentModel::class` or on `ConcreteAgentOverrideModel::class` | `view` on it; each kind is searched only under its own `viewAny` |
| `GET /runnable-agents` | `list-runnable-agents-tool` | `viewAny` on `VirtualAgentModel::class` or on `ConcreteAgentOverrideModel::class` | `run` on it |

A concrete agent is checked against its saved override, or an unsaved one for its name when it has none. A UI such as Atrium v2 asks these endpoints, so it offers only what the policies allow.

## Owned virtual agents

A virtual agent may belong to an owner, any model of yours (a workspace, an organization, a user). The API and the MCP tools name it with `owner_type` (the owner's morph alias, or its model class name when it has none) and `owner_id` (its key). Each owner's agents are apart from every other owner's and from the unowned ones: a slug is unique per owner, and a slug-taking call resolves the slug within the owner it names, or among unowned agents when it names none.

### The hybrid rule

An owned agent is allowed by the hybrid rule: the user holds the `cortex.virtual-agents.*` ability in the owner's scope (Keystone's `Permissions` with the owner as scope, such as a workspace role), or the owner's own policy lets them `view` or `update` the owner. A user holding the ability globally passes for every owner's agents too, so grant the virtual-agent abilities in owners' scopes, not globally, to users who must see only their owners' agents (the default `member` role holds `cortex.virtual-agents.view` globally). Guests are refused, and so is everyone for an agent whose owner row is gone or whose `owner_type` no longer names a model.

The Gate is asked owner-aware abilities for owned agents, never the v3.0.2 ones:

| Operation | Ability | Bundled `VirtualAgentPolicy` allows it with |
| --- | --- | --- |
| List one owner's agents (`GET /virtual-agents`, search, runnable agents, with the owner pair) | `viewAnyOwned` (`$user, Model $owner`) | `cortex.virtual-agents.view` in the owner's scope, or `view` on the owner |
| Create an agent for an owner | `createOwned` (`$user, Model $owner`) | `cortex.virtual-agents.create` in the owner's scope, or `update` on the owner |
| Show it, list and read its versions | `viewOwned` | `cortex.virtual-agents.view` in the owner's scope, or `view` on the owner |
| Run it | `runOwned` | `cortex.virtual-agents.run` in the owner's scope, or `view` on the owner |
| Update it, add a version | `updateOwned` | `cortex.virtual-agents.update` in the owner's scope, or `update` on the owner |
| Delete it | `deleteOwned` | `cortex.virtual-agents.delete` in the owner's scope, or `update` on the owner |
| Publish a version | `publishOwned` | `cortex.virtual-agents.update` in the owner's scope, or `update` on the owner |

Unowned agents keep their abilities (`viewAny`, `create`, `view`, `update`, `delete`, `run`, and `update` to publish), with the same signatures. The version policy defers to the agent: `viewOwned`, `updateOwned` or `publishOwned` for an owned agent's versions, `view` or `update` for an unowned one's. The same rule, from Cortex's `AllowsForOwner` helper, decides owned redirect domains with `update` on the owner.

**A host policy without the owner-aware abilities fails closed.** When `cortex.policies` points `VirtualAgentModel` at a policy of yours, the Gate asks yours. The Gate refuses an ability a policy does not have, so a policy without `viewAnyOwned`, `createOwned`, `viewOwned`, `runOwned`, `updateOwned`, `deleteOwned` and `publishOwned` refuses every owned agent, while its `view`, `update` and the rest still decide unowned agents. Extend the bundled policy to inherit them, or implement them yourself.

**Listing across owners.** `GET /virtual-agents` (`list-virtual-agents-tool`), search and runnable agents take a boolean `all_owners` that lists every owner's agents and the unowned ones. It needs the global `cortex.virtual-agents.view` ability; a guest gets 401 (MCP `Unauthorized.`), a user without it 403. `owner_type` alone filters by type; `all_owners=true` with `owner_id` answers 422. The settings summary's `can_list_all_owners` says whether the caller may use it.

**Owner input.** A half-named pair, an `owner_type` that names no model or contains `:`, an `owner_type` over 64 characters or an `owner_id` over 128 answers 422. An owner the caller may not reach answers 403 (MCP `Unauthorized.`), and so does an owner that does not exist, with the same body, so owner ids cannot be probed. 404 is only for an owner the caller may reach that has no agent with that slug, or a pair that is not the agent's owner.

**The picker lists what `run` may refuse.** With an owner pair or `all_owners`, search and runnable agents ask `viewAnyOwned` once for the owner (or the global ability once) and list the scope's agents without asking `viewOwned` or `runOwned` per agent, so the number of checks does not grow with the agents. `run` is still enforced at run time: a policy of yours that restricts `runOwned` on specific agents can list agents the run endpoint then refuses.

### The owner key and writes that bypass the model

Each agent stores an `owner_key`, `''` unowned and `{owner_type}:{owner_id}` owned, which scopes the unique index and every lookup. `VirtualAgentModel` recomputes it in a `saving` hook whenever it saves `owner_type` or `owner_id`, and refuses a half pair or a type containing `:`. `owner_key` is not fillable.

Writes that bypass the model do not recompute it: a query-builder `update()`, an `upsert()` or an `insert()` on the table leaves `owner_key` as it was (or at its default `''`), so the agent stays where it was keyed. Change an agent's owner through the model, or set `owner_key` yourself in the same write.

The owner key holds the `owner_type` as it was stored. Changing the morph map after agents exist (renaming an alias, or adding one for a model stored by class name) leaves their keys stale: lookups by the new alias do not find them, and `cortex:virtual-agents:orphans` lists them as unmapped when the old type no longer names a model.

### Owner deletion and orphans

Deleting an owner deletes nothing in Cortex: there is no cascade. Its agents stay, refused to everyone, with their slugs taken under that owner.

Owner ids must not be reused. A new owner created with a deleted owner's id (SQLite reusing a rowid, a restored backup, manual ids) inherits its agents, with their prompts, versions and history.

Run `php artisan cortex:virtual-agents:orphans` when an owner is deleted. It lists the owned agents whose owner row is gone, and those whose `owner_type` no longer names a model as unmapped, apart:

- `--delete` deletes the orphans through the delete action (events, audit entries and versions as usual);
- `--reassign-type=` with `--reassign-id=` moves them to an existing owner, refusing a slug clash, a sub-agent reference across owners or a shadowed slug without changing anything;
- `--include-unmapped` lets either act on unmapped agents too, which are otherwise never treated as missing;
- `--force` skips the confirmation.

It exits 0 on success or with nothing to do, and non-zero for a refused move, a missing target owner or a usage error (`--delete` with `--reassign-*`, or half a reassign pair).

`--servers` does the same for owned [virtual MCP servers](#virtual-mcp-servers), and `--agents --servers` handles both kinds in separate sections, agents first, so servers can follow their agents to the same owner. Every section is listed before any acts, and a section that fails stops the run before the next one changes anything. Without either option the command handles agents only.

## Virtual MCP servers

A virtual MCP server may belong to an owner, as a virtual agent may, and follows the same owner rules: `owner_type` and `owner_id` name the owner, a slug is unique per owner, and a slug-taking call resolves within the owner it names, or among unowned servers when it names none. Owner input answers 422, 403 and 404 exactly as for [owned virtual agents](#owned-virtual-agents), and `all_owners` on the list needs the global `cortex.virtual-servers.view` ability.

### Abilities and the hybrid rule

Unowned servers are decided by the bundled `VirtualServerPolicy` with the global abilities: `cortex.virtual-servers.view` (`viewAny`, `view`), `cortex.virtual-servers.create` (`create`), `cortex.virtual-servers.update` (`update`), `cortex.virtual-servers.delete` (`delete`) and `cortex.virtual-servers.connect` (`connect`). Owned servers follow the hybrid rule: the ability in the owner's scope, or the owner's own policy allowing `view` or `update` on the owner. A global grant counts for every owner. Guests are refused, and so is everyone for a server whose owner row is gone or whose `owner_type` no longer names a model.

| Operation | Ability | Bundled `VirtualServerPolicy` allows it with |
| --- | --- | --- |
| List one owner's servers (`GET /virtual-servers` with the owner pair) | `viewAnyOwned` (`$user, Model $owner`) | `cortex.virtual-servers.view` in the owner's scope, or `view` on the owner |
| Create a server for an owner | `createOwned` (`$user, Model $owner`) | `cortex.virtual-servers.create` in the owner's scope, or `update` on the owner |
| Show it, list and read its versions | `viewOwned` | `cortex.virtual-servers.view` in the owner's scope, or `view` on the owner |
| Update it, add or publish a version | `updateOwned` | `cortex.virtual-servers.update` in the owner's scope, or `update` on the owner |
| Delete it | `deleteOwned` | `cortex.virtual-servers.delete` in the owner's scope, or `update` on the owner |
| Connect to it as an MCP client | `connectOwned` | `cortex.virtual-servers.connect` in the owner's scope, or `view` on the owner |

`VirtualServerVersionPolicy` defers to the server through the Gate: reading versions needs `view` (`viewOwned`), adding or publishing one needs `update` (`updateOwned`). There is no separate publish ability on servers.

**A host policy without the owner-aware abilities fails closed.** When `cortex.policies` points `VirtualServerModel` at a policy of yours, a policy without `viewAnyOwned`, `createOwned`, `viewOwned`, `updateOwned`, `deleteOwned` and `connectOwned` refuses every owned server, while its own methods still decide unowned ones. Extend the bundled policy to inherit them.

### Lists and agents

Attaching an agent to a server needs `view` on that agent (`viewOwned` for an owned one), on top of `create` or `update` on the server. An unowned server may not list an owned virtual agent, and an owned server may list its owner's agents and unowned ones, never another owner's (422). Tools are not checked at write time: any tool offered to agents may be listed, and it keeps its own authorization when called.

### Serving

The serve route `mcp/virtual/{server}` (`{server}` is the ULID) checks `connect` (`connectOwned`) on every `initialize`, `tools/list` and `tools/call`. An unknown, malformed or refused server, and one whose owner is gone, answers the same 404, even to a holder of the global `connect` ability while the owner is gone. A server never widens access:

- `tools/list` leaves out each exposed agent the caller may not `run` (`runOwned` for an owned virtual agent; a concrete agent's override `run`), one check per agent;
- a call to an agent asks `run` again and answers `Unauthorized.` when refused;
- a registered tool runs as the caller, with its own policy and ability checks.

With `cortex.authorization.enabled` off, every signed-in caller may connect and run, while the serve middleware still authenticates them.

## Replacing a policy

- **Per ability:** extend a bundled policy and override the method for that ability. Then point its model at your class in `cortex.policies`:

  ```php
  namespace App\Policies;

  use Illuminate\Contracts\Auth\Authenticatable;
  use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
  use RefactorCircus\Cortex\Domains\VirtualAgent\Policies\VirtualAgentPolicy as CortexVirtualAgentPolicy;

  class VirtualAgentPolicy extends CortexVirtualAgentPolicy
  {
      // Locked agents stay as they are, whoever asks.
      public function update(?Authenticatable $user, VirtualAgentModel $agent): bool
      {
          return $agent->slug !== 'support' && parent::update($user, $agent);
      }
  }
  ```

  ```php
  'policies' => [
      VirtualAgentModel::class => App\Policies\VirtualAgentPolicy::class,
      // ...
  ],
  ```

- **Whole policy:** point the model at your own class. It does not have to extend the bundled one. For `VirtualAgentModel` and `VirtualServerModel`, give it the owner-aware abilities too, or it refuses every owned agent or server (see [Owned virtual agents](#owned-virtual-agents) and [Virtual MCP servers](#virtual-mcp-servers)).

Overriding `view`, `update` or another v3.0.2 ability changes unowned agents only; override its `*Owned` counterpart for owned ones.

Your application's own `$user->can('run', $agent)` checks use the same policies.
