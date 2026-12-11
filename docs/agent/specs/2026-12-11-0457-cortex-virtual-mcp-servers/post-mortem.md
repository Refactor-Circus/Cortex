# Post-mortem: Cortex: virtual MCP servers (NEX-12)

## Summary

Cortex 3.2.0 adds virtual MCP servers: owned, versioned, publishable servers that expose code tools, concrete agents and virtual agents (as `AgentAsMcpTool`) at `mcp/virtual/{ULID}`. It includes a `cortex.virtual-servers.connect` ability, a `run` re-check on every agent call, a shared 404 for refused, unknown and malformed ULIDs, a filtered `tools/list`, an HTTP API and MCP management tools, audit entries, an orphans command, OpenAPI, the client, Atrium screens and docs.

It took five factory runs on one day. Runs 1 and 2 escalated when the agents for groups 2 and 3 ran out of context. The fix was to split those groups, which took the plan from 6 to 10 groups. Runs 3 and 4 stopped at needs-decision (D-110, D-111, D-112), and their finished groups were merged by hand. Run 5 (wf_b9c3f4fd-e66) was approved after 3 review rounds. PR #33 was merged with no human review comments, together with PR #32, and main CI passed.

## Metrics

- Factory runs: 5 (escalated, escalated, needs-decision, needs-decision, approved).
- Review rounds: 3. Rounds 1 and 2 failed the gate: phpstan errors in round 1, and `ringside check` on stale generated files in rounds 1 and 2. Round 3 passed.
- Decisions: 12 in this job's record (D-101 to D-112). Escalations and stops: 4. Deviations recorded in build.md: about 30.
- Findings by severity: blocker 2, major 0, minor 0, nit 0.
- Final gate: phpstan, pint, 1985 Pest tests and `ringside check`, all green.
- Consumers: Dromedary and Tarmac passed. Impex, PennantPlus, Polycart, Roster, Showroom and Troupe were not checked: their lock files could not be installed.

## Root causes

- **tooling**: Two runs escalated and two ended needs-decision before the successful run (wf_32cf5943-707, wf_cb13741b-688, wf_449fb2c8-e2b, wf_9a1ad131-7e1). The ticket says groups were split after two runs ran out of agent context. The two needs-decision stops were the stale-openapi.json dependency (D-110) and the missing pnpm (D-111). Group 9 was salvaged from uncommitted work.
  - decisions.md D-110, D-111
  - build.md 'Group 9 (salvaged)': earlier agent left all work uncommitted
  - Ticket comment: groups split after two runs ran out of agent context
- **spec_gap**: The group task lists did not match the toolchain, and the task graph left cross-group dependencies unmodelled. Group 4 added routes, so OpenApiTest went stale until group 9, and regenerating the client then broke AtriumModuleTest until dist/atrium was rebuilt. Group 2's tests needed group 3's PublicationCache::virtualServerKey. Group 2's ResolvesOwnedVirtualServer trait collided with Illuminate Request::server() and was unusable by group 4; it stayed unused (trait.unused). Several files were not owned by any group.
  - build.md Group 4 deviations: OpenApiTest 2 failures, trait server() collision
  - build.md Group 2 deviations: virtualServerKey from group 3
  - build.md Group 3: runtime-exceptions.md row for VirtualServerNotPublishedException left unowned
  - build.md Group 7: 'trait.unused' for ResolvesOwnedVirtualServer
- **spec_gap**: Several ACs contradicted themselves or the framework and were settled during the build. AC 1 said both pivot FKs cascade but also that a deleted agent stays in the pivot. AC 4 said each tool declares outputSchema(), but delete answers text (D-112). AC 13 asked for isError on initialize and tools/list, which have no tool result. AC 17 referred to an --agents option that did not exist. AC 20 said '## v3.2.0' but the changelog uses linked headings. Events and translations were placed in paths that Keystone's Arch lookups and the CortexServiceProvider cannot find.
  - build.md Group 1 deviations: pivot FK
  - build.md Group 5 deviations; decisions.md D-112
  - build.md Group 7 deviations: not-published split by request type
  - build.md Group 8 deviations: new --agents option
  - build.md Group 10 deviations: CHANGELOG heading form
  - build.md Group 1 and 3 deviations: Events/ vs Events/Model/, lang/ vs resources/lang/
- **implementer_error**: Group 1 shipped a missing 'use' for VirtualServerServiceProvider in DomainServiceProvider, so the package failed to boot and every test failed. Group 3's callAgentTool() helper clashed with a global Pest helper of the same name and stopped the suite loading. Group 2's re-publish test read the same object twice. Group 2 left 7 phpstan errors (redundant array_values on lists, unneeded nullsafe), which failed gate round 1. Groups 1, 3, 6, 7 and 8 never ran phpstan or the full suite, because Larastan could not bootstrap in the worktree and they were told to leave the full suite to the gate, so these were found late.
  - build.md 'Group 1 (retry)'
  - build.md 'Wave 1 integration'
  - round-1/gate.md: 7 phpstan errors
  - build.md Group 7 and Group 8 (retry): analyse reports 7 errors in group 2 files
