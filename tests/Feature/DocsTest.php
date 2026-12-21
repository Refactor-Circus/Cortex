<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\ClearServerToolsTool;
use RefactorCircus\Cortex\Domains\ConcreteServer\Mcp\Tools\UpdateServerToolsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ListRunnableAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\SearchAgentsTool;
use RefactorCircus\Cortex\Domains\VirtualAgent\Mcp\Tools\ShowSettingsSummaryTool;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\AgentAsMcpTool;
use RefactorCircus\Cortex\Support\Authorization\CortexAbilities;

/*
 * AC 21 (D-040): the docs name the concrete server tool override's routes,
 * MCP tools and ability, carry the deny-by-default snippet, and the
 * CHANGELOG and config keep their stable keywords.
 *
 * Cortex v2 (AC 17-19): the CHANGELOG's v2.0.0 notes name what left with the
 * Atrium UI and what replaced it; README, the Boost skill, CLAUDE.md and
 * AGENTS.md describe the JSON API + MCP package with Atrium v2 as its
 * optional UI; the local standards no longer mention Atrium. The rest of the
 * prose is reviewed with the diff, not grepped.
 */

/**
 * A file of the package, read from the package root.
 */
function packageDocument(string $path): string
{
    $file = dirname(__DIR__, 2).'/'.$path;

    expect(is_file($file))->toBeTrue("{$path} is missing.");

    return (string) file_get_contents($file);
}

/**
 * A release section of the CHANGELOG, from its `## [vX.Y.Z]` heading up to
 * the next release heading.
 */
function changelogRelease(string $version): string
{
    $changelog = packageDocument('CHANGELOG.md');
    $pattern = '/^## \['.preg_quote($version, '/').'\].*?(?=^## \[|\z)/ms';

    expect(preg_match($pattern, $changelog, $matches))->toBe(1, "CHANGELOG.md has no {$version} section.");

    return $matches[0];
}

/**
 * The CHANGELOG's v0.1.0 section, which carries the server tool override's
 * upgrade notes.
 */
function releaseChangelog(): string
{
    return changelogRelease('v0.1.0');
}

/**
 * The documents that describe Cortex to people and agents. CLAUDE.md is a
 * link to AGENTS.md; both are read, as tools read either.
 *
 * @return array<string, array{string}>
 */
function describingDocuments(): array
{
    return [
        'README' => ['README.md'],
        'Boost skill' => ['resources/boost/skills/cortex-development/SKILL.md'],
        'CLAUDE.md' => ['CLAUDE.md'],
        'AGENTS.md' => ['AGENTS.md'],
    ];
}

/**
 * A Markdown section, from its heading (any level) up to the next heading of
 * the same or a higher level.
 */
function markdownSection(string $markdown, string $heading): string
{
    $found = preg_match('/^(#+) '.preg_quote($heading, '/').'[ \t]*$/m', $markdown, $match, PREG_OFFSET_CAPTURE);

    expect($found)->toBe(1, "No heading \"{$heading}\".");

    $level = strlen($match[1][0]);
    $body = substr($markdown, $match[0][1] + strlen($match[0][0]));
    $end = preg_match('/^#{1,'.$level.'} /m', $body, $next, PREG_OFFSET_CAPTURE) === 1 ? $next[0][1] : strlen($body);

    return $match[0][0].substr($body, 0, $end);
}

/**
 * The fenced PHP blocks of a Markdown document.
 *
 * @return list<string>
 */
function phpBlocks(string $markdown): array
{
    preg_match_all('/^```php\n(.*?)^```/ms', $markdown, $matches);

    return array_values($matches[1]);
}

/**
 * Whether a snippet denies `updateTools` by default: it defines the ability
 * and returns false.
 */
function deniesUpdateToolsByDefault(string $snippet): bool
{
    return str_contains($snippet, 'function updateTools(') && str_contains($snippet, 'return false');
}

/**
 * The comment block of `config/cortex.php` right before a key.
 */
function configBanner(string $key): string
{
    $config = packageDocument('config/cortex.php');
    $position = strpos($config, "'{$key}' =>");

    expect($position)->not->toBeFalse("config/cortex.php has no '{$key}' key.");

    $before = substr($config, 0, (int) $position);
    $start = strrpos($before, '/*');

    expect($start)->not->toBeFalse("config/cortex.php has no banner before '{$key}'.");

    return substr($before, (int) $start);
}

describe('README', function (): void {
    it('names the update and clear routes, as they are registered', function (string $name, string $method): void {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route?->uri())->toBe('cortex/servers/{server}/tools')
            ->and($route?->methods())->toContain($method)
            ->and(packageDocument('README.md'))->toContain("{$method} /cortex/servers/{server}/tools")
            ->toContain($name);
    })->with([
        'update' => ['cortex.servers.tools.update', 'PUT'],
        'clear' => ['cortex.servers.tools.destroy', 'DELETE'],
    ]);

    it('names the update and clear MCP tools by the names they are served under', function (string $tool, string $stem): void {
        $name = app($tool)->name();

        expect($name)->toContain($stem)
            ->and(packageDocument('README.md'))->toContain("`{$name}`");
    })->with([
        'update' => [UpdateServerToolsTool::class, 'update-server-tools'],
        'clear' => [ClearServerToolsTool::class, 'clear-server-tools'],
    ]);

    it('names the updateTools ability and carries a deny-by-default policy snippet', function (): void {
        $readme = packageDocument('README.md');

        expect($readme)->toContain('`updateTools`')
            ->and(array_filter(phpBlocks($readme), deniesUpdateToolsByDefault(...)))->not->toBeEmpty('README.md has no PHP snippet whose updateTools returns false.');
    });
});

it('mentions both server tool MCP tools in the Boost skill', function (): void {
    expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))
        ->toContain('update-server-tools')
        ->toContain('clear-server-tools');
});

