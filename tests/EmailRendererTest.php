<?php

namespace Typefoundry\Letterpress\Twig\Tests;

use PHPUnit\Framework\TestCase;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Typefoundry\Letterpress\Component\BuiltinComponents;
use Typefoundry\Letterpress\Component\ComponentContextFactory;
use Typefoundry\Letterpress\Component\ComponentRegistry;
use Typefoundry\Letterpress\Css\CssProviderInterface;
use Typefoundry\Letterpress\Css\ThemeCssProvider;
use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\Infrastructure\Css\Tailwind\TailwindCssProvider;
use Typefoundry\Letterpress\Rendering\TagTrace;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\BuiltinTemplates;
use Typefoundry\Letterpress\Twig\EmailComponentExtension;
use Typefoundry\Letterpress\Twig\EmailEnvironmentFactory;
use Typefoundry\Letterpress\Twig\EmailRenderer;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;
use Typefoundry\Letterpress\Utm\UtmTagger;

#[AsEmail(template: 'emails/order.html.twig')]
final readonly class OrderEmail
{
    /**
     * @param list<float> $prices
     */
    public function __construct(
        public string $number,
        private array $prices,
    ) {
    }

    public function getTotal(): float
    {
        return array_sum($this->prices);
    }
}

#[AsEmail(template: 'emails/sale.html.twig')]
final class SaleEmail
{
}

final class EmailRendererTest extends TestCase
{
    private const CSS = '.cell { padding: 8px; background-color: #ffffff; } .link { color: #2b7fff; }';

    public function testLiquidSurvivesInlining(): void
    {
        $html = $this->engine([
            'email.html.twig' => '<table>[% for item in items %]<tr><td class="cell">'
                .'<a class="link" href="[[ item.url ]]">[[ item.name ]]</a></td></tr>[% endfor %]</table>',
        ])->render('email.html.twig', [], TemplateSyntax::LIQUID);

        self::assertStringContainsString('{% for item in items %}<tr>', $html);
        self::assertStringContainsString('</tr>{% endfor %}</table>', $html);
        self::assertStringContainsString('href="{{ item.url }}"', $html);
        self::assertStringContainsString('{{ item.name }}</a>', $html);
        self::assertMatchesRegularExpression('/<td class="cell" style="padding: 8px; background-color: #ffffff;" bgcolor="#ffffff">/', $html);
    }

    public function testVelocitySurvivesInlining(): void
    {
        $html = $this->engine([
            'email.html.twig' => '<table>#foreach($item in $order.items)<tr><td class="cell">'
                .'<a href="$item.url">$!{item.name}</a></td></tr>#end</table>',
        ])->render('email.html.twig', [], TemplateSyntax::VELOCITY);

        self::assertStringContainsString('#foreach($item in $order.items)<tr>', $html);
        self::assertStringContainsString('</tr>#end</table>', $html);
        self::assertStringContainsString('href="$item.url"', $html);
        self::assertStringContainsString('$!{item.name}</a>', $html);
    }

    public function testSimpleSurvivesInlining(): void
    {
        $html = $this->engine([
            'email.html.twig' => '<p class="cell">[[Name|[[Fallback]]]] <a class="link" href="[[UnsubscribeUrl]]">x</a></p>',
        ])->render('email.html.twig', [], TemplateSyntax::SIMPLE);

        self::assertStringContainsString('{{Name|{{Fallback}}}}', $html);
        self::assertStringContainsString('href="{{UnsubscribeUrl}}"', $html);
    }

    public function testEmailClass(): void
    {
        $renderer = $this->engine([
            'emails/order.html.twig' => '<Html syntax="simple"><p class="cell">[[Name]], {{ number }}: {{ this.total }}{{ note }}</p></Html>',
        ]);

        $html = $renderer->render(new OrderEmail('10234', [10.0, 5.5]), ['note' => '!']);

        // Public properties and "this", the context added, the syntax of <Html>
        self::assertStringContainsString('>{{Name}}, 10234: 15.5!</p>', $html);
    }

