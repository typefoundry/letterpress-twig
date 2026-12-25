<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * <Button {{ ...props }}>: the e-mail is the one of the props written one by one.
 */
final class SpreadTest extends TestCase
{
    private const LINK = ['href' => 'https://a.test/x', 'width' => 'full', 'class' => 'cta'];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideSpreads(): iterable
    {
        yield 'an array' => ['<Button {{ ...link }}>Buy</Button>', '<Button href="https://a.test/x" width="full" class="cta">Buy</Button>'];
        yield 'a prop after it wins' => ['<Button {{ ...link }} width="200">Buy</Button>', '<Button href="https://a.test/x" width="200" class="cta">Buy</Button>'];
        yield 'a prop before it does not' => ['<Button width="200" {{ ...link }}>Buy</Button>', '<Button href="https://a.test/x" width="full" class="cta">Buy</Button>'];
        yield 'by a condition' => ['<Button {{ ...(true ? {href: "https://a.test"} : {}) }}>Buy</Button>', '<Button href="https://a.test">Buy</Button>'];
        yield 'a flag of a row' => ['<Row {{ ...{nostack: true} }}><Column>a</Column><Column>b</Column></Row>', '<Row nostack><Column>a</Column><Column>b</Column></Row>'];
        yield 'the width of a column' => ['<Row><Column {{ ...{class: "narrow"} }}>a</Column><Column>b</Column></Row>', '<Row><Column class="narrow">a</Column><Column>b</Column></Row>'];
        yield 'a comment' => ['<Button {# main "one" > #} href="https://a.test">Buy</Button>', '<Button href="https://a.test">Buy</Button>'];
    }

    #[DataProvider('provideSpreads')]
    public function testSpreadIsTheSameAsTheProps(string $spread, string $props): void
    {
        self::assertSame($this->html($props), $this->html($spread));
    }

    public function testAttributesOfAComponentAreForwarded(): void
    {
        $template = '<Primary label="Buy" href="[[Url]]" class="cta" />';

        self::assertSame(
            $this->html('<Button href="[[Url]]" class="cta" width="full">Buy</Button>', TemplateSyntax::SIMPLE),
            $this->html($template, TemplateSyntax::SIMPLE),
        );
        self::assertStringContainsString('href="{{Url}}"', $this->html($template, TemplateSyntax::SIMPLE));
    }

    public function testDataOfASpreadIsNoSubstitution(): void
    {
        self::assertStringNotContainsString('{{Evil}}', $this->html('<Button {{ ...{href: "https://a.test/?n=" ~ evil} }}>Buy</Button>', TemplateSyntax::SIMPLE));
    }

    private function html(string $body, TemplateSyntax $syntax = TemplateSyntax::NONE): string
    {
        return $this->renderer()->renderString(
            '<Html><Head><Style>.cta { padding: 14px 28px; } .narrow { width: 30%; }</Style></Head><Body><Container>'.$body.'</Container></Body></Html>',
            ['link' => self::LINK, 'evil' => '{{Evil}}'],
            $syntax,
        )->html;
    }

    private function renderer(): EmailRenderer
    {
        return EmailRendererBuilder::create()->addTemplatePath(__DIR__.'/spread')->build();
    }
}
