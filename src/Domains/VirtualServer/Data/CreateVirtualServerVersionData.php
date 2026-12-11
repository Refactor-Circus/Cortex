<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Domains\VirtualServer\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for CreateVirtualServerVersionAction: the server's new instructions,
 * and whether to publish them straight away.
 */
final readonly class CreateVirtualServerVersionData extends Data
{
    public function __construct(
        public string $content,
        public bool $publish = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'content' => ['required', 'string'],
            'publish' => ['sometimes', 'boolean'],
        ];
    }
}
