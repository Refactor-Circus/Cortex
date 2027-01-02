<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ShowToolDescriptionAction` threw after it announced
 * `ToolDescriptionShowingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class ToolDescriptionShowingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $tool,
    ) {}
}
