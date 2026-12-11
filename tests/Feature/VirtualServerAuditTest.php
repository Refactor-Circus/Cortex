<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Actions\RunConcreteAgentAction;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Data\RunConcreteAgentData;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Services\AgentRegistry;
use RefactorCircus\Cortex\Domains\VirtualAgent\Actions\RunVirtualAgentAction;
use RefactorCircus\Cortex\Domains\VirtualAgent\Data\RunVirtualAgentData;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Support\DbAgent;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\CreateVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\DeleteVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\PublishVirtualServerVersionAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Actions\UpdateVirtualServerAction;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\CreateVirtualServerVersionData;
use RefactorCircus\Cortex\Domains\VirtualServer\Data\UpdateVirtualServerData;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerDeletedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerUpdatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionCreatedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Events\VirtualServerVersionPublishedActionEvent;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualMcpServer;
use RefactorCircus\Cortex\Domains\VirtualServer\VirtualServerServiceProvider;
use RefactorCircus\Cortex\Tests\Fixtures\EchoAgent;
use RefactorCircus\Cortex\Tests\Fixtures\OwnerModel;
use RefactorCircus\Keen\Audit\Contracts\Auditable;
use RefactorCircus\Keen\Domains\Audit\Models\AuditEntryModel;
use RefactorCircus\Keystone\Testing\FakePermissions;
use Workbench\Database\Factories\UserFactory;

/*
 * AC 16: a virtual server's create, update, delete and publish (a re-publish
 * of an older version included) are Keen `Auditable`, about the server, with
 * its owner keys in the context and the label `{slug}` or
 * `{slug} ({owner_type}:{owner_id})`. Agent runs through a server stay the
 * existing run entries, with the server's id added by Cortex's context hook
 * and never a prompt, an argument or a response.
 */

beforeEach(function (): void {
    $this->morphMapBefore = Relation::$morphMap;

    Relation::morphMap(['workspace' => OwnerModel::class]);

    $this->owner = OwnerModel::query()->create(['name' => 'Acme', 'slug' => 'acme']);
});

afterEach(function (): void {
    Relation::$morphMap = $this->morphMapBefore;
});

/**
 * The one Cortex entry with this action.
 */
function vsAuditEntry(string $action): AuditEntryModel
{
    return AuditEntryModel::query()->where('source', 'cortex')->where('action', $action)->sole();
}

/**
 * The Cortex entries with this action, oldest first.
 *
 * @return list<AuditEntryModel>
 */
function vsAuditEntries(string $action): array
{
    return array_values(AuditEntryModel::query()->where('source', 'cortex')->where('action', $action)->orderBy('id')->get()->all());
}

/**
 * Call one tool of the server over the serve route.
 *
 * @param  array<string, mixed>  $arguments
 */
function vsAuditCall(VirtualServerModel $server, string $tool, array $arguments): TestResponse
{
    return test()->postJson(route(VirtualServerServiceProvider::SERVE_ROUTE, ['server' => $server->id]), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => $arguments],
    ]);
}

it('makes the server\'s create, update, delete, version create and publish events Keen Auditable', function (string $event): void {
    expect(is_subclass_of($event, Auditable::class))->toBeTrue();
})->with([
    VirtualServerCreatedActionEvent::class,
    VirtualServerUpdatedActionEvent::class,
    VirtualServerDeletedActionEvent::class,
    VirtualServerVersionCreatedActionEvent::class,
    VirtualServerVersionPublishedActionEvent::class,
]);

