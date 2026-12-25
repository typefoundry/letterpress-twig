<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

/**
 * The text written in Markdown: by a manager in an admin panel, or right in the template.
 */
#[AsEmail(template: 'article.html.twig')]
final readonly class ArticleEmail implements EmailPreviewInterface
{
    public function __construct(
        public string $title,
        /** Markdown, from the database */
        public string $body,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return [
            'title' => 'Release notes',
            'body' => "### What is new\n\n- Faster reports\n- **Dark** theme\n\n| Plan | Price |\n|---|---|\n| Basic | 10 EUR |\n| Pro | 30 EUR |",
        ];
    }
}
