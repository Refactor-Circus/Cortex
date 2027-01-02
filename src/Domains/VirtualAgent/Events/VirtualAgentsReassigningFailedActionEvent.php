<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\ReassignVirtualAgentsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ReassignVirtualAgentsAction` threw after it announced
 * `VirtualAgentsReassigningActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class VirtualAgentsReassigningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ReassignVirtualAgentsData $data,
        public Model $owner,
    ) {}
}
