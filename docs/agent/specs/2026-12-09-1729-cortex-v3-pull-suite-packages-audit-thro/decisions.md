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

## D-009: Keen fails to write a Cortex audit entry?
- Choice: Report the exception and continue; the agent run or tool call completes and the entry is lost.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-010: Surface restore when no closing event arrives or recording throws?
- Choice: Track entered frames by `tool_invocation_id`; `Surface::leave()` only for frames Cortex entered, in a `finally` around recording; a stale frame is dropped on the next `InvokingTool`.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-011: Token usage context keys?
- Choice: Flat: `prompt_tokens`, `completion_tokens`, plus `cache_read_tokens` and `reasoning_tokens` when reported; each omitted when absent.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-012: Existing pre-3.0 history?
- Choice: Nothing to migrate: v2 audit entries already live in Keen's tables (Keystone held only interfaces); UPGRADE.md says history is kept.
- Rationale: user chose the recommended option.
- Date: 2026-12-09
- Raised by: spec review

## D-013: Group 1 cannot be fully green alone (ServerBaseTest and ToolBaseTest need group 2's McpHooks callbacks; OpenApiTest needs group 4's regenerated openapi.json). How should the run go on?
- Choice: Accept group 1 with those three failures; no stand-in hooks. Group 2's task 2.5 must pass ServerBaseTest and ToolBaseTest, group 4's task 4.5 must pass OpenApiTest.
- Rationale: user chose the recommended option (same as Keen D-011).
- Date: 2026-12-09
- Raised by: build

## D-014: Package tools with the same name collide in Cortex's ToolRegistry; how are they kept apart?
- Choice: Cortex namespaces every pulled package tool by its package key. Agents see `{key}__{tool}` (for example `showroom__list-channels-tool`, `impex__list-channels-tool`); `__` because model tool names allow only letters, digits, `_` and `-` (max 64 characters). The packages' own MCP servers keep their bare names. Tools registered directly (`cortex.tools`, `register()`) and Cortex's own keep their names. `{key}.cortex.tools` and published instruction/description overrides keep using the package's bare tool names; Cortex maps them. A collision between two pulled packages can no longer happen; the skip-and-log path stays only for clashes with directly registered names.
- Rationale: user chose the root fix: 8 names already collide across Impex, Showroom, Roster and Polycart (channels, start-import/export, list-members), and Cortex silently dropped the later package's tools.
- Date: 2026-12-09
- Raised by: build (Showroom v3, cross-package)

## D-015: What does Cortex do with a pulled package tool whose `{key}__{tool}` name is over 64 characters or has characters other than letters, digits, `_` and `-`?
- Choice: Throw a `CortexException` when the tool is pulled, naming the package, the tool and the rule, so the package author must fix the name. No sanitizing, no silent skip.
- Rationale: user chose to fail loud rather than skip or invent a name.
- Date: 2026-12-09
- Raised by: build (group 5)
