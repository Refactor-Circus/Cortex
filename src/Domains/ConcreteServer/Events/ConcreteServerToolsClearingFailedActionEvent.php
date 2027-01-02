<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\ClearConcreteServerToolsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ClearConcreteServerToolsAction` threw after it announced
 * `ConcreteServerToolsClearingActionEvent`. Carries what that event does,
 * plus the exception, which still reaches the caller.
 */
final class ConcreteServerToolsClearingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public string $server,
        public ClearConcreteServerToolsData $data,
    ) {}
}