describe('CHANGELOG', function (): void {
    it('keeps the upgrade keywords in the v0.1.0 section', function (string $keyword): void {
        expect(releaseChangelog())->toContain($keyword);
    })->with([
        'optimized autoloader' => ['dump-autoload -o'],
        'publish the migrations' => ['vendor:publish'],
        'run them' => ['migrate'],
        'the ability' => ['updateTools'],
        'restart workers' => ['restart'],
    ]);

    it('opens the v0.1.0 section with the updateTools upgrade note', function (): void {
        expect(preg_match('/^### .*?(?=^### )/ms', releaseChangelog(), $first))->toBe(1)
            ->and($first[0])->toContain('updateTools')
            ->toContain('/cortex/servers/{server}/tools');
    });
});

describe('config/cortex.php', function (): void {
    it('documents the warning TTL in its own banner', function (): void {
        $config = require dirname(__DIR__, 2).'/config/cortex.php';
        $banner = configBanner('warning_ttl');

        expect($config['mcp']['warning_ttl'])->toBe(3600)
            ->and($banner)->toContain('MCP Warning Rate Limit')
            ->toContain('warning_ttl')
            ->toContain('3600');
    });

    it('names updateTools in the policies comment, with a deny-by-default snippet', function (): void {
        $banner = configBanner('policies');

        expect($banner)->toContain('updateTools')
            ->toContain('guests')
            ->and(deniesUpdateToolsByDefault($banner))->toBeTrue();
    });
});

describe('CHANGELOG v2.0.0', function (): void {
    it('names what left with the Atrium UI and what replaces it', function (string $keyword): void {
        expect(changelogRelease('v2.0.0'))->toContain($keyword);
    })->with([
        'the UI moved to Atrium v2' => ['Atrium v2'],
        'Atrium v2 integration config' => ['atrium.integrations.cortex.'],
        'removed ui keys' => ['cortex.ui.'],
        'removed atrium keys' => ['cortex.atrium.'],
        'removed feature class' => ['CortexSupportFeature'],
        'removed views' => ['cortex::ui.'],
        'removed publish tag' => ['cortex-views'],
        'removed routes' => ['atrium.cortex.'],
        'search endpoint' => ['cortex.search.index'],
        'runnable agents endpoint' => ['cortex.runnable-agents.index'],
        'settings summary endpoint' => ['cortex.settings-summary.show'],
        'search tool' => ['search-agents-tool'],
        'runnable agents tool' => ['list-runnable-agents-tool'],
        'settings summary tool' => ['show-settings-summary-tool'],
        'OpenAPI document' => ['openapi.json'],
        'client folder' => ['client/'],
        'client package' => ['@refactor-circus/cortex-client'],
        'client script' => ['client:generate'],
    ]);

    it('comes before v0.1.0 and has upgrade notes', function (): void {
        $changelog = packageDocument('CHANGELOG.md');

        expect(strpos($changelog, '## [v2.0.0]'))->toBeLessThan((int) strpos($changelog, '## [v0.1.0]'))
            ->and(changelogRelease('v2.0.0'))->toMatch('/^### Upgrade notes/m')
            ->toContain('v0.1.0...v2.0.0');
    });
});

describe('README, Boost skill, CLAUDE.md and AGENTS.md', function (): void {
    it('describe the JSON API and MCP package with its OpenAPI document and client', function (string $document, string $keyword): void {
        expect(packageDocument($document))->toContain($keyword);
    })->with(describingDocuments())->with([
        'search endpoint' => ['cortex.search.index'],
        'runnable agents endpoint' => ['cortex.runnable-agents.index'],
        'settings summary endpoint' => ['cortex.settings-summary.show'],
        'OpenAPI document' => ['openapi.json'],
        'client package' => ['@refactor-circus/cortex-client'],
        'client script' => ['client:generate'],
        'optional UI' => ['Atrium v2'],
    ]);

    it('have no dashboard section and no removed config key', function (string $document): void {
        $text = packageDocument($document);

        expect($text)->not->toContain('cortex.ui')
            ->not->toContain('cortex.atrium')
            ->not->toContain('cortexCan')
            ->not->toContain('CortexSupportFeature')
            ->not->toContain('without-atrium')
            ->not->toMatch('/^#{1,6} Dashboard\b/m');
    })->with(describingDocuments());

    it('name the new MCP tools by the names they are served under', function (string $document, string $tool): void {
        expect(packageDocument($document))->toContain('`'.app($tool)->name().'`');
    })->with([
        'README' => ['README.md'],
        'Boost skill' => ['resources/boost/skills/cortex-development/SKILL.md'],
    ])->with([
        'search' => [SearchAgentsTool::class],
        'runnable agents' => [ListRunnableAgentsTool::class],
        'settings summary' => [ShowSettingsSummaryTool::class],
    ]);

    it('name the new endpoints by their registered paths', function (string $name, string $path): void {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route?->uri())->toBe($path)
            ->and(packageDocument('README.md'))->toContain("/{$path}");
    })->with([
        'search' => ['cortex.search.index', 'cortex/search'],
        'runnable agents' => ['cortex.runnable-agents.index', 'cortex/runnable-agents'],
        'settings summary' => ['cortex.settings-summary.show', 'cortex/settings-summary'],
    ]);
});

it('names the OpenAPI document and the client in the routes banner', function (): void {
    expect(configBanner('routes'))->toContain('openapi.json')
        ->toContain('client/')
        ->toContain('composer client:generate');
});

describe('local standards', function (): void {
    it('has no Atrium screens standard', function (): void {
        expect(is_file(dirname(__DIR__, 2).'/docs/agent/standards/cortex/atrium-screens.md'))->toBeFalse();
    });

    it('no longer mentions Atrium', function (string $standard): void {
        expect(packageDocument("docs/agent/standards/cortex/{$standard}.md"))->not->toMatch('/atrium/i');
    })->with(['domains', 'optional-surfaces', 'testbench-environment']);

    it('lists the ConcreteServer domain in the domains standard', function (): void {
        expect(packageDocument('docs/agent/standards/cortex/domains.md'))->toContain('`ConcreteServer`');
    });

    it('names the package-wide reads the VirtualAgent domain serves', function (string $keyword): void {
        expect(packageDocument('docs/agent/standards/cortex/domains.md'))->toContain($keyword);
    })->with(['search', 'runnable agents', 'settings summary']);

    it('pins the providers the TestCase boots, in order', function (): void {
        expect(packageDocument('docs/agent/standards/cortex/testbench-environment.md'))
            ->toContain('`AiServiceProvider`, `McpServiceProvider`, `PassportServiceProvider`, `KeenServiceProvider`, then `CortexServiceProvider`');
    });
});

