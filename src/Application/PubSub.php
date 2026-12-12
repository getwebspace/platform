<?php declare(strict_types=1);

namespace App\Application;

use App\Domain\Service\Catalog\OrderService;
use App\Domain\Traits\HasParameters;
use App\Domain\Traits\HasRenderer;
use Illuminate\Cache\ArrayStore as ArrayCache;
use Illuminate\Cache\FileStore as FileCache;
use Psr\Container\ContainerInterface;

class PubSub
{
    use HasParameters;
    use HasRenderer;

    protected ContainerInterface $container;

    protected ArrayCache $arrayCache;

    protected FileCache $fileCache;

    protected array $subscribers = [];

    /**
     * While true no subscriber is called: a rolled back change must not notify anyone
     */
    private bool $muted = false;

    final public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->renderer = $container->get('view');
        $this->arrayCache = $container->get(ArrayCache::class);
        $this->fileCache = $container->get(FileCache::class);

        // todo come up with a new place for it
        // ----------------------------------------------------

        // reindex search
        $this->subscribe(
            [
                'api:page:create',
                'api:page:edit',
                'api:page:delete',
                'api:publication:create',
                'api:publication:edit',
                'api:publication:delete',
                'api:catalog:product:create',
                'api:catalog:product:edit',
                'api:catalog:product:delete',
                'cup:page:create',
                'cup:page:edit',
                'cup:page:delete',
                'cup:publication:create',
                'cup:publication:edit',
                'cup:publication:delete',
                'cup:catalog:product:create',
                'cup:catalog:product:edit',
                'cup:catalog:product:delete',
                'cup:catalog:category:create',
                'cup:catalog:category:edit',
                'cup:catalog:category:delete',
                'cup:publication:category:create',
                'cup:publication:category:edit',
                'cup:publication:category:delete',
                'task:catalog:import',
            ],
            function ($data, $container): void {
                $task = new \App\Domain\Tasks\SearchIndexTask($container);
                $task->execute();

                // run worker
                \App\Domain\AbstractTask::worker($task);
            }
        );

        // send mail when order created
        $this->subscribe(
            [
                'api:catalog:order:create',
                'common:catalog:order:create',
                'cup:catalog:order:create',
            ],
            function ($order, $container): void {
                $isNeedRunWorker = false;

                // mail to administrator: the shop address and, when a group is chosen,
                // every working user of that group who has an e-mail
                if (
                    ($this->parameter('catalog_mail_admin', 'off') === 'on')
                    && ($tpl = $this->parameter('catalog_mail_admin_template', '')) !== ''
                ) {
                    $emails = [];
                    if (($email = $this->parameter('mail_from', '')) !== '') {
                        $emails[] = $email;
                    }
                    if (($group = $this->parameter('catalog_mail_admin_group', '')) !== '') {
                        $users = $container->get(\App\Domain\Service\User\UserService::class)->read([
                            'group_uuid' => $group,
                            'status' => \App\Domain\Casts\User\Status::WORK,
                        ]);
                        foreach ($users as $user) {
                            if (!blank($user->email)) {
                                $emails[] = $user->email;
                            }
                        }
                    }

                    if ($emails) {
                        $body = $this->render($tpl, ['order' => $order]);
                        foreach (array_values(array_unique(array_map('mb_strtolower', $emails))) as $email) {
                            $task = new \App\Domain\Tasks\SendMailTask($container);
                            $task->execute([
                                'to' => $email,
                                'template' => $body,
                                'isHtml' => true,
                            ]);
                            $isNeedRunWorker = $task;
                        }
                    }
                }

                // mail to client
                if (
                    ($this->parameter('catalog_mail_client', 'off') === 'on')
                    && !blank($order->email)
                    && ($tpl = $this->parameter('catalog_mail_client_template', '')) !== ''
                ) {
                    // add task send client mail
                    $task = new \App\Domain\Tasks\SendMailTask($container);
                    $task->execute([
                        'to' => $order->email,
                        'template' => $this->render($tpl, ['order' => $order]),
                        'isHtml' => true,
                    ]);
                    $isNeedRunWorker = $task;
                }

                // run worker
                if ($isNeedRunWorker) {
                    \App\Domain\AbstractTask::worker($isNeedRunWorker);
                }
            }
        );

