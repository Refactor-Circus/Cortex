<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Http\Requests;

use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel;
use RefactorCircus\Cortex\Http\Request;

abstract class ToolDescriptionRequest extends Request
{
    /**
     * The name the route's tool keeps its override under, verified against
     * the registry: a registered tool's own name, or for a suite package's
     * tool its bare name, given bare or as agents see it (`{key}__{tool}`).
     */
    protected function tool(): string
    {
        $tool = $this->route('tool');
        $name = is_string($tool) ? app(PackageIntegrations::class)->overrideName($tool) : null;

        if ($name === null) {
            abort(404);
        }

        return $name;
    }

    protected function description(): ToolDescriptionModel
    {
        $description = ToolDescriptionModel::query()->where('tool', $this->tool())->first();

        if ($description === null) {
            abort(404);
        }

        return $description;
    }

    /**
     * The version named in the route.
     */
    protected function version(): ToolDescriptionVersionModel
    {
        /** @var ToolDescriptionVersionModel */
        return $this->description()->versions()->where('version', (int) $this->route('version'))->firstOrFail();
    }

    /**
     * The override for the tool, or an unsaved one when no version exists yet, so
     * creating the first version is checked against the same policy.
     */
    protected function descriptionOrNew(): ToolDescriptionModel
    {
        return ToolDescriptionModel::query()->firstOrNew(['tool' => $this->tool()]);
    }
}
