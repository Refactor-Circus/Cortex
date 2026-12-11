---
description: "Support\\PublicationCache caches published content only (flexible() on Redis with cortex.cache.fresh/stale, else rememberForever), pinned by cortex.cache.store; keys come from its builders (owner key plus id when read by owner and slug, id alone when read by ULID); every publish, unpublish, update or delete must forget the key."
tags: [cortex, cache, publishing, config]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "build.md Group 3: virtualServerKey(string $serverId) builds {cortex.published}.virtual-server.{id} from the server id alone, as AC 12 says"
  - "build.md Group 8: 'The published instructions are cached by server id alone, so the cache is left as it is' on reassign"
  - "build.md Group 7 Tests (cache): update and delete forget the entry; an unpublished state is not cached"
  - "src/Support/PublicationCache.php lines 137 and 148"
---
# Publication Cache

`Support\PublicationCache` caches only published content: data that changes solely when someone publishes.

## Stores

- Redis available: `flexible()` stale-while-revalidate with the `cortex.cache.fresh` / `cortex.cache.stale` windows.
- Otherwise: `rememberForever()` until explicit invalidation.
- `cortex.cache.store` pins the store. Tests pin `array`, because the Redis probe would otherwise find a local Redis and leak state.

## Keys

- Keys come from the cache's own builders (`virtualAgentKey()`, `virtualServerKey()`, `toolDescriptionsKey()`, ...), never hand-built strings. The key format (`{cortex.published}`, `.virtual-agent.`, `.virtual-server.`) appears nowhere else in `src/`.
- A record that can be owned and is read by owner and slug is keyed by its owner key too: `virtualAgentKey(string $ownerKey, string $agentId)`, both required. The owner key is hashed (`xxh128`) so the key stays short for every store; the `{cortex.published}` hash tag stays.
- A record read only by its ULID (a virtual server on its serve route) is keyed by that id alone: `virtualServerKey(string $serverId)`. The ULID is unique across owners, so a change of owner needs no forget.
- `tests/Arch/PublicationCacheKeyTest.php` enforces both ([[arch-tests]]).

```php
$cache->forget($cache->virtualAgentKey($agent->owner_key, $agent->id));
$cache->forget($cache->virtualServerKey($server->id));
```

## Obligations

- Every action that changes what is served (publish, re-publish, unpublish, update, delete) must `forget()` the entity's key after commit; with the non-Redis store the cache never expires published content on its own.
- An unpublished state is never cached: the loader answers `null` and the caller throws its not-published exception ([[runtime-exceptions]]).
- An action that changes the owner of an owner-keyed record forgets both the old and the new key.
- Never use it for anything that changes outside the publish flow; that is what makes `rememberForever()` safe.