describe('create, update and delete', function (): void {
    it('records an unowned server\'s create about the server, labelled by its slug, with null owner keys', function (): void {
        $server = app(CreateVirtualServerAction::class)->execute(new CreateVirtualServerData(name: 'Support desk', slug: 'support'));

        $entry = vsAuditEntry('virtual_server.created');

        expect($entry->subject_type)->toBe($server->getMorphClass())
            ->and($entry->subject_id)->toBe((string) $server->getKey())
            ->and($entry->subject_label)->toBe('support')
            ->and($entry->changes)->toHaveKey('slug')
            ->and($entry->context)->toHaveKeys(['owner_type', 'owner_id'])
            ->and($entry->context['owner_type'])->toBeNull()
            ->and($entry->context['owner_id'])->toBeNull();
    });

    it('records an owned server\'s create with its owner keys and the owner in its label', function (): void {
        $server = app(CreateVirtualServerAction::class)->execute(new CreateVirtualServerData(
            name: 'Support desk',
            slug: 'support',
            ownerType: 'workspace',
            ownerId: (string) $this->owner->getKey(),
        ));

        $entry = vsAuditEntry('virtual_server.created');

        expect($entry->subject_id)->toBe((string) $server->getKey())
            ->and($entry->subject_label)->toBe("support (workspace:{$this->owner->getKey()})")
            ->and($entry->context)->toMatchArray([
                'owner_type' => 'workspace',
                'owner_id' => (string) $this->owner->getKey(),
            ]);
    });

    it('records an owned server\'s update with the changed fields, its owner keys and label', function (): void {
        $server = VirtualServerModel::factory()->ownedBy($this->owner)->create(['slug' => 'support', 'description' => 'Before.']);

        app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(description: 'After.'));

        $entry = vsAuditEntry('virtual_server.updated');

        expect($entry->subject_id)->toBe((string) $server->getKey())
            ->and($entry->subject_label)->toBe("support (workspace:{$this->owner->getKey()})")
            ->and($entry->changes)->toHaveKey('description')
            ->and($entry->context)->toMatchArray([
                'owner_type' => 'workspace',
                'owner_id' => (string) $this->owner->getKey(),
            ]);
    });

    it('labels an unowned server by its slug on an update, not by its name', function (): void {
        $server = VirtualServerModel::factory()->create(['name' => 'Support desk', 'slug' => 'support']);

        app(UpdateVirtualServerAction::class)->execute($server, new UpdateVirtualServerData(description: 'After.'));

        expect(vsAuditEntry('virtual_server.updated')->subject_label)->toBe('support');
    });

    it('keeps the owner keys and label on the entry that deletes an owned server', function (): void {
        $server = VirtualServerModel::factory()->published()->ownedBy($this->owner)->create(['slug' => 'support']);

        app(DeleteVirtualServerAction::class)->execute($server);

        $entry = vsAuditEntry('virtual_server.deleted');

        expect($entry->subject_id)->toBe((string) $server->getKey())
            ->and($entry->subject_label)->toBe("support (workspace:{$this->owner->getKey()})")
            ->and($entry->context)->toMatchArray([
                'owner_type' => 'workspace',
                'owner_id' => (string) $this->owner->getKey(),
            ]);
    });
});

describe('versions and publishing', function (): void {
    it('records publishing v2 and then re-publishing v1, each about the server with the version number and owner keys', function (): void {
        $server = VirtualServerModel::factory()->ownedBy($this->owner)->create(['slug' => 'support']);

        app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'First.'));
        app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'Second.'));

        app(PublishVirtualServerVersionAction::class)->execute($server, 2);
        app(PublishVirtualServerVersionAction::class)->execute($server, 1);

        $entries = vsAuditEntries('virtual_server_version.published');

        expect($entries)->toHaveCount(2);

        foreach ($entries as $entry) {
            expect($entry->subject_type)->toBe($server->getMorphClass())
                ->and($entry->subject_id)->toBe((string) $server->getKey())
                ->and($entry->subject_label)->toBe("support (workspace:{$this->owner->getKey()})")
                ->and($entry->changes)->toHaveKey('published_version_id')
                ->and($entry->context)->toMatchArray([
                    'owner_type' => 'workspace',
                    'owner_id' => (string) $this->owner->getKey(),
                ]);
        }

        expect($entries[0]->context['version'])->toBe(2)
            ->and($entries[1]->context['version'])->toBe(1);
    });

    it('records a version create about the server, saying whether it was published, with owner keys', function (): void {
        $server = VirtualServerModel::factory()->ownedBy($this->owner)->create(['slug' => 'support']);

        app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'Draft.'));
        app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'Live.', publish: true));

        $entries = vsAuditEntries('virtual_server_version.created');

        expect($entries)->toHaveCount(2)
            ->and($entries[0]->subject_id)->toBe((string) $server->getKey())
            ->and($entries[0]->context)->toMatchArray([
                'owner_type' => 'workspace',
                'owner_id' => (string) $this->owner->getKey(),
                'published' => false,
            ])
            ->and($entries[1]->context['published'])->toBeTrue()
            ->and($entries[1]->changes)->toHaveKey('published_version_id');
    });

    it('never records a version\'s content', function (): void {
        $server = VirtualServerModel::factory()->create(['slug' => 'support']);

        app(CreateVirtualServerVersionAction::class)->execute($server, new CreateVirtualServerVersionData(content: 'secret-'.str_repeat('z', 8), publish: true));
        app(PublishVirtualServerVersionAction::class)->execute($server, 1);

        $serialized = json_encode(AuditEntryModel::query()->where('source', 'cortex')->get()->map->getAttributes()->all(), JSON_THROW_ON_ERROR);

        expect($serialized)->not->toContain('secret-zzzzzzzz');
    });
});

