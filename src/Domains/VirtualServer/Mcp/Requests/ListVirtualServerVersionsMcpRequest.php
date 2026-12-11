<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\ListVirtualServerVersionsAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\ListVirtualServerVersionsData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Resources\VirtualServerVersionResource;

final class ListVirtualServerVersionsMcpRequest extends VirtualServerMcpRequest
{
    protected function authorize(): bool
    {
        return $this->allows('viewAny', VirtualServerVersionModel::class, [$this->server()]);
    }

    protected function rules(): array
    {
        return $this->serverRules() + ListVirtualServerVersionsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $versions = app(ListVirtualServerVersionsAction::class)->execute(
            $this->server(),
            ListVirtualServerVersionsData::fromValidated($validated),
        );

        return VirtualServerVersionResource::collection($versions)->toStructuredResponse();
    }
}
