<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keen\Audit\History;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Testing\ConfigShape;
use RefactorCircus\Keystone\Testing\FakePermissions;

/**
 * The shipped config file as it reads under the given APP_ENV.
 *
 * @return array<string, mixed>
 */
function cortexConfigUnder(string $environment): array
{
    $server = $_SERVER['APP_ENV'] ?? null;
    $env = $_ENV['APP_ENV'] ?? null;
    $putenv = getenv('APP_ENV');

    $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $environment;
    putenv('APP_ENV='.$environment);

    try {
        /** @var array<string, mixed> $config */
        $config = require dirname(__DIR__, 2).'/config/cortex.php';

        return $config;
    } finally {
        if ($server === null) {
            unset($_SERVER['APP_ENV']);
        } else {
            $_SERVER['APP_ENV'] = $server;
        }

        if ($env === null) {
            unset($_ENV['APP_ENV']);
        } else {
            $_ENV['APP_ENV'] = $env;
        }

        putenv($putenv === false ? 'APP_ENV' : 'APP_ENV='.$putenv);
    }
}

it('follows the suite config pattern', function (): void {
    ConfigShape::assertFollowsSuitePattern('cortex', dirname(__DIR__, 2).'/config/cortex.php');
});

it('keeps the 2.x keys, adding only the v3.2 virtual server keys, the Keen history flags and the Spotlight events', function (): void {
    $config = cortexConfigUnder('production');

    expect(array_keys($config))->toBe([
        'tables', 'redirect_domains', 'cache', 'providers', 'tools', 'tool_tags', 'agents',
        'routes', 'mcp', 'authorization', 'policies', 'audit', 'spotlight', 'keen',
    ])
        ->and(array_keys($config['tables']))->toBe([
            'virtual_agents', 'virtual_agent_versions', 'virtual_agent_sub_agents',
            'tool_descriptions', 'tool_description_versions',
            'mcp_instructions', 'mcp_instruction_versions',
            'concrete_agent_overrides', 'concrete_agent_override_versions',
            'redirect_domains',
            'virtual_servers', 'virtual_server_versions', 'virtual_server_agents',
        ])
        ->and(array_keys($config['redirect_domains']))->toBe(['enabled'])
        ->and(array_keys($config['cache']))->toBe(['enabled', 'store', 'fresh', 'stale'])
        ->and($config['providers'])->toBe([])
        ->and($config['tools'])->toBe([])
        ->and(array_keys($config['tool_tags']))->toBe(['namespaces'])
        ->and($config['agents'])->toBe([])
        ->and(array_keys($config['routes']))->toBe(['enabled', 'prefix', 'middleware'])
        ->and(array_keys($config['mcp']))->toBe(['web', 'local', 'servers', 'warning_ttl', 'virtual'])
        ->and(array_keys($config['mcp']['web']))->toBe(['enabled', 'route', 'middleware'])
        ->and(array_keys($config['mcp']['local']))->toBe(['enabled', 'handle'])
        ->and($config['mcp']['virtual'])->toBe(['enabled' => false, 'route' => 'mcp/virtual', 'middleware' => []])
        ->and(array_keys($config['authorization']))->toBe(['enabled'])
        ->and($config['policies'])->toHaveCount(11)
        ->and($config['audit'])->toBe(['enabled' => true])
        ->and($config['keen'])->toBe(['history' => ['routes' => true, 'mcp' => true]]);
});

it('reads the Keen history flags from the environment as booleans', function (string $value, bool $expected): void {
    $names = ['CORTEX_KEEN_HISTORY_ROUTES', 'CORTEX_KEEN_HISTORY_MCP'];

    foreach ($names as $name) {
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        /** @var array{keen: array{history: array{routes: mixed, mcp: mixed}}} $config */
        $config = require dirname(__DIR__, 2).'/config/cortex.php';
    } finally {
        foreach ($names as $name) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        }
    }

    expect($config['keen']['history'])->toBe(['routes' => $expected, 'mcp' => $expected]);
})->with([
    'false' => ['false', false],
    '0' => ['0', false],
    'true' => ['true', true],
    '1' => ['1', true],
]);