- **tooling**: The gate failed on `ringside check` in rounds 1 and 2: generated files (.agents/, docs/agent/standards.index.yml, standards.summary.md) are git-ignored and stale in the gate's worktree. The implementer ran `ringside sync` in round 1, the output was not committable, and the same failure came back in round 2. Round 2 therefore changed no code and only re-ran sync. The build notes say the gate environment must run `ringside sync` before `ringside check`.
  - round-1/gate.md: ringside check FAILED
  - round-2/gate.md: only blocker is ringside check
  - build.md Rework round 1 and 2: generated files are git-ignored, nothing to commit
- **standards_gap**: Pest ran only at the gate, and composer test runs phpstan first. A static-analysis error therefore hid the whole test result in round 1 ('Not proven', Pest did not run). Per-group build instructions told agents not to run the full suite or composer analyse, though analyse bootstrapped from group 7 on. Neither the standards nor the task template require a per-group phpstan and ringside check run.
  - round-1/gate.md: AC not proven because Pest did not run
  - build.md Group 7: composer analyse bootstraps and reports 8 errors in other groups' files
- **reviewer_noise**: Round 3 reviewers (compat, security, standards) saw only a diff of build.md, the job record, and returned PASS with no findings. These passes added no signal. Review rounds 1 and 2 produced no reviewer files in the record, so reviewer behaviour is not evidenced for them.
  - round-3/review-compat.md, review-security.md, review-standards.md: only build.md changed

## What human review should look at

