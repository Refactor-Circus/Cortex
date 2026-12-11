<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * A version of a virtual server's instructions was created. Keen records it
 * as `virtual_server_version.created`, about the server (the version is
 * named in the context, never its content), with the server's `owner_type`
 * and `owner_id` and whether the version was published on creation.
 */
final class VirtualServerVersionCreatedActionEvent implements ActionFinishedEvent, Auditable
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public VirtualServerModel $server,
        public VirtualServerVersionModel $version,
    ) {}

    public function auditSubject(): Model
    {
        return $this->server;
    }

    /**
     * @return array{owner_type: string|null, owner_id: string|null, published: bool}
     */
    public function auditContext(): array
    {
        return [
            'owner_type' => $this->server->owner_type,
            'owner_id' => $this->server->owner_id,
            'published' => $this->server->published_version_id === (string) $this->version->getKey(),
        ];
    }
}
