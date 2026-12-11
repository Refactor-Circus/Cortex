<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\CreateConcreteAgentVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\PublishConcreteAgentVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\CreateConcreteAgentVersionData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\CreateMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Actions\PublishMcpInstructionVersionAction;
use RefactorCircus\Cortex\Domains\ConcreteServer\Data\CreateMcpInstructionVersionData;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\RedirectDomain\Actions\CreateRedirectDomainAction;
use RefactorCircus\Cortex\Domains\RedirectDomain\Data\CreateRedirectDomainData;
use RefactorCircus\Cortex\Domains\Tool\Actions\CreateToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Actions\PublishToolDescriptionVersionAction;
use RefactorCircus\Cortex\Domains\Tool\Data\CreateToolDescriptionVersionData;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\CreateVirtualAgentVersionAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\UpdateVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\CreateVirtualAgentVersionData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\UpdateVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;

/**
 * The newest Cortex entry about the model.
 */
function entryAbout(Model $model): AuditEntryModel
{
    /** @var AuditEntryModel */
    return AuditEntryModel::query()
        ->where('source', 'cortex')
        ->where('subject_type', $model->getMorphClass())
        ->where('subject_id', (string) $model->getKey())
        ->latest('id')
        ->firstOrFail();
}

it('labels a tool description by its tool', function () {
    app(CreateToolDescriptionVersionAction::class)->execute('list-x-tool', new CreateToolDescriptionVersionData(content: 'Lists x.'));
    $description = ToolDescriptionModel::query()->where('tool', 'list-x-tool')->sole();

    app(PublishToolDescriptionVersionAction::class)->execute($description, 1);

    expect(entryAbout($description)->subject_label)->toBe('list-x-tool');
});

it('labels a tool description version by its tool and number', function () {
    foreach (['One.', 'Two.', 'Three.'] as $content) {
        $version = app(CreateToolDescriptionVersionAction::class)->execute('list-x-tool', new CreateToolDescriptionVersionData(content: $content));
    }

    expect($version->version)->toBe(3)
        ->and(entryAbout($version)->subject_label)->toBe('list-x-tool v3');
});

it('labels an MCP instruction by its server', function () {
    app(CreateMcpInstructionVersionAction::class)->execute('cortex', new CreateMcpInstructionVersionData(content: 'Use tools.'));
    $instruction = McpInstructionModel::query()->where('server', 'cortex')->sole();

    app(PublishMcpInstructionVersionAction::class)->execute($instruction, 1);

    expect(entryAbout($instruction)->subject_label)->toBe('cortex');
});

it('labels an MCP instruction version by its server and number', function () {
    $version = app(CreateMcpInstructionVersionAction::class)->execute('cortex', new CreateMcpInstructionVersionData(content: 'Use tools.'));

    expect(entryAbout($version)->subject_label)->toBe('cortex v1');
});

it('labels a concrete agent override by its agent', function () {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);
    app(CreateConcreteAgentVersionAction::class)->execute('echo-agent', new CreateConcreteAgentVersionData(content: 'Echo louder.'));
    $override = ConcreteAgentOverrideModel::query()->where('agent', 'echo-agent')->sole();

    app(PublishConcreteAgentVersionAction::class)->execute($override, 1);

    expect(entryAbout($override)->subject_label)->toBe('echo-agent');
});

it('labels a concrete agent override version by its agent and number', function () {
    app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

    app(CreateConcreteAgentVersionAction::class)->execute('echo-agent', new CreateConcreteAgentVersionData(content: 'Echo louder.'));
    $version = app(CreateConcreteAgentVersionAction::class)->execute('echo-agent', new CreateConcreteAgentVersionData(content: 'Echo softer.'));

    expect(entryAbout($version)->subject_label)->toBe('echo-agent v2');
});

it('labels a virtual agent version by its agent and number', function () {
    $agent = VirtualAgentModel::factory()->published()->create(['name' => 'Helper']);

    $version = app(CreateVirtualAgentVersionAction::class)->execute($agent, new CreateVirtualAgentVersionData(content: 'Be kinder.'));

    // The entry is about the agent; the version is named in its context.
    $entry = AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent_version.created')->sole();

    expect($entry->context['version']['label'] ?? null)->toBe("Helper v{$version->version}");
});

