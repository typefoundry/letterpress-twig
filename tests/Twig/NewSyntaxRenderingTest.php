<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\Inspection\Lint\EmailWarning;
use Typefoundry\Letterpress\RenderedEmail;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * An e-mail written as the documentation writes it: bare tags, the look in Tailwind classes (mobile: and dark: ones too) read as the props of a
 * box, variants as attributes, defaults="..." of a box for the components inside.
 */
final class NewSyntaxRenderingTest extends TestCase
{
    private const TEMPLATE = <<<'TWIG'
        <Html>
        <Head />
        <Body>
            <Preview>The news</Preview>
            <Container class="p-6 mobile:p-3">
                <Section class="p-8 bg-soft rounded-xl shadow-sm text-muted dark:text-[#eeeeee]" defaults="Button: big">
                    <Heading h1>Hello</Heading>
                    <Text>Inherited</Text>
                    <Text class="text-primary mobile:text-center">Own</Text>
                    <Button href="https://a.test">Default big</Button>
                    <Button href="https://a.test" outline>Big and outline</Button>
                </Section>
                <Section class="dark:bg-[#000000] border-2 border-dashed border-primary rounded-2xl">
                    <Text muted>Muted by the variant of every component</Text>
                    <Button href="https://a.test" width="full">Full</Button>
                </Section>
            </Container>
        </Body>
        </Html>
        TWIG;

    public function testTheNewSyntax(): void
    {
        $email = $this->render(self::TEMPLATE);
        $html = $email->html;

        self::assertSame([], array_map(static fn (EmailWarning $warning): string => $warning->message, array_filter(
            $email->warnings,
            static fn (EmailWarning $warning): bool => EmailWarning::INFO !== $warning->level,
        )));

        // class="p-8 bg-soft rounded-xl": the props of the box, on its cell; the other classes stay
        self::assertMatchesRegularExpression('/<td class="lp-section-cell [^"]*shadow-sm" bgcolor="#eef2ff" style="padding: 32px 32px 32px 32px; background-color: #eef2ff; color: #666670; border-radius: 12px;/', $html);
        // The text color of the box goes to Heading and Text inside; dark:color as a class of the dark mode
        self::assertMatchesRegularExpression('/<p class="lp-text[^"]*lp-dc-eeeeee[^"]*"[^>]*color: #666670;[^>]*>Inherited<\/p>/', $html);
        self::assertMatchesRegularExpression('/<h1 class="lp-heading lp-h1[^"]*"[^>]*color: #666670;[^>]*>Hello<\/h1>/', $html);
        // Its own color wins; mobile:text-center as a class for phones
        self::assertMatchesRegularExpression('/<p class="lp-text[^"]*mobile-text-center[^"]*"[^>]*color: #4f46e5;[^>]*>Own<\/p>/', $html);
        self::assertMatchesRegularExpression('/\.mobile-text-center\s*\{\s*text-align:\s*center !important/', $html);

        // defaults="Button: big": the variant for the buttons inside; outline over it
        self::assertSame(2, substr_count($html, 'mso-padding-alt: 16px 32px;'));
        self::assertMatchesRegularExpression('/bgcolor="#ffffff"[^>]*style="background-color: #ffffff;[^"]*border: 1px solid #4f46e5;/', $html);
        // Not for the buttons of the other section
        self::assertStringContainsString('mso-padding-alt: 12px 24px;', $html);

        // dark:bg-[…], border-2 border-dashed border-primary, rounded-2xl of a box
        self::assertMatchesRegularExpression('/<td class="lp-section-cell lp-dbg-000000" style="border: 2px dashed #4f46e5; border-radius: 16px;">/', $html);
        self::assertMatchesRegularExpression('/@media \(prefers-color-scheme:\s*dark\)\s*\{(?:[^{}]*\{[^}]*\})*?\s*\.lp-dbg-000000\s*\{\s*background-color:\s*#000000 !important/', $html);
        self::assertMatchesRegularExpression('/\[data-ogsb\] \.lp-dbg-000000\s*\{\s*background-color:\s*#000000 !important/', $html);
        self::assertMatchesRegularExpression('/\[data-ogsc\] \.lp-dc-eeeeee\s*\{\s*color:\s*#eeeeee !important/', $html);

        // <Text muted>: a variant of every component
        self::assertMatchesRegularExpression('/color: #666670;[^>]*>Muted by the variant of every component<\/p>/', $html);
        // mobile:p-3 of the container
        self::assertStringContainsString('<td class="lp-container-cell lp-mp-12-12-12-12" style="padding: 24px 24px 24px 24px;">', $html);
        self::assertMatchesRegularExpression('/\.lp-mp-12-12-12-12\s*\{\s*padding:\s*12px 12px 12px 12px !important/', $html);
    }

    public function testCamelCaseOfAPropIsWarned(): void
    {
        $email = $this->render('<Row mobileColumns="2"><Column>x</Column></Row>');
        $messages = array_map(static fn (EmailWarning $warning): string => $warning->message, $email->warnings);

        self::assertContains('<Row mobileColumns="...">: this prop is written mobile:columns', $messages);
    }

    private function render(string $template): RenderedEmail
    {
        return EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))
            ->setTheme(new Theme(
                colors: ['soft' => '#eef2ff'],
                darkColors: ['soft' => '#1e1b4b'],
                variants: [
                    '*' => ['muted' => ['color' => 'muted']],
                    'Button' => ['outline' => ['background' => 'surface', 'color' => 'primary', 'border' => 'primary'], 'big' => ['padding' => '16 32']],
                ],
            ))
            // The Tailwind classes of a box are its props by the CSS Tailwind makes of them
            ->enableTailwind()
            ->build()
            ->renderString($template);
    }
}
