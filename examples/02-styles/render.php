<?php

/**
 * php examples/02-styles/render.php
 */

declare(strict_types=1);

use Example\NewsletterEmail;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/NewsletterEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    // The stylesheet of the e-mails: its rules go into style="" of the tags
    ->addCssFile(__DIR__ . '/templates/css/email.css')
    ->build();

$html = $renderer->render(new NewsletterEmail(
    title: 'What is new in November',
    preview: 'Two new guides and a discount for subscribers',
    intro: 'Two guides we wrote this month, and a discount for you at the end.',
    url: 'https://example.com/blog',
    articles: [
        [
            'title' => 'How to choose headphones',
            'text' => 'Open or closed, wired or not: what matters for the sound.',
            'image' => 'https://placehold.co/520x300/e0e7ff/4f46e5?text=Headphones',
            'url' => 'https://example.com/blog/headphones',
        ],
        [
            'title' => 'Caring for leather cases',
            'text' => 'Three steps that keep a case like new for years.',
            'image' => 'https://placehold.co/520x300/fef3c7/b45309?text=Cases',
            'url' => 'https://example.com/blog/cases',
        ],
    ],
));

@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/newsletter.html', $html);
echo 'Saved: ' . __DIR__ . "/dist/newsletter.html\n";
