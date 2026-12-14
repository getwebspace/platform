<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Application\PaymentLink;
use App\Domain\Models\CatalogOrder;

/**
 * An order as its customer sees it: no staff fields, no notes of the shop
 */
trait DescribesOwnOrders
{
    protected function orderCard(CatalogOrder $order): array
    {
        $home = mb_rtrim((string) $this->parameter('common_homepage', ''), '/');
        $full = fn (?string $url): ?string => $url === null || str_contains($url, '://') ? $url : $home . '/' . mb_ltrim($url, '/');

        return [
            'uuid' => (string) $order->uuid,
            'serial' => $order->serial,
            'date' => $order->date?->format('Y-m-d H:i'),
            'status' => $order->status?->title,
            'payment' => $order->payment?->title,
            'total' => round($order->totalSum(), 2),
            'items' => $order->products->map(fn ($product) => [
                'title' => $product->title,
                'count' => $product->totalCount(),
                'sum' => round($product->totalSum(), 2),
            ])->values()->all(),
            // the customer opens it in a browser: pays on the side of the payment system and comes back to the site
            'payment_url' => $full(PaymentLink::for($this->container, $order)),
            'order_url' => $full('/cart/done/' . $order->uuid),
        ];
    }
}
