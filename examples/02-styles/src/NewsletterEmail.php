<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

/**
 * Everything is put in now: no substitutions of the mail service.
 */
#[AsEmail(template: 'newsletter.html.twig')]
final readonly class NewsletterEmail implements EmailPreviewInterface
{
    /**
     * @param list<array{title: string, text: string, image: string, url: string}> $articles
     */
    public function __construct(
        public string $title,
        public string $preview,
        public string $intro,
        public string $url,
        public array $articles,
    ) {
    }

    /**
     * Sample data for the preview (the preview of the Symfony bundle, EmailPreview): the constructor arguments.
     *
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return [
            'title' => 'What is new in November',
            'preview' => 'Two new guides and a discount for subscribers',
            'intro' => 'Two guides we wrote this month.',
            'url' => 'https://example.com/blog',
            'articles' => [
                ['title' => 'How to choose headphones', 'text' => 'What matters for the sound.', 'image' => 'https://placehold.co/520x300', 'url' => 'https://example.com/blog/1'],
                ['title' => 'Caring for leather cases', 'text' => 'Three steps for years of use.', 'image' => 'https://placehold.co/520x300', 'url' => 'https://example.com/blog/2'],
            ],
        ];
    }
}