describe('AC 20: owned virtual agents', function () {
    beforeEach(function (): void {
        $this->morphMapBefore = Relation::$morphMap;

        Relation::morphMap(['workspace' => OwnerModel::class]);

        $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    });

    afterEach(function (): void {
        Relation::$morphMap = $this->morphMapBefore;
    });

    it('labels an owned agent "{slug} ({owner_type}:{owner_id})" on a virtual_agent.ran entry', function () {
        DbAgent::fake(['Hello.']);
        $agent = VirtualAgentModel::factory()->published()->ownedBy($this->owner)->create(['name' => 'Reviewer', 'slug' => 'reviewer']);

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));

        $entry = AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent.ran')->sole();

        expect($entry->subject_label)->toBe("reviewer (workspace:{$this->owner->getKey()})");
    });

    it('labels an owned agent "{slug} ({owner_type}:{owner_id})" on a model-change entry', function () {
        $agent = VirtualAgentModel::factory()->published()->ownedBy($this->owner)->create(['name' => 'Reviewer', 'slug' => 'reviewer']);

        app(UpdateVirtualAgentAction::class)->execute($agent, new UpdateVirtualAgentData(description: 'Reviews harder.'));

        $entry = AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent.updated')->sole();

        expect($entry->subject_label)->toBe("reviewer (workspace:{$this->owner->getKey()})");
    });

    it('keeps the v3.0.2 label, the agent\'s name, for an unowned agent', function () {
        DbAgent::fake(['Hello.']);
        $agent = VirtualAgentModel::factory()->published()->create(['name' => 'Reviewer', 'slug' => 'reviewer']);

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));
        app(UpdateVirtualAgentAction::class)->execute($agent, new UpdateVirtualAgentData(description: 'Reviews harder.'));

        expect(AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent.ran')->sole()->subject_label)->toBe('Reviewer')
            ->and(AuditEntryModel::query()->where('source', 'cortex')->where('action', 'virtual_agent.updated')->sole()->subject_label)->toBe('Reviewer');
    });
});

describe('AC 16: virtual servers', function () {
    beforeEach(function (): void {
        $this->morphMapBefore = Relation::$morphMap;

        Relation::morphMap(['workspace' => OwnerModel::class]);

        $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
    });

    afterEach(function (): void {
        Relation::$morphMap = $this->morphMapBefore;
    });

    it('labels an unowned server by its slug, not its name', function () {
        $server = VirtualServerModel::factory()->create(['name' => 'Support desk', 'slug' => 'support']);

        app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(description: 'Answers faster.'));

        expect(entryAbout($server)->subject_label)->toBe('support');
    });

    it('labels an owned server "{slug} ({owner_type}:{owner_id})"', function () {
        $server = VirtualServerModel::factory()->ownedBy($this->owner)->create(['name' => 'Support desk', 'slug' => 'support']);

        app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(description: 'Answers faster.'));

        expect(entryAbout($server)->subject_label)->toBe("support (workspace:{$this->owner->getKey()})");
    });

    it('labels a server version by its server\'s label and number', function () {
        $unowned = VirtualServerModel::factory()->create(['slug' => 'support']);
        $owned = VirtualServerModel::factory()->ownedBy($this->owner)->create(['slug' => 'support']);

        app(CreateVirtualServerVersionAction::class)->execute($unowned, new CreateVirtualServerVersionData(content: 'Be brief.'));
        app(CreateVirtualServerVersionAction::class)->execute($owned, new CreateVirtualServerVersionData(content: 'Be brief.'));
        app(CreateVirtualServerVersionAction::class)->execute($owned, new CreateVirtualServerVersionData(content: 'Be briefer.'));

        // The entry is about the server; the version is named in its context.
        $labels = AuditEntryModel::query()
            ->where('source', 'cortex')
            ->where('action', 'virtual_server_version.created')
            ->orderBy('id')
            ->get()
            ->map(fn (AuditEntryModel $entry): mixed => $entry->context['version']['label'] ?? null)
            ->all();

        expect($labels)->toBe([
            'support v1',
            "support (workspace:{$this->owner->getKey()}) v1",
            "support (workspace:{$this->owner->getKey()}) v2",
        ]);
    });
});

it('labels a redirect domain by its domain', function () {
    $domain = app(CreateRedirectDomainAction::class)->execute(new CreateRedirectDomainData(domain: 'claude.ai'));

    // Stored normalized, with its scheme.
    expect($domain->domain)->toBe('https://claude.ai')
        ->and(entryAbout($domain)->subject_label)->toBe('https://claude.ai');
});
