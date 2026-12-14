<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Domain\AbstractMcpClientTool;
use App\Domain\Models\CatalogOrder;

class MyOrderGetTool extends AbstractMcpClientTool
{
    use DescribesOwnOrders;

    public const NAME = 'my_order_get';
    public const TITLE = 'My order';
    public const DESCRIPTION = 'One order of the signed in person by uuid or number.';
    public const SIGNED_IN = true;

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => ['uuid' => ['type' => 'string'], 'serial' => ['type' => 'string']]];
    }

    public function execute(array $args = []): mixed
    {
        $user = $this->customer();
        $uuid = $this->textArgument($args, 'uuid');
        $serial = $this->textArgument($args, 'serial');

        if ($uuid === '' && $serial === '') {
            throw new \InvalidArgumentException('Pass uuid or serial');
        }

        $order = CatalogOrder::query()->with('products')
            ->where('user_uuid', $user->uuid)
            ->where($uuid !== '' ? 'uuid' : 'serial', $uuid !== '' ? $uuid : $serial)
            ->first();

        if ($order === null) {
            throw new \InvalidArgumentException('Order not found');
        }

        return $this->orderCard($order);
    }
}
