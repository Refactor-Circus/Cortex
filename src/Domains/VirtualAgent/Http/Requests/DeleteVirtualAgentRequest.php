<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use Illuminate\Http\Response;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\DeleteVirtualAgentAction;

final class DeleteVirtualAgentRequest extends VirtualAgentRequest
{
    public function authorize(): bool
    {
        return $this->allowsOnAgent('delete');
    }

    public function persist(): Response
    {
        app(DeleteVirtualAgentAction::class)->execute($this->agent());

        return response()->noContent();
    }
}
