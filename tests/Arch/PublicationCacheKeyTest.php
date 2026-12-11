<?php

declare(strict_types=1);

use RefactorCircus\Cortex\Support\PublicationCache;

/*
 * One key builder (AC 19): every publication cache key, the virtual agent
 * prompt's included, is built by `Support\PublicationCache`. Everything else
 * asks it for the key (to read it and to invalidate it), so the key format
 * appears nowhere else in src/, and no caller can build a virtual agent key
 * without the agent's owner key. A virtual server's published instructions
 * are keyed by the server id alone (NEX-12 AC 12): the ULID is unique across
 * owners, and a server never moves to another owner.
 */

/**
 * The key fragments only the key builder may write out.
 *
 * @return array<string, array{0: string}>
 */
function publicationCacheKeyFormats(): array
{
    return [
        'the publication key family' => ['{cortex.published}'],
        'the virtual agent prompt key' => ['.virtual-agent.'],
        'the virtual server instructions key' => ['.virtual-server.'],
    ];
}

/**
 * Every PHP file under src/, by path relative to the package root, with its
 * source.
 *
 * @return array<string, string>
 */
function publicationCacheKeySources(): array
{
    $root = dirname(__DIR__, 2);
    $sources = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/src', FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        /** @var SplFileInfo $file */
        if ($file->getExtension() === 'php') {
            $sources[str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1))] = (string) file_get_contents($file->getPathname());
        }
    }

    ksort($sources);

    return $sources;
}

it('writes the key format only in the key builder', function (string $format): void {
    $hits = array_keys(array_filter(
        publicationCacheKeySources(),
        fn (string $source): bool => str_contains($source, $format),
    ));

    expect($hits)->toBe(['src/Support/PublicationCache.php'], "Only the key builder may write {$format}: ".implode(', ', $hits));
})->with(publicationCacheKeyFormats());

it('needs the owner key to build a virtual agent key', function (): void {
    $parameters = (new ReflectionMethod(PublicationCache::class, 'virtualAgentKey'))->getParameters();

    expect(array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['ownerKey', 'agentId'])
        ->and(array_filter($parameters, fn (ReflectionParameter $parameter): bool => $parameter->isOptional()))->toBe([]);
});

it('needs the server id to build a virtual server key', function (): void {
    $parameters = (new ReflectionMethod(PublicationCache::class, 'virtualServerKey'))->getParameters();

    expect(array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['serverId'])
        ->and(array_filter($parameters, fn (ReflectionParameter $parameter): bool => $parameter->isOptional()))->toBe([]);
});

it('keys a virtual server\'s instructions by its id, in the publication key family', function (): void {
    $cache = new PublicationCache;

    expect($cache->virtualServerKey('01JZ0000000000000000000000'))
        ->toStartWith('{cortex.published}.')
        ->toEndWith('01JZ0000000000000000000000')
        ->not->toBe($cache->virtualServerKey('01JZ0000000000000000000001'))
        ->not->toBe($cache->virtualAgentKey('', '01JZ0000000000000000000000'));
});

it('passes the agent\'s owner key wherever a virtual agent key is read or forgotten', function (): void {
    $callers = array_filter(
        publicationCacheKeySources(),
        fn (string $source, string $path): bool => $path !== 'src/Support/PublicationCache.php' && str_contains($source, '->virtualAgentKey('),
        ARRAY_FILTER_USE_BOTH,
    );

    expect($callers)->not->toBeEmpty();

    foreach ($callers as $path => $source) {
        // Each call's arguments, written on the line that calls it.
        preg_match_all('/->virtualAgentKey\((.*)$/m', $source, $calls);

        foreach ($calls[1] as $arguments) {
            expect(str_contains($arguments, 'owner_key'))->toBeTrue("{$path} builds a virtual agent key without the owner key: virtualAgentKey({$arguments})");
        }
    }
});
