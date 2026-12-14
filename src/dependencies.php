<?php declare(strict_types=1);

use DI\ContainerBuilder;
use Illuminate\Support\Collection;
use Psr\Container\ContainerInterface;

return function (ContainerBuilder $containerBuilder): void {
    // app
    $containerBuilder->addDefinitions([
        \Slim\App::class => function (ContainerInterface $container) {
            \Slim\Factory\AppFactory::setContainer($container);

            return \Slim\Factory\AppFactory::create();
        },

        \Slim\Interfaces\RouteCollectorInterface::class => function (ContainerInterface $container) {
            return $container->get(\Slim\App::class)->getRouteCollector();
        },

        // auth manager
        \App\Application\Auth::class => function (ContainerInterface $container) {
            return new \App\Application\Auth($container);
        },

        // pubsub component
        \App\Application\PubSub::class => function (ContainerInterface $container) {
            return new \App\Application\PubSub($container);
        },
    ]);

    // laravel parts
    $containerBuilder->addDefinitions([
        // database
        \Illuminate\Database\Connection::class => function (ContainerInterface $c): \Illuminate\Database\Connection {
            $settings = $c->get('database');

            if ($_ENV['TEST'] ?? false) {
                $settings['url'] = '';
                $settings['database'] = VAR_DIR . '/database-test.sqlite';
            }

            // sqlite takes a single writer at a time and fails the query outright
            // with "database is locked" when another one holds it - wait instead
            $settings['options'][PDO::ATTR_TIMEOUT] = 15;

            $capsule = new Illuminate\Database\Capsule\Manager();
            $capsule->addConnection($settings);

            // make this Capsule instance available globally via static methods
            $capsule->setAsGlobal();

            // setup the Eloquent ORM
            $capsule->bootEloquent();

            return $capsule->getConnection();
        },

        // array cache
        \Illuminate\Cache\ArrayStore::class => function (ContainerInterface $c): \Illuminate\Cache\ArrayStore {
            return new \Illuminate\Cache\ArrayStore();
        },

        // file cache
        \Illuminate\Cache\FileStore::class => function (ContainerInterface $c): \Illuminate\Cache\FileStore {
            return new \Illuminate\Cache\FileStore(new \Illuminate\Filesystem\Filesystem(), CACHE_DIR);
        },
    ]);

    // tnt search
    $containerBuilder->addDefinitions([
        \TeamTNT\TNTSearch\TNTSearch::class => function (ContainerInterface $c) {
            $pdo = $c->get(\Illuminate\Database\Connection::class)->getPdo();

            $tnt = new \TeamTNT\TNTSearch\TNTSearch();
            $tnt->setDatabaseHandle($pdo);
            $tnt->loadConfig([
                'storage' => VAR_DIR . '/cache',
                'engine' => \TeamTNT\TNTSearch\Engines\SqliteEngine::class,
            ]);

            // the index is made over this connection, without it the engine looks for a driver in its config
            /** @var \TeamTNT\TNTSearch\Engines\SqliteEngine $engine */
            $engine = $tnt->engine;
            $engine->setDatabaseHandle($pdo);

            $tnt->fuzziness(true);
            $tnt->setFuzzyPrefixLength(2);
            $tnt->setFuzzyMaxExpansions(50);
            $tnt->setFuzzyDistance(2);

            return $tnt;
        },
    ]);

    // scheduler
    $containerBuilder->addDefinitions([
        'scheduler' => function (ContainerInterface $c) {
            return new class($c) {
                private ContainerInterface $container;

                private Collection $jobs;

                final public function __construct(ContainerInterface $container)
                {
                    $this->container = $container;
                    $this->jobs = collect();
                }

                /**
                 * Register job
                 *
                 * @param mixed       $schedule cron line
                 * @param null|string $key      name of the job, the class by default; several schedules of one class need keys
                 * @param bool        $catchUp  run once after a downtime if a run was missed (not before the first run ever)
                 */
                final public function register(\App\Domain\AbstractSchedule|string $job, $schedule = '* * * * *', ?string $key = null, bool $catchUp = false): bool
                {
                    $logger = $this->container->get(\Psr\Log\LoggerInterface::class);
                    $class_name = is_object($job) ? get_class($job) : $job;
                    $key ??= $class_name;

                    if (!\App\Domain\AbstractSchedule::isValid($schedule)) {
                        $logger->error('Schedule: wrong cron line, job not registered', ['job' => $key, 'schedule' => $schedule]);

                        return false;
                    }

                    if (!is_subclass_of($class_name, \App\Domain\AbstractSchedule::class)) {
                        $logger->error('Schedule: unknown job class, job not registered', ['job' => $key, 'class' => $class_name]);

                        return false;
                    }

                    if ($this->jobs->has($key)) {
                        return false;
                    }

                    // the object is made when the job runs, not on every request
                    $this->jobs[$key] = [
                        'schedule' => mb_trim($schedule),
                        'job' => $job,
                        'class' => $class_name,
                        'catch_up' => $catchUp,
                    ];

                    return true;
                }

                final public function make(array $scheduled): \App\Domain\AbstractSchedule
                {
                    return is_object($scheduled['job']) ? $scheduled['job'] : new $scheduled['job']($this->container);
                }

                final public function get(): Collection
                {
                    return $this->jobs;
                }
            };
        },
    ]);

    // plugins
    $containerBuilder->addDefinitions([
        'plugin' => function (ContainerInterface $c) {
            return new class($c) {
                private ContainerInterface $container;

                private Collection $plugins;

                final public function __construct(ContainerInterface $container)
                {
                    $this->container = $container;
                    $this->plugins = collect();
                }

                /**
                 * Register plugin
                 */
                final public function register(\App\Domain\AbstractPlugin|string $plugin): bool
                {
                    if (is_object($plugin)) {
                        $class_name = get_class($plugin);
                    } else {
                        $class_name = $plugin;
                        $plugin = new $plugin($this->container);
                    }

                    if (!$this->plugins->has($class_name)) {
                        $this->plugins[$class_name] = $plugin;

                        return true;
                    }

                    return false;
                }

                final public function get(): Collection
                {
                    return $this->plugins;
                }
            };
        },
    ]);

    // mcp: tools, prompts and resources
    $containerBuilder->addDefinitions([
        'mcp' => function (ContainerInterface $c) {
            return new class($c) {
                private ContainerInterface $container;

                /**
                 * @var array<string, \App\Domain\AbstractMcpTool|string>
                 */
                private array $tools = [];

                /**
                 * @var array<string, \App\Domain\AbstractMcpPrompt|string>
                 */
                private array $prompts = [];

                /**
                 * @var array<string, \App\Domain\AbstractMcpResource|string>
                 */
                private array $resources = [];

                /**
                 * Tools of the client mode (customers), never part of the list above
                 *
                 * @var array<string, \App\Domain\AbstractMcpTool|string>
                 */
                private array $client = [];

                final public function __construct(ContainerInterface $container)
                {
                    $this->container = $container;

                    // built-in tools
                    $this->register(\App\Domain\McpTools\CatalogCategoryListTool::class);
                    $this->register(\App\Domain\McpTools\CatalogProductSearchTool::class);
                    $this->register(\App\Domain\McpTools\CatalogProductGetTool::class);
                    $this->register(\App\Domain\McpTools\CatalogOrderGetTool::class);
                    $this->register(\App\Domain\McpTools\CatalogOrderListTool::class);
                    $this->register(\App\Domain\McpTools\SiteOverviewTool::class);
                    $this->register(\App\Domain\McpTools\ReferenceListTool::class);
                    $this->register(\App\Domain\McpTools\FormDataListTool::class);
                    $this->register(\App\Domain\McpTools\FormDataGetTool::class);
                    $this->register(\App\Domain\McpTools\CatalogOrderUpdateStatusTool::class);
                    $this->register(\App\Domain\McpTools\ReviewListTool::class);
                    $this->register(\App\Domain\McpTools\ReviewModerateTool::class);
                    $this->register(\App\Domain\McpTools\GuestBookListTool::class);
                    $this->register(\App\Domain\McpTools\GuestBookModerateTool::class);
                    $this->register(\App\Domain\McpTools\TaskListTool::class);
                    $this->register(\App\Domain\McpTools\TaskRetryTool::class);
                    $this->register(\App\Domain\McpTools\CatalogProductUpdateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogCategoryUpdateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogPriceBulkUpdateTool::class);
                    $this->register(\App\Domain\McpTools\PublicationListTool::class);
                    $this->register(\App\Domain\McpTools\PublicationGetTool::class);
                    $this->register(\App\Domain\McpTools\PublicationCreateTool::class);
                    $this->register(\App\Domain\McpTools\PublicationUpdateTool::class);
                    $this->register(\App\Domain\McpTools\PageListTool::class);
                    $this->register(\App\Domain\McpTools\PageGetTool::class);
                    $this->register(\App\Domain\McpTools\PageCreateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogOrderCreateTool::class);
                    $this->register(\App\Domain\McpTools\FormCreateTool::class);
                    $this->register(\App\Domain\McpTools\FormUpdateTool::class);
                    $this->register(\App\Domain\McpTools\TaskRunTool::class);
                    $this->register(\App\Domain\McpTools\PublicationCategoryCreateTool::class);
                    $this->register(\App\Domain\McpTools\PublicationCategoryUpdateTool::class);
                    $this->register(\App\Domain\McpTools\ReferenceCreateTool::class);
                    $this->register(\App\Domain\McpTools\ReferenceUpdateTool::class);
                    $this->register(\App\Domain\McpTools\GuestbookCreateTool::class);
                    $this->register(\App\Domain\McpTools\ReviewCreateTool::class);
                    $this->register(\App\Domain\McpTools\SubscriberCreateTool::class);
                    $this->register(\App\Domain\McpTools\UserCreateTool::class);
                    $this->register(\App\Domain\McpTools\UserGroupCreateTool::class);
                    $this->register(\App\Domain\McpTools\UserGroupUpdateTool::class);
                    $this->register(\App\Domain\McpTools\PageUpdateTool::class);
                    $this->register(\App\Domain\McpTools\UserListTool::class);
                    $this->register(\App\Domain\McpTools\UserGetTool::class);
                    $this->register(\App\Domain\McpTools\UserUpdateTool::class);
                    $this->register(\App\Domain\McpTools\UserGroupListTool::class);
                    $this->register(\App\Domain\McpTools\CatalogAttributeListTool::class);
                    $this->register(\App\Domain\McpTools\FileListTool::class);
                    $this->register(\App\Domain\McpTools\EntityFileListTool::class);
                    $this->register(\App\Domain\McpTools\EntityFileAttachTool::class);
                    $this->register(\App\Domain\McpTools\EntityFileArrangeTool::class);
                    $this->register(\App\Domain\McpTools\EntityFileDetachTool::class);
                    $this->register(\App\Domain\McpTools\SubscriberListTool::class);
                    $this->register(\App\Domain\McpTools\CatalogProductCreateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogCategoryCreateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogCategoryGetTool::class);
                    $this->register(\App\Domain\McpTools\CatalogAttributeCreateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogAttributeUpdateTool::class);
                    $this->register(\App\Domain\McpTools\CatalogOrderUpdateTool::class);
                    $this->register(\App\Domain\McpTools\PublicationCategoryListTool::class);
                    $this->register(\App\Domain\McpTools\CatalogSalesReportTool::class);
                    $this->register(\App\Domain\McpTools\CatalogTopProductsTool::class);
                    $this->register(\App\Domain\McpTools\CatalogStockReportTool::class);
                    $this->register(\App\Domain\McpTools\SeoAuditTool::class);
                    $this->register(\App\Domain\McpTools\LogsTailTool::class);
                    $this->register(\App\Domain\McpTools\SiteSearchTool::class);
                    $this->register(\App\Domain\McpTools\SiteReindexTool::class);
                    $this->register(\App\Domain\McpTools\FormListTool::class);
                    $this->register(\App\Domain\McpTools\SiteHealthTool::class);
                    $this->register(\App\Domain\McpTools\SettingsGetTool::class);
                    $this->register(\App\Domain\McpTools\ThemeFileListTool::class);
                    $this->register(\App\Domain\McpTools\ThemeFileReadTool::class);
                    $this->register(\App\Domain\McpTools\ThemeFileWriteTool::class);
                    $this->register(\App\Domain\McpTools\ThemeFileHistoryTool::class);
                    $this->register(\App\Domain\McpTools\ThemeFileRestoreTool::class);

                    // tools of the customers: the public catalog and their own
                    foreach (['CatalogCategoryListTool', 'CatalogProductSearchTool', 'CatalogProductGetTool', 'CatalogAttributeListTool',
                        'Client\ShopInfoTool', 'Client\OrderCreateTool', 'Client\OrderStatusTool',
                        'Client\MeGetTool', 'Client\MeUpdateTool', 'Client\MyOrderListTool', 'Client\MyOrderGetTool'] as $tool) {
                        $this->registerClientTool('\App\Domain\McpTools\\' . $tool);
                    }

                    // built-in prompts
                    foreach (['NewOrdersPrompt', 'ModerationPrompt', 'SiteReportPrompt', 'PriceChangePrompt', 'WritePublicationPrompt', 'FailedTasksPrompt', 'SeoCheckPrompt', 'SalesAnalysisPrompt', 'StockCheckPrompt', 'EditTemplatePrompt'] as $prompt) {
                        $this->registerPrompt('\App\Domain\McpPrompts\\' . $prompt);
                    }

                    // built-in resources
                    foreach (['SiteInfoResource', 'RulesResource', 'CategoriesResource', 'OrderStatusesResource'] as $resource) {
                        $this->registerResource('\App\Domain\McpResources\\' . $resource);
                    }
                }

                /**
                 * Register tool, instance is created on first use
                 */
                final public function register(\App\Domain\AbstractMcpTool|string $tool): bool
                {
                    return $this->add($this->tools, $tool::NAME, $tool);
                }

                final public function registerClientTool(\App\Domain\AbstractMcpTool|string $tool): bool
                {
                    return $this->add($this->client, $tool::NAME, $tool);
                }

                /**
                 * @return Collection<string, \App\Domain\AbstractMcpTool>
                 */
                final public function clientTools(): Collection
                {
                    return collect(array_keys($this->client))->mapWithKeys(fn ($name) => [$name => $this->make($this->client, $name)]);
                }

                final public function registerPrompt(\App\Domain\AbstractMcpPrompt|string $prompt): bool
                {
                    return $this->add($this->prompts, $prompt::NAME, $prompt);
                }

                final public function registerResource(\App\Domain\AbstractMcpResource|string $resource): bool
                {
                    return $this->add($this->resources, $resource::URI, $resource);
                }

                final public function has(string $name): bool
                {
                    return isset($this->tools[$name]);
                }

                final public function find(string $name): ?\App\Domain\AbstractMcpTool
                {
                    return $this->make($this->tools, $name);
                }

                final public function findPrompt(string $name): ?\App\Domain\AbstractMcpPrompt
                {
                    return $this->make($this->prompts, $name);
                }

                final public function findResource(string $uri): ?\App\Domain\AbstractMcpResource
                {
                    return $this->make($this->resources, $uri);
                }

                /**
                 * @return Collection<string, \App\Domain\AbstractMcpTool>
                 */
                final public function get(): Collection
                {
                    return collect(array_keys($this->tools))->mapWithKeys(fn ($name) => [$name => $this->find($name)]);
                }

                /**
                 * @return Collection<string, \App\Domain\AbstractMcpPrompt>
                 */
                final public function prompts(): Collection
                {
                    return collect(array_keys($this->prompts))->mapWithKeys(fn ($name) => [$name => $this->findPrompt($name)]);
                }

                /**
                 * @return Collection<string, \App\Domain\AbstractMcpResource>
                 */
                final public function resources(): Collection
                {
                    return collect(array_keys($this->resources))->mapWithKeys(fn ($uri) => [$uri => $this->findResource($uri)]);
                }

                private function add(array &$list, string $key, object|string $item): bool
                {
                    if (isset($list[$key])) {
                        return false;
                    }

                    $list[$key] = $item;

                    return true;
                }

                private function make(array &$list, string $key): ?object
                {
                    if (!isset($list[$key])) {
                        return null;
                    }
                    if (is_string($list[$key])) {
                        $list[$key] = new $list[$key]($this->container);
                    }

                    return $list[$key];
                }
            };
        },
    ]);

    // view twig file render
    $containerBuilder->addDefinitions([
        'view' => function (ContainerInterface $c) {
            $settings = array_merge(
                ['template_path' => VIEW_DIR],
                $c->get('twig'),
                ['displayErrorDetails' => $c->get('settings')['displayErrorDetails']]
            );

            $view = \Slim\Views\Twig::create($settings['template_path'], [
                'debug' => $settings['displayErrorDetails'],
                'cache' => $settings['displayErrorDetails'] ? false : $settings['caches_path'],
                'auto_reload' => $settings['displayErrorDetails'],
            ]);

            $view->addExtension(new \App\Application\TwigExtension($c));
            $view->addExtension(new \Twig\Extra\Intl\IntlExtension());
            $view->addExtension(new \Twig\Extra\String\StringExtension());
            $view->addExtension(new \Twig\Extension\StringLoaderExtension());

            // if debug
            if ($settings['displayErrorDetails']) {
                $view->addExtension(new \Twig\Extension\ProfilerExtension(new \Twig\Profiler\Profile()));
                $view->addExtension(new \Twig\Extension\DebugExtension());
            }

            return $view;
        },
    ]);

    // monolog
    $containerBuilder->addDefinitions([
        \Psr\Log\LoggerInterface::class => function (ContainerInterface $c) {
            $settings = $c->get('logger');

            $logger = new \Monolog\Logger($settings['name']);
            // cron (root) and php-fpm (www-data) write to the same file, whoever creates it
            $rotatingHandler = new \Monolog\Handler\RotatingFileHandler($settings['path'], 5, $settings['level'], true, 0o666);

            $dateFormat = 'Y-m-d H:i:s';
            $outputFormat = "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n";
            $formatter = new \Monolog\Formatter\LineFormatter($outputFormat, $dateFormat);

            $rotatingHandler->setFormatter($formatter);

            $logger->pushHandler($rotatingHandler);

            return $logger;
        },
    ]);
};