        // send mail when user registered
        $this->subscribe(
            [
                'auth:user:register',
            ],
            function ($user, $container): void {
                // an unconfirmed account gets the confirmation letter instead,
                // the welcome one follows once the address is proven
                if ($user->status === \App\Domain\Casts\User\Status::CONFIRMATION) {
                    return;
                }

                $this->sendUserMail(
                    $container,
                    $user,
                    'user_register_mail',
                    'user_register_mail_template',
                    ['user' => $user]
                );
            }
        );

        // send the confirmation link for a freshly registered address
        $this->subscribe('common:user:confirmation', function ($data, $container): void {
            $this->sendUserMail(
                $container,
                $data['user'],
                'user_confirmation_mail',
                'user_confirmation_mail_template',
                [
                    'user' => $data['user'],
                    'link' => $this->parameter('common_homepage', '') . '/user/confirm?token=' . $data['token'],
                ]
            );
        });

        // address confirmed, now the welcome letter makes sense
        $this->subscribe('common:user:confirmed', function ($user, $container): void {
            $this->sendUserMail(
                $container,
                $user,
                'user_register_mail',
                'user_register_mail_template',
                ['user' => $user]
            );
        });

        // send recovery link when user asked to reset the password
        $this->subscribe('common:user:recovery', function ($data, $container): void {
            $this->sendUserMail(
                $container,
                $data['user'],
                'user_recovery_mail',
                'user_recovery_mail_template',
                [
                    'user' => $data['user'],
                    'link' => $this->parameter('common_homepage', '') . '/user/recovery?token=' . $data['token'],
                ]
            );
        });

        // let the owner know the password actually changed
        $this->subscribe('common:user:recovery-done', function ($user, $container): void {
            $this->sendUserMail(
                $container,
                $user,
                'user_recovery_done_mail',
                'user_recovery_done_mail_template',
                ['user' => $user]
            );
        });

        // automatic update order status after payment via plugin
        $this->subscribe('plugin:order:payment', function ($order, $container): void {
            if (($status_uuid = $this->parameter('catalog_order_status_payed', '')) !== '') {
                $container->get(OrderService::class)->update($order, ['status_uuid' => $status_uuid]);
            }
        });

        // ----------------------------------------------------
    }

    /**
     * Queue a letter to a user, when the letter is switched on and has a template
     */
    protected function sendUserMail(ContainerInterface $container, mixed $user, string $toggle, string $template, array $data = []): void
    {
        if (
            $user === null
            || blank($user->email)
            || $this->parameter($toggle, 'off') !== 'on'
            || ($tpl = $this->parameter($template, '')) === ''
        ) {
            return;
        }

        $task = new \App\Domain\Tasks\SendMailTask($container);
        $task->execute([
            'to' => $user->email,
            'template' => $this->render($tpl, $data),
            'isHtml' => true,
        ]);

        \App\Domain\AbstractTask::worker($task);
    }

    /**
     * Publish a data to a channel
     */
    public function publish(string $channel, mixed $data = []): void
    {
        if ($this->muted) {
            return;
        }

        foreach (static::getSubscribersForChannel($channel) as $handler) {
            call_user_func($handler, $data, $this->container);
        }
    }

    /**
     * Run a callback with the events turned off
     */
    public function silently(callable $callback): mixed
    {
        $before = $this->muted;
        $this->muted = true;

        try {
            return $callback();
        } finally {
            $this->muted = $before;
        }
    }

    /**
     * Subscribe a handler to a channel
     */
    public function subscribe(array|string $channels, array|callable $handler): self
    {
        foreach ((array) $channels as $channel) {
            if (!isset($this->subscribers[$channel])) {
                $this->subscribers[$channel] = [];
            }
            $this->subscribers[$channel][] = $handler;
        }

        return $this;
    }

    /**
     * Return all subscribers on the given channel.
     */
    protected function getSubscribersForChannel(string $channel): array
    {
        $subscribers = [];

        foreach ($this->subscribers as $key => $handlers) {
            if ($channel === $key) {
                $subscribers = array_merge($subscribers, $handlers);
            }
        }

        return $subscribers;
    }
}