    public function testEmailClassSyntaxCanBeOverridden(): void
    {
        $renderer = $this->engine(['emails/order.html.twig' => '<Html syntax="simple"><p>{{ email_syntax.value }}</p></Html>']);

        self::assertStringContainsString('<p>liquid</p>', $renderer->render(new OrderEmail('1', []), [], TemplateSyntax::LIQUID));
    }

    public function testTheSyntaxOfHtml(): void
    {
        $renderer = $this->engine([
            'none.html.twig' => '<p>{{ email_syntax.value }}</p>',
            'simple.html.twig' => '<Html syntax="simple"><p>{{ email_syntax.value }} [[Name]]</p></Html>',
            'wrong.html.twig' => '<Html syntax="simpel"></Html>',
        ]);

        // None without <Html syntax>; a template alone has it as a class does, rendered again in it
        self::assertSame(TemplateSyntax::NONE, $renderer->renderHtmlAndText('none.html.twig')->syntax);
        $simple = $renderer->renderHtmlAndText('simple.html.twig');
        self::assertSame(TemplateSyntax::SIMPLE, $simple->syntax);
        self::assertStringContainsString('<p>simple {{Name}}</p>', $simple->html);
        self::assertSame($simple->html, $renderer->renderHtmlAndText('simple.html.twig')->html);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('<Html syntax="simpel">: no such template engine');
        $renderer->render('wrong.html.twig');
    }

    public function testTheTraceOfTheTagsIsForThePreviewOnly(): void
    {
        $source = '<Html><Body>{% for name in ["Ann", "Tim"] %}<Badge>{{ name }}</Badge>{% endfor %}</Body></Html>';
        $renderer = $this->engine(['email.html.twig' => $source, 'components/Badge.html.twig' => '<Text>{{ content }}</Text>']);
        $trace = $renderer->getTwig()->getExtension(EmailComponentExtension::class)->getTagTrace();
        $place = TagTrace::id($source, (int) strpos($source, '<Badge>'));

        $traced = $trace->during(static fn (): string => $renderer->render('email.html.twig'));
        // The <Text> of the component and the tag of the component itself, the outer one first
        self::assertSame(2, preg_match_all('/<p data-lp-tag="'.$place.' \w+-0"[^>]*>(?:Ann|Tim)</', $traced));
        self::assertSame($renderer->render('email.html.twig'), preg_replace('/ data-lp-tag="[^"]*"/', '', $traced));
        self::assertStringNotContainsString('data-lp-tag', $renderer->render('email.html.twig'));
    }

    public function testObjectWithoutAsEmail(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not an e-mail');

        $this->engine([])->render(new \stdClass());
    }

    public function testDataIsNotSubstitution(): void
    {
        $renderer = $this->engine([
            'email.html.twig' => '<p class="cell">[[Name]] {{ name }}</p><a class="link" href="{{ url }}">x</a>',
        ]);
        $context = ['name' => '{{Evil}}', 'url' => 'https://a.test/?q={{Evil}}'];

        $simple = $renderer->render('email.html.twig', $context, TemplateSyntax::SIMPLE);
        self::assertStringContainsString('{{Name}} &#123;&#123;Evil}}</p>', $simple);
        // libxml percent-encodes the rest of the URL itself
        self::assertMatchesRegularExpression('#href="https://a\.test/\?q=%7B%7BEvil(%7D%7D|}})"#', $simple);
        self::assertStringNotContainsString('{{Evil}}', $simple);

        $velocity = $renderer->render('email.html.twig', ['name' => '$secret #set($a = 1)', 'url' => '#'], TemplateSyntax::VELOCITY);
        self::assertStringContainsString('&#36;secret &#35;set(&#36;a = 1)', $velocity);

        // Nothing to escape without substitutions
        self::assertStringContainsString('{{Evil}}</p>', $renderer->render('email.html.twig', $context, TemplateSyntax::NONE));
    }

