<?php

namespace Typefoundry\Letterpress\Twig\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Css\HtmlMinifier;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\ThemeCss;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

/**
 * A theme of CSS: its tokens, its dark colors and the classes of its e-mails.
 */
final class ThemeCssRenderingTest extends TestCase
{
    public function testTheClassesOfTheThemeAreOfItsEmails(): void
    {
        $directory = sys_get_temp_dir().'/theme-render-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/shop.css', '@theme { --color-surface: #fafafa; } @media (prefers-color-scheme: dark) { @theme { --color-surface: #18181b; } } .sheet { padding: 32px; background-color: var(--color-surface); color: var(--color-primary); font-style: italic; } @media (max-width: 600px) { .sheet { padding: 16px !important; } }');
        file_put_contents($directory.'/email.html.twig', '<Html><Head /><Body><Container class="sheet"><Text>x</Text></Container></Body></Html>');
        try {
            $html = EmailRendererBuilder::create()->setMinify(new HtmlMinifier(compactAttributes: false))
                ->setTheme(ThemeCss::theme($directory.'/shop.css'))
                ->addTemplatePath($directory)
                ->build()
                ->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE)
                ->html;

            // The token surface: its dark color switches it
            // primary has no dark color here: no class of the dark mode for it
            self::assertMatchesRegularExpression('/<td class="lp-container-cell lp-mp-16-16-16-16 lp-bg-surface sheet" bgcolor="#fafafa" style="[^"]*padding: 32px 32px 32px 32px; background-color: #fafafa; color: #4f46e5;/', $html);
            self::assertStringContainsString('.lp-bg-surface{background-color:#18181b !important}', $html);
            // Its other declarations inlined, no CSS variable left for the mail clients
            self::assertStringContainsString('font-style: italic', $html);
            self::assertStringNotContainsString('var(', $html);
        } finally {
            @unlink($directory.'/shop.css');
            @unlink($directory.'/email.html.twig');
            @rmdir($directory);
        }
    }
}
