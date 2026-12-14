<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Application\PubSub;
use App\Domain\AbstractMcpClientTool;
use App\Domain\Casts\Reference\Type as ReferenceType;
use App\Domain\Models\Reference;
use App\Domain\Service\Catalog\OrderService;
use Illuminate\Cache\FileStore;

class OrderCreateTool extends AbstractMcpClientTool
{
    use DescribesOwnOrders;

    public const NAME = 'order_create';
    public const TITLE = 'Place an order';
    public const DESCRIPTION = 'Places an order of the person you act for. Prices are the shop prices. A guest must give a phone or an e-mail. Show the person the items, the total (use dry_run=true) and the contacts and get their confirmation first. '
        . 'When "payment_url" comes back, give it to the person: they pay in their browser and return to the site.';
    public const READ_ONLY = false;

    /**
     * Orders one address may place in an hour
     */
    private const PER_HOUR = 10;

    public function getInputSchema(): array
    {
        $string = ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => [
                'items' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 50,
                    'items' => [
                        'type' => 'object',
                        'properties' => ['product_uuid' => $string, 'count' => ['type' => 'number']],
                        'required' => ['product_uuid', 'count'],
                    ],
                ],
                'client' => $string + ['description' => 'Name of the customer'],
                'phone' => $string,
                'email' => $string,
                'address' => $string + ['description' => 'Delivery address'],
                'comment' => $string,
                'payment' => $string + ['description' => 'Payment method, see shop_info'],
            ],
            'required' => ['items'],
        ];
    }

    public function execute(array $args = []): mixed
    {
        $items = $args['items'] ?? null;

        if (!is_array($items) || !$items || count($items) > 50) {
            throw new \InvalidArgumentException('Field items must hold from 1 to 50 products');
        }

        $products = [];

        foreach ($items as $item) {
            $uuid = is_array($item) ? ($item['product_uuid'] ?? null) : null;
            $count = is_array($item) ? ($item['count'] ?? null) : null;

            if (!is_string($uuid) || !\Ramsey\Uuid\Uuid::isValid($uuid) || !is_numeric($count) || $count <= 0 || $count > 10000 || isset($products[$uuid])) {
                throw new \InvalidArgumentException('Every item needs its own product_uuid and a count more than 0');
            }

            // only the count is taken: the price type and the price are never the caller's
            $products[$uuid] = ['count' => (float) $count];
        }

        $phone = $this->textArgument($args, 'phone') ?: (string) ($this->user->phone ?? '');
        $email = $this->textArgument($args, 'email') ?: (string) ($this->user->email ?? '');

        if ($phone === '' && $email === '') {
            throw new \InvalidArgumentException('Pass phone or email of the customer');
        }

        $payment = null;

        if (($title = $this->textArgument($args, 'payment')) !== '') {
            $methods = Reference::query()->where('type', ReferenceType::PAYMENT)->where('status', true)->get();
            $payment = $methods->first(fn (Reference $item) => mb_strtolower($item->title) === mb_strtolower($title));

            if ($payment === null) {
                throw new \InvalidArgumentException('Unknown payment method, allowed: ' . $methods->pluck('title')->implode(', '));
            }
        }

        /** @var OrderService $orderService */
        $orderService = $this->container->get(OrderService::class);
        $clean = $orderService->sanitizeCartProducts($products);

        if (count($clean) !== count($products)) {
            throw new \InvalidArgumentException('Some products are not on sale: check them with catalog_product_get');
        }
        if (($limit = (int) $this->parameter('catalog_order_limit', 0)) > 0 && $orderService->countShippingOn(datetime('now')->format(\App\Domain\References\Date::DATE)) >= $limit) {
            throw new \DomainException('The shop takes no more orders for today');
        }

        /** @var FileStore $cache */
        $cache = $this->container->get(FileStore::class);
        $key = 'mcp-orders-' . sha1($this->ip);
        $done = (int) $cache->get($key);

        if ($done >= self::PER_HOUR) {
            throw new \DomainException('Too many orders from this address, try in an hour');
        }

        $cache->put($key, $done + 1, 3600);

        $order = $orderService->create([
            'phone' => $phone,
            'email' => $email,
            'comment' => mb_substr($this->textArgument($args, 'comment'), 0, 2000),
            'delivery' => array_filter([
                'client' => $this->textArgument($args, 'client') ?: (string) ($this->user?->name('full') ?? ''),
                'address' => $this->textArgument($args, 'address') ?: (string) ($this->user->address ?? ''),
            ]),
            'shipping' => 'now',
            'payment_uuid' => $payment?->uuid,
            'user_uuid' => $this->user?->uuid,
            'system' => 'mcp',
            'products' => $clean,
        ]);

        // the same event as of the cart of the site: the shop and the customer get their letters
        $this->container->get(PubSub::class)->publish('common:catalog:order:create', $order);
        $this->logger->notice('Order placed by a customer via MCP', ['order' => (string) $order->uuid]);

        return $this->orderCard($order->load('products'));
    }
}