/*
 * Cortex v3 (AC 23, 24, 26, 27): Cortex pulls every suite package, requires
 * Keen, audits agent runs and agent tool calls through it, and lets Keen serve
 * its history. The README, the Boost skill, AGENTS.md, the local standards,
 * the config's audit banner, UPGRADE.md and the CHANGELOG say so.
 */

/**
 * A call the docs name, such as Keystone 2's registerCortex, built here so this file
 * does not itself hold the calls tests/Arch/NoLegacyReferencesTest forbids.
 */
function legacyCall(string $method, string $arguments = ''): string
{
    return $method.'('.$arguments.')';
}

/**
 * The CHANGELOG's `[v3.0.0]` section.
 */
function unreleasedChangelog(): string
{
    return changelogRelease('v3.0.0');
}

/**
 * A `### Heading` subsection of a CHANGELOG release, up to the next one.
 */
function changelogSubsection(string $release, string $heading): string
{
    $found = preg_match('/^### '.preg_quote($heading, '/').'[ \t]*$.*?(?=^### |\z)/ms', $release, $matches);

    expect($found)->toBe(1, "The release has no \"### {$heading}\" subsection.");

    return $matches[0];
}

describe('Cortex v3 README', function (): void {
    it('has a Suite packages section with the pull, the per-package keys, the surface and Cortex::packages()', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Suite packages'))->toContain($phrase);
    })->with([
        'the pull' => ['PackageRegistry'],
        'enabled key' => ['`{key}.cortex.enabled`'],
        'server key' => ['`{key}.cortex.server`'],
        'tags key' => ['`{key}.cortex.tags`'],
        'tools key' => ['`{key}.cortex.tools`'],
        'enabled by default' => ['on by default'],
        'the env switch' => ['{KEY}_CORTEX_ENABLED=false'],
        'the cortex surface' => ['`cortex` surface'],
        'the surface read' => ['Surface::entered()'],
        'the public API' => ['Cortex::packages()'],
        'one package' => ['Cortex::packages()->for('],
        'the skipped registrations' => ['skipped()'],
        'tools the context builds' => ['createContext()'],
        'keen history tools' => ["Keen::historyTools('{key}')"],
        'context fallback' => ['declared `TOOLS` are offered'],
    ]);

    it('no longer names Keystone\'s removed tool hooks', function (string $document): void {
        expect(packageDocument($document))->not->toContain('McpHooks::tools()')
            ->not->toContain('McpHooks::toolsFor()');
    })->with(['README.md', 'AGENTS.md', 'resources/boost/skills/cortex-development/SKILL.md', 'docs/agent/standards/cortex/mcp-tools.md']);

    it('documents the Keen history flags Cortex opts in with', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'History'))->toContain($phrase);
    })->with([
        'routes flag' => ['`cortex.keen.history.routes`'],
        'mcp flag' => ['`cortex.keen.history.mcp`'],
        'route registration' => ["Keen::historyRoutes('cortex')"],
        'tool registration' => ["Keen::historyTools('cortex')"],
        'strict' => ['only `true` serves'],
    ]);

    it('says Cortex requires Keen', function (): void {
        expect(markdownSection(packageDocument('README.md'), 'Installation'))
            ->toContain('Cortex requires [refactor-circus/keen]')
            ->toContain("Keen's migrations");
    });

    it('documents the audit entries of agent runs and agent tool calls', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Auditing'))->toContain($phrase);
    })->with([
        'tool call action' => ['`agent_tool_call.recorded`'],
        'virtual run action' => ['`virtual_agent.ran`'],
        'concrete run action' => ['`concrete_agent.ran`'],
        'tool call context' => ['`argument_keys`'],
        'tool call duration' => ['`duration_ms`'],
        'tool call invocation' => ['`tool_invocation_id`'],
        'usage' => ['`prompt_tokens`'],
        'what is never recorded' => ['argument values'],
        'the volume switch' => ['keen.ignore'],
        'the off switch' => ['cortex.audit.enabled'],
        'failed writes' => ['reported'],
    ]);

    it('says the history route and tool come from Keen', function (): void {
        $auditing = markdownSection(packageDocument('README.md'), 'Auditing');

        expect($auditing)->toContain('`GET /cortex/history`')
            ->toContain('served by Keen')
            ->toContain("Keen's history tool");
    });

    it('no longer names the removed integration or says history needs Keen installed', function (string $phrase): void {
        expect(packageDocument('README.md'))->not->toContain($phrase);
    })->with([
        'registerCortex' => [legacyCall('registerCortex')],
        'the old history tool' => ['list-cortex-history-tool'],
        'loadHistoryRoutes' => [legacyCall('loadHistoryRoutes')],
        'history until installed' => ['404 until an audit log'],
        'keen installed' => ['refactor-circus/keen installed'],
        'keen is installed' => ['refactor-circus/keen is installed'],
    ]);
});

