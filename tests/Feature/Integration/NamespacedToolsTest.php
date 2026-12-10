<?php

declare(strict_types=1);

use Laravel\Ai\Events\InvokingTool;
use Laravel\Ai\Events\ToolInvoked;
use Laravel\Ai\Tools\Request as AiRequest;
use Laravel\Ai\Tools\ToolNameResolver;
use RefactorCircus\Cortex\Domains\Integration\Exceptions\InvalidPackageToolNameException;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Exceptions\CortexException;
use RefactorCircus\Cortex\Facades\Cortex;
use RefactorCircus\Cortex\Tests\Fixtures\Alpha\AlphaServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Alpha\Mcp\Tools\ListThingsTool as AlphaListThingsTool;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\BetaServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\Beta\Mcp\Tools\ListThingsTool as BetaListThingsTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoCortexTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;
use RefactorCircus\Cortex\Tests\Fixtures\Hooked\HookedAcmeTool;
use RefactorCircus\Cortex\Tests\Fixtures\PlainAgent;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;

/**
 * Criterion 34 (D-014): every tool Cortex pulls from a suite package is
 * registered as `{key}__{tool}`, so two packages offering the same tool name
 * both reach agents; the packages' bare names keep working everywhere they
 * are configured or overridden.
 */
beforeEach(function () {
    // Keen adds a history tool to every package's server; these tests count
    // the fixtures' own tools.
    config(['keen.history.mcp' => false]);

    $this->app->register(AlphaServiceProvider::class);
    $this->app->register(BetaServiceProvider::class);
});

/**
 * Publish a description for a tool name through the action, as an operator
 * does, and start a new request so the overrides are read again.
 */
function publishNamespacedDescription(string $tool, string $content): void
{
    app(CreateToolDescriptionVersionAction::class)->execute($tool, new CreateToolDescriptionVersionData(content: $content, publish: true));

    app()->forgetScopedInstances();
}

/**
 * Hook a tool of the given name onto Alpha's server, as another package
 * would, so the name can break the model tool name rules.
 */
function hookAlphaTool(string $name): void
{
    app(McpHooks::class)->tools(fn (Package $package): array => $package->key === 'alpha' ? [new HookedAcmeTool($name)] : []);
}

/**
 * The exception reading the tool registry throws, or null.
 */
function pullFailure(): ?Throwable
{
    try {
        app(ToolRegistry::class)->names();
    } catch (Throwable $exception) {
        return $exception;
    }

    return null;
}

it('registers two packages\' tools of the same name under their package keys, skipping neither', function () {
    $tools = app(ToolRegistry::class);
    $classes = array_column($tools->summaries(), 'class', 'name');

    expect($classes['alpha__list-things-tool'] ?? null)->toBe(AlphaListThingsTool::class)
        ->and($classes['beta__list-things-tool'] ?? null)->toBe(BetaListThingsTool::class)
        ->and($tools->has('list-things-tool'))->toBeFalse()
        ->and($tools->tagsFor('alpha__list-things-tool'))->toBe(['alpha'])
        ->and($tools->tagsFor('beta__list-things-tool'))->toBe(['beta'])
        ->and(Cortex::packages()->skipped())->toBe([]);
});

it('gives agents each tool under its namespaced name, each answering for its own package', function () {
    $alpha = app(ToolRegistry::class)->get('alpha__list-things-tool');
    $beta = app(ToolRegistry::class)->get('beta__list-things-tool');

    expect(ToolNameResolver::resolve($alpha))->toBe('alpha__list-things-tool')
        ->and(ToolNameResolver::resolve($beta))->toBe('beta__list-things-tool')
        ->and((string) $alpha->description())->toBe('Lists Alpha\'s things.')
        ->and((string) $beta->description())->toBe('Lists Beta\'s things.')
        ->and((string) $alpha->handle(new AiRequest([])))->toBe('alpha things')
        ->and((string) $beta->handle(new AiRequest([])))->toBe('beta things');
});

it('keeps the bare names on the packages\' own MCP servers', function () {
    expect(app(AlphaListThingsTool::class)->name())->toBe('list-things-tool')
        ->and(app(BetaListThingsTool::class)->toArray()['name'])->toBe('list-things-tool');
});

