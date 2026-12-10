<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Support;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Presents a tool to agents under another name, delegating everything else
 * to the underlying tool: a suite package's tool goes by `{key}__{tool}`
 * (D-014) while its own MCP server keeps the bare name.
 */
final class RenamedTool implements Tool
{
    public function __construct(
        private readonly Tool $tool,
        private readonly string $name,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function description(): Stringable|string
    {
        return $this->tool->description();
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->tool->handle($request);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }
}
