<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Extension\AbstractExtension;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Syntax\DataEscaper;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;

/**
 * The HTML of the filters and functions safe for "html" is not escaped once more; the data in it stays neutralized.
 */
final class HtmlSafeTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function provideTemplates(): iterable
    {
        yield ['{{ text|nl2br }}', "a &lt;b&gt;<br />\n{{x}} &#039;"];
        yield ['{{ text|e }}', "a &lt;b&gt;\n{{x}} &#039;"];
        yield ["{{ text|escape('html') }}", "a &lt;b&gt;\n{{x}} &#039;"];
        yield ['{{ true ? text|nl2br : text }}', "a &lt;b&gt;<br />\n{{x}} &#039;"];
        yield ['{{ 5|price }} {{ price(6) }}', '<b>5</b> <b>6</b>'];
        // As before
        yield ['{{ text }}', "a &lt;b&gt;\n{{x}} &#039;"];
        yield ['{{ text|nl2br|upper }}', "A &amp;LT;B&amp;GT;&lt;BR /&gt;\n{{X}} &amp;#039;"];
        yield ['{{ text|raw }}', "a <b>\n{{x}} '"];
    }

    #[DataProvider('provideTemplates')]
    public function testHtml(string $template, string $expected): void
    {
        self::assertSame($expected, $this->render($template, TemplateSyntax::NONE));
    }

    public function testTheDataIsNotASubstitution(): void
    {
        foreach (['nl2br', 'e'] as $filter) {
            $html = DataEscaper::markersToHtml($this->render('{{ text|'.$filter.' }}', TemplateSyntax::SIMPLE));
            self::assertStringContainsString('&#123;&#123;x}} &#039;', $html);
        }
        // The entity is one still
        self::assertStringContainsString('{{x}} &#039;', DataEscaper::markersToHtml($this->render('{{ text|nl2br }}', TemplateSyntax::VELOCITY)));
    }

    private function render(string $template, TemplateSyntax $syntax): string
    {
        $extension = new class extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('price', static fn (int $n): string => "<b>$n</b>", ['is_safe' => ['html']])];
            }

            public function getFunctions(): array
            {
                return [new TwigFunction('price', static fn (int $n): string => "<b>$n</b>", ['is_safe' => ['html']])];
            }
        };
        $twig = EmailEnvironmentFactory::create(new ArrayLoader(['t' => $template]), new ComponentContextFactory(new ComponentRegistry([])), extensions: [$extension]);
        $escaper = $twig->getExtension(EmailComponentExtension::class)->getDataEscaper();
        $escaper->begin($syntax);
        try {
            return $twig->render('t', ['text' => "a <b>\n{{x}} '"]);
        } finally {
            $escaper->end();
        }
    }
}
