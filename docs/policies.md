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
],
```

## What the bundled policies allow

Cortex records have no owner. Agents and overrides are shared configuration, so there is no "owner may do anything" rule to apply. Instead:

- **`VirtualAgentPolicy`, `ConcreteAgentOverridePolicy`, `ToolDescriptionPolicy`, `McpInstructionPolicy`** ask a named ability globally through Keystone's `Permissions`: the role store when one is installed (Guardian), otherwise your Gate, so an ability you never define is refused. Guests are refused. The [README's Permissions table](../README.md#permissions) lists the abilities and the default roles they go to.

| Policy | `viewAny`, `view` | `create` | `update` | `delete` | Other |
| --- | --- | --- | --- | --- | --- |
| `VirtualAgentPolicy` | `cortex.virtual-agents.view` | `cortex.virtual-agents.create` | `cortex.virtual-agents.update` | `cortex.virtual-agents.delete` | `run`: `cortex.virtual-agents.run` |
| `ConcreteAgentOverridePolicy` | `cortex.concrete-agents.view` | `cortex.concrete-agents.update` | `cortex.concrete-agents.update` | `cortex.concrete-agents.delete` | `run`: `cortex.concrete-agents.run` |
| `ToolDescriptionPolicy` | `cortex.tools.view` | `cortex.tools.update` | `cortex.tools.update` | `cortex.tools.delete` | |
| `McpInstructionPolicy` | `cortex.servers.view` | `cortex.servers.update` | `cortex.servers.update` | `cortex.servers.delete` | `updateTools`: `cortex.servers.manage-tools` |
| `RedirectDomainPolicy` | `cortex.redirect-domains.view` | `cortex.redirect-domains.create` | | `cortex.redirect-domains.delete` | in the owner's scope for an owned domain, or whoever may `update` the owner |

- **`VirtualAgentVersionPolicy`, `ConcreteAgentOverrideVersionPolicy`, `ToolDescriptionVersionPolicy`, `McpInstructionVersionPolicy`** ask the Gate about the parent virtual agent or override. Listing or reading versions needs `view` on the parent. Adding or publishing a version needs `update` on the parent. Versions are immutable, so no ability changes or deletes one.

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

Creating the first version of a tool description, server instruction or concrete agent override also creates the override. That call is checked against an unsaved override for that tool, server or agent, so your policy sees `$description->tool`, `$instruction->server` or `$override->agent` either way. Showing, running or setting the tools of a concrete agent with no override row is checked the same way.

`GET /tools` (`list-tools-tool`) checks `viewAny` on `ToolDescriptionModel::class`, `GET /servers` (`list-servers-tool`) `viewAny` on `McpInstructionModel::class`, and `GET /providers` `viewAny` on `VirtualAgentModel::class`. `GET /settings-summary` (`show-settings-summary-tool`) involves no model, so it asks the `cortex.settings.view` ability directly. The audit history (`GET /history`, `list-cortex-history-tool`) needs `view` on the record it is asked about (`viewAny` on its class once the record is gone), or `cortex.audit.view` for the whole history.

An HTTP call that is refused returns `403`, or `401` when nobody is signed in. An MCP call that is refused returns the error `Unauthorized.`.

## Agent search and runnable agents

`GET /search` (`search-agents-tool`) and `GET /runnable-agents` (`list-runnable-agents-tool`) span both kinds of agent, so they check in two steps:

| Endpoint | MCP tool | Call allowed when | Each result kept when |
| --- | --- | --- | --- |
| `GET /search?q=` | `search-agents-tool` | `viewAny` on `VirtualAgentModel::class` or on `ConcreteAgentOverrideModel::class` | `view` on it; each kind is searched only under its own `viewAny` |
| `GET /runnable-agents` | `list-runnable-agents-tool` | `viewAny` on `VirtualAgentModel::class` or on `ConcreteAgentOverrideModel::class` | `run` on it |

A concrete agent is checked against its saved override, or an unsaved one for its name when it has none. A UI such as Atrium v2 asks these endpoints, so it offers only what the policies allow.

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

- **Whole policy:** point the model at your own class. It does not have to extend the bundled one.

Your application's own `$user->can('run', $agent)` checks use the same policies.
