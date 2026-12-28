<?php

namespace Typefoundry\Letterpress\Twig\Tests\Component;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * The issues the pages of the components found: each one as the e-mail shows it now.
 */
final class DocumentedIssuesTest extends TestCase
{
    private static ?EmailRenderer $renderer = null;

    public function testPaddingOfAClassIsNotTwiceOnBackground(): void
    {
        $html = $this->render('<Style>.cover { padding: 32px; }</Style>', '<Background image="https://e.test/a.jpg" class="cover"><Text>Hi</Text></Background>')->html;

        // The content has it, the cell not: an inline padding: 0 wins over the rule of the class
        self::assertMatchesRegularExpression('/<td background="[^"]*"[^>]*style="[^"]*padding: 0;/', $html);
        self::assertMatchesRegularExpression('/<div class="lp-background-content[^"]*" style="padding: 32px/', $html);
        self::assertStringContainsString('.lp-background .lp-background-cell', $html);
    }

    public function testMarkdownRemovesTheIndentationOfItsFirstLineToo(): void
    {
        $html = $this->render('', "<Markdown>\n    ## Title\n\n    Some **bold** text.\n</Markdown>")->html;

        self::assertStringContainsString('<strong>bold</strong>', $html);
        self::assertStringNotContainsString('<pre', $html);
    }

    public function testTableSwitchesInTheDarkMode(): void
    {
        $html = $this->render('', "<Table :head=\"['A', 'B']\" :rows=\"[[1, 2], [3, 4]]\" striped lines />")->html;

        self::assertMatchesRegularExpression('/<th scope="col" class="lp-bg-background lp-color-heading lp-border-border"/', $html);
        self::assertStringContainsString('<tr class="lp-table-row lp-bg-background"', $html);
    }

    public function testCodeWithABackgroundClassKeepsItInTheDarkMode(): void
    {
        $html = $this->render('', '<Text><Code class="bg-primary">a</Code></Text><Code code="x" language="php" class="my-0" />')->html;

        self::assertStringContainsString('.lp-code-bg{', $html);
        self::assertStringContainsString('class="lp-code-inline bg-primary lp-code-own-bg"', $html);
        self::assertMatchesRegularExpression('/class="lp-code-highlight my-0" style="[^"]*margin-top: 0px;/', $html);
    }

    public function testCodeWithABackgroundOfItsOwnCssKeepsItInTheDarkMode(): void
    {
        $html = $this->render(
            '<Style>.promo { background-color: var(--color-surface); } .note { background-color: #fef3c7; } @media (prefers-color-scheme: dark) { .note { background-color: #451a03 !important; } } .bold { font-weight: 700; }</Style>',
            '<Text><Code class="promo">a</Code> <Code class="bold">c</Code></Text><Code code="x" class="note" /><Code code="y" />',
        )->html;

        // A background of a class of the stylesheets: the dark rule of the theme leaves the code
        self::assertStringContainsString('class="lp-code-inline promo lp-code-own-bg"', $html);
        self::assertStringContainsString('<pre class="lp-code-block note lp-code-own-bg"', $html);
        // A class without a background, and a code without a class: the dark background of the theme
        self::assertStringContainsString('class="lp-code-inline lp-code-bg bold"', $html);
        self::assertStringContainsString('<pre class="lp-code-block lp-code-bg"', $html);
    }

    public function testTheCodeOfMarkdownSwitchesInTheDarkMode(): void
    {
        $html = $this->render('', "<Markdown>\nRun `composer install`\n</Markdown>")->html;

        self::assertStringContainsString('class="lp-code-inline lp-code-bg"', $html);
        self::assertStringNotContainsString(':not(', $html);
    }

    public function testTheBodyKeepsABackgroundOfItsOwnInTheDarkMode(): void
    {
        $body = static fn (string $html): string => 1 === preg_match('/<body[^>]*>.*?<td class="lp-body-cell[^"]*"/s', $html, $m) ? $m[0] : '';
        $css = '<Style>.own { background-color: #4a0f1e; color: #f7f2ea; } .token { background-color: var(--color-surface); }</Style>';

        $own = $this->render($css, '<Text>a</Text>', page: ' class="own"')->html;
        self::assertStringContainsString('.lp-page-bg', $own);
        self::assertStringNotContainsString('lp-page-', $body($own));
        // A token switches by the class of the token, and a page without a background has the one of the theme
        self::assertStringContainsString('lp-bg-surface', $body($this->render($css, '<Text>a</Text>', page: ' class="token"')->html));
        $theme = $body($this->render('', '<Text>a</Text>')->html);
        self::assertSame(2, substr_count($theme, 'lp-page-bg'));
        self::assertStringContainsString('lp-page-color', $theme);
    }

