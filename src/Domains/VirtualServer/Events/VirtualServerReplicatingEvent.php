<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The VirtualServerModel `replicating` Eloquent event.
 */
final class VirtualServerReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public VirtualServerModel $server) {}

    public function model(): Model
    {
        return $this->server;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
