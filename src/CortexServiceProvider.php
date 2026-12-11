<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request as McpRequest;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideModel;
use RefactorCircus\Cortex\Domains\ConcreteAgent\Models\ConcreteAgentOverrideVersionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionModel;
use RefactorCircus\Cortex\Domains\ConcreteServer\Models\McpInstructionVersionModel;
use RefactorCircus\Cortex\Domains\DomainServiceProvider;
use RefactorCircus\Cortex\Domains\RedirectDomain\Models\RedirectDomainModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionModel;
use RefactorCircus\Cortex\Domains\Tool\Models\ToolDescriptionVersionModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentModel;
use RefactorCircus\Cortex\Domains\VirtualAgent\Models\VirtualAgentVersionModel;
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
     * tools are not offered to agents. Its history is Keen's to serve, under
     * the rule `registerHistoryRule()` hands to `Keen::authorizeHistory()`.
     */
    protected function definition(): Package
    {
        return Package::make('cortex', __NAMESPACE__)
            ->label('Cortex')
            ->server(CortexServer::class);
    }

    /**
     * Who may read Cortex's history, which Keen serves: one record's history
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

            if ($subject instanceof VirtualAgentModel || $subject === VirtualAgentModel::class) {
                return self::allowsVirtualAgentHistory($user, $subject);
            }

            return Gate::forUser($user)->allows($subject instanceof Model ? 'view' : 'viewAny', $subject);
        });
    }

    /**
     * @param  VirtualAgentModel|class-string<VirtualAgentModel>  $agent  the agent, or its class once it is gone
     */
    private static function allowsVirtualAgentHistory(Authenticatable $user, VirtualAgentModel|string $agent): bool
    {
        if ($agent instanceof VirtualAgentModel && Gate::forUser($user)->allows($agent->owner_type === null ? 'view' : 'viewOwned', $agent)) {
            return true;
        }

        return app(Permissions::class)->allows($user, 'cortex.audit.view');
    }

    /**
     * The owner of the virtual agent an entry is about, as top-level context
     * keys of every such entry (its runs and its model changes, AC 20):
     * `owner_type` and `owner_id`, both null for an unowned agent. Entries
     * about anything else get neither.
     */
    private function registerAuditContext(): void
    {
        $this->app->make(AuditHooks::class)->context(static fn (object $event, ?Model $subject): array => $subject instanceof VirtualAgentModel
            ? ['owner_type' => $subject->owner_type, 'owner_id' => $subject->owner_id]
            : []);
    }

    /**
     * How Keen names Cortex's models in its entries: each override by what it
     * overrides, each version as `"{parent label} v{version}"`, and an owned
     * virtual agent as `"{slug} ({owner_type}:{owner_id})"` (an unowned one
     * keeps Keen's own naming, its name).
     */
    private function registerAuditLabels(): void
    {
        $this->app->make(AuditHooks::class)
            ->label(VirtualAgentModel::class, fn (VirtualAgentModel $agent): ?string => $agent->owner_type === null ? null : "{$agent->slug} ({$agent->owner_type}:{$agent->owner_id})")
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

        // Keen serves Cortex's history route and tool; Cortex decides who reads it.
        $this->registerHistoryRule();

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
