<?php

namespace Typefoundry\Letterpress\Twig\Tests\Component;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Rendering\RendersHtml;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\BuiltinTemplates;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\TwigTemplateExists;

final class BuiltinComponentsTest extends TestCase
{
    public function testEveryComponentRendersInPhp(): void
    {
        foreach (BuiltinComponents::classes() as $name => $class) {
            if (\in_array($name, BuiltinComponents::names(), true)) {
                self::assertTrue(is_a($class, RendersHtml::class, true), $name);
            }
        }
        self::assertFileExists(BuiltinComponents::stylesheet());
    }

    public function testTagsWithoutPrefixAsInJsx(): void
    {
        $twig = $this->twig([
            'bare.html.twig' => '<Container card><Row noequal><Column class="w-[200px]"><Text>Hi {{ name }}</Text></Column><Column><Button href="https://a.test">Go</Button></Column></Row></Container>',
            'prefixed.html.twig' => '<twig:Container card><twig:Row noequal><twig:Column class="w-[200px]"><twig:Text>Hi {{ name }}</twig:Text></twig:Column><twig:Column><twig:Button href="https://a.test">Go</twig:Button></twig:Column></twig:Row></twig:Container>',
        ], new Theme(variants: ['Container' => ['card' => ['padding' => 24]]]));

        $html = $twig->render('bare.html.twig', ['name' => 'Ann']);
        self::assertSame($twig->render('prefixed.html.twig', ['name' => 'Ann']), $html);
        self::assertStringContainsString('<p class="lp-text">Hi Ann</p>', $html);
        // 600 - 48: 200 for the first column, the rest for the second
        self::assertStringContainsString('max-width: 352px;', $html);
    }

