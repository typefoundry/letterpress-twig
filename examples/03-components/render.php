<?php

/**
 * php examples/03-components/render.php
 */

declare(strict_types=1);

use Example\OrderEmail;
use Example\OrderSummary;
use Example\Price;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

require \dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/src/Price.php';
require __DIR__ . '/src/OrderSummary.php';
require __DIR__ . '/src/OrderEmail.php';

$renderer = EmailRendererBuilder::create()
    ->addTemplatePath(__DIR__ . '/templates')
    ->addCssFile(__DIR__ . '/templates/css/email.css')
    // Components with a class are registered; the ones of a template only (Badge, Card, Layout) are found by name
    ->addComponent(Price::class)
    ->addComponent(OrderSummary::class)
    ->build();

$email = new OrderEmail(
    customerName: 'Ann',
    orderNumber: '10234',
    date: new \DateTimeImmutable('2026-11-02'),
    items: [
        ['name' => 'Wireless headphones', 'quantity' => 1, 'price' => 99.9],
        ['name' => 'Leather case', 'quantity' => 2, 'price' => 15.0],
    ],
    trackingUrl: 'https://example.com/track/10234',
    delivery: 'courier, 3–5 days',
    discount: 10.0,
);

$html = $renderer->render($email);
echo 'Subject: ' . $email->getSubject() . "\n";

@\mkdir(__DIR__ . '/dist');
\file_put_contents(__DIR__ . '/dist/order.html', $html);
echo 'Saved: ' . __DIR__ . "/dist/order.html\n";
