<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request as McpRequest;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Events\ConcreteAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionVersionModel;
use RefactorCircus\Cortex\Domains\DomainServiceProvider;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Events\VirtualAgentRanActionEvent;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Models\VirtualServerVersionModel;
use RefactorCircus\Cortex\Domains\VirtualServer\Support\VirtualMcpServer;
use RefactorCircus\Cortex\Mcp\CortexServer;
use RefactorCircus\Cortex\Support\Authorization\CortexAbilities;
use RefactorCircus\Keen\Audit\AuditHooks;
use RefactorCircus\Keen\Facades\Keen;
use RefactorCircus\Keystone\Authorization\Abilities;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

class CortexServiceProvider extends PackageServiceProvider
{
    /**
     * Describe Cortex to the shared runtime.
     *
     * Cortex registers its own server with its own registry; its management
     * tools are not offered to agents. It opts in to Keen's history route
     * (`loadHistoryRoute()`) and tool (`CortexServer::createContext()`),
     * under the rule `registerHistoryRule()` hands to `Keen::authorizeHistory()`.
     */
    protected function definition(): Package
    {
        return Package::make('cortex', __NAMESPACE__)
            ->label('Cortex')
            ->server(CortexServer::class)
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true)
            ->feature('history.api', config: 'keen.history.routes', default: false, strict: true)
            ->feature('history.mcp', config: 'keen.history.mcp', default: false, strict: true)
            ->feature('virtual-servers', config: 'mcp.virtual.enabled', default: false, strict: true)
            ->feature('keen', config: 'audit.enabled', default: true, everyone: true)
            ->feature('spotlight', config: 'spotlight.enabled', default: true);
    }

    /**
     * Who may read Cortex's history, served through Keen: one record's history
     * needs `view` on it (`viewAny` on its class once it is gone), the whole
     * history the `cortex.audit.view` ability. Guests are refused. With
     * `cortex.authorization.enabled` off every signed-in user may read it.
     *
     * One virtual agent's history (D-018) follows the agent's own view rule:
     * `view` for an unowned agent, `viewOwned` for an owned one, so an
     * owner's member reads that owner's agents and no other owner's, even
     * under the same slug (Keen keys the history on the agent itself). The
     * history of an agent that is gone, or whose owner is gone, needs
     * `cortex.audit.view`, which reads every agent's history.
     *
     * One virtual server's history (AC 16) follows the same rule on the
     * server, and one of its versions follows its server's.
     */
    private function registerHistoryRule(): void
    {
        Keen::authorizeHistory('cortex', static function (?Authenticatable $user, Model|string|null $subject): bool {
            if ($user === null) {
                return false;
            }

            if (! app(PackageRegistry::class)->get('cortex')->authorizes()) {
                return true;
            }

            if ($subject === null) {
                return app(Permissions::class)->allows($user, 'cortex.audit.view');
            }

            if ($subject instanceof VirtualServerVersionModel || $subject === VirtualServerVersionModel::class) {
                $subject = ($subject instanceof VirtualServerVersionModel ? $subject->virtualServer : null) ?? VirtualServerModel::class;
            }

            if ($subject instanceof VirtualAgentModel || $subject instanceof VirtualServerModel
                || $subject === VirtualAgentModel::class || $subject === VirtualServerModel::class) {
                return self::allowsOwnedRecordHistory($user, $subject);
            }

            return Gate::forUser($user)->allows($subject instanceof Model ? 'view' : 'viewAny', $subject);
        });
    }

    /**
     * An owned record's history: `view` on an unowned one, `viewOwned` on
     * an owned one, else (also once it or its owner is gone)
     * `cortex.audit.view`.
     *
     * @param  VirtualAgentModel|VirtualServerModel|class-string<VirtualAgentModel|VirtualServerModel>  $record  the record, or its class once it is gone
     */
    private static function allowsOwnedRecordHistory(Authenticatable $user, VirtualAgentModel|VirtualServerModel|string $record): bool
    {
        if ($record instanceof Model && Gate::forUser($user)->allows($record->owner_type === null ? 'view' : 'viewOwned', $record)) {
            return true;
        }

        return app(Permissions::class)->allows($user, 'cortex.audit.view');
    }

    /**
     * Cortex's history route, `GET {prefix}/history` named
     * `cortex.history.index`, in Cortex's API group (its prefix and
     * middleware), while `cortex.keen.history.routes` is exactly true.
     * `CortexServer::createContext()` offers the history tool.
     */
    private function loadHistoryRoute(): void
    {
        $this->loadApiRoutesFrom(static function (): void {
            Keen::historyRoutes('cortex');
        });
    }

    /**
     * Top-level context keys Cortex adds to Keen's entries:
     *
     * - the owner of the virtual agent an entry is about (its runs and its
     *   model changes, AC 20): `owner_type` and `owner_id`, both null for an
     *   unowned agent. Entries about anything else get neither (a virtual
     *   server's own events name its owner themselves);
     * - `virtual_server_id` on an agent run made through a virtual server
     *   (AC 16), leaving the run events' own context as it is.
     */
    private function registerAuditContext(): void
    {
        $this->app->make(AuditHooks::class)->context(static function (object $event, ?Model $subject): array {
            $context = $subject instanceof VirtualAgentModel
                ? ['owner_type' => $subject->owner_type, 'owner_id' => $subject->owner_id]
                : [];

            $server = VirtualMcpServer::serving();

            if ($server !== null && ($event instanceof VirtualAgentRanActionEvent || $event instanceof ConcreteAgentRanActionEvent)) {
                $context['virtual_server_id'] = $server;
            }

            return $context;
        });
    }

    /**
     * How Keen names Cortex's models in its entries: each override by what it
     * overrides, each version as `"{parent label} v{version}"`, an owned
     * virtual agent as `"{slug} ({owner_type}:{owner_id})"` (an unowned one
     * keeps Keen's own naming, its name), and a virtual server as `"{slug}"`
     * or `"{slug} ({owner_type}:{owner_id})"` (AC 16).
     */
    private function registerAuditLabels(): void
    {
        $this->app->make(AuditHooks::class)
            ->label(VirtualAgentModel::class, fn (VirtualAgentModel $agent): ?string => $agent->owner_type === null ? null : "{$agent->slug} ({$agent->owner_type}:{$agent->owner_id})")
            ->label(VirtualServerModel::class, fn (VirtualServerModel $server): string => self::virtualServerLabel($server))
            ->label(VirtualServerVersionModel::class, fn (VirtualServerVersionModel $version): ?string => self::versionLabel($version->virtualServer === null ? null : self::virtualServerLabel($version->virtualServer), $version->version))
            ->label(ToolDescriptionModel::class, fn (ToolDescriptionModel $description): string => $description->tool)
            ->label(ToolDescriptionVersionModel::class, fn (ToolDescriptionVersionModel $version): ?string => self::versionLabel($version->toolDescription?->tool, $version->version))
            ->label(McpInstructionModel::class, fn (McpInstructionModel $instruction): string => $instruction->server)
            ->label(McpInstructionVersionModel::class, fn (McpInstructionVersionModel $version): ?string => self::versionLabel($version->mcpInstruction?->server, $version->version))
            ->label(ConcreteAgentOverrideModel::class, fn (ConcreteAgentOverrideModel $override): string => $override->agent)
            ->label(ConcreteAgentOverrideVersionModel::class, fn (ConcreteAgentOverrideVersionModel $version): ?string => self::versionLabel($version->concreteAgentOverride?->agent, $version->version))
            ->label(VirtualAgentVersionModel::class, fn (VirtualAgentVersionModel $version): ?string => self::versionLabel($version->virtualAgent?->name, $version->version))
            ->label(RedirectDomainModel::class, fn (RedirectDomainModel $domain): string => $domain->domain);
    }

    /**
     * A virtual server's label: its slug, with its owner when it has one.
     */
    private static function virtualServerLabel(VirtualServerModel $server): string
    {
        return $server->owner_type === null ? $server->slug : "{$server->slug} ({$server->owner_type}:{$server->owner_id})";
    }

    /**
     * A version's label, or null (Keen's own naming) once its parent is gone.
     */
    private static function versionLabel(?string $parent, int $version): ?string
    {
        return $parent === null ? null : "{$parent} v{$version}";
    }

    /**
     * Register the policy of every model from `cortex.policies`, keeping the
     * bundled policy of each model the config leaves out, so a config
     * published before a model was added still authorizes it (as `Tables`
     * keeps the default name of each table left out). The config's entries
     * win.
     */
    protected function registerPolicies(): void
    {
        /** @var array{policies: array<class-string, class-string>} $defaults */
        $defaults = require __DIR__.'/../config/cortex.php';
        $configured = $this->app->make('config')->get('cortex.policies');

        /** @var array<class-string, class-string> $policies */
        $policies = [...$defaults['policies'], ...(is_array($configured) ? $configured : [])];

        foreach ($policies as $model => $policy) {
            Gate::policy($model, $policy);
        }
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cortex.php', 'cortex');

        $this->registerPackage();

        $this->app->register(DomainServiceProvider::class);

        $this->app->singleton(Cortex::class);

        $this->fillMcpRequestsForAgents();
    }

    /**
     * Give MCP tools their arguments when an agent calls them.
     *
     * An MCP server hands a tool call's arguments to the tool's request
     * through the `mcp.request` binding, and laravel/mcp copies them into any
     * request subclass the tool type-hints. laravel/ai's McpServerTool, which
     * wraps every MCP tool an agent uses, binds them as the base
     * Laravel\Mcp\Request instead — so a tool that type-hints its own
     * request class would receive none. Copy them across in that case.
     */
    private function fillMcpRequestsForAgents(): void
    {
        $this->app->resolving(McpRequest::class, function (McpRequest $request, Application $app): void {
            if ($app->bound('mcp.request') || ! $app->bound(McpRequest::class)) {
                return;
            }

            $arguments = $app->make(McpRequest::class);

            if ($arguments !== $request) {
                $request->setArguments($arguments->all());
                $request->setMeta($arguments->meta());
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Policy keys still naming the models by their names from before the
        // ConcreteServer rename were already moved to the new classes by
        // ConcreteServerServiceProvider::register(), which runs before any
        // provider boots.
        $this->registerPolicies();

        // The abilities the bundled policies check, for a role store to list and grant.
        CortexAbilities::define($this->app->make(Abilities::class));

        // Missing records on Cortex's routes answer a plain "Not found.", as its MCP tools do.
        $this->registerNotFoundResponses();

        // The redirect-domain validation message.
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'cortex');

        $this->registerMcpServer();

        // Cortex serves its history through Keen and decides who reads it.
        $this->registerHistoryRule();
        $this->loadHistoryRoute();

        $this->registerAuditLabels();

        $this->registerAuditContext();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/cortex.php' => config_path('cortex.php'),
        ], ['cortex', 'cortex-config']);

        $this->publishes([
            __DIR__.'/../lang' => $this->app->langPath('vendor/cortex'),
        ], ['cortex', 'cortex-lang']);

        $this->publishesMigrations([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], ['cortex', 'cortex-migrations']);
    }
}