it('loads the JSON API routes and the web MCP transport by default', function (): void {
    expect(config('cortex.routes.enabled'))->toBeTrue()
        ->and(config('cortex.mcp.web.enabled'))->toBeTrue()
        ->and(Route::has('cortex.virtual-agents.index'))->toBeTrue()
        ->and(Mcp::getWebServer('mcp/cortex'))->not->toBeNull();

    $middleware = Route::getRoutes()->getByName('cortex.virtual-agents.index')?->gatherMiddleware();

    expect($middleware)->toContain('auth:api');
});

it('registers the local MCP transport only while APP_ENV is local', function (string $environment, bool $registered): void {
    /** @var array<string, mixed> $mcp */
    $mcp = cortexConfigUnder($environment)['mcp'];

    config()->set('cortex.mcp', $mcp);

    (new CortexServiceProvider(app()))->boot();

    expect(Mcp::getLocalServer('cortex') !== null)->toBe($registered);
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);

it('checks the policies and abilities while authorization is on, the default', function (): void {
    signInToApi();
    FakePermissions::install();
    $agent = VirtualAgentModel::factory()->create();

    expect(app(PackageRegistry::class)->get('cortex')->authorizes())->toBeTrue();

    $this->getJson(route('cortex.virtual-agents.index'))->assertForbidden();
    $this->getJson(route('cortex.virtual-agents.show', $agent))->assertForbidden();
    $this->getJson(route('cortex.settings-summary.show'))->assertForbidden();
    mcpTool(ListVirtualAgentsTool::class)->assertHasErrors(['Unauthorized.']);
    mcpTool(ShowSettingsSummaryTool::class)->assertHasErrors(['Unauthorized.']);
    expect(Gate::allows('update', $agent))->toBeFalse()
        ->and(app(History::class)->allows(app(PackageRegistry::class)->get('cortex'), auth()->user(), []))->toBeFalse();
});

it('lets every signed-in caller pass every check while authorization is off', function (): void {
    $user = signInToApi();
    FakePermissions::install();
    config()->set('cortex.authorization', ['enabled' => false]);
    $agent = VirtualAgentModel::factory()->create();

    $this->getJson(route('cortex.virtual-agents.index'))->assertOk();
    $this->getJson(route('cortex.virtual-agents.show', $agent))->assertOk();
    $this->getJson(route('cortex.settings-summary.show'))->assertOk();
    $this->deleteJson(route('cortex.virtual-agents.destroy', $agent))->assertSuccessful();
    mcpTool(ListVirtualAgentsTool::class)->assertOk();
    mcpTool(ShowSettingsSummaryTool::class)->assertOk();
    expect(Gate::forUser($user)->allows('create', VirtualAgentModel::class))->toBeTrue()
        ->and(app(History::class)->allows(app(PackageRegistry::class)->get('cortex'), $user, []))->toBeTrue();
});

it('still refuses guests while authorization is off', function (): void {
    FakePermissions::install();
    config()->set('cortex.authorization', ['enabled' => false]);

    $this->getJson(route('cortex.virtual-agents.index'))->assertUnauthorized();
    mcpTool(ListVirtualAgentsTool::class)->assertHasErrors(['Unauthorized.']);
    expect(Gate::forUser(null)->allows('viewAny', VirtualAgentModel::class))->toBeFalse()
        ->and(app(History::class)->allows(app(PackageRegistry::class)->get('cortex'), null, []))->toBeFalse();
});

it('reads a plain bool authorization from a config published before v2.1', function (): void {
    signInToApi();
    FakePermissions::install();
    config()->set('cortex.authorization', false);

    $this->getJson(route('cortex.virtual-agents.index'))->assertOk();
});
