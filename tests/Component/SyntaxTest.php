<?php

namespace Typefoundry\Letterpress\Twig\Tests\Component;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\BuiltinTemplates;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Twig\TwigTemplateExists;

/**
 * The shorter syntax of the templates: gap of a box, H1…H6, true/false and no<prop> without an expression, the
 * content and the slots of a component of a template, <Slot>, the columns of a Row made by a loop, valign of a Row,
 * the sizes of the text of the theme.
 */
final class SyntaxTest extends TestCase
{
    public function testGapBetweenTheComponentsOfABox(): void
    {
        $html = self::email('<Section class="stack"><Text>A</Text>{% for x in [1, 2] %}<Text>{{ x }}</Text>{% endfor %}<Anchor href="https://a.test">link</Anchor></Section>', '.stack { gap: 24px; }')->html;

        // A, 1, 2: a gap before the second and the third; the link is text, no gap
        self::assertSame(2, substr_count($html, 'class="lp-spacer lp-gap"'));
        self::assertStringContainsString('height="24"', $html);
    }

    public function testGapIsForTheComponentsRightInsideTheBox(): void
    {
        // A token of the spacing of the theme as a variable
        $html = self::email('<Section class="stack"><Row><Column><Text>A</Text><Text>B</Text></Column><Column>C</Column></Row><Text>D</Text></Section>', '.stack { gap: var(--spacing-md); }')->html;

        // Row and Text: one gap; the texts of the column are not in the stack of the section
        self::assertSame(1, substr_count($html, 'lp-gap'));
        self::assertStringContainsString('height="16"', $html);
    }

    public function testGapGoesThroughTheVisibilityComponents(): void
    {
        $html = self::email('<Section class="stack"><Text>A</Text><MobileOnly><Text>B</Text></MobileOnly></Section>', '.stack { gap: 8px; } @media (max-width: 600px) { .stack { gap: 4px !important; } }')->html;

        // The gap of B is inside MobileOnly: hidden with it on the desktop
        self::assertMatchesRegularExpression('/lp-mobile-only[^>]*><tr><td>\s*<table[^>]*lp-gap lp-mh-4/', $html);
    }

    public function testGapOfAClass(): void
    {
        $html = self::email('<Section class="stack"><Text>A</Text><Text>B</Text></Section>', '.stack { gap: 12px; } @media (max-width: 600px) { .stack { gap: 6px !important; } }')->html;

        self::assertStringContainsString('height="12"', $html);
        self::assertStringContainsString('lp-gap lp-mh-6', $html);
        // Read as the gap of the box, not CSS of the mail clients: no warning of an unsupported gap
        self::assertStringNotContainsString('gap:', $html);
        self::assertSame([], array_values(array_filter(array_map(static fn ($warning): string => $warning->message, self::email('<Section class="stack"><Text>A</Text></Section>', '.stack { gap: 12px; }')->warnings), static fn (string $message): bool => str_contains($message, 'gap'))));
    }

    public function testGapOfAColumnOfAGrid(): void
    {
        $html = $this->render('<Row grid><Column span="6" stack><Text>A</Text><Text>B</Text></Column><Column span="6" inset stack><Text>C</Text><Text>D</Text></Column></Row>', theme: new Theme(variants: ['Column' => ['inset' => ['padding' => 8], 'stack' => ['gap' => 10]]]));

        self::assertSame(2, substr_count($html, 'lp-gap'));
    }

    public function testTrueAndFalseWithoutAnExpression(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row stack="false"><Column>A</Column><Column>B</Column></Row>']);
        $html = $twig->render('email.html.twig');

        self::assertStringContainsString('lp-row lp-row-table', $html);
        self::assertSame([], self::warnings($twig));
    }

    public function testNoBeforeAPropIsFalse(): void
    {
        $twig = $this->twig([
            'email.html.twig' => '<Row nostack><Column>A</Column><Column>B</Column></Row><Card noborder>D</Card>',
            'components/Card.html.twig' => '{% props border = true %}<div data-border="{{ border ? 1 : 0 }}" {{ attributes }}>{% block content %}{% endblock %}</div>',
        ]);
        $html = $twig->render('email.html.twig');

        self::assertSame($html, str_replace('nostack', '', $html));
        self::assertStringContainsString('lp-row lp-row-table', $html);
        self::assertStringContainsString('<div data-border="0" >D</div>', $html);
        self::assertSame([], self::warnings($twig));
    }

