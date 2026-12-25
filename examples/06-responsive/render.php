<?php

/**
 * php examples/06-responsive/render.php
 */

declare(strict_types=1);

use Example\LaunchEmail;
use Typefoundry\Letterpress\Email\EmailPreview;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Theme\Theme;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/LaunchEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->addCssFile(__DIR__ . '/templates/email.css')
    // One place for the colors and the fonts: the components, var(--color-primary) of the CSS and Tailwind use it
    ->setTheme(new Theme(
        colors: ['primary' => '#7c3aed', 'link' => '#7c3aed', 'secondary' => '#1e1b4b'],
        fontFamily: 'Inter, Helvetica, Arial, sans-serif',
        mobileBreakpoint: 600,
        // The colors in the dark mode of Apple Mail, iOS, Outlook.com...
        darkColors: [
            'background' => '#09090b',
            'surface' => '#18181b',
            'text' => '#e4e4e7',
            'heading' => '#fafafa',
            'muted' => '#a1a1aa',
            'border' => '#27272a',
            'primary' => '#a78bfa',
            'link' => '#a78bfa',
            'on-primary' => '#09090b',
        ],
        headings: [1 => ['size' => 32, 'lineHeight' => 40, 'mobileSize' => 26]],
        // The look is CSS (templates/email.css); a variant is a set of props CSS has not, written as an attribute: <Button wide>
        variants: ['Button' => ['wide' => ['width' => 'full']]],
    ))
    ->build();

// The sample data of the class: previewProps()
$rendered = $renderer->renderHtmlAndText(EmailPreview::create(LaunchEmail::class));

@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/launch.html', $rendered->html);
\file_put_contents(__DIR__ . '/dist/launch.txt', $rendered->text);
echo \sprintf("Saved: %s/dist/launch.html, %.1f KB\n", __DIR__, $rendered->size() / 1024);
foreach ($rendered->warnings as $warning) {
    echo $warning, "\n";
}