describe('Cortex v3 Boost skill, AGENTS.md and local standards', function (): void {
    it('the Boost skill says the same as the README', function (string $phrase): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->toContain($phrase);
    })->with([
        'keen required' => ['refactor-circus/keen'],
        'per-package switch' => ['`{key}.cortex.enabled`'],
        'per-package tools' => ['`{key}.cortex.tools`'],
        'public API' => ['Cortex::packages()'],
        'surface' => ['`cortex` surface'],
        'tool call entries' => ['`agent_tool_call.recorded`'],
        'run entries' => ['`virtual_agent.ran`'],
        'history from keen' => ["Keen's history tool"],
    ]);

    it('the Boost skill no longer names the removed integration', function (string $phrase): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->not->toContain($phrase);
    })->with([legacyCall('registerCortex'), 'list-cortex-history-tool', legacyCall('loadHistoryRoutes'), 'ListCortexHistoryTool']);

    it('AGENTS.md describes the pull and Keen in its Keystone section', function (string $phrase): void {
        expect(markdownSection(packageDocument('AGENTS.md'), 'Keystone'))->toContain($phrase);
    })->with([
        'keen history rule' => ["Keen::authorizeHistory('cortex'"],
        'the pull' => ['PackageRegistry::each()'],
        'the hooks' => ['McpHooks'],
        'the domain' => ['`Integration`'],
        'the listener' => ['AgentToolCalls'],
        'the labels' => ['AuditHooks::label()'],
    ]);

    it('AGENTS.md no longer names the removed history pieces', function (string $phrase): void {
        expect(packageDocument('AGENTS.md'))->not->toContain($phrase);
    })->with(['ListCortexHistoryTool', legacyCall('loadHistoryRoutes'), "Keystone's `Package::audits()`"]);

    it('domains.md lists the Integration domain and no longer the history tool or route', function (): void {
        $domains = packageDocument('docs/agent/standards/cortex/domains.md');

        expect($domains)->toContain('`Integration`')
            ->toContain('PackageIntegrations')
            ->toContain('PackageIntegration')
            ->not->toContain('ListCortexHistoryTool')
            ->not->toContain(legacyCall('loadHistoryRoutes'));
    });

    it('the MCP tools and optional surfaces standards take the history from Keen', function (string $standard): void {
        expect(packageDocument("docs/agent/standards/cortex/{$standard}.md"))
            ->toContain('Keen')
            ->not->toContain('ListCortexHistoryTool')
            ->not->toContain(legacyCall('loadHistoryRoutes'));
    })->with(['mcp-tools', 'optional-surfaces']);
});

describe('Cortex v3 config banner', function (): void {
    it('says what the audit section records and what off means', function (string $phrase): void {
        expect(configBanner('audit'))->toContain($phrase);
    })->with([
        'keen always installed' => ['Keen is always installed'],
        'changes' => ['every change'],
        'agent runs' => ['agent run'],
        'agent tool calls' => ['agent tool call'],
        'never inputs' => ['inputs'],
        'never responses' => ['responses'],
        'never argument values' => ['argument values'],
        'never recorded' => ['never'],
        'off means no entries' => ['no entries'],
        'off means no history' => ['no history'],
        'the env switch' => ['CORTEX_AUDIT_ENABLED'],
    ]);

    it('no longer says the audit package may be missing', function (): void {
        expect(configBanner('audit'))->not->toContain('Without it')
            ->not->toContain('With the suite\'s audit package installed');
    });
});

describe('UPGRADE.md', function (): void {
    it('has the 3.0 guide for applications and for suite packages', function (): void {
        $guide = markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.0 from 2.x');

        expect(markdownSection($guide, 'Applications'))->not->toBeEmpty()
            ->and(markdownSection($guide, 'Suite packages'))->toContain('| 2.x | 3.0 |');
    });

    it('lists the application steps', function (string $phrase): void {
        $guide = markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.0 from 2.x');

        expect(markdownSection($guide, 'Applications'))->toContain($phrase);
    })->with([
        'require' => ['composer require refactor-circus/cortex:^3.0'],
        'keen migrations' => ["Run Keen's migrations"],
        'pulled by default' => ['{KEY}_CORTEX_ENABLED=false'],
        'never called registerCortex' => [legacyCall('registerCortex')],
        'new entries' => ['`agent_tool_call.recorded`'],
        'run entries' => ['`concrete_agent.ran`'],
        'ignore' => ['keen.ignore'],
        'off switch' => ['cortex.audit.enabled'],
        'old history tool' => ['list-cortex-history-tool'],
        'route unchanged' => ['GET /cortex/history'],
        'history kept (D-012)' => ['history is kept'],
        'no data migration (D-012)' => ['no data migration'],
        'failed writes reported (D-009)' => ['reported'],
        'failed writes lost (D-009)' => ['the entry is lost'],
    ]);

    it('carries the suite packages table', function (string $phrase): void {
        $guide = markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.0 from 2.x');

        expect(markdownSection($guide, 'Suite packages'))->toContain($phrase);
    })->with([
        'registerCortex' => ['`$this->'.legacyCall('registerCortex').'`'],
        'require' => ['`refactor-circus/cortex` in `require`'],
        'config keys' => ['`{key}.cortex.{enabled,server,tools,tags}`'],
        'integration lookup' => ['`CortexIntegration::for($package)`'],
        'its replacement' => ['`Cortex::packages()->for($package)`'],
        'withoutHistory' => ['`Server::'.legacyCall('withoutHistory', 'XServer::TOOLS').'`'],
        'history tool assertion' => ['list-{key}-history-tool'],
        'agent call test' => ['`InvokingTool`'],
        'WithoutCortexTest' => ['`WithoutCortexTest`'],
        'ConfigShape' => ['`ConfigShape`'],
    ]);

    it('names the agent-facing package tool names (D-014)', function (string $phrase): void {
        expect(markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.0 from 2.x'))->toContain($phrase);
    })->with([
        'the pattern' => ['`{key}__{tool}`'],
        'an example' => ['billing__list-invoices-tool'],
        'stored agent tool lists' => ['virtual agent'],
        'bare names kept' => ['bare'],
    ]);
});

describe('Namespaced package tools (D-014)', function (): void {
    it('the README documents the agent-facing names', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Suite packages'))->toContain($phrase);
    })->with([
        'the pattern' => ['`{key}__{tool}`'],
        'an example' => ['billing__list-invoices-tool'],
        'both registered' => ['neither is skipped'],
        'bare names on the package server' => ['bare names'],
        'direct tools keep their names' => ['keep their names'],
        'the name rules' => ['64 characters'],
        'a name breaking them throws (D-015)' => ['`InvalidPackageToolNameException`'],
    ]);

    it('UPGRADE.md says a name breaking the rules throws (D-015)', function (): void {
        expect(markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.0 from 2.x'))->toContain('`InvalidPackageToolNameException`')
            ->toContain('64 characters');
    });

    it('the CHANGELOG lists the namespacing as breaking', function (): void {
        expect(changelogSubsection(unreleasedChangelog(), 'Breaking'))->toContain('`{key}__{tool}`')
            ->toContain('`InvalidPackageToolNameException`');
    });

    it('the Boost skill names the agent-facing pattern', function (): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->toContain('`{key}__{tool}`');
    });
});

