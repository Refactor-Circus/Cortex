<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\RedirectDomain\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\RedirectDomain\Events\RedirectDomainDeletedActionEvent;
use RefactorCircus\Cortex\Domains\RedirectDomain\Events\RedirectDomainDeletingActionEvent;
use RefactorCircus\Cortex\Domains\RedirectDomain\Events\RedirectDomainDeletingFailedActionEvent;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\RedirectDomain\Services\RedirectDomains;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class DeleteRedirectDomainAction extends Action
{
    public function __construct(private readonly RedirectDomains $domains) {}

    protected function handle(RedirectDomainModel $domain): void
    {
        RedirectDomainDeletingActionEvent::dispatch($domain);

        try {
            $this->perform($domain);
        } catch (Throwable $exception) {
            RedirectDomainDeletingFailedActionEvent::dispatch($exception, $domain);

            throw $exception;
        }

        RedirectDomainDeletedActionEvent::dispatch($domain);
    }

    private function perform(RedirectDomainModel $domain): void
    {
        DB::transaction(function () use ($domain): void {
            $domain->delete();

            DB::afterCommit(fn () => $this->domains->forget());
        });
    }
}