    public function testAStringThatIsNotTrueOrFalseIsAMistake(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row stack="no"><Column>A</Column></Row>']);
        $twig->render('email.html.twig');

        self::assertStringContainsString('"no" is a string', self::warnings($twig)[0] ?? '');
    }

    public function testInlineOfARowIsGone(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row inline nowrap><Column>A</Column></Row>']);
        $twig->render('email.html.twig');

        self::assertSame(['<Row inline="...">: there is no such prop', '<Row nowrap="...">: there is no such prop'], self::warnings($twig));
    }

    public function testTheColumnsOfARowAreEqualUnlessTold(): void
    {
        $equal = fn (string $template): bool => str_contains($this->twig(['email.html.twig' => '<Style>.half { width: 50%; } @media (max-width: 600px) { .half { width: 50% !important; } .full { width: 100% !important; } }</Style>'.$template])->render('email.html.twig'), 'lp-eq-cell');

        self::assertTrue($equal('<Row><Column>A</Column><Column>B</Column></Row>'));
        self::assertTrue($equal('<Row><Column class="full">A</Column><Column>B</Column></Row>'));
        self::assertFalse($equal('<Row noequal><Column>A</Column><Column>B</Column></Row>'));
        self::assertFalse($equal('<Row equal="false"><Column>A</Column><Column>B</Column></Row>'));
        // The cells of a table do not wrap: a width on phones needs the columns that do
        self::assertFalse($equal('<Row><Column class="half">A</Column><Column>B</Column></Row>'));
        self::assertFalse($equal('<Row>{% for i in 1..2 %}<Column class="half">{{ i }}</Column>{% endfor %}</Row>'));
    }

    public function testTheDividerOfARow(): void
    {
        $columns = '<Column>A</Column><Column>B</Column>';
        $render = fn (string $template): string => $this->twig(['email.html.twig' => '<Style>.g { gap: 16px; }</Style>'.$template])->render('email.html.twig');

        // Without a gap: on the edge of the cell; with one: of the empty cell of the gap
        self::assertMatchesRegularExpression('/<td[^>]*class="lp-column[^"]*lp-grid-divider[^"]*"[^>]*border-left: 1px solid[^>]*>\s*B/', $render('<Row divider>'.$columns.'</Row>'));
        self::assertMatchesRegularExpression('/<td[^>]*class="lp-eq-gap"[^>]*border-left: 1px solid/', $render('<Row divider class="g">'.$columns.'</Row>'));
        // From right to left: the second column is on the left, the line on its right
        foreach (['', ' noequal'] as $flag) {
            $html = $render('<Row reverse divider'.$flag.'>'.$columns.'</Row>');
            self::assertSame(1, substr_count($html, 'border-right: 1px solid'));
            self::assertStringNotContainsString('border-left: 1px solid', $html);
        }
    }

    public function testTheWidthOfARow(): void
    {
        foreach (['', ' nostack'] as $flag) {
            foreach (['', ' gap: 16px;'] as $gap) {
                $html = $this->twig(['email.html.twig' => '<Style>.quote { width: 440px; text-align: center;'.$gap.' }</Style><Row class="quote"'.$flag.'><Column>A</Column><Column>B</Column></Row>'])->render('email.html.twig');

                // Up to 440px, less on a narrower screen; Outlook gets a table in px
                self::assertStringContainsString('<div style="max-width: 440px; margin: 0 auto;">', $html);
                self::assertStringContainsString('<!--[if mso]><table role="presentation" width="440"', $html);
            }
        }
        self::assertStringNotContainsString('max-width: 600px;', $this->twig(['email.html.twig' => '<Row><Column>A</Column></Row>'])->render('email.html.twig'));
    }

    public function testTheColumnsInPxOfARowThatDoesNotStack(): void
    {
        $html = $this->twig(['email.html.twig' => '<Style>.icons { text-align: center; } .icons .Column { width: 40px; } .pad { padding: 4px; }</Style><Row nostack class="icons"><Column class="pad">A</Column><Column>B</Column></Row>'])->render('email.html.twig');

        self::assertStringContainsString('width: 40px; box-sizing: border-box;', $html);
        // What is left around them has no width: a % of the desktop would not fit a phone
        self::assertSame(2, substr_count($html, '<td style="font-size: 0; line-height: 0;">'));
    }

