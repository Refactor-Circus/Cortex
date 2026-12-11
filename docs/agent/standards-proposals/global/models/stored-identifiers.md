---
key: models/stored-identifiers
action: amend
kind: architectural
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
rationale: "The job logged a standards-feedback row (D-101) against this standard. The virtual MCP serve URL carries the server ULID because a slug is unique only within its owner. The deviation is principled and narrow. This amendment turns it into a bounded exception with its safeguards (auth middleware, a check on every request, a shared 404). A human must accept it: the post-mortem notes that no reviewer examined the ULID choice or the serve route in its final state."
evidence:
  - "docs/agent/standards-feedback.md row 2026-12-11 (D-101, models/stored-identifiers)"
  - "decisions.md D-106: identical 404 for refused connect and unknown/malformed ULID"
  - "build.md Group 6: connectable() refuses non-ULID, unknown, orphaned and Gate-refused alike; shared notFound()"
  - "post-mortem human_review_delta: D-101 standards conflict needs human acceptance; security review only saw build.md"
---

# Stored Identifiers

Inputs and external references identify package records by slug (plus version number where the record is versioned), never by internal id, and stored class names keep resolving after a model moves.

## Slugs, not ids

- Action inputs, request fields and anything a caller stores or sends (API, MCP, exports) reference a record by its slug: `'{entity}' => ['string', Rule::exists(<configured table>, 'slug')]`.
- Why: slugs are stable, human- and agent-facing identifiers that survive export/import across environments; internal ids don't.
- Internal ids stay internal. The action, or a shared concern beside it, resolves the slug to the foreign key column; cast the resolved key to string (`(string) $model->getKey()`).
- A versioned record is referenced by slug plus an integer version number (`min:1`), never by the version row's id.
- Records the package doesn't own, such as the host's users, have no slug; reference them by the model's route key (`getRouteKeyName()`), validated against its table.

```php
'{entity}' => ['sometimes', 'nullable', 'string', Rule::exists(Tables::name('{entities}'), 'slug')],
'{entity}_version' => ['sometimes', 'nullable', 'integer', 'min:1'],
```

## Connection URLs

One exception: a URL a client is configured with to connect to one record (an MCP serve route) may carry the record's ULID, when a slug is unique only within an owner and the URL cannot carry the owner pair.

- Only that route takes the ULID. Management routes and tools still take the slug (plus owner pair).
- The ULID is never a secret: the route requires authenticating middleware, authorizes every request, and answers one shared 404 body for a refused, unknown or malformed id.
- The resource exposes `id` so clients can build the URL, and the README says the id is not a secret.

```php
Route::post('{server}', ServeVirtualServerController::class); // {server} = ULID, auth middleware required
```

## Adding a cross-record input

1. Accept the slug (and version number, if versioned).
2. Validate it with `Rule::exists()` against the configured table, never a literal name.
3. Resolve it to the foreign key in the action or a shared concern, not in the request.

## Morph aliases

- A model that moves or is renamed keeps its previous class name as its morph alias (`Relation::morphMap()` in the domain service provider), so polymorphic `*_type` columns and audit records written under the old name still resolve.
- A test stores the old class name in a polymorphic column and proves it resolves to the moved model.

See [[models]], [[domain-modules]] and [[data-objects]].
