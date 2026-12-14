<?php declare(strict_types=1);

namespace App\Domain\McpTools\Client;

use App\Domain\AbstractMcpClientTool;
use App\Domain\Casts\Reference\Type as ReferenceType;
use App\Domain\Models\Reference;

class ShopInfoTool extends AbstractMcpClientTool
{
    public const NAME = 'shop_info';
    public const TITLE = 'About the shop';
    public const DESCRIPTION = 'The shop: name, address, payment methods to choose from when placing an order.';

    public function execute(array $args = []): mixed
    {
        return [
            'title' => $this->parameter('common_title', ''),
            'description' => $this->parameter('common_description', ''),
            'url' => $this->parameter('common_homepage', ''),
            'payment_methods' => Reference::query()->where('type', ReferenceType::PAYMENT)->where('status', true)->orderBy('order')->pluck('title')->all(),
            'signed_in' => $this->user !== null,
        ];
    }
}
