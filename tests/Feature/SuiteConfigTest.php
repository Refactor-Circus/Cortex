<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListVirtualAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Keystone\Audit\History;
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
