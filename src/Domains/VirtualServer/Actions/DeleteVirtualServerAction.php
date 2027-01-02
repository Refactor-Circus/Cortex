<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class DeleteVirtualServerAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    protected function handle(VirtualServerModel $server): void
    {
        VirtualServerDeletingActionEvent::dispatch($server);

        try {
            $this->perform($server);
        } catch (Throwable $exception) {
            VirtualServerDeletingFailedActionEvent::dispatch($exception, $server);

            throw $exception;
        }

        VirtualServerDeletedActionEvent::dispatch($server);
    }

    /**
     * Deleting the server takes its versions and agent links with it (their
     * foreign keys cascade); its cached instructions go once it commits.
     */
    private function perform(VirtualServerModel $server): void
    {
        DB::transaction(function () use ($server): void {
            $server->delete();

            DB::afterCommit(fn () => $this->cache->forget($this->cache->virtualServerKey((string) $server->getKey())));
        });
    }
}
