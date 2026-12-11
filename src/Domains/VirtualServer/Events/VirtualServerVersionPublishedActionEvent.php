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
 * A version of a virtual server was published (or published again, D-108).
 * Keen records it as `virtual_server_version.published`, about the server,
 * with its `owner_type` and `owner_id` and the published `version` number,
 * so a re-publish of an older version reads as such.
 */
final class VirtualServerVersionPublishedActionEvent implements ActionFinishedEvent, Auditable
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
     * @return array{owner_type: string|null, owner_id: string|null, version: int|null}
     */
    public function auditContext(): array
    {
        return [
            'owner_type' => $this->server->owner_type,
            'owner_id' => $this->server->owner_id,
            'version' => $this->server->publishedVersion?->version,
        ];
    }
}
