<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ShowSettingsSummaryAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Resources\SettingsSummaryResource;
use RefactorCircus\Cortex\Http\Request;

final class ShowSettingsSummaryRequest extends Request
{
    public function authorize(): bool
    {
        return $this->allowsAbility('cortex.settings.view');
    }

    public function persist(): JsonResponse
    {
        $user = $this->user();

        return (new SettingsSummaryResource(app(ShowSettingsSummaryAction::class)->execute(
            $user instanceof Authenticatable ? $user : null,
        )))->response();
    }
}
