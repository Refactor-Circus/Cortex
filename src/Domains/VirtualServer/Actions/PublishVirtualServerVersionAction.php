<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class PublishVirtualServerVersionAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    protected function handle(VirtualServerModel $server, int $version): VirtualServerModel
    {
        VirtualServerVersionPublishingActionEvent::dispatch($server, $version);

        try {
            $result = $this->perform($server, $version);
        } catch (Throwable $exception) {
            VirtualServerVersionPublishingFailedActionEvent::dispatch($exception, $server, $version);

            throw $exception;
        }

        VirtualServerVersionPublishedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * Point the server at any of its own versions, an older one included
     * (D-108). A number the server has no version of, such as one only
     * another server has, is not found (404).
     */
    private function perform(VirtualServerModel $server, int $version): VirtualServerModel
    {
        return DB::transaction(function () use ($server, $version): VirtualServerModel {
            /** @var VirtualServerVersionModel $serverVersion */
            $serverVersion = $server->versions()->where('version', $version)->firstOrFail();

            $server->published_version_id = (string) $serverVersion->getKey();
            $server->save();

            DB::afterCommit(fn () => $this->cache->forget($this->cache->virtualServerKey((string) $server->getKey())));

            return $server->load(['publishedVersion', 'virtualAgents']);
        });
    }
}