it('names every namespaced tool within the model tool name rules', function () {
    foreach (app(ToolRegistry::class)->names() as $name) {
        if (! str_contains($name, '__')) {
            continue;
        }

        expect($name)->toMatch('/\A[A-Za-z0-9_-]{1,64}\z/');
    }
});

describe('a namespaced name outside the model tool name rules (D-015)', function () {
    it('registers a name of exactly 64 characters', function () {
        $tool = str_repeat('t', 64 - strlen('alpha__'));
        hookAlphaTool($tool);

        expect(app(ToolRegistry::class)->has('alpha__'.$tool))->toBeTrue();
    });

    it('throws a CortexException naming the package, the tool and the rule for a name over 64 characters', function () {
        $tool = str_repeat('t', 65 - strlen('alpha__'));
        hookAlphaTool($tool);

        $exception = pullFailure();

        expect($exception)->toBeInstanceOf(InvalidPackageToolNameException::class)
            ->and($exception)->toBeInstanceOf(CortexException::class)
            ->and($exception?->getMessage())->toContain('[alpha]')
            ->toContain("[{$tool}]")
            ->toContain("[alpha__{$tool}]")
            ->toContain('at most 64 characters')
            ->toContain('letters, digits, `_` and `-`');
    });

    it('throws for a name with characters other than letters, digits, _ and -', function (string $tool) {
        hookAlphaTool($tool);

        $exception = pullFailure();

        expect($exception)->toBeInstanceOf(InvalidPackageToolNameException::class)
            ->and($exception?->getMessage())->toContain('[alpha]')
            ->toContain("[{$tool}]")
            ->toContain('letters, digits, `_` and `-`');
    })->with([
        'a dot' => 'list.things',
        'a space' => 'list things',
        'a slash' => 'list/things',
        'an accent' => 'list-chosés',
    ]);

    it('keeps throwing on every read, never registering or skipping the tool', function () {
        hookAlphaTool('list.things');

        expect(pullFailure())->toBeInstanceOf(InvalidPackageToolNameException::class)
            ->and(pullFailure())->toBeInstanceOf(InvalidPackageToolNameException::class)
            ->and(Cortex::packages()->skipped())->toBe([]);
    });

    it('does not throw for a tool the package leaves out', function () {
        hookAlphaTool('list.things');
        config(['alpha.cortex.tools' => ['list-things-tool']]);
        app()->forgetInstance(ToolRegistry::class);

        expect(pullFailure())->toBeNull()
            ->and(app(ToolRegistry::class)->has('alpha__list-things-tool'))->toBeTrue();
    });

    it('does not throw for a disabled package', function () {
        hookAlphaTool('list.things');
        config(['alpha.cortex.enabled' => false]);
        app()->forgetInstance(ToolRegistry::class);

        expect(pullFailure())->toBeNull()
            ->and(app(ToolRegistry::class)->has('alpha__list-things-tool'))->toBeFalse();
    });

    it('leaves directly registered tools to their own names', function () {
        app(ToolRegistry::class)->register('direct.echo', EchoTool::class);

        expect(app(ToolRegistry::class)->has('direct.echo'))->toBeTrue();
    });
});

it('filters a package\'s tools by their bare names in {key}.cortex.tools', function () {
    config(['alpha.cortex.tools' => ['list-things-tool'], 'beta.cortex.tools' => ['echo-acme-tool']]);
    app()->forgetInstance(ToolRegistry::class);

    $tools = app(ToolRegistry::class);

    expect($tools->has('alpha__list-things-tool'))->toBeTrue()
        ->and($tools->has('beta__echo-acme-tool'))->toBeTrue()
        ->and($tools->has('beta__list-things-tool'))->toBeFalse();
});

it('serves a description published under the bare name to the package\'s namespaced tool', function () {
    publishNamespacedDescription('list-things-tool', 'Published things.');

    expect((string) app(ToolRegistry::class)->get('alpha__list-things-tool')->description())->toBe('Published things.')
        ->and(Cortex::packages()->for('alpha')->description('list-things-tool'))->toBe('Published things.')
        ->and(app(AlphaListThingsTool::class)->description())->toBe('Published things.');
});

