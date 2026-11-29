<?php declare(strict_types=1);

namespace App\Application;

use App\Domain\Models\CatalogOrder;
use App\Domain\Models\CatalogOrderHistory;

/**
 * The history of an order: what a save in the panel changed and who made it
 */
class OrderHistory
{
    /**
     * What is compared: the fields of the order the manager edits
     *
     * @return array<string, string>
     */
    public static function snapshot(CatalogOrder $order): array
    {
        $delivery = (array) ($order->delivery ?? []);

        return [
            'status_uuid' => (string) $order->status_uuid,
            'payment_uuid' => (string) $order->payment_uuid,
            'user_uuid' => (string) $order->user_uuid,
            'phone' => (string) $order->phone,
            'email' => (string) $order->email,
            'delivery.client' => (string) ($delivery['client'] ?? ''),
            'delivery.address' => (string) ($delivery['address'] ?? ''),
            'shipping' => $order->shipping instanceof \DateTimeInterface ? $order->shipping->format('Y-m-d H:i') : (string) $order->shipping,
            'comment' => (string) $order->comment,
            'external_id' => (string) $order->external_id,
            'total' => number_format((float) $order->totalSum(), 2, '.', ''),
        ];
    }

    /**
     * Writes a row when something changed (always for a new order); `$before` is the snapshot taken before the save
     */
    public static function record(CatalogOrder $order, ?array $before, ?string $userUuid, string $event = 'update'): void
    {
        $after = self::snapshot($order);
        $changes = [];

        foreach ($before === null ? [] : $after as $field => $value) {
            if (($before[$field] ?? '') !== $value) {
                $changes[$field] = [$before[$field] ?? '', $value];
            }
        }

        if ($before !== null && !$changes) {
            return;
        }

        CatalogOrderHistory::create([
            'order_uuid' => $order->uuid,
            'user_uuid' => $userUuid,
            'event' => $event,
            'changes' => $changes,
        ]);
    }

    public static function userUuid(\Psr\Http\Message\ServerRequestInterface $request): ?string
    {
        $user = $request->getAttribute('user', false);

        return $user ? (string) $user->uuid : null;
    }
}
