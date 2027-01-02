<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\RedirectDomain\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Cortex\Domains\RedirectDomain\Data\ListRedirectDomainsData;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `ListRedirectDomainsAction` threw after it announced
 * `RedirectDomainsListingActionEvent`. Carries what that event does, plus
 * the exception, which still reaches the caller.
 */
final class RedirectDomainsListingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ?Model $owner = null,
        public ListRedirectDomainsData $filters = new ListRedirectDomainsData,
    ) {}
}
