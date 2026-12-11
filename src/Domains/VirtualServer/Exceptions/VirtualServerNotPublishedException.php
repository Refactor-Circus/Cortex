<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Exceptions;

use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Exceptions\CortexException;

/**
 * A virtual server was served with no published version, so it has no
 * instructions to give. Its message is what the MCP client sees
 * (`cortex::virtual-servers.not-published`), distinct from `Unauthorized.`
 * and `Not found.` (D-010); the server id goes to the log context only.
 */
final class VirtualServerNotPublishedException extends CortexException
{
    private string $serverId = '';

    public static function forServer(VirtualServerModel $server): self
    {
        $exception = new self((string) __('cortex::virtual-servers.not-published'));
        $exception->serverId = (string) $server->getKey();

        return $exception;
    }

    /**
     * @return array{server_id: string}
     */
    public function context(): array
    {
        return ['server_id' => $this->serverId];
    }
}
