<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Alpha\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Cortex\Tests\Fixtures\Alpha\Mcp\Tools\ListThingsTool;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('Alpha')]
#[Instructions('Declared Alpha instructions.')]
final class AlphaServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        ListThingsTool::class,
    ];

    /**
     * @var array<int, class-string<Tool>|Tool>
     */
    protected array $tools = self::TOOLS;
}
