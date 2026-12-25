<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Component\AsEmailComponent;

/**
 * <OrderSummary :items="order.items" :discount="order.discount" currency="EUR" />
 *
 * The component counts the data itself: the e-mail passes the items only.
 */
#[AsEmailComponent(name: 'OrderSummary', template: 'components/order_summary.html.twig')]
final class OrderSummary
{
    /** @var list<array{name: string, quantity: int, price: float}> */
    public array $items = [];

    public float $discount = 0.0;

    public string $currency = 'EUR';

    public function getQuantity(): int
    {
        return \array_sum(\array_column($this->items, 'quantity'));
    }

    public function getTotal(): float
    {
        $subtotal = 0.0;
        foreach ($this->items as $item) {
            $subtotal += $item['quantity'] * $item['price'];
        }

        return \max(0.0, $subtotal - $this->discount);
    }
}
