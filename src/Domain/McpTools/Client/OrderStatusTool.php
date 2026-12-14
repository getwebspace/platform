<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Domain\AbstractMcpClientTool;
use App\Domain\Models\CatalogOrder;

class OrderStatusTool extends AbstractMcpClientTool
{
    use DescribesOwnOrders;

    public const NAME = 'order_status';
    public const TITLE = 'State of an order';
    public const DESCRIPTION = 'State and payment link of an order by its uuid (from order_create). Works for a guest too; contacts are not shown.';

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string']], 'required' => ['uuid']];
    }

    public function execute(array $args = []): mixed
    {
        $uuid = $this->textArgument($args, 'uuid');
        // the uuid is the secret of the order, as in the address of its page on the site
        $order = \Ramsey\Uuid\Uuid::isValid($uuid) ? CatalogOrder::query()->with('products')->where('uuid', $uuid)->first() : null;

        if ($order === null) {
            throw new \InvalidArgumentException('Order not found');
        }

        return $this->orderCard($order);
    }
}
