<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

/**
 * The e-mail itself is a class too: the data in the constructor, the logic in methods.
 * In the template: {{ customerName }}, {{ items }}, {{ this.subject }}.
 */
#[AsEmail(template: 'emails/order.html.twig')]
final readonly class OrderEmail implements EmailPreviewInterface
{
    /**
     * @param list<array{name: string, quantity: int, price: float}> $items
     */
    public function __construct(
        public string $customerName,
        public string $orderNumber,
        public \DateTimeImmutable $date,
        public array $items,
        public string $trackingUrl,
        public string $delivery,
        public float $discount = 0.0,
        public string $currency = 'EUR',
    ) {
    }

    /**
     * {{ this.subject }}: also the subject of the request to the mail service
     */
    public function getSubject(): string
    {
        return \sprintf('Order #%s', $this->orderNumber);
    }

    /**
     * Sample data for the preview (the preview of the Symfony bundle, EmailPreview): the constructor arguments.
     *
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return [
            'customerName' => 'Ann',
            'orderNumber' => '10234',
            'date' => new \DateTimeImmutable('2026-11-02'),
            'items' => [['name' => 'Wireless headphones', 'quantity' => 1, 'price' => 99.9]],
            'trackingUrl' => 'https://example.com/track/10234',
            'delivery' => 'courier, 3–5 days',
        ];
    }
}