describe('agent runs through a virtual server', function (): void {
    beforeEach(function (): void {
        Cache::store('array')->flush();

        $this->permissions = FakePermissions::install();
        $this->member = UserFactory::new()->create();

        app(AgentRegistry::class)->register('echo-agent', EchoAgent::class);

        config()->set('cortex.mcp.virtual.enabled', true);
        config()->set('cortex.mcp.virtual.middleware', ['api', 'auth:api']);

        (fn () => $this->registerServeRoute())->call(app()->getProvider(VirtualServerServiceProvider::class));

        $this->permissions->grant($this->member, 'cortex.virtual-servers.connect')
            ->grant($this->member, 'cortex.virtual-agents.run')
            ->grant($this->member, 'cortex.concrete-agents.run');

        $this->actingAs($this->member, 'api');
    });

    it('adds the server id to a virtual agent\'s run entry, keeping the run\'s own keys and owner keys', function (): void {
        DbAgent::fake(['Hello.']);
        $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
        $server = VirtualServerModel::factory()->published()->create();
        $server->virtualAgents()->attach($agent);

        vsAuditCall($server, 'helper', ['prompt' => 'Hi'])->assertOk()->assertJsonPath('result.isError', false);

        $entry = vsAuditEntry('virtual_agent.ran');

        expect($entry->subject_id)->toBe((string) $agent->getKey())
            ->and($entry->context)->toHaveKeys(['invocation_id', 'provider', 'model', 'prompt_tokens', 'completion_tokens', 'owner_type', 'owner_id'])
            ->and($entry->context['virtual_server_id'])->toBe($server->id);
    });

    it('adds the server id to a concrete agent\'s run entry', function (): void {
        EchoAgent::fake(['Echoed.']);
        $server = VirtualServerModel::factory()->published()->create(['concrete_agents' => ['echo-agent']]);

        vsAuditCall($server, 'echo-agent', ['prompt' => 'Hi'])->assertOk()->assertJsonPath('result.isError', false);

        $entry = vsAuditEntry('concrete_agent.ran');

        expect($entry->context)->toMatchArray(['agent' => 'echo-agent', 'virtual_server_id' => $server->id])
            ->and($entry->context)->not->toHaveKeys(['owner_type', 'owner_id']);
    });

    it('never records the prompt, an argument or the response of a run through a server', function (): void {
        DbAgent::fake(['response-'.str_repeat('x', 8)]);
        EchoAgent::fake(['echoed-'.str_repeat('w', 8)]);
        $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
        $server = VirtualServerModel::factory()->published()->create(['concrete_agents' => ['echo-agent']]);
        $server->virtualAgents()->attach($agent);

        vsAuditCall($server, 'helper', ['prompt' => 'prompt-'.str_repeat('y', 8)])->assertOk();
        vsAuditCall($server, 'echo-agent', ['prompt' => 'prompt-'.str_repeat('v', 8)])->assertOk();

        foreach (['virtual_agent.ran', 'concrete_agent.ran'] as $action) {
            $serialized = json_encode(vsAuditEntry($action)->getAttributes(), JSON_THROW_ON_ERROR);

            expect($serialized)->not->toContain('prompt-yyyyyyyy')
                ->and($serialized)->not->toContain('prompt-vvvvvvvv')
                ->and($serialized)->not->toContain('response-xxxxxxxx')
                ->and($serialized)->not->toContain('echoed-wwwwwwww');
        }
    });

    it('adds no server id to runs outside a server, also after a served request', function (): void {
        DbAgent::fake(['Hello.', 'Hello.']);
        EchoAgent::fake(['Echoed.']);
        $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
        $server = VirtualServerModel::factory()->published()->create();
        $server->virtualAgents()->attach($agent);

        vsAuditCall($server, 'helper', ['prompt' => 'Hi'])->assertOk();

        expect(Context::getHidden(VirtualMcpServer::SERVING_CONTEXT))->toBeNull();

        app(RunVirtualAgentAction::class)->execute($agent, new RunVirtualAgentData('Hi'));
        app(RunConcreteAgentAction::class)->execute('echo-agent', new RunConcreteAgentData('Hi'));

        $runs = vsAuditEntries('virtual_agent.ran');

        expect($runs)->toHaveCount(2)
            ->and($runs[0]->context['virtual_server_id'] ?? null)->toBe($server->id)
            ->and($runs[1]->context)->not->toHaveKey('virtual_server_id')
            ->and(vsAuditEntry('concrete_agent.ran')->context)->not->toHaveKey('virtual_server_id');
    });

    it('keeps both run events\' own audit context free of the server', function (): void {
        DbAgent::fake(['Hello.']);
        $agent = VirtualAgentModel::factory()->published()->create(['slug' => 'helper']);
        $server = VirtualServerModel::factory()->published()->create();
        $server->virtualAgents()->attach($agent);

        $own = [];
        Event::listen(VirtualAgentRanActionEvent::class, function (VirtualAgentRanActionEvent $event) use (&$own): void {
            $own = $event->auditContext();
        });

        vsAuditCall($server, 'helper', ['prompt' => 'Hi'])->assertOk();

        // The id comes from Cortex's context hook, never from the event.
        expect($own)->not->toBeEmpty()
            ->and($own)->not->toHaveKey('virtual_server_id')
            ->and(vsAuditEntry('virtual_agent.ran')->context['virtual_server_id'])->toBe($server->id)
            ->and(is_subclass_of(ConcreteAgentRanActionEvent::class, Auditable::class))->toBeTrue();
    });
});
