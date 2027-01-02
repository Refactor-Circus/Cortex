<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\Tool\Data\ListToolsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListToolsAction` threw after it announced `ToolsListingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class ToolsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ListToolsData $filters,
    ) {}
}
