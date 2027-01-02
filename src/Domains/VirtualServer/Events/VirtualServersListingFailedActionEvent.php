<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServersData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListVirtualServersAction` threw after it announced
 * `VirtualServersListingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class VirtualServersListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListVirtualServersData $filters,
    ) {}
}
