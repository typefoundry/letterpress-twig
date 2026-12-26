<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Inspection\Lint\DarkModeLinter;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * A box that keeps its light background in the dark mode keeps the color of its texts.
 */
final class DarkBoxTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}> CSS, body, the texts hard to read in the dark mode
     */
    public static function provideBoxes(): iterable
    {
        yield 'its color stays' => ['.box { background-color: #eef2ff; color: #1e1b4b; }', '<Heading h2>Title</Heading><Text>Text</Text>', []];
        yield 'the color of a text in it stays' => ['.box { background-color: #eef2ff; color: #1e1b4b; } .fine { color: #333333; }', '<Text class="fine">Text</Text>', []];
        yield 'a dark background: the dark text of the theme' => ['.box { background-color: #eef2ff; color: #1e1b4b; } @media (prefers-color-scheme: dark) { .box { background-color: #111111; } }', '<Text>Text</Text>', []];
        yield 'no color: the text of the dark mode' => ['.box { background-color: #eef2ff; }', '<Text>Text</Text>', ['Text']];
    }

    /**
     * @param list<string> $hard
     */
    #[DataProvider('provideBoxes')]
    public function testDarkMode(string $css, string $body, array $hard): void
    {
        $html = self::render(new Theme(darkColors: ['background' => '#000000', 'text' => '#eeeeee', 'heading' => '#ffffff']), $css, $body);
        $warnings = (new DarkModeLinter())->lint($html);

        self::assertCount(\count($hard), $warnings, implode("\n", array_map('strval', $warnings)));
        foreach ($hard as $i => $text) {
            self::assertStringContainsString('"'.$text.'"', $warnings[$i]->hint);
        }
        if (str_contains($css, '.fine')) {
            self::assertStringNotContainsString('lp-dc-', $html);
        }
    }

    public function testNothingMoreWithoutADarkMode(): void
    {
        self::assertStringNotContainsString('lp-dc-', self::render(new Theme(), '.box { background-color: #eef2ff; color: #1e1b4b; }', '<Text>Text</Text>'));
    }

    private static function render(Theme $theme, string $css, string $body): string
    {
        return EmailRendererBuilder::create()->setTheme($theme)->build()
            ->renderString('<Html><Head><Style>'.$css.'</Style></Head><Body><Container><Section class="box">'.$body.'</Section></Container></Body></Html>')->html;
    }
}
