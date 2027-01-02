<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ReassignVirtualServersData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReassignVirtualServersAction` threw after it announced
 * `VirtualServersReassigningActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class VirtualServersReassigningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ReassignVirtualServersData $data,
        public Model $owner,
    ) {}
}
