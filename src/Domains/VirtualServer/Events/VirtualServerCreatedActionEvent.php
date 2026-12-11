<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A virtual server was created, with its virtual agents loaded. Keen records
 * it as `virtual_server.created`, about the server, with its `owner_type`
 * and `owner_id` (both null for an unowned server).
 */
final class VirtualServerCreatedActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public VirtualServerModel $server,
    ) {}

    public function auditSubject(): Model
    {
        return $this->server;
    }

    /**
     * @return array{owner_type: string|null, owner_id: string|null}
     */
    public function auditContext(): array
    {
        return ['owner_type' => $this->server->owner_type, 'owner_id' => $this->server->owner_id];
    }
}
