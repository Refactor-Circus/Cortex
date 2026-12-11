<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Responses\AgentResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Services\AgentFactory;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;

class Cortex
{
    public function __construct(
        private readonly ToolRegistry $tools,
        private readonly McpServerRegistry $servers,
        private readonly AgentRegistry $agents,
        private readonly AgentFactory $factory,
        private readonly PackageIntegrations $packages,
    ) {}

    /**
     * The suite packages Cortex offers to its agents, and the registrations
     * they lost to names already taken.
     */
    public function packages(): PackageIntegrations
    {
        return $this->packages;
    }

    public function tools(): ToolRegistry
    {
        return $this->tools;
    }

    public function servers(): McpServerRegistry
    {
        return $this->servers;
    }

    public function agents(): AgentRegistry
    {
        return $this->agents;
    }

    /**
     * The virtual agent with this slug, ready to run: the owner's agent with
     * `owner:`, otherwise the unowned one. Neither falls back to the other.
     *
     * @throws ModelNotFoundException<VirtualAgentModel>
     */
    public function virtualAgent(string $slug, ?Model $owner = null): DbAgent
    {
        return $this->factory->make(
            VirtualAgentModel::query()->ownedBy($owner)->where('slug', $slug)->firstOrFail(),
        );
    }

    public function concreteAgent(string $name): Agent
    {
        return $this->agents->make($name);
    }

    /**
     * Run the virtual agent with this slug: the owner's agent with `owner:`,
     * otherwise the unowned one.
     *
     * @throws ModelNotFoundException<VirtualAgentModel>
     */
    public function runVirtualAgent(string $slug, string $input, ?Model $owner = null): AgentResponse
    {
        return $this->virtualAgent($slug, $owner)->prompt($input);
    }

    public function runConcreteAgent(string $name, string $input): AgentResponse
    {
        return $this->concreteAgent($name)->prompt($input);
    }
}
