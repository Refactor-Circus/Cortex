---
description: "Cortex tables use ULID primary keys (ulid('id')->primary()) and foreignUlid() foreign keys, so ids don't collide on export/import between environments or leak row counts; a link that must outlive its target is an indexed ulid with no foreign key."
tags: [cortex, migrations, ulid, keys]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "build.md Group 1 deviations: 'The pivot's virtual_agent_id has no foreign key. AC 1's \"both FKs cascade\" conflicts with its own later sentence'"
  - "build.md Group 1 Files: virtual_server_agents (server FK cascade; virtual_agent_id indexed with no FK)"
  - "post-mortem root cause spec_gap: AC 1 pivot FK contradiction"
---
# ULID Keys

Complements [[migrations]]: Cortex keys every table with ULIDs.

## Rules

- Primary keys are `$table->ulid('id')->primary()`.
- Foreign keys are `foreignUlid(...)->constrained(...)->cascadeOnDelete()`.
- Why: ULIDs avoid id collisions on export/import between environments and don't leak row counts; they pair with the slug as public identity ([[stored-identifiers]]).

## Links that outlive their target

- A pivot column whose row must stay after its target is deleted (a server's linked agent, reported as a stale entry) is `$table->ulid('...')->index()` with no foreign key. Only the owning side cascades.
- A comment in the migration says why, and a migration test proves the row stays after the target is deleted.
- A spec asks for one or the other per column, never "both FKs cascade" together with "the row stays".

```php
$table->foreignUlid('virtual_server_id')->constrained(Tables::name('virtual_servers'))->cascadeOnDelete();
$table->ulid('virtual_agent_id')->index(); // no FK: a deleted agent stays as a stale entry
```
