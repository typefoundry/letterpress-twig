<?php

/**
 * composer require tailwindphp/tailwindphp
 * php examples/05-tailwind/render.php
 */

declare(strict_types=1);

use Example\WelcomeEmail;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Theme\Theme;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/WelcomeEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    // The theme is the @theme of Tailwind: bg-primary, text-heading, font-sans are its colors and fonts
    ->setTheme(new Theme(colors: ['primary' => '#7c3aed']))
    // Tailwind instead of a stylesheet
    ->enableTailwind()
    ->build();

$html = $renderer->render(new WelcomeEmail(
    name: 'Ann',
    url: 'https://example.com/dashboard',
    steps: [
        ['title' => 'Add a domain', 'text' => 'Confirm it with two DNS records.'],
        ['title' => 'Get an API key', 'text' => 'Settings → API keys.'],
        ['title' => 'Send', 'text' => 'One request to email/send.'],
    ],
));

@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/welcome.html', $html);
echo 'Saved: ' . __DIR__ . "/dist/welcome.html\n";
