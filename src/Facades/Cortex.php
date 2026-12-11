<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \RefactorCircus\Cortex\Domains\Integration\Services\PackageIntegrations packages()
 * @method static \RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry tools()
 * @method static \RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry servers()
 * @method static \RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry agents()
 * @method static \RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent virtualAgent(string $slug, ?\Illuminate\Database\Eloquent\Model $owner = null)
 * @method static \Laravel\Ai\Contracts\Agent concreteAgent(string $name)
 * @method static \Laravel\Ai\Responses\AgentResponse runVirtualAgent(string $slug, string $input, ?\Illuminate\Database\Eloquent\Model $owner = null)
 * @method static \Laravel\Ai\Responses\AgentResponse runConcreteAgent(string $name, string $input)
 *
 * Virtual agents resolve within the owner named by `owner:` (any model),
 * and among unowned agents without it, as before 3.1.0:
 *
 *     Cortex::runVirtualAgent('reviewer', $input, owner: $workspace);
 *
 * @see \RefactorCircus\Cortex\Cortex
 */
class Cortex extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\Cortex\Cortex::class;
    }
}