- No human PR review comments were recorded (PR #33 has none), so nothing is confirmed as caught by people. What follows are gaps visible from the record, not human catches.
- Consumer impact is only partly verified. decision.md says Impex, PennantPlus, Polycart, Roster, Showroom and Troupe were not checked: their lock files pin laravel/framework 13.39, Keystone and Atrium main need ^13.46, and keen ^3.0 does not resolve from their repositories. Troupe's worktree could not be created. A 3.2.0 minor bump with an unverified consumer set needs a human to confirm the six repos. Gate gap: the impact check should report an environment failure as blocked, not passed.
- The standards-feedback row for D-101 against models/stored-identifiers (the server ULID in the serve URL is not a secret) is a standards conflict that a human must accept. No factory reviewer checked the choice of ULID in the URL. The security review passed only a diff of build.md, so no reviewer has examined the serve route (cortex.mcp.virtual, auth middleware, shared 404) in the final state.
- The README documents that exposed agents spend model tokens with no rate limit, cost cap or concurrency limit. This is an accepted risk with no reviewer sign-off. A human should confirm that shipping unlimited agent runs on a ULID-addressed endpoint is acceptable.
- Stale facts outside the diff are known and unfixed. AGENTS.md and CLAUDE.md still say TOOLS (33) and that loadTranslationsFrom() covers the redirect-domain message only. docs/events.md does not list the virtual-server actions. docs/agent/standards/cortex/runtime-exceptions.md has no row for VirtualServerNotPublishedException, which cortex/runtime-exceptions requires. No gate check covers docs outside DocsTest, so these will probably surface in human review.
- Gate gap: no check covers the Scramble schema for VirtualServerResource. After array_values was removed, tools and concrete_agents became string[], while virtual_agents and missing stay typed as string though they are a list and an object. The committed openapi.json and client types are wrong for those two fields, and OpenApiTest only checks freshness.
- Group 6's route-disabled warning fires on every boot while the default enabled=false is set. build.md flags this as possibly noisy and asks reviewers to decide, and no reviewer addressed it. The unused ResolvesOwnedVirtualServer trait and the duplicated list-scope logic (IndexVirtualServersRequest and ListVirtualServersMcpRequest) were also flagged and left as they are. A human should decide whether to fix them.

## Proposals

- `cortex/runtime-exceptions` (convention, project, amend): The job added VirtualServerNotPublishedException but nobody added its row, which this standard requires. The row was unowned by any task group and it is still missing on main. The amendment adds the row and requires the row to go in with the exception, so it cannot fall between groups again.
- `cortex/mcp-responses` (convention, project, amend): AC 13 asked for an isError answer on initialize and tools/list, which the protocol cannot give, so the builder had to split the answer by request type during the build. AC 4 also asked every tool for an output schema although delete answers text (D-112). Writing both rules down stops specs from asking for shapes the framework cannot produce.
- `cortex/mcp-tools` (convention, project, amend): AC 4 said each tool declares outputSchema(), but delete answers text. This was settled as D-112 during the build, and the rule belongs in the standard. TOOLS went from 33 to 42 and broke HistoryTest's literal pin. AGENTS.md and CLAUDE.md still say 33, a stale fact the post-mortem flags.
- `cortex/optional-surfaces` (convention, project, amend): The job added a third optional surface, cortex.mcp.virtual, with new wiring rules: empty middleware means the route is not registered, a controller-class action, and a route name outside cortex.*. The surfaces table does not list it. This proposal leaves out whether a surface that is off by default should log a warning on every boot: build.md flags that as possibly noisy and no reviewer settled it.
- `cortex/owned-records` (architectural, global, amend): Group 2's ResolvesOwnedVirtualServer declared server(), which collides with Illuminate Request::server(). The HTTP base could not use the trait and copied the lookup instead, and the all_owners list scope was also copied into two requests. Both were flagged and left as they are. One shared concern per entity, with lookups named after the entity, would have prevented both. The orphans command also gained --servers/--agents.
- `cortex/publication-cache` (convention, project, amend): The standard says an ownable record is keyed by its owner key too, with both arguments required. The merged virtual servers are ownable but are keyed by server id alone (AC 12), and reassignment leaves the cache as it is. The amendment makes the standard match the code and states when an id-only key is right. It also records that update forgets the key and that an unpublished state is never cached.
- `cortex/ulid-keys` (convention, project, amend): AC 1 asked for both pivot FKs to cascade, and also for a deleted agent to stay in the pivot. Group 1 resolved this by leaving the agent column without a foreign key, which is a departure from this standard's FK rule that the standard does not record. Recording the exception stops the next spec from contradicting itself the same way.
- `models/stored-identifiers` (architectural, global, amend): The job logged a standards-feedback row (D-101) against this standard. The virtual MCP serve URL carries the server ULID because a slug is unique only within its owner. The deviation is principled and narrow. This amendment turns it into a bounded exception with its safeguards (auth middleware, a check on every request, a shared 404). A human must accept it: the post-mortem notes that no reviewer examined the ULID choice or the serve route in its final state.
- `architecture/domain-modules` (architectural, global, amend): The spec placed events in Events/Model/ and Events/Action/ and translations in resources/lang/. Neither works: Keystone's model-event lookups and arch checks find only flat Events/, and the provider loads lang/. Every group had to deviate. Group 1 also shipped a DomainServiceProvider with the new provider unimported, so the package failed to boot and every test failed. These rules hold in any suite package because they come from Keystone, so they belong in the global layout standard.
- `testing/test-layers` (architectural, global, amend): Group 3's callAgentTool() helper clashed with a global helper of the same name in AgentToolCallsTest, and the whole suite failed to load at wave-1 integration. Group 2's re-publish test read the same returned object twice and failed. Literal count pins (HistoryTest TOOLS 33, EventsTest action count) had to be edited by groups that did not own those files.
- `tooling/verification` (tooling, project, add): Groups 1, 3, 6, 7 and 8 never ran phpstan or the full suite. They were told to leave both to the gate, and Larastan could not bootstrap. Seven phpstan errors therefore hid every Pest result in gate round 1. Group 4's route change left OpenApiTest red until group 9 (D-110), and regenerating the client then broke AtriumModuleTest until a pnpm build that the shell could not run (D-111). Rounds 1 and 2 both failed `ringside check` on git-ignored generated files, and round 2 changed no code. The Scramble export still mistypes virtual_agents and missing, which no gate check covers. The gate environment itself is Ringside's to fix; this standard covers what a change in this package must run before hand-off.
## Accepted proposals (2026-12-11)

Project standards (status: proposed):

- `cortex/runtime-exceptions`: the `VirtualServerNotPublishedException` row; a new exception's row lands in the same change.
- `cortex/mcp-responses`: `isError` only on tool results; JSON-RPC errors for `initialize` and `tools/list`; delete tools answer text.
- `cortex/mcp-tools`: `outputSchema()` only for structured answers; plural list tool names; TOOLS counts read from source, stated counts updated.
- `cortex/optional-surfaces`: the `cortex.mcp.virtual` surface and the rules for HTTP surfaces (non-empty middleware, controller action, name outside `cortex.`).
- `cortex/publication-cache`: ULID-only keys for records read by ULID; forget on update, delete and re-publish; never cache an unpublished state.
- `cortex/ulid-keys`: a pivot column that outlives its target has an index and no FK.
- `tooling/verification` (new): each group runs analyse, lint, its tests and ArchTest, and reports blocked tooling; read the Scramble export; `ringside sync` before `ringside check`.

Queued for the global standards (`docs/agent/standards-proposals/global/`):

- `cortex/owned-records`: one `ResolvesOwned{Entity}` concern and list scope per entity; lookups never reuse `Illuminate\Http\Request` method names.
- `models/stored-identifiers`: the bounded ULID exception for serving routes.
- `architecture/domain-modules`: flat `Events/`, `lang/` translations, imported domain providers.
- `testing/test-layers`: growing counts read from source, not pinned.

## Rejected proposals

None.
