<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Component\AsEmailComponent;

/**
 * <Price :amount="19.9" currency="USD" /> → <span class="price">19.90 USD</span>
 */
#[AsEmailComponent(name: 'Price', template: 'components/price.html.twig')]
final class Price
{
    /** A public property: the "currency" prop is written here, the template sees it as {{ currency }} */
    public string $currency = 'EUR';

    private float $amount = 0.0;

    /**
     * Called first, takes the props of its arguments: the place to check them.
     */
    public function mount(float|int|string $amount): void
    {
        if (!\is_numeric($amount)) {
            throw new \InvalidArgumentException(\sprintf('Price "%s" is not a number', $amount));
        }
        $this->amount = (float)$amount;
    }

    /**
     * {{ this.formatted }} in the template
     */
    public function getFormatted(): string
    {
        return \number_format($this->amount, 2, '.', ' ') . ' ' . $this->currency;
    }
}
