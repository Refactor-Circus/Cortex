<?php

declare(strict_types=1);

namespace RefactorCircus\Cortex\Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiServiceProvider;
use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Cortex\CortexServiceProvider;
use RefactorCircus\Keen\KeenServiceProvider;
use ReflectionClass;
use RuntimeException;
use Workbench\App\Models\Organization;
use Workbench\App\Models\User;
use Workbench\App\Policies\OrganizationPolicy;
use Workbench\App\Policies\UserPolicy;

abstract class TestCase extends Orchestra
{
    /**
     * The RSA key pair Passport signs and checks access tokens with, made
     * once per process (`passport:keys` writes one to storage/).
     *
     * @var array{private: string, public: string}|null
     */
    private static ?array $passportKeys = null;

    /**
     * Whether the Gate grants signed-in users every `cortex.*` ability, as a
     * host without a role store that trusts them all.
     */
    public static bool $hostGrantsCortexAbilities = true;

    protected function setUp(): void
    {
        parent::setUp();

        // No test reaches a real LLM provider or any other host: an
        // unfaked HTTP request throws.
        Http::preventStrayRequests();

        // The host's own owner policies, which the bundled
        // RedirectDomainPolicy asks `update` of for owned domains.
        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        // A host without a role store, granting every signed-in user every
        // Cortex ability on its Gate. Tests of who may do what install
        // Keystone's FakePermissions instead, which never asks the Gate.
        Gate::before(fn (Authenticatable $user, string $ability): ?bool => self::$hostGrantsCortexAbilities && str_starts_with($ability, 'cortex.') ? true : null);
    }

    protected function tearDown(): void
    {
        OrganizationPolicy::$deniesUpdate = false;
        UserPolicy::$deniesUpdate = false;
        self::$hostGrantsCortexAbilities = true;

        // The suite's in-memory database goes with its connection, so
        // Testbench's teardown rollback only re-runs every down(). The owner
        // migration's refuses while two owners share a slug (AC 1), which
        // many tests leave behind on purpose; OwnerMigrationTest runs down()
        // itself.
        if ($this->usesSqliteInMemoryDatabaseConnection()) {
            $this->cachedTestMigratorProcessors = [];
        }

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            McpServiceProvider::class,
            PassportServiceProvider::class,
            // Cortex requires Keen, which records its actions and serves its history.
            KeenServiceProvider::class,
            CortexServiceProvider::class,
        ];
    }

    /**
     * Sign the user in as a host's client is: to the API's `api` guard
     * (`auth:api`, Passport's), which the routes authenticate with, besides
     * the default guard the Gate and MCP tools read. A named guard signs in
     * to that guard alone.
     *
     * @param  string|null  $guard
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        parent::be($user, $guard);

        if ($guard === null) {
            $this->app?->make(AuthFactory::class)->guard('api')->setUser($user);
        }

        return $this;
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        // Passport's install: the routes' `auth:api` guard on the `passport`
        // driver, and the keys `passport:keys` would write.
        $keys = self::passportKeys();

        $app['config']->set('auth.guards.api', ['driver' => 'passport', 'provider' => 'users']);
        $app['config']->set('passport.private_key', $keys['private']);
        $app['config']->set('passport.public_key', $keys['public']);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('cache.default', 'array');

        // Pin the publication cache to the per-test array store — the
        // availability probe would otherwise find a running local Redis and
        // leak cached publications across tests.
        $app['config']->set('cortex.cache.store', 'array');

        // Cortex pulls every suite package's MCP server, Keen's too. The
        // registry tests count Cortex's own fixtures, so leave Keen's out;
        // tests/Feature/Integration covers the pull with fixture packages.
        $app['config']->set('keen.cortex.enabled', false);
    }

    protected function defineDatabaseMigrations(): void
    {
        // The users table, for the workbench User that owns redirect domains.
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
        $this->loadMigrationsFrom(dirname(__DIR__).'/workbench/database/migrations');

        // Keen's audit tables, from wherever Composer installed it.
        $this->loadMigrationsFrom(dirname((string) (new ReflectionClass(KeenServiceProvider::class))->getFileName(), 2).'/database/migrations');
    }

    /**
     * @return array{private: string, public: string}
     */
    private static function passportKeys(): array
    {
        if (self::$passportKeys !== null) {
            return self::$passportKeys;
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = $key === false ? false : openssl_pkey_get_details($key);

        if ($key === false || $details === false || ! openssl_pkey_export($key, $private) || ! is_string($private) || ! is_string($details['key'] ?? null)) {
            throw new RuntimeException('Could not make an RSA key pair for Passport: '.openssl_error_string());
        }

        return self::$passportKeys = ['private' => $private, 'public' => $details['key']];
    }
}
