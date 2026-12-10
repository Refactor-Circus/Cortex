<?php

declare(strict_types=1);

/*
 * Cortex v3 builds on Keystone v3 and Keen v3: Keystone no longer carries
 * the audit seams, the history tool or the Cortex integration, and Keen is
 * always installed. Nothing in src/, config/ or tests/ may name what went,
 * and no test may skip itself while a Keen class is missing.
 */

/**
 * What Keystone v2 offered and v3 removed, and the calls that went with it.
 *
 * @return array<string, array{0: string}>
 */
function legacyReferences(): array
{
    return [
        'Keystone audit namespace' => ['RefactorCircus\Keystone\Audit\\'],
        'Keystone Cortex namespace' => ['RefactorCircus\Keystone\Cortex\\'],
        'Keystone unaudited action event' => ['Keystone\Contracts\UnauditedActionEvent'],
        'Keystone history tool' => ['Keystone\Mcp\Tools\ListHistoryTool'],
        'Server::withoutHistory()' => ['withoutHistory('],
        'registerCortex()' => ['registerCortex('],
        'loadHistoryRoutes()' => ['loadHistoryRoutes('],
        'Package::authorizeHistory()' => ['->authorizeHistory('],
    ];
}

/**
 * Every PHP file under src/, config/ and tests/ but this one, by path
 * relative to the package root, with its source.
 *
 * @return array<string, string>
 */
function legacyReferenceSources(): array
{
    $root = dirname(__DIR__, 2);
    $self = (string) realpath(__FILE__);
    $sources = [];

    foreach (['src', 'config', 'tests'] as $directory) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php' || $file->getRealPath() === $self) {
                continue;
            }

            // Read escaped namespaces (`RefactorCircus\\Keystone\\…`) as written.
            $sources[substr($file->getPathname(), strlen($root) + 1)] = str_replace('\\\\', '\\', (string) file_get_contents($file->getPathname()));
        }
    }

    ksort($sources);

    return $sources;
}

/**
 * Whether the source skips a test on `class_exists()`: as the condition of a
 * Pest `->skip()`, or around a `markTestSkipped()` call.
 */
function skipsOnClassExists(string $source): bool
{
    return preg_match('/->skip\([^;]*?class_exists\(/s', $source) === 1
        || preg_match('/if\s*\([^{;]*class_exists\([^{]*\{[^}]*markTestSkipped\(/s', $source) === 1;
}

it('names nothing Keystone v3 removed', function (string $reference): void {
    $hits = array_keys(array_filter(
        legacyReferenceSources(),
        fn (string $source): bool => str_contains($source, $reference),
    ));

    expect($hits)->toBe([], "These files still name {$reference}: ".implode(', ', $hits));
})->with(legacyReferences());

it('skips no test on class_exists()', function (): void {
    $hits = array_keys(array_filter(legacyReferenceSources(), skipsOnClassExists(...)));

    expect($hits)->toBe([], 'These files skip a test on class_exists(): '.implode(', ', $hits));
});

it('spots a test skipped on class_exists()', function (string $source, bool $skips): void {
    expect(skipsOnClassExists($source))->toBe($skips);
})->with([
    'a Pest skip' => ["it('x', fn () => true)->skip(! class_exists(Foo::class), 'Foo is not installed.');", true],
    'a Pest skip with a closure' => ["it('x', fn () => true)->skip(fn (): bool => ! class_exists(Foo::class));", true],
    'markTestSkipped behind an if' => ["if (! class_exists(Foo::class)) {\n    \$this->markTestSkipped('Foo is not installed.');\n}", true],
    'a plain skip' => ["it('x', fn () => true)->skip('Not yet.');", false],
    'class_exists in an assertion' => ['expect(class_exists(Foo::class))->toBeTrue();', false],
]);
