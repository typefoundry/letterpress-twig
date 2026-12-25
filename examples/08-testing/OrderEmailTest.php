<?php

/**
 * vendor/bin/phpunit examples/08-testing
 */

declare(strict_types=1);

namespace Example\Tests;

use Example\OrderEmail;
use Example\OrderSummary;
use Example\Price;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Email\EmailPreview;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Infrastructure\Testing\EmailAssertions;

require_once \dirname(__DIR__) . '/03-components/src/Price.php';
require_once \dirname(__DIR__) . '/03-components/src/OrderSummary.php';
require_once \dirname(__DIR__) . '/03-components/src/OrderEmail.php';

/**
 * The e-mail of 03-components tested: what it says, where it links, that mail clients show it right.
 */
final class OrderEmailTest extends TestCase
{
    use EmailAssertions;

    private static EmailRenderer $renderer;

    public static function setUpBeforeClass(): void
    {
        self::$renderer = EmailRendererBuilder::create()
            ->addTemplatePath(\dirname(__DIR__) . '/03-components/templates')
            ->addCssFile(\dirname(__DIR__) . '/03-components/templates/css/email.css')
            ->addComponent(Price::class)
            ->addComponent(OrderSummary::class)
            ->build();
    }

    public function testContent(): void
    {
        $email = self::$renderer->renderHtmlAndText(new OrderEmail(
            customerName: 'Ann',
            orderNumber: '10234',
            date: new \DateTimeImmutable('2026-11-02'),
            items: [['name' => 'Headphones', 'quantity' => 2, 'price' => 50.0]],
            trackingUrl: 'https://example.com/track/10234',
            delivery: 'courier',
            discount: 10.0,
        ));

        // What the recipient reads: the text version, without the tags
        self::assertEmailContainsText($email, 'Thank you for the order, Ann!');
        self::assertEmailContainsText($email, '90.00 EUR');
        self::assertEmailHasLink($email, 'https://example.com/track/10234', 'Track the parcel');
    }

    public function testMailClientsShowItRight(): void
    {
        $email = self::$renderer->renderHtmlAndText(EmailPreview::create(OrderEmail::class));

        // No relative URLs, Gmail does not clip it...
        self::assertEmailHasNoErrors($email);
        self::assertEmailSizeBelow($email, 60);
    }

    public function testSnapshot(): void
    {
        // The first run writes the file; EMAIL_SNAPSHOTS_UPDATE=1 rewrites it after an intended change
        self::assertEmailMatchesSnapshot(
            self::$renderer->renderHtmlAndText(EmailPreview::create(OrderEmail::class)),
            __DIR__ . '/snapshots/order.html',
        );
    }
}
