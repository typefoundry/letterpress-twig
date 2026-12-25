<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

#[AsEmail(template: 'welcome.html.twig')]
final readonly class WelcomeEmail implements EmailPreviewInterface
{
    /**
     * @param list<array{title: string, text: string}> $steps
     */
    public function __construct(
        public string $name,
        public string $url,
        public array $steps,
    ) {
    }

    /**
     * Sample data for the preview (the preview of the Symfony bundle, EmailPreview): the constructor arguments.
     *
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return ['name' => 'Ann', 'url' => 'https://example.com/dashboard', 'steps' => [['title' => 'Add a domain', 'text' => 'Two DNS records.']]];
    }
}