describe('CHANGELOG v3.0.0', function (): void {
    it('states the release and points to UPGRADE.md', function (): void {
        expect(unreleasedChangelog())->toContain('v3.0.0')
            ->toContain('UPGRADE.md');
    });

    it('lists the breaking changes', function (string $phrase): void {
        expect(changelogSubsection(unreleasedChangelog(), 'Breaking'))->toContain($phrase);
    })->with([
        'keen migrations' => ["Keen's migrations"],
        'keystone requirement' => ['`refactor-circus/keystone` `^3.0`'],
        'keen requirement' => ['`refactor-circus/keen` `^3.0`'],
        'pull by default' => [legacyCall('registerCortex')],
        'per-package switch' => ['{key}.cortex.enabled'],
        'history tool removed' => ['ListCortexHistoryTool'],
        'history by keen' => ['served by Keen'],
        'new entries' => ['agent_tool_call.recorded'],
    ]);

    it('lists the additions', function (string $phrase): void {
        expect(changelogSubsection(unreleasedChangelog(), 'Added'))->toContain($phrase);
    })->with([
        'packages API' => ['Cortex::packages()'],
        'instances' => ['ToolRegistry::register()'],
        'tool-call auditing' => ['agent_tool_call.recorded'],
        'run auditing' => ['virtual_agent.ran'],
        'labels' => ['labels'],
    ]);
});

/*
 * Cortex v3.1.0, owned virtual agents (AC 26): the CHANGELOG has the release
 * with its additions, its changes and its upgrade notes; the README carries
 * the same upgrade notes; docs/policies.md documents the hybrid rule, the
 * owner-aware abilities, the writes that bypass the model, owner id reuse
 * and the orphans command; the README and the Boost skill mention
 * `owner_type` and the hybrid rule.
 */

/**
 * The CHANGELOG's `[v3.1.0]` section.
 */
function ownedAgentsRelease(): string
{
    return changelogRelease('v3.1.0');
}

/**
 * The upgrade notes every v3.1.0 document carries: run the migration before
 * deploying, a cold publication cache once, no old process once owned agents
 * exist, and the MySQL index requirement.
 *
 * @return array<string, array{string}>
 */
function ownedAgentsUpgradeNotes(): array
{
    return [
        'migrate first' => ['php artisan migrate'],
        'then deploy' => ['then deploy'],
        'cold cache once' => ['cold'],
        'publication cache' => ['publication cache'],
        'old processes' => ['old processes'],
        'no rolling deploy' => ['owned agents exist'],
        'MySQL index' => ['MySQL'],
        'utf8mb4 budget' => ['utf8mb4'],
        'row format' => ['DYNAMIC'],
    ];
}

/**
 * The owner-aware abilities a host policy implements to allow owned agents
 * (D-014, D-020).
 *
 * @return array<string, array{string}>
 */
function ownedAgentAbilities(): array
{
    return [
        'list' => ['`viewAnyOwned`'],
        'create' => ['`createOwned`'],
        'view' => ['`viewOwned`'],
        'run' => ['`runOwned`'],
        'update' => ['`updateOwned`'],
        'delete' => ['`deleteOwned`'],
        'publish' => ['`publishOwned`'],
    ];
}

describe('CHANGELOG v3.1.0', function (): void {
    it('has the release heading, first after Unreleased', function (): void {
        $changelog = packageDocument('CHANGELOG.md');

        expect($changelog)->toMatch('/^## \[v3\.1\.0\]\(https:\/\/github\.com\/Refactor-Circus\/Cortex\/compare\/v3\.0\.2\.\.\.v3\.1\.0\) - \d{4}-\d{2}-\d{2}$/m')
            ->and(strpos($changelog, '## [v3.1.0]'))->toBeLessThan((int) strpos($changelog, '## [v3.0.2]'));
    });

    it('lists the additions', function (string $phrase): void {
        expect(changelogSubsection(ownedAgentsRelease(), 'Added'))->toContain($phrase);
    })->with([
        'owned virtual agents' => ['Owned virtual agents'],
        'the owner pair' => ['`owner_type` and `owner_id`'],
        'listing across owners' => ['`all_owners`'],
        'the settings flag' => ['`can_list_all_owners`'],
        'owner-aware auditing' => ['Owner-aware auditing'],
        'the audit label' => ['reviewer (workspace:12)'],
        'the facade argument' => ['`owner:`'],
        'the orphans command' => ['`cortex:virtual-agents:orphans`'],
    ]);

    it('lists the changes', function (string $phrase): void {
        expect(changelogSubsection(ownedAgentsRelease(), 'Changed'))->toContain($phrase);
    })->with([
        'the Atrium SDK' => ['Atrium SDK'],
        'its version' => ['v3.1.1'],
        'redirect domains half-named owner' => ['half-named owner'],
        'from 404' => ['404'],
        'to 422' => ['422'],
        'redirect domain maximums' => ['from 255 to 64 and 128 characters'],
        'host policies' => ['host policies'],
        'the route parameter' => ['`{agent}`'],
        'middleware reading it' => ["`\$request->route('agent')`"],
        'list order' => ['`owner_key`'],
    ]);

    it('names every owner-aware ability under Changed', function (string $ability): void {
        expect(changelogSubsection(ownedAgentsRelease(), 'Changed'))->toContain($ability);
    })->with(ownedAgentAbilities());

    it('carries the upgrade notes', function (string $phrase): void {
        expect(changelogSubsection(ownedAgentsRelease(), 'Upgrade notes'))->toContain($phrase);
    })->with(ownedAgentsUpgradeNotes());
});

