---
key: http/authorization
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
rationale: "Spec review settled, in two decisions, how to extend a host-replaceable policy without breaking hosts or opening data: keep existing signatures (D-014) and add suffixed abilities that the Gate denies when a host policy lacks them (D-020). The post-mortem names D-020 as one of the review's best catches, and the server spec (NEX-12) will reuse it. Any suite package with host-swappable policies faces the same choice, so it belongs in the shared authorization standard. The human-review delta also notes these abilities were a breaking host requirement, which is why the CHANGELOG line is part of the rule."
evidence:
  - "decisions.md D-014: keep viewAny/create unchanged and add viewAnyOwned/createOwned, 'keeps host policy subclasses loading'"
  - "decisions.md D-020: per-agent viewOwned/runOwned/updateOwned/deleteOwned/publishOwned; 'the Gate denies when a host policy lacks them'"
  - "build.md Group 2: VirtualAgentVersionPolicy defers to viewOwned/updateOwned/publishOwned for owned agents; tests/Fixtures/Policies/OwnerUnawareVirtualAgentPolicy.php refuses every owned operation"
  - "post-mortem human_review_delta: the *Owned abilities are a breaking host-policy requirement; build.md Group 7 lists them under CHANGELOG Changed and Upgrade notes"
---

# Authorization

Every model has a policy registered from the package config, and every request authorizes in `authorize()` by asking that policy, never in the controller.

## Policies

- Each model has a policy in its domain's `Policies/`, beside `Models/` ([[domain-modules]]). Policies extend the package's shared policy base.
- Policies are registered from the `policies` key of `config/{package}.php` (model class => policy class) by the package provider ([[service-providers]], [[configuration]]). A host application swaps a policy by pointing the model at another class there, without touching the package.
- A child model's policy defers to its parent's policy through the Gate rather than repeating the parent's rules, so it follows whichever policy the application has registered for the parent. Guests are asked about too, so a parent that lets guests in decides for its children as well.

```php
final class ProjectTaskPolicy extends Policy
{
    public function update(?Authenticatable $user, ProjectTaskModel $task): bool
    {
        return Gate::forUser($user)->allows('update', $task->project);
    }
}
```

## Widening a policy

When an ability needs a new input or a new case (an owner, a tenant), add new abilities; never change the signature or meaning of an existing one.

- Existing abilities keep their signatures, so host policies that subclass or replace the bundled one keep loading.
- New abilities carry a suffix naming the case (`viewAnyOwned($user, $owner)`, `createOwned($user, $owner)`, `viewOwned($user, $project)`, ...). Requests ask them only for the new case and the old ones otherwise.
- A host policy that lacks a new ability is denied by the Gate, so an unaware host policy fails closed instead of opening records it never knew about.
- Child policies defer to the parent's matching new ability for the new case.
- The CHANGELOG lists every new ability under its upgrade notes: hosts with their own policy must implement them.

```php
return $project->owner_key === ''
    ? $this->allows('update', $project)
    : $this->allows('updateOwned', $project);
```

## Requests

- `authorize()` calls `$this->allows($ability, $subject)`, or `$this->allowsEach($ability, $models)` for a batch (an empty list passes) ([[request-persist]]).
- Pass the model class for `viewAny` and `create`, and the instance for `view`, `update` and `delete`:

```php
return $this->allows('create', ProjectModel::class);
return $this->allows('update', $this->project());
return $this->allowsEach('delete', $this->tasks());
```

- The route middleware's gate still runs first; the request's policy check is the per-model decision on top of it.
- A refused guest gets 401, a refused signed-in user 403.

## Enforcement

`tests/ArchTest.php` asserts every model in the package has a policy in the config ([[arch-tests]]). A widened policy is tested with an owner-unaware fixture policy that has none of the new abilities: it must refuse every new case.

## Reference implementation (Refactor Circus)

`RefactorCircus\Keystone\Policies\Policy` is the base; its `allowsOn($user, $ability, $parent)` asks the Gate about the parent for child-model policies. `allows()`/`allowsEach()` and the 401/403 split come from `Keystone\Http\Requests\Request`, and `Keystone\Testing\Arch::modelsWithoutPolicies()` backs the arch rule.
