<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\Tools\ContextTool;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Mcp\Server;
use RuntimeException;

/**
 * A suite package's server on Keystone 4 and Keen 4: it declares one tool in
 * `TOOLS` and adds the rest while it builds its context, Keen's history
 * tool for `chronicle` (behind `chronicle.keen.history.mcp`) and whatever a
 * test puts in `$contextTools`, all behind ToolSearch.
 */
#[Name('Chronicle')]
#[Instructions('Declared Chronicle instructions.')]
final class ChronicleServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        ContextTool::class,
    ];

    /**
     * Tools a test adds to the context beside the declared ones.
     *
     * @var list<class-string<Tool>|Tool>
     */
    public static array $contextTools = [];

    /**
     * Whether building the context throws, as a broken package's would.
     */
    public static bool $throws = false;

    /**
     * @var array<class-string<ToolSearch>, array<int, class-string<Tool>|Tool>>
     */
    protected array $tools = [ToolSearch::class => self::TOOLS];

    public function createContext(): ServerContext
    {
        if (self::$throws) {
            throw new RuntimeException('Chronicle could not build its context.');
        }

        $this->tools = [ToolSearch::class => [...self::TOOLS, ...self::$contextTools, ...Keen::historyTools('chronicle')]];

        return parent::createContext();
    }
}
