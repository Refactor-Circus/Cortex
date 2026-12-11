<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

/**
 * Adds the next instructions version to a server the caller may update.
 */
final class CreateVirtualServerVersionMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('create', VirtualServerVersionModel::class, [$this->server()]);
    }

    protected function rules(): array
    {
        return $this->serverRules() + CreateVirtualServerVersionData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $version = app(CreateVirtualServerVersionAction::class)->execute(
            $this->server(),
            CreateVirtualServerVersionData::fromValidated($validated),
        );

        return (new VirtualServerVersionResource($version))->toStructuredResponse();
    }
}
