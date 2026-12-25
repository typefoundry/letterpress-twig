<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

#[AsEmail(template: 'launch.html.twig')]
final readonly class LaunchEmail implements EmailPreviewInterface
{
    /**
     * @param list<array{title: string, text: string, image: string}> $features
     */
    public function __construct(
        public string $title,
        public string $heroImage,
        public array $features,
        public string $url,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return [
            'title' => 'Meet the new dashboard',
            'heroImage' => 'https://placehold.co/1200x640/18181b/3f3f46?text=New',
            'features' => [
                ['title' => 'Faster', 'text' => 'Reports in a second.', 'image' => 'https://placehold.co/120x120'],
                ['title' => 'Clearer', 'text' => 'All numbers on one page.', 'image' => 'https://placehold.co/120x120'],
                ['title' => 'Yours', 'text' => 'Widgets you choose.', 'image' => 'https://placehold.co/120x120'],
            ],
            'url' => 'https://example.com/dashboard',
        ];
    }
}