describe('Cortex v3.1.0 README', function (): void {
    it('documents owned virtual agents', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Owned virtual agents'))->toContain($phrase);
    })->with([
        'the owner pair' => ['`owner_type`'],
        'the hybrid rule' => ['hybrid rule'],
        'listing across owners' => ['`all_owners`'],
        'the settings flag' => ['`can_list_all_owners`'],
        'the facade argument' => ['owner: $workspace'],
        'the orphans command' => ['cortex:virtual-agents:orphans'],
        'the full guide' => ['docs/policies.md'],
    ]);

    it('carries the upgrade notes', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Upgrading to 3.1'))->toContain($phrase);
    })->with(ownedAgentsUpgradeNotes());

    it('names the OpenAPI document at its new version', function (): void {
        expect(markdownSection(packageDocument('README.md'), 'OpenAPI'))->toContain('`3.2.0`')
            ->not->toContain('`3.1.0`')
            ->not->toContain('`3.0.0`');
    });
});

describe('Cortex v3.1.0 UPGRADE.md', function (): void {
    it('carries the upgrade notes', function (string $phrase): void {
        expect(markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.1 from 3.0'))->toContain($phrase);
    })->with(ownedAgentsUpgradeNotes());

    it('names the owner-aware abilities a host policy needs', function (string $ability): void {
        expect(markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.1 from 3.0'))->toContain($ability);
    })->with(ownedAgentAbilities());
});

describe('Cortex v3.1.0 docs/policies.md', function (): void {
    it('documents the owned virtual agents rules', function (string $phrase): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'Owned virtual agents'))->toContain($phrase);
    })->with([
        'the owner pair' => ['`owner_type`'],
        'the hybrid rule' => ['hybrid rule'],
        'the global superset' => ['every owner'],
        'host policies fail closed' => ['fails closed'],
        'the picker lists what run may refuse' => ['enforced at run time'],
        'writes that bypass the model' => ['bypass the model'],
        'query-builder updates' => ['query-builder'],
        'upserts' => ['upsert'],
        'inserts' => ['insert()'],
        'the recomputed key' => ['`owner_key`'],
        'morph map changes' => ['morph map'],
        'owner ids must not be reused' => ['must not be reused'],
        'what reuse does' => ['inherits its agents'],
        'the orphans command' => ['cortex:virtual-agents:orphans'],
        'run it on owner deletion' => ['when an owner is deleted'],
        'no cascade' => ['no cascade'],
    ]);

    it('names every owner-aware ability', function (string $ability): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'Owned virtual agents'))->toContain($ability);
    })->with(ownedAgentAbilities());
});

describe('Cortex v3.1.0 Boost skill', function (): void {
    it('mentions owned virtual agents', function (string $phrase): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->toContain($phrase);
    })->with([
        'the owner pair' => ['`owner_type`'],
        'the hybrid rule' => ['hybrid rule'],
        'listing across owners' => ['`all_owners`'],
        'the facade argument' => ['owner: $workspace'],
        'the orphans command' => ['cortex:virtual-agents:orphans'],
    ]);
});

it('no longer says Cortex records have no owner', function (string $document): void {
    expect(packageDocument($document))->not->toContain('Cortex records have no owner');
})->with(['README.md', 'docs/policies.md', 'resources/boost/skills/cortex-development/SKILL.md']);

it('logs the missing cortex/atrium-screens standard in standards-feedback.md', function (): void {
    expect(packageDocument('docs/agent/standards-feedback.md'))->toContain('2026-12-11-0457-cortex-owned-virtual-agents')
        ->toContain('cortex/atrium-screens');
});

/*
 * Cortex v3.2.0, virtual MCP servers (AC 20): the CHANGELOG has the release;
 * the README mentions `cortex.mcp.virtual` and its banner says the serve
 * middleware must authenticate, exposed agents spend model tokens with no
 * limit, and the URL carries the server's ULID, naming the prompt limit by
 * its constant only; the config banner says the same; the new abilities, the
 * nine tools and the new config keys are documented where a host looks for
 * them. The rest of the prose is reviewed with the diff.
 */

/**
 * The CHANGELOG's `[v3.2.0]` section.
 */
function docsVirtualServersRelease(): string
{
    return changelogRelease('v3.2.0');
}

/**
 * UPGRADE.md's 3.2 guide.
 */
function docsVirtualServersUpgrade(): string
{
    return markdownSection(packageDocument('UPGRADE.md'), 'Upgrading to 3.2 from 3.1');
}

/**
 * The README's warning banner about virtual MCP servers: the `> [!WARNING]`
 * blockquote of the Configuration section that names `cortex.mcp.virtual`.
 */
function docsVirtualServersBanner(): string
{
    $configuration = markdownSection(packageDocument('README.md'), 'Configuration');

    preg_match_all('/^> \[!WARNING\]\n(?:^>.*\n?)+/m', $configuration, $matches);

    $banners = array_values(array_filter($matches[0], fn (string $banner): bool => str_contains($banner, 'cortex.mcp.virtual')));

    expect($banners)->toHaveCount(1, 'README.md has no warning banner naming cortex.mcp.virtual in its Configuration section.');

    return $banners[0];
}

/**
 * A config banner as one line of prose, without the comment's `|` gutters.
 */
function docsFlatBanner(string $banner): string
{
    return (string) preg_replace('/\s+/', ' ', (string) preg_replace('/^\s*\|/m', '', $banner));
}

/**
 * The abilities the release adds, read from the registry.
 *
 * @return array<string, array{string}>
 */
function docsVirtualServerAbilities(): array
{
    $abilities = array_filter(array_keys(CortexAbilities::ABILITIES), fn (string $ability): bool => str_starts_with($ability, 'cortex.virtual-servers.'));

    return collect($abilities)->mapWithKeys(fn (string $ability): array => [$ability => [$ability]])->all();
}

/**
 * The owner-aware abilities a host policy implements to allow owned virtual
 * servers (D-102).
 *
 * @return array<string, array{string}>
 */
