# Standards Feedback

Every time work has to break a standard, add a row.

| Date | Spec | Standard | Deviation | Why |
| --- | --- | --- | --- | --- |
| 2026-10-30 | 2026-10-29-2038-register-roster-redirect-domains | errors/exceptions (Cortex: every thrown exception extends `CortexException`, never a raw SPL exception) | `Atrium\ScreenRegistrations` throws (and in production reports) a plain `InvalidArgumentException` for a malformed `cortex.atrium.redirect_domains.screens` entry, and rethrows the one Atrium raises for a bad target or slot. | Suite decision D-021 (same as Atrium D-022): malformed integration config throws `InvalidArgumentException` in local and testing and is reported and skipped elsewhere, so every package raises the same type Atrium does for the same mistake. |
| 2026-12-04 | chore/atrium-2-1 (Atrium 2.1, v2.1.0) | architecture/dependencies (an optional integration is never in `require`) | `laravel/passport` `^13.12` is a hard `require`, and the JSON API routes (`cortex.routes.middleware`) default to `['api', 'auth:api']` and the MCP web transport (`cortex.mcp.web.middleware`) to `['auth:api']`. | User decision 2026-12-04: Passport by default with Atrium 2.1, whose page signs its users in to the `api` guard with Passport's `laravel_token` cookie. Hosts keep another guard by overriding the middleware config. |