    public function testButtonIsPlacedAsTheContentOfTheBoxAround(): void
    {
        $html = $this->render(
            '<Style>.hero { text-align: center; }</Style>',
            '<Background image="https://e.test/a.jpg" class="hero"><Section><Button href="https://e.test">a</Button></Section></Background>'
            .'<Section class="text-right"><Button href="https://e.test">b</Button><Button href="https://e.test" class="text-left">c</Button></Section>'
            .'<Section><Button href="https://e.test">d</Button></Section>',
        )->html;

        preg_match_all('/<table role="presentation" border="0" cellpadding="0" cellspacing="0"(?: align="(\w+)")? class="lp-button-table/', $html, $m);
        // The left in a box on the left needs no attribute
        self::assertSame(['center', 'right', 'left', ''], $m[1]);
    }

    public function testTheBackgroundOfAButtonIsOfItsCell(): void
    {
        $html = $this->render('<Style>.btn { background-color: #123456; color: #ffffff; border-radius: 999px; }</Style>', '<Button href="https://e.test" class="btn">a</Button>')->html;

        self::assertMatchesRegularExpression('/<td[^>]*bgcolor="#123456"[^>]*style="background-color: #123456;/', $html);
        self::assertMatchesRegularExpression('/<a [^>]*background-color: transparent;/', $html);
        self::assertStringNotContainsString('bgcolor="transparent"', $html);
    }

    public function testAButtonHoldsItsHeightInTheBoxAround(): void
    {
        $html = $this->render('', '<Button href="https://e.test">a</Button><Button href="https://e.test" class="text-right">b</Button><Button href="https://e.test" class="text-center">c</Button>')->html;

        // align="left" of a table is a float: the bottom padding of the box around was lost. float: none is not enough
        // for a message forwarded in the new Outlook, it loses it
        self::assertMatchesRegularExpression('/cellspacing="0" class="lp-button-table" style="[^"]*margin: 0 auto 0 0;/', $html);
        self::assertMatchesRegularExpression('/align="right" class="lp-button-table" style="[^"]*float: none; margin: 0 0 0 auto;/', $html);
        self::assertDoesNotMatchRegularExpression('/align="center" class="lp-button-table" style="[^"]*float/', $html);
    }

    public function testThePaddingOfAColumnIsInItsWidth(): void
    {
        $html = $this->render('<Style>.side { padding: 0 32px 0 0; }</Style>', '<Row><Column class="w-[30%]">a</Column><Column class="w-[70%] side">b</Column></Row>')->html;

        self::assertMatchesRegularExpression('/<td width="70%"[^>]*style="[^"]*box-sizing: border-box;/', $html);
    }

    public function testMobileHeightOfABackgroundIsNotOfTheCellsInside(): void
    {
        $html = $this->render('', '<Background image="https://e.test/a.jpg" class="h-[300px] mobile:h-[220px]"><Button href="https://e.test">a</Button><Section height="8" /></Background>')->html;

        // The cell of the block only: the cells of the button and of the spacer inside keep their heights
        self::assertMatchesRegularExpression('/\.lp-mbh-220\s*\{\s*height:\s*220px\s*!important;?\s*\}/', $html);
        self::assertStringNotContainsString('.lp-mbh-220 td', $html);
    }

    public function testAColumnWithoutAWidthTakesWhatAWidthOfTwigLeaves(): void
    {
        // width="{{ share }}%" is not known when the template is read: the column after it takes the rest of the row
        $out = $this->render('', '{% set share = 69 %}<Container width="500"><Row noequal><Column class="w-[{{ share }}%]">a</Column><Column>b</Column></Row></Container>');

        // Outlook gets the widths in px: 69% of 500 and the rest
        self::assertStringContainsString('<td width="345"', $out->html);
        self::assertStringContainsString('<td width="155"', $out->html);
        self::assertStringContainsString('max-width: 155px;', $out->html);
        self::assertSame([], array_values(array_filter($out->warnings, static fn ($w): bool => str_contains($w->message, 'do not fit'))));
    }

    public function testMarkdownOfTheDataIsMarkdownInEveryTemplateEngine(): void
    {
        // Mailchimp: ** is bold, a merge tag of the data (its * escaped as Markdown wants) stays text
        $html = $this->render('', '<Markdown :text="text" />', TemplateSyntax::MAILCHIMP, ['text' => '**Bold** and \\*|FNAME|\\*, [link](https://e.test/a%20b#top)'])->html;
        self::assertStringContainsString('<strong>Bold</strong>', $html);
        self::assertStringNotContainsString('*|FNAME|*', $html);
        self::assertStringContainsString('&#42;|FNAME|&#42;', $html);
        self::assertStringContainsString('href="https://e.test/a%20b#top"', $html);
        // Velocity: # is a heading, $name and #if of the data stay text; the %20 of a URL stays %20
        $html = $this->render('', '<Markdown :text="text" />', TemplateSyntax::VELOCITY, ['text' => "# Title\n\nHi \$name #if(\$x) [link](https://e.test/a%20b)"])->html;
        self::assertMatchesRegularExpression('/<h1[^>]*>Title<\/h1>/', $html);
        self::assertStringNotContainsString('$name', $html);
        self::assertStringContainsString('https://e.test/a%20b', $html);
    }

