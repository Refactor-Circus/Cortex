<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\Tools\EchoAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\Tools\ListThingsTool;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('Beta')]
#[Instructions('Declared Beta instructions.')]
final class BetaServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        EchoAcmeTool::class,
        ListThingsTool::class,
    ];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;
}
