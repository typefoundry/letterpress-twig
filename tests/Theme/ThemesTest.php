<?php

namespace Typefoundry\Letterpress\Twig\Tests\Theme;

use PHPUnit\Framework\TestCase;
use Typefoundry\Letterpress\Email\AsEmail;
use Typefoundry\Letterpress\TemplateSyntax;
use Typefoundry\Letterpress\Theme\Theme;
use Typefoundry\Letterpress\Theme\Themes;
use Typefoundry\Letterpress\Twig\EmailRendererBuilder;

#[AsEmail(template: 'brand.html.twig')]
final class BrandEmail
{
}

final class ThemesTest extends TestCase
{
    public function testTheThemeOfTheEmail(): void
    {
        $renderer = EmailRendererBuilder::create()
            ->addTemplatePath(__DIR__.'/templates')
            ->setTheme(new Theme(colors: ['primary' => '#111111']))
            ->addTheme('brand', new Theme(colors: ['primary' => '#ff5a1f']))
            ->build();

        // The default theme, the one of <Html theme="...">, the one of render()
        $default = $renderer->renderHtmlAndText('email.html.twig', [], TemplateSyntax::NONE);
        $brand = $renderer->renderHtmlAndText(new BrandEmail());
        $overridden = $renderer->renderHtmlAndText(new BrandEmail(), theme: 'default');

        self::assertSame('default', $default->profile?->theme);
        self::assertSame('brand', $brand->profile?->theme);
        self::assertSame('default', $overridden->profile?->theme);
        // The components and the "email_theme" variable take the colors of the theme of the e-mail
        self::assertStringContainsString('#111111</p>', $default->html);
        self::assertStringContainsString('#ff5a1f</p>', $brand->html);
        self::assertMatchesRegularExpression('/bgcolor="#ff5a1f"/', $brand->html);
        self::assertStringNotContainsString('#ff5a1f', $overridden->html);
        // Built again in it, the next one of the template starts in it; a template alone has it too
        self::assertSame($brand->html, $renderer->renderHtmlAndText(new BrandEmail())->html);
        self::assertSame('brand', $renderer->renderHtmlAndText('brand.html.twig', [], TemplateSyntax::NONE)->profile?->theme);
        // Another theme of the same template: built again
        $other = $renderer->renderHtmlAndText('brand.html.twig', ['theme' => 'default'], TemplateSyntax::NONE);
        self::assertSame('default', $other->profile?->theme);
        self::assertStringContainsString('#111111</p>', $other->html);
    }

    public function testAnUnknownThemeOfHtml(): void
    {
        $renderer = EmailRendererBuilder::create()->addTemplatePath(__DIR__.'/templates')->build();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The e-mail theme "brand" does not exist');
        $renderer->renderHtmlAndText(new BrandEmail());
    }

    public function testTheCurrentThemeIsRestored(): void
    {
        $themes = new Themes(['default' => new Theme(), 'dark' => new Theme(radius: 0)]);

        self::assertSame(0, $themes->with('dark', static fn (): int => $themes->current()->radius));
        self::assertSame('default', $themes->currentName());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The e-mail theme "unknown" does not exist; the themes: "default", "dark".');
        $themes->with('unknown', static fn (): null => null);
    }
}
