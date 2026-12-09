<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\Tool\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for RecordAgentToolCallAction: one agent call to a registered tool,
 * as Cortex saw it end. It names the arguments the call was given, never
 * their values.
 */
final readonly class RecordAgentToolCallData extends Data
{
    /**
     * @param  string  $tool  The tool's registered name.
     * @param  string|null  $package  The key of the suite package that owns the tool, or null.
     * @param  string  $agent  The calling agent's class.
     * @param  string|null  $error  The exception class, when the call failed.
     * @param  list<string>  $argumentKeys  The argument names, sorted.
     */
    public function __construct(
        public string $tool,
        public ?string $package,
        public string $invocationId,
        public string $toolInvocationId,
        public string $agent,
        public bool $failed,
        public ?string $error,
        public int $durationMs,
        public array $argumentKeys,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'tool' => ['required', 'string'],
            'package' => ['present', 'nullable', 'string'],
            'invocation_id' => ['required', 'string'],
            'tool_invocation_id' => ['required', 'string'],
            'agent' => ['required', 'string'],
            'failed' => ['required', 'boolean'],
            'error' => ['present', 'nullable', 'string'],
            'duration_ms' => ['required', 'integer', 'min:0'],
            'argument_keys' => ['present', 'array'],
            'argument_keys.*' => ['string'],
        ];
    }
}
