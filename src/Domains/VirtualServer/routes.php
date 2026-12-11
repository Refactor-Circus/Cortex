<?php

declare(strict_types=1);

// The virtual server management routes (`cortex.virtual-servers.*`), loaded
// inside Cortex's API route group. `{server}` will be a slug the request
// resolves within the owner it names, never bound to a model by the router.
// The MCP serve route is not here: it is registered on its own, behind
// `cortex.mcp.virtual`.