    public function testStackOfATableIsCards(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Table :head="[\'A\']" :rows="[[1]]" stack />']);
        $html = $twig->render('email.html.twig');
        $warning = $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush()[0] ?? null;

        self::assertStringNotContainsString('lp-table-cards', $html);
        self::assertSame('<Table stack="...">: there is no such prop', $warning?->message);
        self::assertStringContainsString('<Table cards>', $warning->hint);
    }

    public function testTheHintsNameTheFlagAsItIsWritten(): void
    {
        foreach ([
            '<Row nostak><Column>A</Column></Row>' => 'Did you mean nostack?',
            '<Row nostack="1"><Column>A</Column></Row>' => 'Write it without a value: <Row nostack>, or stack="false".',
            '<Table nolnes :head="[\'A\']" :rows="[[1]]" />' => 'Did you mean nolines?',
        ] as $template => $hint) {
            $twig = $this->twig(['email.html.twig' => $template]);
            $twig->render('email.html.twig');

            self::assertStringStartsWith($hint, $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush()[0]->hint ?? '', $template);
        }
    }

    public function testTheColumnsOfALoopShareTheRow(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row noequal>{% for x in [1, 2, 3] %}<Column>{{ x }}</Column>{% endfor %}</Row>']);
        $html = $twig->render('email.html.twig');

        // 600 / 3, no <Row columns="3">
        self::assertSame(3, substr_count($html, 'max-width: 200px;'));
        self::assertSame([], self::warnings($twig));
    }

    public function testTheColumnsUnderAConditionAreCountedWhenRendered(): void
    {
        $html = $this->render('<Row noequal><Column>A</Column>{% if more %}<Column>B</Column>{% endif %}</Row>', context: ['more' => false]);

        self::assertStringContainsString('max-width: 600px;', $html);
    }

    public function testRowValign(): void
    {
        $html = $this->render('<Row class="align-middle"><Column>A</Column><Column class="align-bottom">B</Column></Row>');

        self::assertStringContainsString('vertical-align: middle;', $html);
        self::assertStringContainsString('vertical-align: bottom;', $html);
        self::assertStringNotContainsString('vertical-align: top;', $html);
    }

    public function testContentAndSlotsOfAComponent(): void
    {
        $html = $this->render(
            '<Card title="T">Body of {{ name }}<Slot name="footer">Foot</Slot></Card><Card title="E" />',
            ['components/Card.html.twig' => '{% props title %}<Section class="card"><Text>{{ title }}: {{ content }}</Text>'
                .'{% if slots.footer is not empty %}<Text class="foot">{{ slots.footer }}</Text>{% endif %}[{{ slots.aside }}]'
                .'{% if content is empty %}<Text>empty</Text>{% endif %}</Section>'],
            ['name' => 'Ann'],
        );

        self::assertStringContainsString('<p class="lp-text">T: Body of Ann</p>', $html);
        self::assertStringContainsString('<p class="lp-text foot">Foot</p>', $html);
        self::assertStringContainsString('<p class="lp-text">E: </p>', $html);
        self::assertStringContainsString('<p class="lp-text">empty</p>', $html);
        self::assertSame(1, substr_count($html, 'Foot'));
    }

    public function testTheContentTakesTheLayoutOfWhereItIsPrinted(): void
    {
        $html = $this->render(
            '<Card><Img src="https://a.test/i.png" alt="" /></Card>',
            ['components/Card.html.twig' => '<Container width="400"><Section inset>{{ content }}</Section></Container>'],
            theme: new Theme(variants: ['Section' => ['inset' => ['padding' => 20]]]),
        );

        // 400 - 2 × 20
        self::assertStringContainsString('width="360"', $html);
    }

    public function testTheLookOfATagOfABuiltInComponentIsNoProp(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Section padding="24" align="center"><Text>A</Text></Section>']);
        $html = $twig->render('email.html.twig');

        // The look is a class of the CSS: padding="24" is no box padding, align an attribute of the HTML as written
        self::assertStringNotContainsString('padding: 24px', $html);
        self::assertStringNotContainsString('text-align: center', $html);
        self::assertStringContainsString('<td class="lp-section-cell">', $html);
        self::assertMatchesRegularExpression('/class="lp-section"[^>]*align="center"|align="center"[^>]*class="lp-section"/', $html);
        $warnings = self::warnings($twig);
        self::assertContains('<Section> has no prop "padding": it is put into the HTML as an attribute', $warnings);
        self::assertSame([], array_values(array_filter($warnings, static fn (string $message): bool => str_contains($message, 'align'))));
    }

