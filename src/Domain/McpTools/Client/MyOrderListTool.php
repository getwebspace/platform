<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Domain\AbstractMcpClientTool;
use App\Domain\Models\CatalogOrder;

class MyOrderListTool extends AbstractMcpClientTool
{
    use DescribesOwnOrders;

    public const NAME = 'my_order_list';
    public const TITLE = 'My orders';
    public const DESCRIPTION = 'Orders of the signed in person, newest first.';
    public const SIGNED_IN = true;

    public function getInputSchema(): array
    {
        return ['type' => 'object', 'properties' => $this->paginationSchema()];
    }

    public function execute(array $args = []): mixed
    {
        $user = $this->customer();

        return $this->paginate(
            $args,
            fn (int $limit, int $offset) => CatalogOrder::query()->with('products')->where('user_uuid', $user->uuid)->orderByDesc('date')->limit($limit)->offset($offset)->get(),
            fn (CatalogOrder $order) => $this->orderCard($order)
        );
    }
}
