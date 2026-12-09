# Decisions

## D-001: Default when a package's config has no `cortex` section?
- Choice: On, as today's flag default; packages opt out with `{key}.cortex.enabled=false`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-002: Where does the per-package switch live?
- Choice: Each package's own `{key}.cortex.*`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-003: Which agent tool calls get the `cortex` surface and an audit entry?
- Choice: Only tools in `ToolRegistry`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-004: Offer tools hooked onto servers (e.g. Keen's history tool) to agents?
- Choice: Yes; `ToolRegistry::register()` accepts instances.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-005: Tool-call audit volume control?
- Choice: `keen.ignore` only.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-006: Audit failed agent runs?
- Choice: Out of scope.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-007: Where does the pull code live?
- Choice: A new `Integration` domain.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping

## D-008: `/cortex/history` in `openapi.json`?
- Choice: Kept, documented from Keen's controller.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: shaping