    public function testTheStyleOfABuiltInComponentIsDropped(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Text style="color: red">A</Text>']);
        $html = $twig->render('email.html.twig');

        self::assertStringNotContainsString('color: red', $html);
        self::assertStringContainsString('<p class="lp-text">A</p>', $html);
        $warnings = self::warnings($twig);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('style is not taken', $warnings[0]);
    }

    public function testTheContentOfTheBodyIsTheOuterOne(): void
    {
        $html = $this->render(
            '<Outer>{{ content }}</Outer>|<Outer>x</Outer>',
            ['components/Outer.html.twig' => '<Section><Text>[{{ content }}]</Text></Section>'],
            ['content' => 'data'],
        );

        // {{ content }} in the body is the variable of the e-mail, not the content of the component
        self::assertStringContainsString('<p class="lp-text">[data]</p>', $html);
        self::assertStringContainsString('<p class="lp-text">[x]</p>', $html);
    }

    public function testAComponentInsideAComponentWithContent(): void
    {
        $html = $this->render(
            '<Callout>Hi</Callout>',
            [
                'components/Callout.html.twig' => '<Section class="callout"><Badge>{{ content }}!</Badge></Section>',
                'components/Badge.html.twig' => '<span class="badge">{{ content }}</span>',
            ],
        );

        self::assertStringContainsString('<span class="badge">Hi!</span>', $html);
    }

    public function testTheBlockOfTheFormerWayStillWorks(): void
    {
        $note = ['components/Note.html.twig' => '<div class="note">{% block content %}{% endblock %}</div>'];
        self::assertStringContainsString('<div class="note">Text</div>', $this->render('<Note>Text</Note>', $note));

        // {{ content }} of the body is a variable of the e-mail, not the content of the component itself
        $this->expectExceptionMessage('Variable "content" does not exist');
        $this->render('<Note>{{ content }} and more</Note>', $note);
    }

    public function testTheSizesOfTheTextOfTheTheme(): void
    {
        $file = sys_get_temp_dir().'/lp-theme-'.bin2hex(random_bytes(4)).'.css';
        file_put_contents($file, '@theme { --text-sm: 0.875rem; --text-sm--line-height: calc(1.25rem); --text-eyebrow: 11px; --text-eyebrow--line-height: 1.5; --text-eyebrow--letter-spacing: 0.08em; --text-eyebrow--text-transform: uppercase; --text-eyebrow--font-weight: 600; }');
        try {
            $theme = \Typefoundry\Letterpress\Theme\ThemeCss::theme($file);
        } finally {
            unlink($file);
        }

        self::assertSame(['size' => 11, 'lineHeight' => 17, 'letterSpacing' => '0.08em', 'transform' => 'uppercase', 'weight' => 600], $theme->textSizes['eyebrow']);
        self::assertSame(14, $theme->textSizes['sm']['size']);
        self::assertStringContainsString('.lp-text-eyebrow { font-size: 11px; line-height: 17px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; }', $theme->css());

        $twig = $this->twig(['email.html.twig' => '<Text size="eyebrow">A</Text><Text size="huge">B</Text>'], $theme);
        self::assertStringContainsString('<p class="lp-text lp-text-eyebrow">A</p>', $twig->render('email.html.twig'));
        self::assertStringContainsString('<Text size="huge">: the theme has no such size', self::warnings($twig)[0] ?? '');
    }

    public function testATextInABoxWithAGapHasNoMargins(): void
    {
        $html = self::email('<Section class="stack"><Text>A</Text><Hr /><Text>B</Text></Section><Text>C</Text>', '.stack { gap: var(--spacing-md); }')->html;

        self::assertMatchesRegularExpression('/<hr class="lp-hr lp-flush" style="[^"]*margin: 0;/', $html);

        self::assertMatchesRegularExpression('/<p class="lp-text lp-flush" style="[^"]*margin: 0;[^"]*">A</', $html);
        self::assertMatchesRegularExpression('/<p class="lp-text" style="[^"]*margin: 16px 0;[^"]*">C</', $html);
    }

