<?php

declare(strict_types=1);

use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\Request;
use RefactorCircus\Cortex\Cortex;
use RefactorCircus\Cortex\Domains\Tool\Actions\ListToolsAction;
use RefactorCircus\Cortex\Domains\Tool\Exceptions\InvalidToolClassException;
use RefactorCircus\Cortex\Domains\Tool\Exceptions\ToolNotFoundException;
use RefactorCircus\Cortex\Domains\Tool\Services\ToolRegistry;
use RefactorCircus\Cortex\Tests\Fixtures\Chronicle\Mcp\Tools\ContextTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoMcpTool;
use RefactorCircus\Cortex\Tests\Fixtures\EchoTool;

it('registers and resolves tools at runtime', function () {
    $registry = app(ToolRegistry::class);

    $registry->register('echo', EchoTool::class);

    expect($registry->has('echo'))->toBeTrue()
        ->and($registry->get('echo'))->toBeInstanceOf(EchoTool::class)
        ->and($registry->names())->toBe(['echo']);
});

it('loads tools from the package config', function () {
    config()->set('cortex.tools', ['echo' => EchoTool::class]);

    expect(app(ToolRegistry::class)->has('echo'))->toBeTrue();
});

it('rejects classes that are not tools', function () {
    app(ToolRegistry::class)->register('bad', stdClass::class);
})->throws(InvalidToolClassException::class, 'must implement');

it('throws for unknown tool names', function () {
    app(ToolRegistry::class)->get('missing');
})->throws(ToolNotFoundException::class, 'Tool [missing] is not registered.');

it('describes registered tools with serialized schemas', function () {
    $registry = app(ToolRegistry::class);
    $registry->register('echo', EchoTool::class);

    $tools = app(ListToolsAction::class)->execute();

    expect($tools)->toHaveCount(1)
        ->and($tools[0]['name'])->toBe('echo')
        ->and($tools[0]['class'])->toBe(EchoTool::class)
        ->and($tools[0]['description'])->toBe('Echoes back the given message.')
        ->and($tools[0]['schema']['type'])->toBe('object')
        ->and($tools[0]['schema']['properties'])->toHaveKey('message')
        ->and($tools[0]['schema']['required'])->toBe(['message']);
});

it('registers Laravel MCP tools and resolves them wrapped for agent use', function () {
    $registry = app(ToolRegistry::class);

    $registry->register('echo-mcp', EchoMcpTool::class);

    $tool = $registry->get('echo-mcp');

    expect($tool)->toBeInstanceOf(McpServerTool::class)
        ->and((string) $tool->description())->toBe('Echoes back the given message over MCP.');
});

it('derives names for unkeyed config entries from the tool itself', function () {
    config()->set('cortex.tools', [EchoMcpTool::class]);

    expect(app(ToolRegistry::class)->names())->toBe(['echo-mcp-tool']);
});

it('describes registered MCP tools with serialized schemas', function () {
    $registry = app(ToolRegistry::class);
    $registry->register('echo-mcp', EchoMcpTool::class);

    $tools = app(ListToolsAction::class)->execute();

    expect($tools)->toHaveCount(1)
        ->and($tools[0]['name'])->toBe('echo-mcp')
        ->and($tools[0]['class'])->toBe(EchoMcpTool::class)
        ->and($tools[0]['description'])->toBe('Echoes back the given message over MCP.')
        ->and($tools[0]['schema']['properties'])->toHaveKey('message')
        ->and($tools[0]['schema']['required'])->toBe(['message']);
});

it('registers a Laravel\Ai tool instance and returns it as given', function () {
    $registry = app(ToolRegistry::class);
    $tool = new EchoTool;

    $registry->register('echo', $tool, ['demo']);

    expect($registry->has('echo'))->toBeTrue()
        ->and($registry->get('echo'))->toBe($tool)
        ->and($registry->tagsFor('echo'))->toBe(['demo'])
        ->and($registry->summaries())->toBe([['name' => 'echo', 'class' => EchoTool::class, 'tags' => ['demo']]])
        ->and($registry->all()[0]['class'])->toBe(EchoTool::class)
        ->and($registry->all()[0]['description'])->toBe('Echoes back the given message.');
});

it('registers a Laravel MCP tool instance and wraps that instance for agents', function () {
    $registry = app(ToolRegistry::class);
    $tool = new ContextTool('context-instance-tool');

    $registry->register('context', $tool);

    $resolved = $registry->get('context');

    expect($resolved)->toBeInstanceOf(McpServerTool::class)
        ->and($resolved->name())->toBe('context-instance-tool')
        ->and((string) $resolved->handle(new Request([])))->toBe('context: context-instance-tool')
        ->and($registry->summaries()[0]['class'])->toBe(ContextTool::class)
        ->and($registry->all()[0]['class'])->toBe(ContextTool::class);
});

it('derives namespace tags from an instance\'s class', function () {
    config(['cortex.tool_tags.namespaces' => ['RefactorCircus\Cortex\Tests\Fixtures\{tag}\\']]);

    app(ToolRegistry::class)->register('context', new ContextTool);

    expect(app(ToolRegistry::class)->tagsFor('context'))->toBe(['chronicle']);
});

it('exposes the registry through the manager and facade', function () {
    expect(app(Cortex::class)->tools())->toBe(app(ToolRegistry::class))
        ->and(RefactorCircus\Cortex\Facades\Cortex::tools())->toBe(app(ToolRegistry::class));
});