it('never serves a description published under the namespaced name', function () {
    publishNamespacedDescription('alpha__list-things-tool', 'Never served.');

    expect((string) app(ToolRegistry::class)->get('alpha__list-things-tool')->description())->toBe('Lists Alpha\'s things.')
        ->and(Cortex::packages()->for('alpha')->description('alpha__list-things-tool'))->toBeNull();
});

it('keeps the names of directly registered tools, beside a package tool of the same bare name', function () {
    config(['cortex.tools' => ['list-things-tool' => EchoCortexTool::class]]);
    app()->forgetInstance(ToolRegistry::class);
    app(ToolRegistry::class)->register('runtime-echo', EchoTool::class);

    $tools = app(ToolRegistry::class);

    expect($tools->has('list-things-tool'))->toBeTrue()
        ->and($tools->has('runtime-echo'))->toBeTrue()
        ->and($tools->has('alpha__list-things-tool'))->toBeTrue()
        ->and(ToolNameResolver::resolve($tools->get('runtime-echo')))->toBe('EchoTool')
        ->and(ToolNameResolver::resolve($tools->get('list-things-tool')))->toBe(app(EchoCortexTool::class)->name())
        ->and(Cortex::packages()->skipped())->toBe([]);
});

it('keeps a directly registered tool\'s published description to that tool', function () {
    config(['cortex.tools' => ['list-things-tool' => EchoCortexTool::class]]);
    app()->forgetInstance(ToolRegistry::class);

    publishNamespacedDescription('list-things-tool', 'For the direct tool.');

    expect((string) app(ToolRegistry::class)->get('list-things-tool')->description())->toBe('For the direct tool.')
        ->and((string) app(ToolRegistry::class)->get('alpha__list-things-tool')->description())->toBe('Lists Alpha\'s things.')
        ->and(Cortex::packages()->for('alpha')->description('list-things-tool'))->toBeNull()
        ->and(app(AlphaListThingsTool::class)->description())->toBe('Lists Alpha\'s things.');
});

it('audits an agent call under the namespaced name and the owning package', function () {
    $tool = app(ToolRegistry::class)->get('beta__list-things-tool');

    event(new InvokingTool('run-1', 'call-1', new PlainAgent, $tool, []));
    event(new ToolInvoked('run-1', 'call-1', new PlainAgent, $tool, [], 'beta things', 1.0));

    $context = AuditEntryModel::query()
        ->where('source', 'cortex')
        ->where('action', 'agent_tool_call.recorded')
        ->sole()
        ->context;

    expect($context['tool'])->toBe('beta__list-things-tool')
        ->and($context['package'])->toBe('beta');
});

describe('publishing overrides over HTTP', function () {
    beforeEach(function () {
        signInToApi();
    });

    it('accepts a package tool\'s bare name', function () {
        $this->postJson(route('cortex.tools.description.versions.store', ['tool' => 'list-things-tool']), [
            'content' => 'Published over HTTP.',
            'publish' => true,
        ])->assertCreated();

        app()->forgetScopedInstances();

        expect(ToolDescriptionModel::query()->where('tool', 'list-things-tool')->exists())->toBeTrue()
            ->and((string) app(ToolRegistry::class)->get('beta__list-things-tool')->description())->toBe('Published over HTTP.');
    });

    it('stores an override addressed by the namespaced name under the bare name', function () {
        $this->postJson(route('cortex.tools.description.versions.store', ['tool' => 'alpha__list-things-tool']), [
            'content' => 'Published through the agent name.',
            'publish' => true,
        ])->assertCreated();

        app()->forgetScopedInstances();

        expect(ToolDescriptionModel::query()->pluck('tool')->all())->toBe(['list-things-tool'])
            ->and((string) app(ToolRegistry::class)->get('alpha__list-things-tool')->description())->toBe('Published through the agent name.');

        $this->getJson(route('cortex.tools.description.show', ['tool' => 'alpha__list-things-tool']))
            ->assertOk()
            ->assertJsonPath('data.published_content', 'Published through the agent name.');
    });

    it('still refuses a name no registration or package tool has', function () {
        $this->postJson(route('cortex.tools.description.versions.store', ['tool' => 'alpha__no-such-tool']), [
            'content' => 'Nope.',
        ])->assertNotFound();

        $this->postJson(route('cortex.tools.description.versions.store', ['tool' => 'no-such-tool']), [
            'content' => 'Nope.',
        ])->assertNotFound();
    });
});
