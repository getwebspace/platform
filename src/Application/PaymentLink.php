<?php declare(strict_types=1);

namespace App\Application;

use App\Domain\Models\CatalogOrder;
use App\Domain\Plugin\AbstractPaymentPlugin;
use Psr\Container\ContainerInterface;

/**
 * The address where the customer pays an order, when its payment method belongs to a payment plugin
 */
class PaymentLink
{
    public static function for(ContainerInterface $container, CatalogOrder $order): ?string
    {
        if (($payment = $order->payment) && ($name = $payment->value('plugin', false)) !== false) {
            $plugin = $container->get('plugin')->get()->firstWhere(fn ($_, $key) => str_ends_with($key, $name));

            if ($plugin instanceof AbstractPaymentPlugin) {
                return $plugin->getRedirectURL($order) ?: null;
            }
        }

        return null;
    }
}
