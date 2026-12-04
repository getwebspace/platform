<?php declare(strict_types=1);

namespace tests;

use Phinx\Console\PhinxApplication;
use Psr\Container\ContainerInterface;
use Slim\App;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    private static App $app;

    private static ContainerInterface $container;

    /**
     * @return App
     */
    public static function setUpBeforeClass(): void
    {
        $_ENV['TEST'] = 1; // in test always true (!)

        require SRC_DIR . '/bootstrap.php';

        /**
         * from bootstrap
         *
         * @var \Slim\App $app
         */
        static::$app = $app;
        static::$container = static::$app->getContainer();

        static::ensureSecretKeys();
        static::ensureWritableDatabase();
    }

    /**
     * phpunit (and phinx inside setUp) usually runs as root via `docker exec`,
     * while the API tests are answered by php-fpm as www-data. A database file
     * created here as 0644 then fails every write from the app with "attempt to
     * write a readonly database" - so make sure www-data can write it too
     */
    private static function ensureWritableDatabase(): void
    {
        $file = VAR_DIR . '/database-test.sqlite';

        if (!file_exists($file)) {
            touch($file);
        }

        @chmod($file, 0o666);
    }

    /**
     * The API-key and password-recovery/confirmation flows sign a JWT, which
     * needs a real key pair - normally created on first visit to /cup/system,
     * here generated once so tests don't depend on that page having run
     */
    private static function ensureSecretKeys(): void
    {
        $private = VAR_DIR . '/private.secret.key';
        $public = VAR_DIR . '/public.secret.key';

        if (file_exists($private) && file_exists($public)) {
            return;
        }

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export_to_file($key, $private);
        file_put_contents($public, openssl_pkey_get_details($key)['key']);
    }

    /**
     * Migrating the schema from nothing takes most of the time of a small test,
     * so it is done once per run: the migrated, empty database is kept as a
     * template and every test starts from a copy of it
     */
    private static bool $templateReady = false;

    public function setUp(): void
    {
        // the parameters and everything else read once live in this cache for the whole process,
        // a request is a fresh process, a test is not
        static::$container->get(\Illuminate\Cache\ArrayStore::class)->flush();

        // the spam guard counts the posts of a client per hour in the file cache, shared with php-fpm:
        // without this a test run would be taken for a flood after a few dozen posts
        static::$container->get(\Illuminate\Cache\FileStore::class)->flush();

        $file = VAR_DIR . '/database-test.sqlite';
        $template = VAR_DIR . '/database-test.template.sqlite';

        if (self::$templateReady && is_file($template)) {
            // drop the open handle, the next query reconnects to the restored file
            static::$container->get(\Illuminate\Database\Connection::class)->disconnect();

            foreach (['-journal', '-wal', '-shm'] as $suffix) {
                @unlink($file . $suffix);
            }

            copy($template, $file);
            @chmod($file, 0o666);

            return;
        }

        /*
         * the first test of a run: use an empty database,
         * delete the scheme and create it again
         */
        $phinxApp = new PhinxApplication();
        $phinxApp->setAutoExit(false);
        $phinxApp->setCatchExceptions(false);

        foreach (['rollback -t 0 -f', 'migrate'] as $command) {
            /*
             * phinx stays quiet while everything is fine,
             * but its output is needed to explain a failure
             */
            $output = new BufferedOutput();

            try {
                $code = $phinxApp->run(new StringInput($command), $output);
            } catch (\Throwable $e) {
                throw new \RuntimeException("phinx '{$command}' failed: {$e->getMessage()}\n{$output->fetch()}", 0, $e);
            }

            if ($code !== 0) {
                throw new \RuntimeException("phinx '{$command}' failed with exit code {$code}\n{$output->fetch()}");
            }
        }

        static::$container->get(\Illuminate\Database\Connection::class)->disconnect();
        copy($file, $template);
        @chmod($template, 0o666);
        self::$templateReady = true;
    }

    /**
     * Every route of the application as [name, pattern, methods]
     *
     * The routes are registered by public/index.php, the test container does not have them,
     * so they are collected into an application of their own. The publication routes depend
     * on the categories in the database, call this inside a test
     *
     * @return array<int, array{name: string, pattern: string, methods: string[]}>
     */
    protected function allRoutes(): array
    {
        static $routes;

        if ($routes === null) {
            $factory = new \Slim\Psr7\Factory\ResponseFactory();
            $resolver = new \Slim\CallableResolver(static::$container);
            $collector = new \Slim\Routing\RouteCollector($factory, $resolver, static::$container);
            $app = new \Slim\App($factory, static::$container, $resolver, $collector);

            (require SRC_DIR . '/routes.php')($app, static::$container);

            $routes = [];
            foreach ($collector->getRoutes() as $route) {
                $routes[] = [
                    'name' => (string) $route->getName(),
                    'pattern' => $route->getPattern(),
                    'methods' => $route->getMethods(),
                ];
            }
        }

        return $routes;
    }

    protected function getService($class): mixed
    {
        return static::$container->get($class);
    }

    /**
     * @return \Faker\Generator
     */
    protected function getFaker()
    {
        static $faker;

        if (!$faker) {
            $faker = \Faker\Factory::create();
        }

        return $faker;
    }

    /**
     * Issues a bearer token the same way the API key admin screen does -
     * full access unless a narrower scope is asked for
     */
    protected function createApiKeyToken(array $scopes = [], bool $fullAccess = true): string
    {
        /** @var \App\Domain\Service\ApiKey\ApiKeyService $service */
        $service = $this->getService(\App\Domain\Service\ApiKey\ApiKeyService::class);

        $apiKey = $service->create([
            'title' => 'test key',
            'scopes' => $scopes,
            'is_full_access' => $fullAccess,
        ]);

        return $service->issueToken($apiKey);
    }

    protected function createRequest(): \GuzzleHttp\Client
    {
        static $client;

        if (!$client) {
            $client = new \GuzzleHttp\Client([
                'base_uri' => 'http://127.0.0.1:80',
                'http_errors' => false,
                // 'debug' => true,
            ]);
        }

        return $client;
    }
}
