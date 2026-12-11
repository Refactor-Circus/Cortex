---
key: architecture/domain-modules
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
rationale: "The spec placed events in Events/Model/ and Events/Action/ and translations in resources/lang/. Neither works: Keystone's model-event lookups and arch checks find only flat Events/, and the provider loads lang/. Every group had to deviate. Group 1 also shipped a DomainServiceProvider with the new provider unimported, so the package failed to boot and every test failed. These rules hold in any suite package because they come from Keystone, so they belong in the global layout standard."
evidence:
  - "build.md Group 1 deviations: events in Events/ not Events/Model/ because DispatchesModelEvents and Arch::modelEventGaps() look up Domains\\{Domain}\\Events\\{Entity}{Hook}Event only"
  - "build.md Group 2 deviations: action events in Events/, Arch::actionEventGaps() matches ...\\Events\\{Class} only"
  - "build.md Group 3 deviations: lang/en/virtual-servers.php, not resources/lang/en"
  - "build.md 'Group 1 (retry)': missing use for VirtualServerServiceProvider in DomainServiceProvider, every test failed at boot"
---

# Domain Modules

Package code lives in self-contained modules under `src/Domains/{Domain}/`, namespace `{Vendor}\{Package}\Domains\{Domain}`, mirroring the `mono` application's domain-module layout.

## Layout

```
src/Domains/{Domain}/
├── {Domain}ServiceProvider.php   # only when the domain has wiring
├── routes.php                    # loaded by the domain provider inside the package's route group
├── Models/                       # {Entity}Model.php
├── Policies/                     # beside Models/
├── Data/                         # value objects and {Action}Data inputs
├── Actions/ Events/              # actions; action and model lifecycle events, flat in Events/
├── Http/{Controllers,Requests,Middleware}/
├── Services/                     # registries and managers bound in the container
└── Contracts/ Concerns/ Enums/ Exceptions/ Console/ Support/   # only when used
```

- Create a subdirectory only when it holds something — never empty scaffolding. Each package lists its domains in its `CLAUDE.md` or a local standard.
- `Events/` is flat: no `Events/Action/` or `Events/Model/`. `DispatchesModelEvents` resolves `Domains\{Domain}\Events\{Entity}{Hook}Event`, and the arch checks (`Arch::modelEventGaps()`, `Arch::actionEventGaps()`) match `...\Events\{Class}` only, so an event in a subfolder never fires and fails the arch test.
- Class and file names follow [[naming]]; what a domain may import follows [[dependencies]].

## What stays top level

- Package-wide code: the package class, `{Package}ServiceProvider`, its facade, the base `Http\Requests\Request`, the base exception, `Console\Commands\InstallCommand`, and `Support\`.
- A surface that spans every domain (an admin UI, an integration) gets its own top-level directory rather than being split across domains.
- Migrations and factories stay in `database/`, views in `resources/views`, translations in `lang/{locale}/{file}.php` (never `resources/lang`), loaded under the package's namespace (`{package}::{file}.{key}`).
- There is one config file, `config/{package}.php`. Domains read from it and never ship their own — consumers publish and override one file.

## Registration

- `{Package}ServiceProvider` (the class in `extra.laravel.providers`) merges the config, registers `Domains\DomainServiceProvider`, and keeps cross-cutting wiring: policies, views, migrations, translations, components, publish tags and the install command. See [[service-providers]].
- `DomainServiceProvider` lists every domain provider in a private `$providers` array and registers them in a loop. Adding a domain with wiring means adding its provider there, with its `use` import: an unimported provider resolves to `Domains\{Domain}ServiceProvider` and the package fails to boot.
- A domain provider binds its own services, keeps its morph aliases, and loads its `routes.php` inside the package's shared route group (path, middleware and name prefix from config).
- A domain with nothing to wire (pure models or framework-free logic) has no provider.

```php
use Vendor\Package\Domains\Order\OrderServiceProvider;

final class DomainServiceProvider extends ServiceProvider
{
    /** @var list<class-string<ServiceProvider>> */
    private array $providers = [
        OrderServiceProvider::class,
        InvoiceServiceProvider::class,
    ];

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }
    }
}
```

## Stored identifiers

A model that moves or is renamed keeps its previous class name as its morph alias (`Relation::morphMap` in its domain provider), so polymorphic columns and audit records written under the old name still resolve. A test proves an old stored value resolves. Things stored by a registered name (tools, servers, plugins) keep that name, never their class name.

## Reference implementation (Refactor Circus)

Domain providers extend `RefactorCircus\Keystone\Support\ServiceProvider`, which supplies `loadApiRoutesFrom()` (the shared route group) and `keepMorphAliases()`. The `Action` base, event contracts and `DispatchesModelEvents` come from `refactor-circus/keystone`, not from the package.
