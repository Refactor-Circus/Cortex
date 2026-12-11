<?php

namespace Workbench\App\Providers;

use Dedoc\Scramble\Infer\Configuration\DefinitionMatcher;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Server;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RefactorCircus\Cortex\Domains\VirtualAgent\Http\Requests\VirtualAgentRequest;
use RefactorCircus\Cortex\Domains\VirtualServer\Http\Requests\VirtualServerRequest;
use RefactorCircus\Cortex\Http\Request;
use Workbench\App\Ai\Agents\CatalogAgent;
use Workbench\App\Ai\Agents\RefundAgent;
use Workbench\App\Ai\Agents\SummarizerAgent;
use Workbench\App\Ai\Agents\SupportTriageAgent;
use Workbench\App\Ai\Tools\CurrentTimeTool;
use Workbench\App\Domains\Catalog\Tools\CheckInventoryTool;
use Workbench\App\Domains\Orders\Tools\LookupOrderTool;
use Workbench\App\Domains\Orders\Tools\RefundOrderTool;
use Workbench\App\Domains\Support\Tools\CreateTicketTool;
use Workbench\App\Domains\Support\Tools\SearchKnowledgeBaseTool;
use Workbench\App\Http\Middleware\SignInWorkbenchUser;
use Workbench\App\Mcp\Servers\CatalogServer;
use Workbench\App\Mcp\Servers\SupportServer;
use Workbench\App\Models\User;

/**
 * Turns the workbench into a demo app: the tools, agents and MCP servers an
 * application would register with Cortex, configured the way it would.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        config([
            'auth.providers.users.model' => User::class,

            // The routes' `auth:api` guard, on Passport's driver as a host's
            // config/auth.php puts it after `passport:install`.
            'auth.guards.api' => ['driver' => 'passport', 'provider' => 'users'],

            // Offered when configuring a virtual agent. Nothing calls them
            // unless an agent is run through the API or MCP server.
            'cortex.providers' => [
                'anthropic' => ['claude-sonnet-5-5', 'claude-opus-5-5', 'claude-haiku-4-5'],
                'openai' => ['gpt-5', 'gpt-5-mini'],
            ],

            // Tools under Workbench\App\Domains\{tag}\ are tagged by domain.
            'cortex.tool_tags.namespaces' => [
                'App\\Domains\\{tag}\\',
                'Workbench\\App\\Domains\\{tag}\\',
            ],

            'cortex.tools' => [
                'lookup-order' => LookupOrderTool::class,
                'refund-order' => ['class' => RefundOrderTool::class, 'tags' => ['billing']],
                'search-knowledge-base' => SearchKnowledgeBaseTool::class,
                'create-ticket' => CreateTicketTool::class,
                'check-inventory' => CheckInventoryTool::class,
                'current-time' => ['class' => CurrentTimeTool::class, 'tags' => ['utility']],
            ],

            'cortex.agents' => [
                'support-triage' => SupportTriageAgent::class,
                'refund-agent' => RefundAgent::class,
                'catalog-agent' => CatalogAgent::class,
                'summarizer' => SummarizerAgent::class,
            ],

            'cortex.mcp.servers' => [
                'support' => SupportServer::class,
                'catalog' => CatalogServer::class,
            ],

            // The database is rebuilt on every serve, so cache publications
            // there rather than in a Redis that would outlive it.
            'cortex.cache.store' => 'database',
        ]);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // No role store here, so the Gate answers Cortex's abilities: the
        // signed-in workbench user may do everything Cortex offers.
        Gate::before(fn (User $user, string $ability): ?bool => str_starts_with($ability, 'cortex.') ? true : null);

        // Keep the workbench user signed in whatever URL is opened first.
        $this->callAfterResolving(HttpKernel::class, function (HttpKernel $kernel): void {
            if ($kernel instanceof Kernel) {
                $kernel->appendMiddlewareToGroup('web', SignInWorkbenchUser::class);
            }
        });

        // After every provider booted, so Scramble's own boot, which loads
        // config('scramble'), cannot overwrite it.
        $this->app->booted(function (): void {
            $this->documentApi();

            if ($this->app->runningConsoleCommand('scramble:export')) {
                $this->useMigratedMemoryDatabase();
            }
        });
    }

    /**
     * Scramble reads the models' columns from the database, so export from
     * a freshly migrated in-memory one: the document then never depends on
     * the state of the workbench database.
     */
    private function useMigratedMemoryDatabase(): void
    {
        config([
            'database.connections.openapi' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'openapi',
        ]);

        Artisan::call('migrate', ['--force' => true]);
    }

    /**
     * Pin `composer openapi:export` to Cortex's own routes and to fixed
     * values, so the committed openapi.json changes only when the API does.
     */
    private function documentApi(): void
    {
        $prefix = trim((string) config('cortex.routes.prefix'), '/');

        // Scramble reads vendor classes by reflection and every other class
        // from its source. A suite package installed from a path repository
        // is a symlink out of vendor/, so read the suite packages by
        // reflection always: the export is then the same however they are
        // installed.
        //
        // Cortex's request bases are read by reflection too: they memoize the
        // owner and the agent or virtual server in private properties, which Scramble's source
        // reading turns into class templates that it then substitutes into
        // the controllers' response types, losing every resource of a route
        // whose request resolves an owner.
        Scramble::infer()->configure()->buildDefinitionsUsingReflectionFor([
            new class implements DefinitionMatcher
            {
                public function matches(string $class): bool
                {
                    return str_starts_with($class, 'RefactorCircus\\Keystone\\')
                        || str_starts_with($class, 'RefactorCircus\\Keen\\')
                        || in_array($class, [Request::class, VirtualAgentRequest::class, VirtualServerRequest::class], true);
                }
            },
        ]);

        Scramble::configure()
            ->useConfig(array_replace_recursive((array) config('scramble'), [
                'api_path' => $prefix,
                'info' => [
                    'version' => '3.2.0',
                    'description' => 'The Cortex JSON API: virtual and concrete agents, tools, MCP servers, virtual MCP servers, redirect domains and the agent directory. Paths are relative to the `cortex.routes.prefix` of the host application.',
                ],
                'ui' => ['title' => 'Cortex API'],
            ]))
            ->routes(fn (Route $route): bool => str_starts_with((string) $route->getName(), 'cortex.'))
            // A relative server instead of one built from APP_URL: clients
            // pass their own base URL, prefix included.
            ->withDocumentTransformers(function (OpenApi $openApi) use ($prefix): void {
                $openApi->servers = [Server::make('/'.$prefix)];
            });
    }
}
