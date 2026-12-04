<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Mcp\Requests;

use Laravel\Mcp\ResponseFactory;
use RefactorCircus\Cortex\Domains\Tool\Actions\ListToolsAction;
use RefactorCircus\Cortex\Domains\Tool\Data\ListToolsData;
use RefactorCircus\Cortex\Domains\Tool\Http\Resources\ToolResource;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Mcp\Request;

final class ListToolsMcpRequest extends Request
{
    protected function authorize(): bool
    {
        return $this->allows('viewAny', ToolDescriptionModel::class);
    }

    protected function rules(): array
    {
        return ListToolsData::rules();
    }

    protected function handle(array $validated): ResponseFactory
    {
        $tools = app(ListToolsAction::class)->execute(ListToolsData::fromValidated($validated));

        return ToolResource::collection($tools)->toStructuredResponse();
    }
}
