# References

| Location | Relevance | Pattern to borrow |
| --- | --- | --- |
| `src/Domains/ConcreteServer/Services/ServerContextRebuilder.php` | Already reads a `ServerContext`'s declared tools by reflection, pinned by `tests/Feature/Mcp/ServerContextPinTest.php` | Reuse `tools()` to read what a package server's context was built with |
| `src/Domains/ConcreteServer/Concerns/HasCortexOverrides.php` | Builds a server context and falls back on failure | Report and fall back to the declared tools |
| `vendor/laravel/mcp/src/Server/Testing/PendingTestResponse.php` | Builds servers with `FakeTransporter` to call `createContext()` | Same construction for discovery |
| `../Keen--2026-12-18-1750-history-is-opt-in-per-package/UPGRADE.md` | Package steps for Keen 4 | Config flags, `historyRoutes()`, `historyTools()` in `createContext()` |
| `../Keen--2026-12-18-1750-history-is-opt-in-per-package/tests/Fixtures/Shop` | Keen's own fixture package opting in | Fixture server shape for the discovery test |
