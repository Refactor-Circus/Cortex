<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatingFailedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Support\PublicationCache;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class CreateVirtualServerVersionAction extends Action
{
    public function __construct(private readonly PublicationCache $cache) {}

    protected function handle(VirtualServerModel $server, CreateVirtualServerVersionData $data): VirtualServerVersionModel
    {
        VirtualServerVersionCreatingActionEvent::dispatch($server, $data);

        try {
            $result = $this->perform($server, $data);
        } catch (Throwable $exception) {
            VirtualServerVersionCreatingFailedActionEvent::dispatch($exception, $server, $data);

            throw $exception;
        }

        VirtualServerVersionCreatedActionEvent::dispatch($server, $result);

        return $result;
    }

    /**
     * The next version number is read after locking the server row, so two
     * writers on one server take turns. A database that does not lock (or a
     * writer that skips the lock) can still race to the same number: the
     * unique (`virtual_server_id`, `version`) index refuses the second, and
     * it is retried once with a fresh number.
     */
    private function perform(VirtualServerModel $server, CreateVirtualServerVersionData $data): VirtualServerVersionModel
    {
        try {
            return $this->attempt($server, $data);
        } catch (UniqueConstraintViolationException) {
            return $this->attempt($server, $data);
        }
    }

    private function attempt(VirtualServerModel $server, CreateVirtualServerVersionData $data): VirtualServerVersionModel
    {
        return DB::transaction(function () use ($server, $data): VirtualServerVersionModel {
            // Lock the parent row, not the aggregate: PostgreSQL refuses FOR UPDATE with MAX().
            $server->newQuery()->whereKey($server->getKey())->lockForUpdate()->value($server->getKeyName());

            /** @var VirtualServerVersionModel $version */
            $version = $server->versions()->create([
                'version' => ((int) $server->versions()->max('version')) + 1,
                'content' => $data->content,
            ]);

            if ($data->publish) {
                $server->published_version_id = (string) $version->getKey();
                $server->save();

                $server->unsetRelation('publishedVersion');

                DB::afterCommit(fn () => $this->cache->forget($this->cache->virtualServerKey((string) $server->getKey())));
            }

            return $version;
        });
    }
}
