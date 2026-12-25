<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

/**
 * One e-mail for many recipients, template_engine "simple":
 * the order is the same for everyone and is put in now, [[Name]] and [[TrackingUrl]] are filled by the mail service.
 */
#[AsEmail(template: 'emails/simple.html.twig')]
final readonly class ThankYouEmail implements EmailPreviewInterface
{
    /**
     * @param list<array{name: string, price: float}> $items
     */
    public function __construct(
        public string $orderNumber,
        public array $items,
    ) {
    }

    /**
     * Sample data for the preview (the preview of the Symfony bundle, EmailPreview): the constructor arguments.
     *
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return ['orderNumber' => '10234', 'items' => [['name' => 'Headphones', 'price' => 99.9]]];
    }
}