    public function testUndefinedVariableExplainsSubstitutions(): void
    {
        $renderer = $this->engine(['email.html.twig' => '<p>Hello, {{ Name }}!</p>']);

        try {
            $renderer->render('email.html.twig', [], TemplateSyntax::SIMPLE);
            self::fail('No error for an undefined variable');
        } catch (RuntimeError $exception) {
            self::assertStringContainsString('Variable "Name" does not exist', $exception->getMessage());
            self::assertStringContainsString('write [[ Name ]] or <Substitution name="Name" />', $exception->getMessage());
            // Where it is
            self::assertSame(1, $exception->getTemplateLine());
        }
    }

    public function testDarkModeAndFontsGoToHeadNotInlined(): void
    {
        $twig = EmailEnvironmentFactory::create(
            new ArrayLoader(['email.html.twig' => '<html><head></head><body><td class="lp-bg-surface">x</td></body></html>']),
            new ComponentContextFactory(new ComponentRegistry()),
        );
        $theme = new Theme(darkColors: ['surface' => '#18181b'], fonts: [['family' => 'Inter', 'url' => 'https://a.test/inter.woff2']]);

        $html = (new EmailRenderer($twig, [new ThemeCssProvider($theme)], minifier: null))->render('email.html.twig', [], TemplateSyntax::NONE);

        // [data-ogsb] matches nothing when the e-mail is built: the inliner would drop it
        self::assertStringContainsString('[data-ogsb] .lp-bg-surface { background-color: #18181b !important; }', $html);
        self::assertStringContainsString("@font-face { font-family: 'Inter';", $html);
        self::assertLessThan(strpos($html, '</head>'), strpos($html, '[data-ogsb]'));
    }

    public function testTextVersion(): void
    {
        $renderer = $this->engine([
            'email.html.twig' => '<html><head></head><body>'
                .'<div style="display: none" data-skip-in-text="true">Preview</div>'
                .'<h1>Hello, [[Name]]!</h1>'
                .'<table>[% for item in items %]<tr><td>[[ item.name ]]</td></tr>[% endfor %]</table>'
                .'<p><a href="[[TrackingUrl]]">Track</a> {{ comment }}</p>'
                .'</body></html>',
        ]);

        $rendered = $renderer->renderHtmlAndText('email.html.twig', ['comment' => '{{Evil}}'], TemplateSyntax::LIQUID);

        self::assertSame(TemplateSyntax::LIQUID, $rendered->syntax);
        self::assertStringContainsString('{% for item in items %}<tr>', $rendered->html);
        self::assertSame(
            "Hello, {{Name}}!\n\n{% for item in items %}\n{{ item.name }}\n{% endfor %}\n\n"
                ."Track ({{TrackingUrl}}) {\u{200B}{\u{200B}Evil}}",
            $rendered->text,
        );
        self::assertSame($rendered->text, $renderer->renderText('email.html.twig', ['comment' => '{{Evil}}'], TemplateSyntax::LIQUID));
    }

    public function testFragmentStaysFragment(): void
    {
        $html = $this->engine(['email.html.twig' => '<p class="cell">x</p>'])
            ->render('email.html.twig', [], TemplateSyntax::NONE);

        self::assertStringNotContainsString('<html', $html);
        // bgcolor is added by the inliner to any element with a background, as Outlook takes it from there
        self::assertStringContainsString('<p class="cell" style="padding: 8px; background-color: #ffffff;" bgcolor="#ffffff">x</p>', $html);
    }

