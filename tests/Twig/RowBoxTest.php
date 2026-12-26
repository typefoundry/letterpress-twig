<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * The class of a <Row> is the box of each of its columns, and a column in px stays px side by side.
 */
final class RowBoxTest extends TestCase
{
    public function testTheCssOfTheRowReachesAColumnWithAClassOfItsOwn(): void
    {
        $cells = $this->cells('.item { padding: 18px 0; border-top: 1px solid #cccccc; } .price { text-align: right; }', '<Row nostack class="item"><Column>Scarf</Column><Column class="price">160</Column></Row>');

        self::assertCount(2, $cells);
        foreach ($cells as $cell) {
            self::assertStringContainsString('border-top: 1px solid #cccccc', $cell);
            self::assertStringContainsString('padding: 18px 0px 18px 0px', $cell);
        }
    }

    public function testTheColumnChangesTheBoxOfTheRowWhateverTheOrderOfTheRules(): void
    {
        $row = '<Row class="plans"><Column>a</Column><Column class="best">b</Column></Row>';
        $plans = '.plans { padding: 20px; background-color: #eeeeee; }';
        $best = '.best { padding: 8px; background-color: #ff0000; }';

        foreach ([$plans.$best, $best.$plans] as $css) {
            [$first, $second] = $this->cells($css, $row);
            self::assertStringContainsString('background-color: #eeeeee', $first);
            self::assertStringContainsString('background-color: #ff0000', $second);
            self::assertStringContainsString('padding: 8px 8px 8px 8px', $second);
        }
    }

    public function testAWidthInPxStaysPxWithTheBoxOfTheRow(): void
    {
        [$date, $text] = $this->cells('.stage { padding: 0 0 18px; } .date { width: 128px; }', '<Row nostack class="stage"><Column class="date">18 January</Column><Column>Last day</Column></Row>');

        self::assertStringContainsString('width: 128px', $date);
        self::assertStringNotContainsString('width:', $text);
    }

    public function testTheGapIsOutsideOfAColumnInPx(): void
    {
        foreach (['', ' noequal', ' divider', ' reverse'] as $flag) {
            $html = $this->html('.line { gap: 20px; } .photo { width: 84px; }', '<Row nostack'.$flag.' class="line"><Column class="photo"><Img src="https://a.test/a.png" alt="" /></Column><Column>Lamp</Column></Row>');

            // The image fills its column: 84px, not what the gap left of it
            self::assertMatchesRegularExpression('/<img[^>]* width="84"/', $html, $flag);
            self::assertDoesNotMatchRegularExpression('/width: \d+(\.\d+)?%;[^"]*font-size: 0/', $html, $flag);
        }
    }

    public function testColumnsInPxNarrowerThanTheRowKeepTheirWidth(): void
    {
        $html = $this->html('.icons { gap: 12px; } .icons .Column { width: 40px; }', '<Row nostack class="icons"><Column>a</Column><Column>b</Column><Column>c</Column></Row>');

        self::assertSame(3, preg_match_all('/<td[^>]*lp-column-cell[^>]*width: 40px/', $html));
        // The rest of the row is an empty cell without a width
        self::assertStringContainsString('<td style="font-size: 0; line-height: 0;">', $html);
    }

    /**
     * @return list<string> the tags of the cells of the columns
     */
    private function cells(string $css, string $body): array
    {
        preg_match_all('/<td[^>]*lp-column-cell[^>]*>/', $this->html($css, $body), $matches);

        return $matches[0];
    }

    private function html(string $css, string $body): string
    {
        return EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->setTheme(new Theme())->build()
            ->renderString('<Html><Head><Style>'.$css.'</Style></Head><Body><Container>'.$body.'</Container></Body></Html>')->html;
    }
}
