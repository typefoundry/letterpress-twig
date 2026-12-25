<?php

/**
 * php examples/04-substitutions/render.php
 */

declare(strict_types=1);

use Example\ThankYouEmail;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\TemplateSyntax;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/ThankYouEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->addCssFile(__DIR__ . '/templates/css/email.css')
    ->build();

@\mkdir(__DIR__ . '/dist');
$save = static function (string $name, string $html): void {
    \file_put_contents(__DIR__ . '/dist/' . $name . '.html', $html);
    echo 'Saved: ' . __DIR__ . '/dist/' . $name . ".html\n";
};

// simple, an e-mail class: the order is put in now, the name and the link stay substitutions
$simpleHtml = $renderer->render(new ThankYouEmail(
    orderNumber: '10234',
    items: [['name' => 'Headphones', 'price' => 99.9], ['name' => 'Case', 'price' => 15.0]],
));
$save('simple', $simpleHtml);

// liquid and velocity, a template without a class: no data, everything comes in the substitutions;
// the template engine is given to render()
$save('liquid', $renderer->render('emails/liquid.html.twig', [], TemplateSyntax::LIQUID));
$save('velocity', $renderer->render('emails/velocity.html.twig', [], TemplateSyntax::VELOCITY));

// One template, every template engine: compare the files
foreach (TemplateSyntax::cases() as $syntax) {
    $save('universal_' . $syntax->value, $renderer->render('emails/universal.html.twig', [], $syntax));
}

// The e-mail is built once, the mail service puts in the values of each recipient: a request to email/send
$request = [
    'message' => [
        'template_engine' => TemplateSyntax::SIMPLE->value,
        'subject' => 'Your order #10234',
        'from_email' => 'shop@example.com',
        'body' => ['html' => \mb_substr($simpleHtml, 0, 60) . '…'],
        'recipients' => [
            ['email' => 'ann@example.com', 'substitutions' => ['Name' => 'Ann', 'TrackingUrl' => 'https://example.com/track/1']],
            ['email' => 'bob@example.com', 'substitutions' => ['Name' => 'Bob', 'TrackingUrl' => 'https://example.com/track/2']],
        ],
    ],
];
echo "\nemail/send:\n" . \json_encode($request, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
