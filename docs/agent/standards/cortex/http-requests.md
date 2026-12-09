---
description: "Cortex's base Http\\Request always asks the Gate, as the signed-in user or as a guest, instead of following the shared runtime's authorization switch, so its policies (which ask the cortex.* abilities) and a host's replacements always decide."
tags: [cortex, http, requests, authorization]
kind: convention
---
# HTTP Requests

Complements [[request-persist]] and [[authorization]]: Cortex's base request decides how the policy check is asked.

## Base request

- Every HTTP request extends `RefactorCircus\Cortex\Http\Request`, which extends Keystone's `Http\Requests\Request`.
- Its `allows()` always asks the Gate, as the signed-in user or as a guest (`Gate::forUser($this->user())`), rather than following the shared runtime's `authorization` switch.
- Why: the policies always decide, whatever the switch says: the bundled ones ask the `cortex.*` abilities of `Support\Authorization\CortexAbilities` and refuse guests, and a host's replacement may decide otherwise (even let guests in); skipping the Gate would ignore them.
- A request with no model to ask a policy of asks a declared ability with `allowsAbility('cortex.….…')`; no request leaves `authorize()` open.
- Never bypass `allows()` in a request; the MCP base `Mcp\Request` asks the Gate the same way, so both surfaces decide alike.
