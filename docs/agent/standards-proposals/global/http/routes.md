---
key: http/routes
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
rationale: "The round-1 gate's first blocker was URLs built from the ULID: the job changed `{agent:slug}` to `{agent}` (the request now resolves the slug within an owner), which removed the only thing supplying `slug` as the key, and no task owned adding `getRouteKeyName()`. The fix was one source line plus a URL test. The existing rule ('bind by public identity') only covers the binding syntax, not the model's route key, so any package that moves to request-side resolution can repeat this."
evidence:
  - "round-1/gate.md: OwnedVirtualAgentRoutesEnumerationTest 'builds agent urls from the slug' got /cortex/virtual-agents/<ulid> (AC 8)"
  - "build.md 'Rework round 1': VirtualAgentModel::getRouteKeyName() returns slug; 'Before this release the route's {agent:slug} binding supplied the field'"
  - "post-mortem root cause spec_gap: no task owned the slug route key after {agent:slug} became {agent}; proposed follow-up 'when a route binding changes, the model keeps the binding key and a URL test covers it'"
  - "/Users/jay/Projects/packages/Cortex--2026-12-11-0457-cortex-owned-virtual-agents-record/src/Domains/VirtualAgent/routes.php (bare {agent}) and src/Domains/VirtualAgent/Models/VirtualAgentModel.php:83"
---

# Routes

Each domain declares its routes in `src/Domains/{Domain}/routes.php`, and its provider loads that file inside the package's one shared route group, configured entirely from config.

## Loading

- The domain provider loads its own `routes.php` ([[domain-modules]], [[service-providers]]); there is no package-wide routes file.
- Every domain's routes sit inside the same group, whose prefix (path), domain, middleware and name prefix come from `config/{package}.php` ([[configuration]]). Never hardcode them in a routes file.
- Skip loading when routes are cached, and when the config turns the package's routes off.

```php
Route::prefix($prefix)->middleware($middleware)->name('{package}.')->group(__DIR__.'/routes.php');
```

## Definitions

- Explicit route definitions per operation, each pointing at one controller method; no `Route::resource()`.
- Every route is named. The group supplies the `{package}.` prefix; the routes file names the rest as dotted resource path plus operation: `projects.store`, `projects.tasks.show`, `projects.versions.publish`.
- Bind models by their public identity (`{project:slug}`), not the internal id. Constrain numeric segments: `->whereNumber('version')`.
- Nested resources use `->scopeBindings()` so a child must belong to its parent.
- Domain operations beyond CRUD are `POST` with a verb segment on the resource path, never a mode flag on `PATCH`:

```php
Route::post('projects/{project:slug}/versions/{version}/publish', ...)->whereNumber('version');
Route::post('projects/{project:slug}/archive', ...);
```

- Code and tests refer to routes by name (`route('{package}.projects.store')`), never by literal URL ([[test-layers]]).

## Route keys

A model addressed by its public identity declares it as its route key, so URLs never depend on how a route spells the parameter.

- The model's `getRouteKeyName()` returns the public identity (`slug`). `route('{package}.projects.show', $project)` then builds the public URL whether the parameter is `{project:slug}` or a bare `{project}`.
- A bare `{project}` is for a route whose request resolves the model itself, for example when the slug is unique only within a scope such as an owner. Changing a binding to it keeps the route key on the model.
- A test builds a URL from a model and asserts the identity segment, so a binding change cannot silently switch URLs to the internal id.

```php
public function getRouteKeyName(): string
{
    return 'slug';
}

expect(route('{package}.projects.show', $project))->toEndWith('/projects/'.$project->slug);
```

## Reference implementation (Refactor Circus)

`RefactorCircus\Keystone\Support\ServiceProvider::loadApiRoutesFrom()` builds the JSON API group from `{package}.routes.enabled`, `routes.prefix` and `routes.middleware`, names it `{package}.`, and skips cached routes. Packages with a UI build their own group the same way from `path`, `domain` and `middleware` keys.