    public function testTailwind(): void
    {
        if (!class_exists(\TailwindPHP\tw::class)) {
            self::markTestSkipped('tailwindphp/tailwindphp is not installed');
        }

        $html = $this->engine(
            ['email.html.twig' => '<html><head></head><body><p class="p-4 text-blue-500 sm:p-8">x</p></body></html>'],
            new TailwindCssProvider(),
        )->render('email.html.twig', [], TemplateSyntax::NONE);

        self::assertStringContainsString('padding: 16px', $html);
        self::assertStringContainsString('color: #2b7fff', $html);
        // Minified: no space after the colon
        self::assertMatchesRegularExpression('/@media \(min-width: ?640px\)/', $html);
        self::assertStringNotContainsString('var(', $html);
        self::assertStringNotContainsString('oklch(', $html);
    }

    public function testSkippedTailwindVariantsAreWarned(): void
    {
        if (!class_exists(\TailwindPHP\tw::class)) {
            self::markTestSkipped('tailwindphp/tailwindphp is not installed');
        }

        $warnings = $this->engine(
            ['email.html.twig' => '<html><head></head><body><p class="p-4 group-hover:bg-black mobile:p-2 dark:bg-black">x</p></body></html>'],
            new TailwindCssProvider(),
        )->validate('email.html.twig', [], TemplateSyntax::NONE);

        $skipped = array_values(array_filter($warnings, static fn ($warning): bool => str_starts_with($warning->message, 'Tailwind classes with variants')));
        self::assertCount(1, $skipped);
        self::assertSame('Found: class "group-hover:bg-black".', $skipped[0]->hint);
    }

    public function testColorTokenTypo(): void
    {
        $directory = sys_get_temp_dir().'/letterpress-colors-'.getmypid();
        if (!is_dir($directory)) {
            mkdir($directory);
        }
        // The look is a class: a color of its CSS that is neither a token nor a CSS color is warned
        file_put_contents($directory.'/email.html.twig', '<Html><Head><Style>.typo { background-color: primay; } .ok { background-color: var(--color-success); color: #fff; }</Style></Head><Body>'
            .'<Button href="https://shop.test" class="typo">A</Button><Button href="https://shop.test" class="ok">B</Button></Body></Html>');
        $email = EmailRendererBuilder::create()->addTemplatePath($directory)->build()->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE);
        $messages = array_map(static fn ($warning): string => $warning->message, $email->warnings);
        self::assertContains('<Button class="…">: "primay" is neither a color token of the theme nor a CSS color. Did you mean "primary"?', $messages);
        self::assertCount(1, array_filter($messages, static fn (string $message): bool => str_contains($message, 'color token')));
    }

    public function testUtm(): void
    {
        $twig = EmailEnvironmentFactory::create(
            new ArrayLoader(['emails/sale.html.twig' => '<Html :utm="{utm_campaign: \'black-friday\'}"><Body><a href="https://shop.test/sale">Sale</a></Body></Html>']),
            new ComponentContextFactory(new ComponentRegistry([], 'components', BuiltinTemplates::templates(), null, BuiltinComponents::classes())),
        );
        $renderer = new EmailRenderer($twig, utm: new UtmTagger(['utm_source' => 'newsletter', 'utm_campaign' => '{email}']));

        $email = $renderer->renderHtmlAndText(new SaleEmail());

        // The parameters of <Html> over the configuration, in the HTML and in the text version
        self::assertStringContainsString('href="https://shop.test/sale?utm_source=newsletter&amp;utm_campaign=black-friday"', $email->html);
        self::assertStringContainsString('https://shop.test/sale?utm_source=newsletter&utm_campaign=black-friday', $email->text);
    }

    /**
     * @param array<string, string> $templates
     */
    private function engine(array $templates, ?CssProviderInterface $cssProvider = null): EmailRenderer
    {
        $twig = EmailEnvironmentFactory::create(
            new ArrayLoader($templates),
            new ComponentContextFactory(new ComponentRegistry([], 'components', BuiltinTemplates::templates(), null, BuiltinComponents::classes())),
        );

        return new EmailRenderer($twig, [$cssProvider ?? new class(self::CSS) implements CssProviderInterface {
            public function __construct(private readonly string $css)
            {
            }

            public function getCss(string $html): string
            {
                return $this->css;
            }
        }]);
    }
}