    public function testTheTwoGapsOfARow(): void
    {
        // gap: 20px 8px, as in CSS: between the lines (on phones here, one under another), then between the columns
        $email = self::email('<Row class="cards"><Column>A</Column><Column>B</Column><Column>C</Column></Row>', '.cards { gap: 20px 8px; }');

        self::assertStringContainsString('lp-grid', $email->html);
        self::assertStringContainsString('lp-emt-20', $email->html);
        self::assertStringContainsString('lp-eq-gap', $email->html);
        self::assertSame([], array_values(array_filter($email->warnings, static fn ($warning): bool => 'info' !== $warning->level)));
    }

    public function testTheGapsAreCss(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Row grid gap="8" rowGap="20"><Column span="12">A</Column></Row><Section height="8" />']);
        $twig->render('email.html.twig');
        $warnings = self::warnings($twig);

        // Not attributes of the HTML either: height="8" of a table would be one
        self::assertContains('<Row gap="8">: the gap is CSS', $warnings);
        self::assertContains('<Row rowGap="...">: there is no such prop', $warnings);
        self::assertContains('<Section height="8">: the height is CSS', $warnings);
    }

    public function testABackgroundWithoutContentIsAStripe(): void
    {
        $twig = $this->twig(['email.html.twig' => '<Background image="https://a.test/zigzag.png" repeat class="h-[6px]" />']);
        $html = $twig->render('email.html.twig');

        self::assertStringContainsString('<td height="6" style="height: 6px !important; line-height: 6px !important; font-size: 1px !important; mso-line-height-rule: exactly;">&nbsp;</td>', $html);
        self::assertSame([], self::warnings($twig));
    }

    public function testCodeInALineAndInABlock(): void
    {
        $twig = $this->twig(['email.html.twig' => "<Section stack><Text>Run <Code>composer install</Code>.</Text><Code>\n    if (a) {\n        b();\n    }\n</Code><Code language=\"php\">echo 1;</Code></Section>"], new Theme(variants: ['Section' => ['stack' => ['gap' => 8]]]));
        $html = $twig->render('email.html.twig');

        self::assertStringContainsString('<code class="lp-code-inline">composer install</code>', $html);
        self::assertStringContainsString("<pre class=\"lp-code-block\"><code>if (a) {\n    b();\n}</code></pre>", $html);
        self::assertStringContainsString('lp-code-highlight', $html);
        // Tags between the tags of a block are code
        $block = $this->render('<Code block><div class="a">x</div></Code>');
        self::assertStringContainsString('<code>&lt;div class=&quot;a&quot;&gt;x&lt;/div&gt;</code>', $block);
        // Text, the block, the highlighted one: two gaps
        self::assertSame(2, substr_count($html, 'lp-gap'));
        self::assertSame([], self::warnings($twig));
    }

    /**
     * The whole e-mail of a body, built as EmailRenderer builds it: the CSS of the e-mail read, inlined.
     */
    private static function email(string $body, string $css = ''): \Typefoundry\Letterpress\RenderedEmail
    {
        return EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))->build()->renderString(
            '<Html><Head>'.('' !== $css ? '<Style>'.$css.'</Style>' : '').'</Head><Body><Container>'.$body.'</Container></Body></Html>',
        );
    }

    /**
     * @param array<string, string> $templates more templates: the components
     * @param array<string, mixed>  $context
     */
    private function render(string $template, array $templates = [], array $context = [], Theme $theme = new Theme()): string
    {
        return $this->twig(['email.html.twig' => $template, ...$templates], $theme)->render('email.html.twig', $context);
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
        // The classes of the CSS are props, as EmailRenderer sets them: <Style>, Tailwind (align-middle)
        new \Typefoundry\Letterpress\Twig\EmailRenderer($twig, [new \Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider(theme: $twig->getExtension(EmailComponentExtension::class)->getThemes())]);

        return $twig;
    }

    /**
     * The warnings of the last render.
     *
     * @return list<string>
     */
    private static function warnings(Environment $twig): array
    {
        return array_map(static fn ($warning): string => $warning->message, $twig->getExtension(EmailComponentExtension::class)->getWarnings()->flush());
    }
}
