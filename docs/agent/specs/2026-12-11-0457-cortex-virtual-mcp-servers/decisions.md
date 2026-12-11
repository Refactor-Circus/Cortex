# Decisions

D-001 to D-009 are not used in this spec; carried decisions (D-002, D-007, D-008, D-010, D-014, D-015, D-016 of the Oct 23 spec) and D-101 to D-105 are in shape.md.

## D-106: What does the serve route answer for a refused connect versus an unknown or malformed ULID?
- Choice: 404 for both, with identical bodies.
- Rationale: A refused caller cannot tell a refused server from a missing one.
- Date: 2026-12-11
- Raised by: spec review (scope, risk)

## D-107: Where does the max length of an exposed agent tool's prompt come from?
- Choice: A fixed constant in AgentAsMcpTool (10000 characters).
- Rationale: No new config shape.
- Date: 2026-12-11
- Raised by: spec review (testability)

## D-108: Can an older server version be re-published?
- Choice: Yes, publish accepts any version of the server and the pointer moves.
- Rationale: Matches virtual agents and cortex/publish-pointer.
- Date: 2026-12-11
- Raised by: spec review (scope)

## D-109: Should tools/list hide exposed agents the caller cannot run?
- Choice: Filter tools/list to the agents the caller may run, and still re-check at call time.
- Rationale: Agent names and descriptions do not leak to callers with connect but not run.
- Date: 2026-12-11
- Raised by: spec review (risk)
