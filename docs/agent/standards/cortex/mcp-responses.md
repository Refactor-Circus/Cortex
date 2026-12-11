---
description: Structured MCP responses wrap payloads in a data envelope, built from the shared HTTP resources; empty lists ship as data []; tool errors use Response::error (isError), and failures outside a tool call are JSON-RPC errors.
tags: [cortex, mcp, responses, resources]
kind: convention
status: proposed
from_spec: 2026-12-11-0457-cortex-virtual-mcp-servers
evidence:
  - "build.md Group 7 deviations: 'The not-published answer is split by request type. AC 13 asks for isError... isError exists only on a tool result'"
  - "decisions.md D-112: delete-virtual-server-tool answers text, no outputSchema"
  - "src/Domains/VirtualServer/Support/VirtualMcpServer.php runMethodHandle() lines 113-135"
  - "post-mortem root cause spec_gap: AC 13 isError on initialize/tools/list"
---
# MCP Response Shape

Every structured MCP response wraps its payload in a `data` envelope, built from the same resource the HTTP API uses ([[resources]]).

## Envelope

- Lists and single items both answer `{ "data": ... }`.
- The envelope is mandatory for lists: an empty list ships as `{ "data": [] }`, never an empty structured response, which throws.
- Some older single-item responses return the bare resource with no envelope. That is legacy: wrap it in `data` when touched, don't copy it.
- A tool whose HTTP route answers 204 (delete) answers a short text (`Virtual server deleted.`), not structured content ([[mcp-tools]]).

```php
return (new VirtualAgentResource($agent))->toStructuredResponse();
return VirtualAgentResource::collection($page)->toStructuredResponse();
```

## Errors

- Inside a tool call, errors use `Response::error('...')`, which sets `isError`. The base request maps `ModelNotFoundException` to `Not found.`; see [[mcp-model-binding]].
- `isError` exists only on a tool result. A failure in a request that has no tool result (`initialize`, `tools/list`) is a JSON-RPC error with the same message (`JsonRpcException`, `-32600`), which laravel/mcp's transport answers with 400.
- A spec that asks for an MCP error names which of the two it means for each request type.

```php
if ($request->method === 'tools/call') {
    return JsonRpcResponse::result($request->id, ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true]);
}

throw new JsonRpcException($message, ErrorCode::INVALID_REQUEST->value, $request->id);
```