    public function testTheColorSchemeOfTheTheme(): void
    {
        $render = static fn (Theme $theme): string => EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->setTheme($theme)->build()
            ->renderString('<Html><Head></Head><Body><Text>a</Text></Body></Html>')->html;

        // Dark colors: "light dark", the clients that read it do not invert the e-mail
        $html = $render(new Theme(darkColors: ['background' => '#09090b']));
        self::assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);
        // "light only": the Gmail apps do not recolor it; the dark rules stay for Apple Mail, with :root light dark
        $html = $render(new Theme(darkColors: ['background' => '#09090b'], colorScheme: Theme::COLOR_SCHEME_LIGHT_ONLY));
        self::assertStringContainsString('<meta name="color-scheme" content="light only">', $html);
        self::assertStringContainsString('<meta name="supported-color-schemes" content="light">', $html);
        self::assertStringContainsString(':root{color-scheme:light dark', $html);
        self::assertStringContainsString('@media (prefers-color-scheme:dark)', $html);
        // No dark colors: no meta, unless the theme keeps the e-mail light
        self::assertStringNotContainsString('name="color-scheme"', $render(new Theme()));
        self::assertStringContainsString('<meta name="color-scheme" content="light only">', $render(new Theme(colorScheme: Theme::COLOR_SCHEME_LIGHT_ONLY)));
    }

    public function testTheLanguageIsInsideTheBodyToo(): void
    {
        // Gmail, Outlook.com and others drop the <html>: the body keeps the language and the direction
        $html = $this->renderer()->renderString('<Html lang="ar" dir="rtl"><Head></Head><Body><Text>a</Text></Body></Html>')->html;

        self::assertStringContainsString('<html lang="ar" dir="rtl"', $html);
        self::assertMatchesRegularExpression('/<table[^>]*class="lp-body-table" lang="ar" dir="rtl"/', $html);
    }

    public function testAnImageWithoutAWidthFillsItsBox(): void
    {
        // The width of the box in px for Outlook, fluid elsewhere: no width to count for each theme and column
        $out = $this->render('<Style>.inset { padding: 0 10px; } .cards { gap: 20px; }</Style>', '<Row grid class="cards"><Column span="6"><Img src="https://e.test/a.jpg" alt="A" /></Column><Column span="6">b</Column></Row>'
            .'<Row><Column class="w-[50%] inset"><Img src="https://e.test/b.jpg" alt="B" /></Column><Column>c</Column></Row>');

        self::assertMatchesRegularExpression('/<img src="https:\/\/e.test\/a.jpg" alt="A" width="290" class="lp-img lp-img-fluid" style="[^"]*height: auto;/', $out->html);
        self::assertMatchesRegularExpression('/<img src="https:\/\/e.test\/b.jpg" alt="B" width="280"/', $out->html);
        self::assertSame([], array_values(array_filter($out->warnings, static fn ($w): bool => str_contains($w->message, 'without width'))));
    }

    public function testALinkedImageIsNeverDecorative(): void
    {
        $out = $this->render('', '<Img src="https://e.test/a.jpg" alt="" width="100" href="https://e.test" />');

        self::assertNotSame([], array_values(array_filter($out->warnings, static fn ($w): bool => str_contains($w->message, 'a linked image is never decorative'))));
    }

    public function testMarkdownTakesTheColorOfTheBoxAroundIt(): void
    {
        // As a <Text> does: a dark section needs no rule of its own for the paragraphs of a Markdown in it
        $html = $this->render('<Style>.night { background-color: #0d0d17; color: #c3c3d9; }</Style>', '<Section class="night"><Markdown>'."\n## Title\n\nText\n\n- item\n".'</Markdown></Section>')->html;

        self::assertMatchesRegularExpression('/<h2 class="lp-heading lp-h2 lp-dc-c3c3d9" style="[^"]*color: #c3c3d9;/', $html);
        self::assertMatchesRegularExpression('/<p class="lp-text lp-dc-c3c3d9" style="[^"]*color: #c3c3d9;/', $html);
        self::assertMatchesRegularExpression('/<li class="lp-dc-c3c3d9" style="[^"]*color: #c3c3d9;/', $html);
    }

    public function testATableOfCardsKeepsItsTotalsLines(): void
    {
        $html = $this->render('', <<<'TWIG'
            <Table :head="['Item', 'Qty', 'Sum']" :rows="[['Pizza', 1, '690'], ['Note', '', '']]" :foot="[['Total', '', '690']]" cards />
            TWIG)->html;

        // On phones: no "Qty:" line of nothing, the totals without the names of the columns, a line name ... value
        self::assertMatchesRegularExpression('/<td class="[^"]*lp-table-empty[^"]*"[^>]*><\/td>/', $html);
        self::assertMatchesRegularExpression('/<tfoot class="lp-table-foot">\s*<tr><td[^>]*>Total<\/td>/', $html);
        self::assertStringContainsString('.lp-table-cards .lp-table-empty{display:none !important}', $html);
        self::assertStringContainsString('.lp-table-cards tfoot td:last-child{text-align:right !important}', $html);
    }

    public function testTheWidthsOfTheColumnsAreCss(): void
    {
        // A width of a class of the CSS or of Tailwind; the columns without one share the rest of the row
        $out = $this->render('<Style>.thumb { width: 120px; }</Style>', '<Row noequal><Column class="thumb">a</Column><Column>b</Column></Row>'
            .'<Row noequal><Column class="w-1/4 mobile:w-1/2">c</Column><Column>d</Column><Column>e</Column></Row>'
            .'<Row noequal><Column width="120">f</Column><Column>g</Column></Row>');
        $html = $out->html;

        self::assertStringContainsString('max-width: 120px', $html);
        self::assertStringContainsString('max-width: 480px', $html);
        self::assertStringContainsString('max-width: 150px', $html);
        self::assertSame(2, substr_count($html, 'max-width: 225px'));
        self::assertStringContainsString('lp-mw-50p', $html);
        $messages = array_map(static fn ($warning): string => $warning->message, $out->warnings);
        self::assertContains('<Column width="120">: the width is CSS', $messages);
    }

    public function testGridEqualPutsTheBoxOnTheCellsOfTheLine(): void
    {
        $out = $this->render(
            '<Style>.card { padding: 16px; background-color: #eef2ff; } .cards { gap: 24px 16px; }</Style>',
            '<Row equal divider class="card cards"><Column class="w-1/2">a</Column><Column class="w-1/2">b</Column><Column>c</Column></Row>',
        );
        $html = $out->html;

        // The box on the cell of the table of the line: the cells of a line are of the same height
        self::assertSame(3, preg_match_all('/<td width="[\d.]+%" class="lp-column lp-column-cell lp-eq-cell[^"]*" bgcolor="#eef2ff"/', $html));
        // The gap of 16px: two empty cells of 8px, hidden on phones; the divider on the edge of the second one
        self::assertSame(2, preg_match_all('/<td width="1.3333%" class="lp-eq-gap[^"]*"/', $html));
        self::assertMatchesRegularExpression('/<td width="1.3333%" class="lp-eq-gap lp-border-border" style="[^"]*border-left: 1px solid/', $html);
        // The gap between the lines: a table between them; on phones the second column of a line has it above
        self::assertStringContainsString('<td height="24" style="height: 24px;', $html);
        self::assertStringContainsString('lp-emt-24', $html);
        self::assertMatchesRegularExpression('/\.lp-eq-cell\s*\{\s*display:\s*table\s*!important/', $html);
        self::assertSame([], array_values(array_filter($out->warnings, static fn ($w): bool => str_contains($w->message, 'do not fit'))));
    }

    public function testRowEqualWithTheDesktopWidths(): void
    {
        $html = $this->render('', '<Row equal :stack="false"><Column class="w-[30%] bg-primary">a</Column><Column class="bg-background">b</Column></Row>')->html;

        // Side by side on phones too: no class that stacks them
        self::assertSame(1, preg_match_all('/<td width="30%" class="lp-column lp-column-cell[^"]*" bgcolor=/', $html));
        self::assertSame(1, preg_match_all('/<td width="70%" class="lp-column lp-column-cell[^"]*" bgcolor=/', $html));
        self::assertStringNotContainsString('lp-eq-cell', $html);
    }

    public function testTheRuleOfTheNameOfAComponentIsItsLook(): void
    {
        $html = $this->render(
            '<Style>.Button { border-radius: 999px; padding: 14px 28px; background-color: #15803d; } .hero .Button { background-color: #b45309; } .square { border-radius: 4px; }</Style>',
            '<Button href="https://e.test" bulletproof>a</Button><Button href="https://e.test" class="square">b</Button><Section class="hero"><Button href="https://e.test">c</Button></Section>',
        )->html;

        preg_match_all('/<td align="center" bgcolor="(#\w+)" class="lp-button-cell[^"]*" style="[^"]*border-radius: (\w+);/', $html, $m);
        // The look of every button, a class of the tag over it, .hero .Button inside a box with the class hero
        self::assertSame(['#15803d', '#15803d', '#b45309'], $m[1]);
        self::assertSame(['999px', '4px', '999px'], $m[2]);
        // Outlook gets it too: the VML of the bulletproof button, its padding
        self::assertStringContainsString('arcsize="50%"', $html);
        self::assertStringContainsString('mso-padding-alt: 14px 28px', $html);
        // No tag has the class Button: the rule is not in the e-mail
        self::assertStringNotContainsString('.Button', $html);
    }

    public function testTheTextStylesOfTheRuleOfTheButtonsAreOnTheirLinks(): void
    {
        $html = $this->render(
            '<Style>.small { font-size: 13px; } .Button, .note { padding: 14px 28px; font-family: "Inter", Arial, sans-serif; font-size: 17px; letter-spacing: 1px; }'
            .' .hero .Button { font-weight: 400; } .Button:hover { text-decoration: underline !important; }'
            .' @media (max-width: 600px) { .Button { padding: 10px 20px !important; font-size: 15px !important; } }</Style>',
            '<Button href="https://e.test/a">a</Button><Button href="https://e.test/b" class="small">b</Button><Section class="hero"><Button href="https://e.test/c">c</Button></Section>',
        )->html;

        preg_match_all('~<a href="https://e\.test/(\w)"[^>]* style="([^"]*)"~', $html, $m);
        [$all, $small, $hero] = $m[2];
        self::assertStringContainsString("font-family: 'Inter',Arial,sans-serif", $all);
        self::assertStringContainsString('font-size: 17px', $all);
        self::assertStringContainsString('letter-spacing: 1px', $all);
        self::assertStringContainsString('font-weight: bold', $all);
        // A class of the tag wins, wherever its rule is; the rest of the look stays
        self::assertStringContainsString('font-size: 13px', $small);
        self::assertStringNotContainsString('17px', $small);
        self::assertStringContainsString('letter-spacing: 1px', $small);
        self::assertStringContainsString('font-weight: 400', $hero);
        // The padding is of the button, once
        self::assertSame(1, substr_count($all, 'padding:'));
        // On phones and under the pointer
        self::assertMatchesRegularExpression('/\.lp-button\s*\{\s*font-size:\s*15px\s*!important;?\s*\}/', $html);
        self::assertMatchesRegularExpression('/\.lp-button:hover\s*\{\s*text-decoration:\s*underline\s*!important/', $html);
        self::assertStringNotContainsString('.Button', $html);
    }

    /**
     * @return iterable<string, array{string, string, string, int}>
     */
    public static function rulesOfTheNamesOfTheBoxes(): iterable
    {
        yield 'Section' => ['Section', '<Section>a</Section>', '', 1];
        yield 'Container' => ['Container', 'a', '', 1];
        yield 'Body' => ['Body', 'a', '', 1];
        yield 'Background' => ['Background', '<Background image="https://a.test/a.png">a</Background>', '', 1];
        $columns = '<Column class="one">a</Column><Column>b</Column></Row>';
        foreach (['' => 'Row', 'nostack' => 'Row nostack', 'noequal' => 'Row noequal', 'noequal nostack' => 'Row noequal nostack'] as $name => $row) {
            yield "Column, $name" => ['Column', "<$row>$columns", '', 2];
            yield "Column with a box, $name" => ['Column', "<$row>$columns", '.Column { padding: 8px; background-color: #eef2ff; }', 2];
            // As a class of the row: of each of its columns
            yield "Row, $name" => ['Row', "<$row>$columns", '', 2];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rulesOfTheNamesOfTheBoxes')]
    public function testTheRuleOfTheNameOfABoxIsAllItsLook(string $component, string $body, string $css, int $count): void
    {
        $rule = ".$component { letter-spacing: 3px; box-shadow: 0 1px 2px #000000; }";
        $html = $this->render("<Style>.one { letter-spacing: 1px; } $css $rule @media (max-width: 600px) { .$component { letter-spacing: 2px !important; } }</Style>", $body)->html;

        // Once for each box, on the element of its class
        self::assertSame($count, preg_match_all('/<td[^>]*box-shadow: 0 1px 2px #000000/', $html), $html);
        self::assertSame($count, substr_count($html, 'box-shadow'));
        if (str_contains($body, 'class="one"')) {
            // A class of the tag wins
            self::assertSame(1, preg_match_all('/<td[^>]*letter-spacing: 1px[^>]*box-shadow|<td[^>]*box-shadow[^>]*letter-spacing: 1px/', $html));
            self::assertSame(1, substr_count($html, 'letter-spacing: 3px'));
        }
        self::assertMatchesRegularExpression('/\.lp-\w+(?:-cell)?\s*\{\s*letter-spacing:\s*2px\s*!important/', $html);
        self::assertStringNotContainsString(".$component", $html);

        // The rule of a box changes no other box
        $other = 'Section' === $component ? 'Column' : 'Section';
        self::assertStringNotContainsString('box-shadow', $this->render("<Style>$css .$other { box-shadow: 0 1px 2px #000000; }</Style>", $body)->html);
    }

    public function testTheRuleOfTheRowsLeavesTheSizesOfTheirColumns(): void
    {
        $body = '<Row><Column>a</Column><Column>b</Column></Row>';
        $html = $this->render('<Style>.Row { width: 300px; margin: 4px; letter-spacing: 1px; } .note.Section, .Section .x { height: 4px; }</Style>', $body)->html;

        self::assertStringNotContainsString('300px', $html);
        self::assertStringNotContainsString('margin: 4px', $html);
        self::assertSame(2, substr_count($html, 'letter-spacing: 1px'));
    }

    public function testHrWithADashedLineAndADarkColorOfItsOwn(): void
    {
        $html = $this->render('', '<Hr class="border-dashed dark:border-success" />')->html;

        // border: 0 under the top line: the dashed style has no width on the other sides
        self::assertMatchesRegularExpression('/<hr class="[^"]*" style="[^"]*border: 0; border-top: 1px solid #e4e4e7; border-style: dashed;/', $html);
        // Without the class of the token of the lines: its own dark color is the only one
        self::assertStringContainsString('class="lp-hr border-dashed dark-border-success"', $html);
    }

    public function testDarkOnlyInOutlookCom(): void
    {
        self::assertStringContainsString('[data-ogsc] .lp-dark-only', $this->render('', '<DarkOnly><Text>Night</Text></DarkOnly>')->html);
    }

    public function testColorOfTheBodyAndADarkColorAloneReachTheTexts(): void
    {
        $html = $this->renderer()->renderString('<Html><Body class="text-muted"><Container><Text>a</Text><Section class="dark:text-success"><Text>b</Text></Section></Container></Body></Html>')->html;

        self::assertMatchesRegularExpression('/<p class="lp-text" style="[^"]*color: #666670;">a/', $html);
        self::assertMatchesRegularExpression('/<p class="lp-text lp-dc-[0-9a-f]{6}"/', $html);
    }

    public function testFontIsTheFontOfTheTextsNotOfEveryTag(): void
    {
        $html = $this->renderer()->renderString('<Html><Head><Font family="Roboto" url="https://e.test/roboto.woff2" /></Head><Body><Heading h1>H</Heading><Text>t</Text></Body></Html>')->html;

        self::assertStringContainsString('@font-face', $html);
        self::assertMatchesRegularExpression('/<h1 [^>]*font-family: \'?Roboto/', $html);
        // The quotes of the font in single quotes, the attribute in double ones (CssInliner::doubleQuotedStyles())
        self::assertDoesNotMatchRegularExpression("/style='/", $html);
        self::assertDoesNotMatchRegularExpression('/<(?:meta|title|head)[^>]*font-family/', $html);
    }

    public function testDividerOfGrid(): void
    {
        $html = $this->render('', '<Row grid divider><Column span="4" offset="2">A</Column><Column span="4">B</Column></Row>')->html;

        // Before B only: the offset of A is room, not a column; on phones without it
        self::assertSame(1, substr_count($html, 'border-left: 1px solid'));
        self::assertStringContainsString('lp-grid-divider', $html);
    }

    public function testSizeClassesOfSpacerAndColumn(): void
    {
        $html = $this->render('', '<Section class="h-6 mobile:h-3" /><Row><Column class="w-1/3 mobile:w-1/2">A</Column><Column class="w-2/3">B</Column></Row><Button href="https://e.test" class="w-full">x</Button>')->html;

        self::assertStringContainsString('<td height="24"', $html);
        self::assertStringContainsString('lp-mh-12', $html);
        self::assertMatchesRegularExpression('/class="lp-column lp-mw-50p"[^>]*max-width: (199|200)px/', $html);
        // A width class of a Button stays CSS
        self::assertMatchesRegularExpression('/class="lp-button[^"]* w-full"/', $html);
    }

    public function testTheTextVersionDecodesTheSubstitutions(): void
    {
        $email = $this->render('', "<Text>Hi <Substitution name=\"Name\" default='a \"q\" & b' /></Text>", TemplateSyntax::SIMPLE);

        self::assertStringContainsString('{{Name|a &quot;q&quot; &amp; b}}', $email->html);
        self::assertStringContainsString('Hi {{Name|a "q" & b}}', $email->text);
    }

    public function testCssOfTheContentOfMso(): void
    {
        $email = $this->render('', '<Mso><Text class="text-muted">Outlook</Text></Mso>');

        self::assertMatchesRegularExpression('/<!--\[if mso\]><p class="lp-text text-muted" style="[^"]*color: #666670;/', $email->html);
        self::assertStringNotContainsString('lp-mso', $email->html);
        self::assertStringNotContainsString('Outlook', $email->text);
    }

    public function testRequiredPropIsNamed(): void
    {
        $this->expectExceptionMessage('E-mail component "Background" requires the "image" prop');
        $this->render('', '<Background>x</Background>');
    }

    public function testBorderClassOutOfABoxIsSolid(): void
    {
        self::assertMatchesRegularExpression('/<pre class="lp-code-block lp-code-bg border border-primary" style="[^"]*border-style: solid; border-width: 1px;/', $this->render('', '<Code code="x" class="border border-primary" />')->html);
    }

    public function testDarkClassesOfTailwindInOutlookCom(): void
    {
        $html = $this->render('', '<Text class="dark:text-success">t</Text>')->html;

        // The name without \: (SafeClassNames), Gmail drops such a selector
        self::assertMatchesRegularExpression('/\[data-ogsc\] \.dark-text-success ?\{color:/', $html);
        self::assertStringContainsString('class="lp-text dark-text-success"', $html);
    }

    public function testOwnColorClassOfATextWinsOverTheBoxByItsCss(): void
    {
        $html = $this->renderer()->renderString('<Html><Body><Container><Section class="bg-secondary text-on-secondary">'
            .'<Text class="text-white/80">a</Text><Text class="brand-ink">b</Text><Text class="text-sm">c</Text>'
            .'</Section></Container></Body></Html>')->html;

        // text-white/80 and an @utility with a color keep their own color; text-sm takes the one of the section
        self::assertMatchesRegularExpression('/<p class="lp-text text-white-80" style="[^"]*color: rgba\(255,255,255,\.8\);[^"]*">a/', $html);
        self::assertMatchesRegularExpression('/<p class="lp-text brand-ink" style="[^"]*color: #7c2d12;[^"]*">b/', $html);
        self::assertMatchesRegularExpression('/<p class="lp-text lp-dc-ffffff text-sm" style="[^"]*color: #ffffff;[^"]*">c/', $html);
    }

    public function testNoTwoClosingBracesInTheStyles(): void
    {
        // Outlook.com and the Outlook apps drop every rule after "}}"
        $css = '<Style>@media (max-width: 600px) { .a { color: red !important; } } .a:hover { color: blue; } @media print { .a { color: blue; } }</Style>';
        $html = $this->render($css, '<Text class="a">Hi</Text><DarkOnly>D</DarkOnly>')->html;
        self::assertStringContainsString('} }', $html);
        self::assertStringNotContainsString('}}', $html);
    }

    public function testNoBgcolorOfAGradient(): void
    {
        $css = '<Style>.a { background: linear-gradient(#ffffff, #000000); } .b { background: #ff0000; }</Style>';
        $html = $this->render($css, '<Section class="a">A</Section><Section class="b">B</Section>')->html;
        self::assertStringNotContainsString('bgcolor="linear', $html);
        self::assertStringContainsString('linear-gradient(#ffffff', $html);
        self::assertStringContainsString('bgcolor="#ff0000"', $html);
    }

    public function testWhatAForwardInOutlookKeeps(): void
    {
        // The editor of the new Outlook copies the sides of a link that is a block to a box around it
        $css = '<Style>.b { padding: 12px 22px; } @media (max-width: 600px) { .m { padding: 10px 8px !important; } }</Style>';
        foreach (['width="220"', 'width="full"'] as $width) {
            $html = $this->render($css, '<Button href="https://example.com" class="b" '.$width.'>Hi</Button>')->html;
            self::assertMatchesRegularExpression('/<a [^>]*[ "]padding: 12px 0 12px 0;[^>]*><span style="display: inline-block; padding: 0 22px 0 22px;">Hi<\/span>/', $html);
        }
        // Not where the sides would add up, nor without a width
        foreach (['class="b m" width="220"', 'class="b"'] as $attributes) {
            self::assertStringNotContainsString('<span', $this->render($css, '<Button href="https://example.com" '.$attributes.'>Hi</Button>')->html, $attributes);
        }
        // ...and drops the display: none of a <div>, not of a table
        self::assertMatchesRegularExpression('/<table [^>]*class="lp-mobile-only" style="display: none; mso-hide: all;"><tr><td><div [^>]*id="x"/', $this->render('', '<MobileOnly id="x">M</MobileOnly>')->html);
    }

    public function testTheBorderOfTheClassOfAButtonIsDrawnOnce(): void
    {
        $html = $this->render('<Style>.ghost { padding: 11px 21px; border: 1px solid #c6ff3d; }</Style>', '<Button href="https://example.com" class="ghost">Hi</Button>')->html;

        // On the cell; on the link too it is a second line, and the button is 2px higher than the one beside it
        self::assertMatchesRegularExpression('/<td [^>]*class="lp-button-cell[^>]*border: 1px solid #c6ff3d;/', $html);
        self::assertSame(1, preg_match('/<a [^>]*class="lp-button[^>]*>/', $html, $link));
        self::assertStringNotContainsString('1px solid', $link[0]);
        self::assertStringContainsString('border: 0', $link[0]);
    }

    public function testTheImageOfABackgroundIsNoShorthand(): void
    {
        // The reading pane of the new Outlook drops background: … url(…)
        $html = $this->render('', '<Background image="https://example.com/a.jpg" position="top"><Text>a</Text></Background><Background image="https://example.com/b.png" repeat><Text>b</Text></Background>')->html;

        self::assertStringContainsString("background-image: url('https://example.com/a.jpg'); background-repeat: no-repeat; background-position: top; background-size: cover;", $html);
        self::assertStringContainsString("background-image: url('https://example.com/b.png'); background-repeat: repeat;", $html);
        self::assertDoesNotMatchRegularExpression('/[\s";]background:[^;"]*url/', $html);
    }

    public function testAButtonInABackgroundIsNoVmlInsideVml(): void
    {
        $button = '<Button href="https://example.com" bulletproof>Hi</Button>';
        $html = $this->render('<Style>.hero { height: 300px; padding: 24px; vertical-align: bottom; }</Style>', '<Background image="https://example.com/a.jpg" class="hero"><Section>'.$button.'</Section></Background>')->html;

        self::assertStringContainsString('<v:rect', $html);
        self::assertStringNotContainsString('<v:roundrect', $html);
        // The padding for Word is of a cell: it knows none of a <div>
        self::assertMatchesRegularExpression('/<v:textbox[^>]*><table [^>]*height="300"[^>]*><tr><td valign="bottom" style="padding: 24px[^"]*;">/', $html);
        self::assertStringContainsString('<v:roundrect', $this->render('', $button)->html);
    }

    public function testTheDividersOfThreeColumnsAreInTheMiddleOfTheirGaps(): void
    {
        $html = $this->render('<Style>.g { gap: 24px; }</Style>', '<Row divider class="g"><Column>a</Column><Column>b</Column><Column>c</Column></Row>')->html;

        // A half of the gap on both sides of the two lines, nothing after the last column
        preg_match_all('/<td width="([\d.]+%?)" class="lp-eq-gap[^"]*"/', $html, $gaps);
        self::assertSame(['2%', '2%', '2%', '2%'], $gaps[1]);
    }

    public function testAComponentOfTheApplicationCanBeABox(): void
    {
        $renderer = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->enableTailwind()->addComponent(Panel::class)->build();
        $html = $renderer->renderString('<Html><Body><Panel class="p-6 bg-[#eef2ff]">Hi</Panel></Body></Html>')->html;

        // Its Tailwind classes are its props, as of a built-in box: the padding and the bgcolor of Outlook
        self::assertStringContainsString('<td class="panel" bgcolor="#eef2ff" style="padding: 24px 24px 24px 24px;', $html);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $head, string $body, TemplateSyntax $syntax = TemplateSyntax::NONE, array $context = [], string $page = ''): RenderedEmail
    {
        return $this->renderer()->renderString('<Html><Head>'.$head.'</Head><Body'.$page.'><Container>'.$body.'</Container></Body></Html>', $context, syntax: $syntax);
    }

    private function renderer(): EmailRenderer
    {
        return self::$renderer ??= EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))
            ->setTheme(new Theme(darkColors: ['background' => '#09090b', 'surface' => '#18181b', 'text' => '#e4e4e7', 'heading' => '#f4f4f5', 'border' => '#27272a', 'success' => '#4ade80']))
            ->enableTailwind('@utility brand-ink { color: #7c2d12; }')
            ->build();
    }
}

#[\Typefoundry\Letterpress\Component\AsEmailComponent(name: 'Panel')]
final class Panel implements \Typefoundry\Letterpress\Rendering\BoxComponent
{
    public int|string $padding = 0;

    public string $background = '';

    public function render(\Typefoundry\Letterpress\Rendering\RenderContext $context): string
    {
        $t = $context->theme();

        return '<table><tr><td class="panel"'.('' !== $this->background ? ' bgcolor="'.$t->color($this->background).'"' : '')
            .' style="padding: '.$context->cssPadding($this->padding).';">'.$context->children().'</td></tr></table>';
    }
}
