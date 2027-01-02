<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\ConcreteServer\Actions;

use Laravel\Mcp\Server as McpServer;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpServersListedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpServersListingActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Events\McpServersListingFailedActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

final class ListMcpServersAction extends Action
{
    public function __construct(private readonly McpServerRegistry $registry) {}

    /**
     * @return list<array{name: string, class: class-string<McpServer>, instructions: string}>
     */
    protected function handle(): array
    {
        McpServersListingActionEvent::dispatch();

        try {
            $result = $this->perform();
        } catch (Throwable $exception) {
            McpServersListingFailedActionEvent::dispatch($exception);

            throw $exception;
        }

        McpServersListedActionEvent::dispatch($result);

        return $result;
    }

    /**
     * @return list<array{name: string, class: class-string<McpServer>, instructions: string}>
     */
    private function perform(): array
    {
        return $this->registry->all();
    }
}
