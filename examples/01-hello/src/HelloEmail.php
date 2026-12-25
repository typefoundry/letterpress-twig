<?php

declare(strict_types=1);

namespace Example;

use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Email\EmailPreviewInterface;

/**
 * The e-mail as a class: its public properties are the variables of the template ({{ name }}, {{ url }}).
 * Everything is put in now: no substitutions of the mail service.
 */
#[AsEmail(template: 'hello.html.twig')]
final readonly class HelloEmail implements EmailPreviewInterface
{
    public function __construct(
        public string $name,
        public string $url,
    ) {
    }

    /**
     * Sample data for the preview (the preview of the Symfony bundle, EmailPreview): the constructor arguments.
     *
     * @return array<string, mixed>
     */
    public static function previewProps(): array
    {
        return ['name' => 'Ann', 'url' => 'https://example.com'];
    }
}
