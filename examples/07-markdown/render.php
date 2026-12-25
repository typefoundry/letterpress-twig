<?php

/**
 * composer require league/commonmark
 * php examples/07-markdown/render.php
 */

declare(strict_types=1);

use Example\ArticleEmail;
use Typefoundry\Letterpress\Email\EmailPreview;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/ArticleEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->build();

$rendered = $renderer->renderHtmlAndText(EmailPreview::create(ArticleEmail::class));

@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/article.html', $rendered->html);
\file_put_contents(__DIR__ . '/dist/article.txt', $rendered->text);
echo 'Saved: ' . __DIR__ . "/dist/article.html\n";
