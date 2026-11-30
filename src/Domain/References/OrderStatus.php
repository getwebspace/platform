<?php declare(strict_types=1);

namespace App\Domain\References;

class OrderStatus
{
    // stages of the sales funnel (analytics): a new order, in work, completed, canceled
    public const KIND_NEW = 'new';
    public const KIND_ACTIVE = 'active';
    public const KIND_DONE = 'done';
    // an order in such a status does not count (statistics of "bought together", ...)
    public const KIND_CANCELED = 'canceled';

    public const KIND = [
        self::KIND_NEW,
        self::KIND_ACTIVE,
        self::KIND_DONE,
        self::KIND_CANCELED,
    ];
}
