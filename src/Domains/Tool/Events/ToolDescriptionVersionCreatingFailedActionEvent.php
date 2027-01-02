<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `CreateToolDescriptionVersionAction` threw after it announced
 * `ToolDescriptionVersionCreatingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class ToolDescriptionVersionCreatingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $tool,
        public CreateToolDescriptionVersionData $data,
    ) {}
}
