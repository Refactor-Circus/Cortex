<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\CreateVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\DeleteVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListRunnableAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentVersionsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\PublishVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\RunVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\SearchAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowVirtualAgentVersionTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\UpdateVirtualAgentTool;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Keystone\Testing\Arch;

const CORTEX_DOMAINS = __DIR__.'/../src/Domains';

arch()->preset()->php();

arch()->preset()->security();

arch('it will not use dd(), ddd(), env(), or exit()')
    ->expect(['dd', 'ddd', 'env', 'exit'])
    ->each->not->toBeUsed();

arch('the package source declares strict types')
    ->expect('RefactorCircus\Cortex')
    ->toUseStrictTypes();

// Cortex ships its JSON API and MCP server only: the dashboard is Atrium v2's,
// built on the API, and the OpenAPI export is a workbench concern.
arch('the package uses no Atrium, PennantPlus or Scramble class')
    ->expect('RefactorCircus\Cortex')
    ->not->toUse(['RefactorCircus\Atrium', 'RefactorCircus\PennantPlus', 'Dedoc']);

// Keystone v3 keeps only generic helpers: the audit seams are Keen's, and
// Cortex pulls every suite package itself instead of Keystone's integration.
arch('the package uses neither Keystone\'s removed audit nor its Cortex integration')
    ->expect('RefactorCircus\Cortex')
    ->not->toUse(['RefactorCircus\Keystone\Audit', 'RefactorCircus\Keystone\Cortex']);

arch('actions are final classes')
    ->expect(Arch::domainNamespaces('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Actions'))
    ->classes()
    ->toBeFinal();

arch('actions extend the Keystone Action base: callers use execute(), the action implements a protected handle()')
    ->expect(Arch::domainNamespaces('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Actions'))
    ->classes()
    ->toExtend(Action::class);

arch('every exception descends from CortexException')
    ->expect(['RefactorCircus\Cortex\Exceptions', ...Arch::domainNamespaces('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Exceptions')])
    ->classes()
    ->toExtend(CortexException::class)
    ->ignoring('RefactorCircus\Cortex\Exceptions\CortexException');

arch('actions take their input as Data objects, not arrays')
    ->expect(fn (): array => array_values(array_filter(
        array_map(function (string $action): ?string {
            foreach ((new ReflectionMethod($action, 'handle'))->getParameters() as $parameter) {
                $type = $parameter->getType();

                if ($type instanceof ReflectionNamedType && $type->getName() === 'array' && in_array($parameter->getName(), ['data', 'filters', 'input', 'attributes', 'values', 'tools'], true)) {
                    return $action.'::handle($'.$parameter->getName().')';
                }
            }

            return null;
        }, Arch::domainClasses('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Actions')),
    )))
    ->toBeEmpty();

arch('action input validates itself')
    ->expect(fn (): array => Arch::dataWithoutRules(Arch::domainClasses('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Data')))
    ->toBeEmpty();

// RecordAgentToolCallAction runs nothing between its two events that could fail.
arch('every action dispatches a starting, a finished and a failed event')
    ->expect(fn (): array => array_diff_key(Arch::actionEventGaps(CORTEX_DOMAINS.'/*/Actions/*.php', failed: true), ['RecordAgentToolCallAction' => true]))
    ->toBeEmpty();

arch('actions write inside a transaction')
    ->expect(fn (): array => Arch::writesOutsideTransactions(CORTEX_DOMAINS.'/*/Actions/*.php'))
    ->toBeEmpty();

arch('every model fires an event for every lifecycle hook')
    ->expect(fn (): array => Arch::modelEventGaps(Arch::domainClasses('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Models')))
    ->toBeEmpty();

arch('requests validate once, with the Data rules, and build from what they validated')
    ->expect(fn (): array => array_values(array_filter(
        [...(array) glob(CORTEX_DOMAINS.'/*/Http/Requests/*.php'), ...(array) glob(CORTEX_DOMAINS.'/*/Mcp/Requests/*.php')],
        fn (string $path): bool => str_contains((string) file_get_contents($path), 'Data::from('),
    )))
    ->toBeEmpty();

arch('every model has a policy in cortex.policies')
    ->expect(fn (): array => Arch::modelsWithoutPolicies(
        Arch::domainClasses('RefactorCircus\Cortex', CORTEX_DOMAINS, 'Models'),
        (require __DIR__.'/../config/cortex.php')['policies'],
    ))
    ->toBeEmpty();

