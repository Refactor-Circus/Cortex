<?php

/**
 * Regenerates composer.local.json from composer.json, prepending a path
 * repository for every sibling package checkout (../<Repo>) ahead of the VCS
 * repositories so development installs symlink the local checkouts instead
 * of cloning git. Everything else is copied verbatim: the manifests must only
 * differ in where the custom packages are sourced from.
 *
 * Composer consults repositories in order, so a package with a local checkout
 * resolves from the path repository while anything without a sibling checkout
 * still falls back to its VCS repository.
 *
 * Use via the composer scripts, which point COMPOSER at the generated file:
 *
 *     composer local:install
 *     composer local:update
 *
 * composer.local.json and composer.local.lock are gitignored; the committed
 * composer.json (VCS-based) is what CI installs.
 */
$root = dirname(__DIR__);

$manifest = json_decode(file_get_contents($root.'/composer.json'), flags: JSON_THROW_ON_ERROR);

$repositories = $manifest->repositories ?? [];

$paths = [];

$local = [];

foreach ($repositories as $repository) {
    if (($repository->type ?? null) !== 'vcs') {
        continue;
    }

    $sibling = dirname($root).'/'.basename($repository->url, '.git');

    if (is_dir($sibling)) {
        $paths[] = [
            'type' => 'path',
            'url' => '../'.basename($sibling),
        ];

        $siblingManifest = $sibling.'/composer.json';

        if (is_file($siblingManifest)) {
            $name = json_decode(file_get_contents($siblingManifest), flags: JSON_THROW_ON_ERROR)->name ?? null;

            if (is_string($name)) {
                $local[] = $name;
            }
        }
    }
}

$manifest->repositories = [...$paths, ...$repositories];

/*
 * A sibling checkout is a branch (dev-main, aliased to e.g. 3.0.x-dev), so a
 * stable constraint copied from composer.json (^3.0) would reject it under
 * minimum-stability stable. Allow dev stability for those packages only.
 */
foreach (['require', 'require-dev'] as $section) {
    foreach ($local as $name) {
        $constraint = $manifest->{$section}->{$name} ?? null;

        if (is_string($constraint) && ! str_contains($constraint, '@') && ! str_starts_with($constraint, 'dev-')) {
            $manifest->{$section}->{$name} = $constraint.'@dev';
        }
    }
}

file_put_contents(
    $root.'/composer.local.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
);

echo 'Regenerated composer.local.json ('.count($paths)." local path repositories)\n";