    public function testButton(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Button href="[[Url]]" go class="big">Go</Button>',
        ], new Theme(variants: ['Button' => ['go' => ['background' => '#16a34a', 'padding' => '12px 24px']]]))->render('email.html.twig');

        self::assertStringContainsString('bgcolor="#16a34a"', $html);
        self::assertStringContainsString('mso-padding-alt: 12px 24px;', $html);
        self::assertStringContainsString('<a href="{{Url}}" target="_blank" class="lp-button big"', $html);
    }

    public function testContainerHasOutlookTable(): void
    {
        $html = $this->twig(['email.html.twig' => '<Container width="480" class="card">x</Container>'])
            ->render('email.html.twig');

        self::assertStringContainsString('<!--[if mso]><table role="presentation" width="480"', $html);
        self::assertStringContainsString('style="max-width: 480px;"', $html);
        self::assertStringContainsString('<td class="lp-container-cell card">', $html);
    }

    public function testPreviewIsPaddedTo200Characters(): void
    {
        $html = $this->twig(['email.html.twig' => '<Preview>Hello</Preview>'])->render('email.html.twig');

        self::assertStringContainsString('>Hello<div>', $html);
        self::assertSame(195, substr_count($html, "\u{00A0}\u{200C}\u{200B}\u{200D}\u{FEFF}"));
    }

    public function testHeadingLevel(): void
    {
        $twig = $this->twig([
            'h2.html.twig' => '<Heading h2>A</Heading>',
            'h6.html.twig' => '<Heading h6 align="center">A</Heading>',
            'default.html.twig' => '<Heading>A</Heading><Heading :level="3">B</Heading>',
        ]);

        self::assertStringContainsString('<h2 class="lp-heading lp-h2">A</h2>', $twig->render('h2.html.twig'));
        self::assertStringContainsString('<h6 class="lp-heading lp-h6', $twig->render('h6.html.twig'));
        self::assertStringContainsString('<h1 class="lp-heading lp-h1">A</h1><h3 class="lp-heading lp-h3">B</h3>', $twig->render('default.html.twig'));
    }

    public function testSubstitutionAndUnsubscribeLinkFollowTheSyntax(): void
    {
        $twig = $this->twig([
            'email.html.twig' => '<Substitution name="Name" default="customer" />'
                .' <a href="{{ email_unsubscribe_url() }}" target="_blank" class="lp-link">Unsubscribe</a>',
        ]);

        self::assertSame(
            '{{Name|customer}} <a href="{{UnsubscribeUrl}}" target="_blank" class="lp-link">Unsubscribe</a>',
            $twig->render('email.html.twig', ['email_syntax' => TemplateSyntax::SIMPLE]),
        );
        self::assertSame(
            '#if($Name)${Name}#{else}customer#end <a href="${UnsubscribeUrl}" target="_blank" class="lp-link">Unsubscribe</a>',
            $twig->render('email.html.twig', ['email_syntax' => TemplateSyntax::VELOCITY]),
        );
    }

    public function testGridWidthsForOutlookAndPhones(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Container card>'
                .'<Row><Column>A</Column><Column class="mobile:w-[50%]">B</Column></Row>'
                .'<Row :stack="false"><Column class="w-[25%]">C</Column><Column class="w-[75%]">D</Column></Row>'
                .'</Container>',
        ], new Theme(variants: ['Container' => ['card' => ['padding' => 20]]]))->render('email.html.twig');

        // 600 - 2 × 20 = 560, shared by the 2 columns counted by the pre-lexer
        self::assertStringContainsString('<table role="presentation" width="560"', $html);
        self::assertSame(2, substr_count($html, '<td width="280" valign="top" style="width: 280px;">'));
        self::assertStringContainsString('class="lp-column lp-mw-100p" style="display: inline-block; vertical-align: top; width: 100%; max-width: 280px;', $html);
        self::assertStringContainsString('class="lp-column lp-mw-50p"', $html);
        // Side by side on phones too: in percents
        self::assertStringContainsString('width: 25%;', $html);
        self::assertStringContainsString('width: 75%;', $html);
        self::assertStringContainsString('<td width="140"', $html);
    }

    public function testColumnsSideBySideOnPhonesAreATable(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row :stack="false" noequal class="total" end><Column card class="w-[25%]">A</Column><Column class="w-[50%]">B</Column></Row>'
                .'<Row :stack="false" noequal reverse><Column class="w-[200px]">C</Column><Column>D</Column></Row>'
                .'<Row :stack="false" noequal><Column class="w-2/3">E</Column><Column class="w-1/3">F</Column><Column class="w-1/2">G</Column></Row>',
        ], new Theme(variants: ['Column' => ['card' => ['padding' => 8]], 'Row' => ['end' => ['align' => 'right']]]))->render('email.html.twig');

        // One table, a cell a column, the rest of the row before the columns (align right); nothing for Outlook alone
        self::assertStringContainsString('<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="lp-row lp-row-table total"><tr>'."\n"
            .'<td width="150" style="width: 25%; font-size: 0; line-height: 0;">&nbsp;</td>'."\n"
            .'<td width="150" valign="top" class="lp-column" style="width: 25%; padding: 0; vertical-align: top;">', $html);
        // The box on the cell inside
        self::assertStringContainsString('<td class="lp-column-cell" valign="top" style="padding: 8px; vertical-align: top;">', $html);
        self::assertStringContainsString('<td width="300" valign="top" class="lp-column" style="width: 50%; padding: 0; vertical-align: top;">', $html);
        self::assertStringNotContainsString('inline-block', $html);
        self::assertStringNotContainsString('[if mso]><td', $html);
        // Reversed: right to left, the content of each cell left to right
        self::assertStringContainsString('dir="rtl"><tr>', $html);
        // A width in px stays px on phones, the column without width takes the rest of the row
        self::assertStringContainsString('<td width="200" valign="top" class="lp-column" style="width: 200px; padding: 0; vertical-align: top; direction: ltr;" dir="ltr">', $html);
        self::assertStringContainsString('<td valign="top" class="lp-column" style="padding: 0; vertical-align: top; direction: ltr;" dir="ltr">', $html);
        // A table for each line of the grid, the rest of the second line after its column
        self::assertSame(1, substr_count($html, 'class="lp-grid"'));
        self::assertStringContainsString('style="width: 50%;', $html);
        self::assertMatchesRegularExpression('/G\s*<\/td>\s*<\/tr>\s*<\/table>\s*<\/td>\s*<td width="300" style="width: 50%; font-size: 0; line-height: 0;">&nbsp;<\/td>\s*<\/tr><\/table>/', $html);
        self::assertSame(4, substr_count($html, 'lp-row-table'));
    }

    public function testMobileColumnsOfRowAndWidthOfColumn(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row>'
                .'{% for i in 1..3 %}<Column class="mobile:w-1/2">{{ i }}</Column>{% endfor %}'
                .'</Row>'
                .'<Row><Column class="mobile:w-1/2">A</Column><Column class="mobile:w-[100%]">B</Column></Row>'
                .'<Row><Column class="mobile:w-1/3 card">C</Column><Column class="w-[25%] mobile:w-auto">D</Column></Row>',
        ])->render('email.html.twig');

        self::assertSame(4, substr_count($html, 'class="lp-column lp-mw-50p"'));
        // 100% on phones by default, given here too
        self::assertSame(1, substr_count($html, 'class="lp-column lp-mw-100p"'));
        // The class of a box goes on its visible cell
        self::assertStringContainsString('class="lp-column lp-mw-33_3333p"', $html);
        self::assertStringContainsString('<td class="lp-column-cell card"', $html);
        self::assertStringContainsString('class="lp-column lp-mw-25p"', $html);
        // Without @media: the hybrid layout, one under another by itself
        self::assertStringContainsString('width: 100%; max-width: 200px;', $html);
    }

    public function testWrongMobileWidthIsWarned(): void
    {
        // Of a variant of the theme: the CSS gives only widths
        $twig = $this->twig(['email.html.twig' => '<Row noequal><Column wide>A</Column></Row>'], new Theme(variants: ['Column' => ['wide' => ['mobile:width' => 'wide']]]));
        $html = $twig->render('email.html.twig');
        $warnings = $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush();

        self::assertStringContainsString('class="lp-column lp-mw-100p"', $html);
        self::assertCount(1, $warnings);
        self::assertSame('mobile:width="wide" of <Column> is not a width: the column is 100% on phones', $warnings[0]->message);
    }

    public function testReversedRow(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row reverse noequal><Column class="w-[40%]">Image</Column><Column>Text</Column></Row>',
        ])->render('email.html.twig');

        // From right to left on the desktop and in Outlook, the content of the columns from left to right
        // letter-spacing 0 on the row: a browser puts it after each inline-block column, the last one would go under
        self::assertStringContainsString('<div class="lp-row" style="font-size: 0; letter-spacing: 0; text-align: left; direction: rtl;" dir="rtl">', $html);
        self::assertStringContainsString('cellspacing="0" align="left" dir="rtl"><tr>', $html);
        self::assertSame(2, substr_count($html, 'font-size: 16px; letter-spacing: normal; direction: ltr;" dir="ltr">'));
        self::assertSame(2, substr_count($html, 'px;" dir="ltr"><![endif]-->'));
        // In the order of the template: on phones the image is above
        self::assertLessThan(strpos($html, 'Text'), strpos($html, 'Image'));
    }

    public function testTheBodyOfAComponentSeesTheVariablesOfItsTemplate(): void
    {
        // "row" of the loop, "width" and "background" of the template: not the variables of the same name of the components
        $html = $this->twig([
            'email.html.twig' => '{% set width = "outer" %}{% set background = "outer-bg" %}'
                .'{% for row in [{title: "First"}] %}<Row><Column>[{{ row.title }}|{{ width }}]</Column></Row>{% endfor %}'
                .'<Section>[{{ background }}]</Section>',
        ])->render('email.html.twig');

        self::assertStringContainsString('[First|outer]', $html);
        self::assertStringContainsString('[outer-bg]', $html);
    }

    public function testColumnsWithoutWidthShareTheRest(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row class="w-[600px]"><Column class="w-[120px]">A</Column><Column>B</Column></Row>'
                .'<Row class="w-[600px]"><Column class="w-[25%]">C</Column><Column>D</Column><Column>E</Column></Row>',
        ])->render('email.html.twig');

        // As in MJML: 120 px and the rest, 480; 25% (150) and the rest in two, 225 each
        self::assertStringContainsString('<td width="120"', $html);
        self::assertStringContainsString('<td width="480"', $html);
        self::assertStringContainsString('<td width="150"', $html);
        self::assertSame(2, substr_count($html, '<td width="225"'));
        self::assertStringNotContainsString('<td width="300"', $html);
    }

    public function testColumnWidthOfAnExpressionLeavesTheRestToTheNextColumns(): void
    {
        // A width known only when rendered: the columns without width after it take what it leaves
        $html = $this->twig([
            'email.html.twig' => '<Row class="w-[600px]"><Column class="w-[{{ 120 }}px]">A</Column><Column>B</Column></Row>',
        ])->render('email.html.twig');

        self::assertStringContainsString('<td width="120"', $html);
        self::assertStringContainsString('<td width="480"', $html);
    }

    public function testMobilePadding(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Container card>'
                .'<Section card>'
                .'<Row noequal><Column card>A</Column></Row>'
                .'</Section>'
                .'<Background image="https://a.test/bg.jpg" card>H</Background>'
                .'</Container>',
        ], new Theme(variants: [
            'Container' => ['card' => ['padding' => 32, 'mobile:padding' => '16 8']],
            'Section' => ['card' => ['mobile:padding' => '0']],
            'Column' => ['card' => ['padding' => 16, 'mobile:padding' => 8]],
            'Background' => ['card' => ['mobile:padding' => 12]],
        ]))->render('email.html.twig');

        self::assertStringContainsString('<td class="lp-container-cell lp-mp-16-8" style="padding: 32px;">', $html);
        self::assertStringContainsString('<td class="lp-section-cell lp-mp-0">', $html);
        self::assertStringContainsString('<td class="lp-column-cell lp-mp-8" valign="top" style="padding: 16px; vertical-align: top;">', $html);
        self::assertStringContainsString('<div class="lp-background-content lp-mp-12"', $html);
    }

    public function testUnknownPropIsWarned(): void
    {
        $warnings = $this->warnings(
            '<Row><Column columns="3" padding-left="8" mobile-width="50%" class="x" data-id="1" aria-label="a">A</Column></Row>'
            .'<Text colour="red" font-size="20">T</Text><Button href="https://a.test" variant="outline">B</Button>',
        );

        self::assertSame([
            '<Column> has no prop "columns": it is put into the HTML as an attribute',
            '<Column> has no prop "padding-left": it is put into the HTML as an attribute',
            '<Column> has no prop "mobile-width": it is put into the HTML as an attribute',
            '<Text> has no prop "colour": it is put into the HTML as an attribute',
            '<Text> has no prop "font-size": it is put into the HTML as an attribute',
            // variant="..." names variants: the theme has none
            '<Button outline>: the theme has no such variant',
        ], array_map(static fn ($warning): string => $warning->message, $warnings));
        self::assertSame('It is a prop of <Row>.', $warnings[0]->hint);
        self::assertStringStartsWith('The look is CSS: class="name"', $warnings[1]->hint);
        // mobile:width is CSS: no prop of the tag to offer
        self::assertStringNotContainsString('span', $warnings[2]->hint);
        self::assertStringStartsWith('The look is CSS: class="name"', $warnings[3]->hint);
        self::assertStringStartsWith('The look is CSS: class="name"', $warnings[4]->hint);
        self::assertSame('Give it in variants: of the theme.', $warnings[5]->hint);
    }

    public function testStringForBooleanPropIsTakenAsBoolean(): void
    {
        $twig = $this->twig([
            'email.html.twig' => '<Row stack="false" equal="false"><Column>A</Column></Row>'
                .'<Img src="https://a.test/i.png" alt="" width="10" fluid="true" />',
        ]);
        $html = $twig->render('email.html.twig');
        $warnings = $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush();

        // Side by side on phones: a cell of a table, in percents, no class for phones
        self::assertStringContainsString('<td width="600" valign="top" class="lp-column" style="width: 100%; padding: 0; vertical-align: top;">', $html);
        self::assertStringContainsString('lp-img-fluid', $html);
        // true and false are written as in HTML: no warning
        self::assertCount(0, $warnings);
    }

    public function testColumnsInLoopAreCounted(): void
    {
        self::assertSame([], $this->warnings('<Row>{% for i in 1..3 %}<Column>{{ i }}</Column>{% endfor %}</Row>'));

        self::assertSame([], $this->warnings('<Row columns="3">{% for i in 1..3 %}<Column>{{ i }}</Column>{% endfor %}</Row>'));
        self::assertSame([], $this->warnings('<Row><Column>A</Column><Column>B</Column><Column>C</Column></Row>'));
    }

    public function testColumnsOverTheRowWrap(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row noequal><Column class="w-[70%]">A</Column><Column class="w-[50%]">B</Column></Row>']);
        $html = $twig->render('email.html.twig');

        // Over 100% together: B goes to the next line, in Outlook too; no warning
        self::assertSame([], $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush());
        self::assertStringContainsString('<!--[if mso]></tr></table><table role="presentation" width="600"', $html);
        self::assertStringContainsString('max-width: 420px;', $html);
        self::assertStringContainsString('max-width: 300px;', $html);
    }

    public function testCorrectLayoutHasNoWarnings(): void
    {
        self::assertSame([], $this->warnings(
            '<Html><Head /><Body><Preview>p</Preview>'
            .'<Container card><Section card>'
            .'<Row reverse><Column class="w-[40%] mobile:w-1/3">A</Column><Column class="mobile:w-1/2">B</Column></Row>'
            .'<Row :stack="false"><Column class="w-[25%]">C</Column><Column class="w-[75%]">D</Column></Row>'
            .'<Heading h2 class="t">H</Heading><Text class="t">T</Text>'
            .'<Button href="https://a.test" width="full">B</Button><Img src="https://a.test/i.png" alt="" width="10" fluid />'
            .'<Hr /><Section space /><MobileOnly>M</MobileOnly><DesktopOnly>D</DesktopOnly>'
            .'<Background image="https://a.test/a.jpg" card>H</Background>'
            .'</Section></Container></Body></Html>',
            theme: new Theme(variants: [
                'Container' => ['card' => ['padding' => 32, 'mobile:padding' => 16]],
                'Section' => ['card' => ['padding' => 8], 'space' => ['height' => 8]],
                'Background' => ['card' => ['mobile:padding' => 12]],
            ]),
        ));
    }

    public function testThemeDefaultsVariantsAndSpacing(): void
    {
        $twig = $this->twig(
            ['email.html.twig' => '<Container><Button href="https://a.test" outline>A</Button>'
                .'<Button href="https://a.test" variant="ghost">B</Button><Section space /></Container>'],
            new Theme(
                components: ['Container' => ['padding' => 'xl', 'mobile:padding' => 'md'], 'Button' => ['radius' => 999]],
                variants: ['Button' => ['outline' => ['background' => 'surface', 'color' => 'primary']], 'Section' => ['space' => ['height' => 'lg']]],
            ),
        );
        $html = $twig->render('email.html.twig');
        $warnings = $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush();

        self::assertStringContainsString('<td class="lp-container-cell lp-mp-16" style="padding: 32px;">', $html);
        self::assertStringContainsString('bgcolor="#ffffff" class="lp-button-cell" style="background-color: #ffffff; border-radius: 999px;', $html);
        self::assertStringContainsString('style="color: #4f46e5; background-color: transparent; padding: 12px 24px; border-radius: 999px;">A</a>', $html);
        self::assertStringContainsString('<td height="24"', $html);
        self::assertCount(1, $warnings);
        self::assertSame('<Button ghost>: the theme has no such variant', $warnings[0]->message);
        self::assertSame('The variants of <Button>: outline.', $warnings[0]->hint);
    }

    public function testDarkMode(): void
    {
        $html = $this->twig(
            ['email.html.twig' => '<Html><Head /><Body><Container card>'
                .'<Button href="https://a.test">A</Button>'
                .'<Img src="https://a.test/logo.png" dark:src="https://a.test/logo-white.png" alt="Logo" width="120" />'
                .'<DarkOnly>D</DarkOnly><LightOnly>L</LightOnly>'
                .'</Container></Body></Html>'],
            new Theme(darkColors: ['surface' => '#18181b', 'primary' => '#818cf8'], variants: ['Container' => ['card' => ['background' => 'surface']]]),
        )->render('email.html.twig');

        self::assertStringContainsString('<meta name="color-scheme" content="light dark">', $html);
        self::assertStringContainsString('class="lp-container-cell lp-bg-surface"', $html);
        self::assertStringContainsString('class="lp-button-cell lp-bg-primary"', $html);
        // on-primary has no dark color: no class
        self::assertStringContainsString('class="lp-button" style=', $html);
        self::assertStringContainsString('<img src="https://a.test/logo.png" alt="Logo" width="120" class="lp-img lp-light-only">', $html);
        self::assertStringContainsString('<!--[if !mso]><!--><table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" class="lp-dark-only" style="display: none; mso-hide: all;"><tr><td><img src="https://a.test/logo-white.png"', $html);
        self::assertStringContainsString('<div class="lp-light-only">L</div>', $html);
    }

    public function testNoDarkModeWithoutDarkColors(): void
    {
        $html = $this->twig(['email.html.twig' => '<Html><Head /><Body><Container card>x</Container></Body></Html>'], new Theme(variants: ['Container' => ['card' => ['background' => 'surface']]]))
            ->render('email.html.twig');

        self::assertStringNotContainsString('color-scheme', $html);
        self::assertStringNotContainsString('lp-bg-', $html);
    }

    public function testBackgroundOfAFixedHeightHasVmlForOutlook(): void
    {
        $html = $this->twig(['email.html.twig' => '<Background image="https://a.test/bg.jpg" class="h-[240px] mobile:h-[160px] align-middle">Hi</Background>'])
            ->render('email.html.twig');

        self::assertStringContainsString('background="https://a.test/bg.jpg" height="240"', $html);
        self::assertStringContainsString('<v:rect xmlns:v="urn:schemas-microsoft-com:vml" fill="true" stroke="false" style="width: 600px; height: 240px;">', $html);
        self::assertStringContainsString('<v:fill type="frame"', $html);
        self::assertStringContainsString('lp-background-cell lp-mbh-160', $html);
    }

    public function testButtonTakesThemeTokens(): void
    {
        $html = $this->twig(['email.html.twig' => '<Button href="https://a.test" alert>Go</Button>'], new Theme(variants: ['Button' => ['alert' => ['background' => 'danger']]]))
            ->render('email.html.twig');

        self::assertStringContainsString('bgcolor="#dc2626"', $html);
        // The default radius and padding of the theme
        self::assertStringContainsString('border-radius: 6px; mso-padding-alt: 12px 24px;', $html);
    }

    public function testImgLink(): void
    {
        $html = $this->twig(['email.html.twig' => '<Img src="a.png" alt="A" href="https://a.test" />'])
            ->render('email.html.twig');

        self::assertSame('<a href="https://a.test" target="_blank" class="lp-img-link"><img src="a.png" alt="A" class="lp-img"></a>', trim($html));
    }

    public function testApplicationTemplateReplacesBuiltinOne(): void
    {
        $html = $this->twig([
            'components/Button.html.twig' => '<span class="own">{% block content %}{% endblock %}</span>',
            'email.html.twig' => '<Button>Go</Button>',
        ])->render('email.html.twig');

        self::assertSame('<span class="own">Go</span>', $html);
    }

    public function testGridWrapsColumnsAndSharesTheGutter(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row class="gap-6"><Column class="w-2/3 mobile:w-1/2">A</Column><Column class="w-1/3 mobile:w-1/2">B</Column><Column class="w-1/2 ml-[25%] mobile:w-1/2">C</Column></Row>',
        ])->render('email.html.twig');

        // 2/3 + 1/3 of 600: 400 + 200, the gutter of 24 shared 0/8 and 16/0
        self::assertStringContainsString('max-width: 400px;', $html);
        self::assertStringContainsString('max-width: 200px;', $html);
        self::assertStringContainsString('padding: 0px 8px 0px 0px;', $html);
        self::assertStringContainsString('padding: 0px 0px 0px 16px;', $html);
        // C does not fit the first line: a new table in Outlook, its margin-left of 150 + 6 px on its left
        self::assertStringContainsString('<!--[if mso]></tr></table><table role="presentation" width="600"', $html);
        self::assertStringContainsString('padding: 24px 6px 0px 156px;', $html);
        self::assertSame(3, substr_count($html, 'lp-mw-50p'));
    }

    public function testColumnOfGridTakesTheBoxOfTheGrid(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row card class="gap-6"><Column><Row noequal class="gap-6"><Column>A</Column></Row></Column><Column card>B</Column></Row>',
        ], new Theme(variants: ['Row' => ['card' => ['padding' => 16, 'border' => true]], 'Column' => ['card' => ['background' => 'surface']]]))->render('email.html.twig');

        self::assertSame(2, substr_count($html, 'border: 1px solid #e4e4e7;'));
        self::assertStringContainsString('bgcolor="#ffffff"', $html);
        // The grid inside: 300 - 12 of the gutter - 32 of the padding - 2 of the border
        self::assertStringContainsString('<table role="presentation" width="254"', $html);
    }

    public function testRowInColumnOfGridIsARowOfItsOwn(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Row noequal class="gap-6"><Column class="w-1/2"><Row noequal><Column class="w-[50%]">A</Column><Column>B</Column></Row></Column><Column class="w-1/2">C</Column></Row>',
        ])->render('email.html.twig');

        // The row in the half of 600 without the gutter of 24: its columns of 144, the columns of the grid of 300
        self::assertSame(2, substr_count($html, 'max-width: 300px;'));
        self::assertSame(2, substr_count($html, 'max-width: 144px;'));
    }

    public function testColumnPropsOfTheOtherLayoutWarn(): void
    {
        self::assertSame('<Column> is not inside <Row>: the columns are not side by side in Outlook', $this->warnings('<Column>A</Column>')[0]->message);
        // The props of the grid of 12 that was: their CSS instead
        $warnings = $this->warnings('<Row grid mobile:columns="2"><Column span="6" offset="1" mobile:span="12">A</Column></Row>');
        self::assertSame([
            '<Row grid="...">: there is no such prop',
            '<Row mobileColumns="...">: there is no such prop',
            '<Column span="...">: there is no such prop',
            '<Column offset="...">: there is no such prop',
            '<Column mobileSpan="...">: there is no such prop',
        ], array_map(static fn ($warning): string => $warning->message, $warnings));
        self::assertStringStartsWith('The width of a column is CSS: class="w-1/3"', $warnings[2]->hint);
        // Columns written by a component: the row reads their widths when it is rendered
        self::assertSame([], $this->warnings('<Row>{{ include("half.html.twig") }}{{ include("half.html.twig") }}{{ include("half.html.twig") }}</Row>', ['half.html.twig' => '<Column class="w-1/2">A</Column>']));
    }

    public function testTable(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Table :head="[\'Item\', \'Price\']" :rows="[[\'<b>A</b>\', 10], [\'B\', 20]]" :foot="[[\'Total\', 30]]" :align="[\'left\', \'right\']" striped cards />',
        ])->render('email.html.twig');

        self::assertStringContainsString('<th scope="col"', $html);
        self::assertStringNotContainsString('role="presentation"', $html);
        // The cells are data
        self::assertStringContainsString('&lt;b&gt;A&lt;/b&gt;', $html);
        self::assertStringContainsString('text-align: right;', $html);
        self::assertSame(1, substr_count($html, 'bgcolor="#f4f4f5" style="background-color: #f4f4f5;"'));
        self::assertStringContainsString('<tfoot class="lp-table-foot">', $html);
        self::assertStringContainsString('class="lp-table lp-table-cards"', $html);
        self::assertStringContainsString('<span class="lp-table-label" style="display: none; mso-hide: all; font-size: 0; font-weight: bold;">Price: </span>20', $html);
    }

    public function testTableWithOwnRows(): void
    {
        $html = $this->twig(['email.html.twig' => '<Table><tr><td>Own</td></tr></Table>'])->render('email.html.twig');

        self::assertStringContainsString('<tr><td>Own</td></tr></table>', $html);
    }

    public function testBackgroundHasVmlThatGrowsWithTheContent(): void
    {
        $html = $this->twig([
            'email.html.twig' => '<Background image="https://a.test/bg.png" dark>Hi</Background>',
        ], new Theme(variants: ['Background' => ['dark' => ['background' => '#000000', 'color' => '#ffffff', 'padding' => 40]]]))->render('email.html.twig');

        // background is the color behind the image; color is the color of the text
        self::assertStringContainsString('background="https://a.test/bg.png" class="lp-background-cell" bgcolor="#000000"', $html);
        self::assertStringContainsString('color: #ffffff;', $html);
        self::assertStringContainsString('<v:fill type="frame" aspect="atleast" position="0,0" origin="0,0" src="https://a.test/bg.png" color="#000000"', $html);
        self::assertStringContainsString('<v:fill type="frame" aspect="atleast"', $html);
        self::assertStringContainsString('mso-fit-shape-to-text: true;', $html);
        self::assertStringContainsString('padding: 40px;', $html);
    }

    public function testHidden(): void
    {
        $html = $this->twig(['email.html.twig' => '<Hidden>x</Hidden>'])->render('email.html.twig');

        self::assertStringContainsString('<!--[if !mso]><!--><div class="lp-hidden"', $html);
        self::assertStringContainsString('mso-hide: all;" aria-hidden="true">x</div><!--<![endif]-->', $html);
    }

    /**
     * @param array<string, string> $templates more templates
     *
     * @return list<\Typefoundry\Letterpress\Inspection\Lint\EmailWarning> of the components
     */
    private function warnings(string $template, array $templates = [], Theme $theme = new Theme()): array
    {
        $twig = $this->twig(['email.html.twig' => $template, ...$templates], $theme);
        $twig->render('email.html.twig', ['email_syntax' => TemplateSyntax::NONE]);

        return $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush();
    }

    /**
     * @param array<string, string> $templates
     */
    private function twig(array $templates, Theme $theme = new Theme()): Environment
    {
        $loader = new ArrayLoader($templates);
        $twig = EmailEnvironmentFactory::create(
            $loader,
            new ComponentContextFactory(new ComponentRegistry([], 'components', BuiltinTemplates::templates(), new TwigTemplateExists($loader), BuiltinComponents::classes())),
            theme: $theme,
        );
        // The classes of the CSS are props, as EmailRenderer sets them: <Style>, Tailwind (w-1/4, mobile:w-1/2)
        new EmailRenderer($twig, [new TailwindCssProvider(theme: $twig->getExtension(EmailComponentExtension::class)->getThemes())]);

        return $twig;
    }
}
