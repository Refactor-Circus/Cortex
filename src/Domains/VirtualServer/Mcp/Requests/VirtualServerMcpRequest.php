<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use RefactorCircus\Cortex\Domains\VirtualServer\Concerns\ResolvesOwnedVirtualServer;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Mcp\Request;

/**
 * A tool call on one virtual server, named by `slug` and looked up within
 * the owner named by `owner_type` and `owner_id`, or among unowned servers
 * without them (`ResolvesOwnedVirtualServer`), as over HTTP: a malformed
 * pair is a validation error, an owner that does not exist or that the
 * caller may not reach answers `Unauthorized.`, and a reachable owner
 * without that slug answers `Not found.`.
 */
abstract class VirtualServerMcpRequest extends Request
{
    use ResolvesOwnedVirtualServer;

    /**
     * The input naming the virtual server: its slug, and its owner when it
     * has one (a lookup key only).
     *
     * @return array<string, list<mixed>>
     */
    protected function serverRules(): array
    {
        return [
            'slug' => ['required', 'string'],
            ...$this->ownerRules(),
        ];
    }

    /**
     * The input naming the virtual server and one of its versions.
     *
     * @return array<string, list<mixed>>
     */
    protected function versionRules(): array
    {
        return $this->serverRules() + [
            'version' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function serverSlug(): mixed
    {
        return $this->get('slug');
    }

    /**
     * The instructions version named in the input, one of the server's own:
     * a number only another server has is not found.
     */
    protected function version(): VirtualServerVersionModel
    {
        /** @var VirtualServerVersionModel */
        return $this->server()->versions()->where('version', $this->versionNumber())->firstOrFail();
    }

    protected function versionNumber(): int
    {
        $version = $this->get('version');

        return is_numeric($version) ? (int) $version : 0;
    }
}