arch('tables are named through Tables, never as literals')
    ->expect(fn (): array => Arch::literalTableNames(
        [...array_values(array_filter(
            array_map(fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS)))),
            fn (string $path): bool => str_ends_with($path, '.php') && ! str_ends_with(str_replace('\\', '/', $path), 'Support/Tables.php'),
        )), ...(array) glob(__DIR__.'/../database/migrations/*.php')],
        array_values(Tables::DEFAULTS),
    ))
    ->toBeEmpty();

/**
 * The actions a request reaches: each `app(XAction::class)` in its source,
 * by the class its `use` statements name.
 *
 * @param  class-string  $request
 * @return list<string>
 */
function cortexActionsCalledBy(string $request): array
{
    $source = (string) file_get_contents((string) (new ReflectionClass($request))->getFileName());

    preg_match_all('/^use ([\w\\\\]+\\\\(\w+Action));$/m', $source, $imports, PREG_SET_ORDER);
    preg_match_all('/app\((\w+Action)::class\)/', $source, $calls);

    $classes = [];

    foreach ($imports as [, $class, $short]) {
        $classes[$short] = $class;
    }

    $actions = array_map(fn (string $short): string => $classes[$short] ?? $short, $calls[1]);
    sort($actions);

    return array_values(array_unique($actions));
}

/**
 * The request class a controller method or a tool's handle() takes first.
 *
 * @return class-string
 */
function cortexRequestOf(string $class, string $method): string
{
    $type = (new ReflectionMethod($class, $method))->getParameters()[0]->getType();

    if (! $type instanceof ReflectionNamedType) {
        throw new LogicException($class.'::'.$method.' takes no request.');
    }

    /** @var class-string */
    return $type->getName();
}

it('reaches each virtual agent operation through the same action from its http controller and its mcp tool', function (): void {
    $domain = 'RefactorCircus\Cortex\Domains\VirtualAgent\\';

    // Each JSON API route of the domain and the tool that does the same.
    $operations = [
        'cortex.virtual-agents.index' => ListVirtualAgentsTool::class,
        'cortex.virtual-agents.store' => CreateVirtualAgentTool::class,
        'cortex.virtual-agents.show' => ShowVirtualAgentTool::class,
        'cortex.virtual-agents.update' => UpdateVirtualAgentTool::class,
        'cortex.virtual-agents.destroy' => DeleteVirtualAgentTool::class,
        'cortex.virtual-agents.run' => RunVirtualAgentTool::class,
        'cortex.virtual-agents.versions.index' => ListVirtualAgentVersionsTool::class,
        'cortex.virtual-agents.versions.store' => CreateVirtualAgentVersionTool::class,
        'cortex.virtual-agents.versions.show' => ShowVirtualAgentVersionTool::class,
        'cortex.virtual-agents.versions.publish' => PublishVirtualAgentVersionTool::class,
        'cortex.search.index' => SearchAgentsTool::class,
        'cortex.runnable-agents.index' => ListRunnableAgentsTool::class,
        'cortex.settings-summary.show' => ShowSettingsSummaryTool::class,
    ];

    // Routes with no tool: the provider list is read by Atrium alone.
    $httpOnly = ['cortex.providers.index'];

    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->getControllerClass() ?? '', $domain));

    $tools = array_values(array_filter(CortexServer::TOOLS, fn (string $tool): bool => str_starts_with($tool, $domain)));

    expect($routes->map(fn (Route $route): string => (string) $route->getName())->sort()->values()->all())
        ->toBe(collect([...array_keys($operations), ...$httpOnly])->sort()->values()->all())
        ->and(collect($tools)->sort()->values()->all())->toBe(collect($operations)->sort()->values()->all());

    foreach ($routes as $route) {
        $name = (string) $route->getName();

        if (in_array($name, $httpOnly, true)) {
            continue;
        }

        $controller = (string) $route->getControllerClass();
        $method = $route->getActionMethod();

        // The controller hands the request on and calls no action itself.
        expect((string) file_get_contents((string) (new ReflectionClass($controller))->getFileName()))
            ->not->toContain('\\Actions\\');

        $http = cortexActionsCalledBy(cortexRequestOf($controller, $method));
        $mcp = cortexActionsCalledBy(cortexRequestOf($operations[$name], 'handle'));

        expect($http)->not->toBeEmpty($name.' reaches no action')
            ->and($mcp)->toBe($http, $name.' and '.$operations[$name].' reach different actions');
    }
});
