<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Services\McpServerRegistry;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\ShowSettingsSummaryAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\SettingsSummaryShowingActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\SettingsSummaryShownActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\EchoServer;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/**
 * @return array{providers: list<array{name: string, models: list<string>}>, tool_count: int, agent_count: int, server_count: int, cache_enabled: bool, can_list_all_owners: bool}
 */
function showSettingsSummary(?Authenticatable $user = null): array
{
    return app(ShowSettingsSummaryAction::class)->execute($user);
}

it('lists the configured providers with their models', function () {
    config()->set('cortex.providers', [
        'anthropic' => ['claude-sonnet-5-5', 'claude-opus-5-5'],
        'openai' => ['gpt-5'],
    ]);

    expect(showSettingsSummary()['providers'])->toBe([
        ['name' => 'anthropic', 'models' => ['claude-sonnet-5-5', 'claude-opus-5-5']],
        ['name' => 'openai', 'models' => ['gpt-5']],
    ]);
});

it('lists no providers when none are configured', function (mixed $configured) {
    config()->set('cortex.providers', $configured);

    expect(showSettingsSummary()['providers'])->toBe([]);
})->with([
    'empty' => [[]],
    'unset' => [null],
]);

it('counts the registered tools, agents and servers', function () {
    app(ToolRegistry::class)->register('echo', EchoTool::class);
    app(AgentRegistry::class)->register('echo', EchoAgent::class);
    app(AgentRegistry::class)->register('echo-two', EchoAgent::class);
    app(McpServerRegistry::class)->register('echo', EchoServer::class);

    $summary = showSettingsSummary();

    expect($summary['tool_count'])->toBe(count(app(ToolRegistry::class)->names()))
        ->and($summary['agent_count'])->toBe(count(app(AgentRegistry::class)->names()))
        ->and($summary['server_count'])->toBe(count(app(McpServerRegistry::class)->names()))
        ->and(app(ToolRegistry::class)->names())->toContain('echo')
        ->and(app(AgentRegistry::class)->names())->toContain('echo', 'echo-two')
        ->and(app(McpServerRegistry::class)->names())->toContain('echo');
});

it('counts one more of each kind as each is registered', function () {
    $before = showSettingsSummary();

    app(ToolRegistry::class)->register('echo-extra', EchoTool::class);
    app(AgentRegistry::class)->register('echo-extra', EchoAgent::class);
    app(McpServerRegistry::class)->register('echo-extra', EchoServer::class);

    $after = showSettingsSummary();

    expect($after['tool_count'])->toBe($before['tool_count'] + 1)
        ->and($after['agent_count'])->toBe($before['agent_count'] + 1)
        ->and($after['server_count'])->toBe($before['server_count'] + 1);
});

it('reports whether the cache is enabled', function (bool $enabled) {
    config()->set('cortex.cache.enabled', $enabled);

    expect(showSettingsSummary()['cache_enabled'])->toBe($enabled);
})->with([
    'enabled' => [true],
    'disabled' => [false],
]);

it('dispatches the showing and shown events', function () {
    Event::fake([SettingsSummaryShowingActionEvent::class, SettingsSummaryShownActionEvent::class]);

    $summary = showSettingsSummary();

    Event::assertDispatched(SettingsSummaryShowingActionEvent::class);
    Event::assertDispatched(SettingsSummaryShownActionEvent::class, fn (SettingsSummaryShownActionEvent $event): bool => $event->summary === $summary);
});

it('says whether the caller may list virtual agents across owners (AC 12)', function (): void {
    $permissions = FakePermissions::install();
    $owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $admin = UserFactory::new()->create();
    $member = UserFactory::new()->create();
    $permissions->grant($admin, 'cortex.virtual-agents.view');
    $permissions->grant($member, 'cortex.virtual-agents.view', $owner);

    expect(showSettingsSummary($admin)['can_list_all_owners'])->toBeTrue()
        ->and(showSettingsSummary($member)['can_list_all_owners'])->toBeFalse()
        ->and(showSettingsSummary()['can_list_all_owners'])->toBeFalse();
});

it('answers can_list_all_owners exactly when all_owners is allowed, over http and mcp (AC 12)', function (string $who): void {
    $permissions = FakePermissions::install();
    $owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    $user = UserFactory::new()->create();
    $permissions->grant($user, 'cortex.settings.view');
    $permissions->grant($user, 'cortex.virtual-agents.view', $who === 'admin' ? null : $owner);
    signInToApi($user);

    $flag = $this->getJson(route('cortex.settings-summary.show'))->assertOk()->json('data.can_list_all_owners');
    $mcp = mcpTool(ShowSettingsSummaryTool::class)->assertOk();
    $mcpFlag = ((fn (): ?array => $this->structuredContent())->call($mcp))['data']['can_list_all_owners'] ?? null;
    $listed = $this->getJson(route('cortex.virtual-agents.index', ['all_owners' => 'true']))->status() === 200;

    expect($flag)->toBe($who === 'admin')
        ->and($mcpFlag)->toBe($flag)
        ->and($listed)->toBe($flag);
})->with(['admin', 'member']);

it('declares can_list_all_owners a required boolean (AC 12)', function (): void {
    /** @var array<string, mixed> $output */
    $output = app(ShowSettingsSummaryTool::class)->toArray()['outputSchema'];
    $data = $output['properties']['data'];

    expect($data['required'])->toContain('can_list_all_owners')
        ->and($data['properties']['can_list_all_owners']['type'])->toBe('boolean');
});