function docsOwnedServerAbilities(): array
{
    return [
        'list' => ['`viewAnyOwned`'],
        'create' => ['`createOwned`'],
        'view' => ['`viewOwned`'],
        'update' => ['`updateOwned`'],
        'delete' => ['`deleteOwned`'],
        'connect' => ['`connectOwned`'],
    ];
}

/**
 * The nine virtual server management tools on `CortexServer`, by class.
 *
 * @return array<string, array{class-string}>
 */
function docsVirtualServerTools(): array
{
    $tools = array_filter(CortexServer::TOOLS, fn (string $tool): bool => str_contains($tool, '\\Domains\\VirtualServer\\'));

    return collect($tools)->mapWithKeys(fn (string $tool): array => [class_basename($tool) => [$tool]])->all();
}

it('finds the nine virtual server tools and the five new abilities', function (): void {
    expect(docsVirtualServerTools())->toHaveCount(9)
        ->and(docsVirtualServerAbilities())->toHaveCount(5)
        ->and(CortexServer::TOOLS)->toHaveCount(42);
});

describe('CHANGELOG v3.2.0', function (): void {
    it('has the release heading, first after Unreleased', function (): void {
        $changelog = packageDocument('CHANGELOG.md');

        expect($changelog)->toMatch('/^## \[v3\.2\.0\]\(https:\/\/github\.com\/Refactor-Circus\/Cortex\/compare\/v3\.1\.0\.\.\.v3\.2\.0\) - \d{4}-\d{2}-\d{2}$/m')
            ->toContain('## [Unreleased](https://github.com/Refactor-Circus/Cortex/compare/v3.2.0...HEAD)')
            ->and(strpos($changelog, '## [Unreleased]'))->toBeLessThan((int) strpos($changelog, '## [v3.2.0]'))
            ->and(strpos($changelog, '## [v3.2.0]'))->toBeLessThan((int) strpos($changelog, '## [v3.1.0]'));
    });

    it('points to UPGRADE.md', function (): void {
        expect(docsVirtualServersRelease())->toContain('UPGRADE.md')
            ->toContain('Upgrading to 3.2 from 3.1');
    });

    it('lists the additions', function (string $phrase): void {
        expect(changelogSubsection(docsVirtualServersRelease(), 'Added'))->toContain($phrase);
    })->with([
        'virtual MCP servers' => ['Virtual MCP servers'],
        'the serve switch' => ['`cortex.mcp.virtual`'],
        'the serve URL' => ['mcp/virtual/{server}'],
        'the ULID' => ['ULID'],
        'the API' => ['/cortex/virtual-servers'],
        'the connect ability' => ['`cortex.virtual-servers.connect`'],
        'the prompt limit' => ['`AgentAsMcpTool::MAX_PROMPT_LENGTH`'],
        'the orphans option' => ['--servers'],
        'the run context key' => ['`virtual_server_id`'],
        'the not-published error' => ['`VirtualServerNotPublishedException`'],
    ]);

    it('names every new ability', function (string $ability): void {
        expect(docsVirtualServersRelease())->toContain("`{$ability}`");
    })->with(docsVirtualServerAbilities());

    it('names every new tool by the name it is served under', function (string $tool): void {
        expect(docsVirtualServersRelease())->toContain('`'.app($tool)->name().'`');
    })->with(docsVirtualServerTools());
});

describe('Cortex v3.2.0 README', function (): void {
    it('mentions cortex.mcp.virtual and shows it in the config', function (): void {
        $readme = packageDocument('README.md');

        expect($readme)->toContain('cortex.mcp.virtual')
            ->and(markdownSection($readme, 'Configuration'))->toContain("'virtual' => [")
            ->toContain('CORTEX_MCP_VIRTUAL_ENABLED');
    });

    it('warns in the config banner', function (string $phrase): void {
        expect(docsFlatBanner(docsVirtualServersBanner()))->toContain($phrase);
    })->with([
        'auth middleware required' => ['must authenticate'],
        'empty middleware' => ['not registered'],
        'model cost' => ['model tokens'],
        'no limits' => ['no rate limit, cost cap or concurrency limit'],
        'the ULID URL' => ['ULID'],
        'the ULID is no secret' => ['not a secret'],
        'the prompt limit by reference' => ['`AgentAsMcpTool::MAX_PROMPT_LENGTH`'],
    ]);

    it('names the prompt limit by its constant only, never its value', function (): void {
        $limit = (string) AgentAsMcpTool::MAX_PROMPT_LENGTH;

        expect(packageDocument('README.md'))->not->toContain($limit)
            ->not->toContain(number_format((int) $limit));
    });

    it('documents virtual MCP servers', function (string $phrase): void {
        expect(markdownSection(packageDocument('README.md'), 'Virtual MCP servers'))->toContain($phrase);
    })->with([
        'the serve URL' => ['mcp/virtual/{server}'],
        'the ULID' => ['ULID'],
        'the connect ability' => ['`connect`'],
        'the run re-check' => ['`run`'],
        'the hidden agents' => ['tools/list'],
        'unknown and refused alike' => ['404'],
        'the not-published error' => ['This server has no published version.'],
        'the missing markers' => ['`missing`'],
        'tool wins' => ['the tool is served'],
        'the owner pair' => ['`owner_type`'],
        'the orphans option' => ['--servers'],
        'the prompt limit' => ['`AgentAsMcpTool::MAX_PROMPT_LENGTH`'],
        'the full guide' => ['docs/policies.md'],
    ]);

    it('names the management routes by their registered paths', function (string $name): void {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and(packageDocument('README.md'))->toContain('`/'.$route?->uri().'`');
    })->with([
        'cortex.virtual-servers.index',
        'cortex.virtual-servers.show',
        'cortex.virtual-servers.versions.index',
        'cortex.virtual-servers.versions.show',
        'cortex.virtual-servers.versions.publish',
    ]);

    it('names every new tool by the name it is served under', function (string $tool): void {
        expect(packageDocument('README.md'))->toContain('`'.app($tool)->name().'`');
    })->with(docsVirtualServerTools());

    it('counts the MCP server tools', function (): void {
        $count = count(CortexServer::TOOLS);

        expect(markdownSection(packageDocument('README.md'), 'MCP Server'))->toContain("({$count} tools")
            ->not->toContain('(33 tools');
    });

    it('lists every Cortex ability in the Permissions table', function (string $ability): void {
        expect(markdownSection(packageDocument('README.md'), 'Permissions'))->toContain("| `{$ability}` |");
    })->with(fn (): array => array_keys(CortexAbilities::ABILITIES));
});

