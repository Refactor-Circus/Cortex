<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\EchoAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\GatedAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\Acme\Mcp\Tools\ProbeAcmeTool;
use RefactorCircus\Keystone\Mcp\Server;

#[Name('Acme')]
#[Instructions('Declared Acme instructions.')]
final class AcmeServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        ProbeAcmeTool::class,
        EchoAcmeTool::class,
        GatedAcmeTool::class,
    ];

    /**
     * @var array<class-string<ToolSearch>, array<int, class-string<Tool>|Tool>>
     */
    protected array $tools = [ToolSearch::class => self::TOOLS];
}
