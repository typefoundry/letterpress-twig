<?php

/**
 * php examples/01-hello/render.php
 */

declare(strict_types=1);

use Example\HelloEmail;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/HelloEmail.php';

// 1. The engine: where the templates are
$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->build();

// 2. The e-mail: an object of the e-mail class, its data in the constructor
$html = $renderer->render(new HelloEmail(name: 'Ann', url: 'https://example.com'));

// The same without a class: the template, an array and the template engine
// $html = $renderer->render('hello.html.twig', ['name' => 'Ann', 'url' => 'https://example.com'], TemplateSyntax::NONE);

// 3. The result
@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/hello.html', $html);
echo 'Saved: ' . __DIR__ . "/dist/hello.html\n";