describe('Cortex v3.2.0 config banner', function (): void {
    it('says the same as the README banner', function (string $phrase): void {
        expect(docsFlatBanner(configBanner('virtual')))->toContain($phrase);
    })->with([
        'auth middleware required' => ['must authenticate'],
        'empty middleware' => ['not registered'],
        'model cost' => ['model tokens'],
        'no limits' => ['no rate limit, cost cap or concurrency limit'],
        'the ULID URL' => ['ULID'],
        'the prompt limit by reference' => ['AgentAsMcpTool::MAX_PROMPT_LENGTH'],
        'the env switch' => ['CORTEX_MCP_VIRTUAL_ENABLED'],
    ]);

    it('ships the documented defaults', function (): void {
        $config = require dirname(__DIR__, 2).'/config/cortex.php';

        expect($config['mcp']['virtual']['route'])->toBe('mcp/virtual')
            ->and($config['mcp']['virtual']['middleware'])->toBe([])
            ->and(markdownSection(packageDocument('README.md'), 'Configuration'))->toContain("'route' => 'mcp/virtual'")
            ->toContain("'middleware' => [], // must authenticate");
    });
});

describe('Cortex v3.2.0 UPGRADE.md', function (): void {
    it('names the new abilities and says host policies deny them by default', function (string $ability): void {
        expect(docsVirtualServersUpgrade())->toContain("`{$ability}`")
            ->toContain('denied by default');
    })->with(docsVirtualServerAbilities());

    it('names the owner-aware abilities a host policy needs', function (string $ability): void {
        expect(docsVirtualServersUpgrade())->toContain($ability);
    })->with(docsOwnedServerAbilities());

    it('names the nine new tools and the tool count', function (string $tool): void {
        expect(docsVirtualServersUpgrade())->toContain('`'.app($tool)->name().'`')
            ->toContain('`CortexServer::TOOLS`')
            ->toContain('33 to 42');
    })->with(docsVirtualServerTools());

    it('names the new config keys and the migration', function (string $phrase): void {
        expect(docsVirtualServersUpgrade())->toContain($phrase);
    })->with([
        'policies' => ['`policies`'],
        'tables' => ['`tables`'],
        'mcp.virtual' => ['`mcp.virtual`'],
        'the migration' => ['2026_12_11_000002_create_cortex_virtual_server_tables.php'],
        'migrate' => ['php artisan migrate'],
    ]);
});

describe('Cortex v3.2.0 docs/policies.md', function (): void {
    it('documents the virtual server abilities and the hybrid rule', function (string $phrase): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'Virtual MCP servers'))->toContain($phrase);
    })->with([
        'the policy' => ['`VirtualServerPolicy`'],
        'the version policy' => ['`VirtualServerVersionPolicy`'],
        'the hybrid rule' => ['hybrid rule'],
        'the global superset' => ['every owner'],
        'host policies fail closed' => ['fails closed'],
        'the run re-check' => ['`runOwned`'],
        'the serve answer' => ['404'],
    ]);

    it('names every new ability', function (string $ability): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'Virtual MCP servers'))->toContain("`{$ability}`");
    })->with(docsVirtualServerAbilities());

    it('names every owner-aware server ability', function (string $ability): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'Virtual MCP servers'))->toContain($ability);
    })->with(docsOwnedServerAbilities());

    it('lists the virtual server endpoints with their tools', function (string $tool): void {
        expect(markdownSection(packageDocument('docs/policies.md'), 'What each endpoint checks'))->toContain('`'.app($tool)->name().'`');
    })->with(docsVirtualServerTools());
});

describe('Cortex v3.2.0 Boost skill, domains standard and standards feedback', function (): void {
    it('the Boost skill covers virtual MCP servers', function (string $phrase): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->toContain($phrase);
    })->with([
        'the serve switch' => ['cortex.mcp.virtual'],
        'the serve URL' => ['mcp/virtual/{server}'],
        'the abilities' => ['`cortex.virtual-servers.{view,create,update,delete,connect}`'],
        'the owner-aware connect' => ['`connectOwned`'],
        'the API' => ['/cortex/virtual-servers'],
        'the orphans option' => ['--servers'],
        'the tool count' => ['42 MCP tools'],
    ]);

    it('the Boost skill names every new tool', function (string $tool): void {
        expect(packageDocument('resources/boost/skills/cortex-development/SKILL.md'))->toContain('`'.app($tool)->name().'`');
    })->with(docsVirtualServerTools());

    it('domains.md lists the VirtualServer domain', function (string $phrase): void {
        expect(markdownSection(packageDocument('docs/agent/standards/cortex/domains.md'), 'Domains'))->toContain($phrase);
    })->with([
        'the domain' => ['`VirtualServer`'],
        'the served server' => ['VirtualMcpServer'],
        'the factory' => ['VirtualServerFactory'],
    ]);

    it('domains.md names the package-wide agent wrapper and the domain in its description', function (): void {
        $domains = packageDocument('docs/agent/standards/cortex/domains.md');

        expect(markdownSection($domains, 'Top level'))->toContain('AgentAsMcpTool')
            ->and($domains)->toMatch('/^description: .*VirtualServer/m');
    });

    it('standards-feedback.md logs the D-101 departure from models/stored-identifiers', function (): void {
        $rows = array_filter(
            explode("\n", packageDocument('docs/agent/standards-feedback.md')),
            fn (string $row): bool => str_contains($row, '2026-12-11-0457-cortex-virtual-mcp-servers'),
        );

        expect($rows)->toHaveCount(1)
            ->and(implode('', $rows))->toContain('models/stored-identifiers')
            ->toContain('D-101')
            ->toContain('ULID');
    });
});
