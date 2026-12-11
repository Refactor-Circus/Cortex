---
description: "Support\\PublicationCache caches published content only (flexible() on Redis with cortex.cache.fresh/stale, else rememberForever), pinned by cortex.cache.store; every publish, unpublish or delete must forget the key."
tags: [cortex, cache, publishing, config]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-owned-virtual-agents
evidence:
  - "build.md Group 4: virtualAgentKey(string $ownerKey, string $agentId), key {cortex.published}.virtual-agent.{xxh128(owner_key)}.{id}; tests/Arch/PublicationCacheKeyTest.php"
  - "build.md Group 4 deviations: Create/Publish/Delete actions (group 3 files) changed so every invalidation goes through the owner-aware key builder"
  - "build.md Group 5: ReassignVirtualAgentsAction forgets the old and new virtualAgentKey() of each agent after commit"
  - "/Users/jay/Projects/packages/Cortex--2026-12-11-0457-cortex-owned-virtual-agents-record/src/Support/PublicationCache.php"
---

# Publication Cache

`Support\PublicationCache` caches only published content: data that changes solely when someone publishes.

## Stores

- Redis available: `flexible()` stale-while-revalidate with the `cortex.cache.fresh` / `cortex.cache.stale` windows.
- Otherwise: `rememberForever()` until explicit invalidation.
- `cortex.cache.store` pins the store. Tests pin `array`, because the Redis probe would otherwise find a local Redis and leak state.

## Keys

- Keys come from the cache's own builders (`virtualAgentKey()`, `toolDescriptionsKey()`, ...), never hand-built strings. The key format (`{cortex.published}`, `.virtual-agent.`) appears nowhere else in `src/`.
- A record that can be owned is keyed by its owner key too: `virtualAgentKey(string $ownerKey, string $agentId)`, both required. The owner key is hashed (`xxh128`) so the key stays short for every store; the `{cortex.published}` hash tag stays.
- `tests/Arch/PublicationCacheKeyTest.php` enforces both ([[arch-tests]]).

```php
$cache->forget($cache->virtualAgentKey($agent->owner_key, $agent->id));
```

## Obligations

- Every action that changes publication state (publish, unpublish, delete) must `forget()` the entity's key after commit; with the non-Redis store the cache never expires published content on its own.
- An action that changes a record's owner forgets both the old and the new key.
- Never use it for anything that changes outside the publish flow; that is what makes `rememberForever()` safe.
